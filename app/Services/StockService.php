<?php

namespace App\Services;

use App\Enums\MovementType;
use App\Enums\Role;
use App\Models\Product;
use App\Models\Stock;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use App\Notifications\InventoryNotification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * SATU-SATUNYA pintu untuk mengubah jumlah stok.
 *
 * Setiap perubahan:
 *  1. mengunci baris produk lalu baris stok (urutan tetap agar tidak deadlock),
 *  2. memastikan stok tidak menjadi negatif,
 *  3. mengubah saldo di tabel `stocks`,
 *  4. mencatat satu baris di `stock_movements` (kartu stok) beserta saldo akhirnya.
 *
 * Method di sini mengasumsikan sudah berada di dalam DB::transaction() milik pemanggil,
 * sehingga satu dokumen (mis. penerimaan 10 barang) tersimpan utuh atau gagal semuanya.
 */
class StockService
{
    /**
     * Barang masuk dari pemasok. Memperbarui harga pokok rata-rata bergerak:
     *
     *   avg_baru = (stok_lama × avg_lama + qty_masuk × harga_masuk) / (stok_lama + qty_masuk)
     *
     * "stok_lama" adalah total semua gudang karena harga pokok berlaku per produk, bukan per gudang.
     */
    public function receive(Product $product, Warehouse $warehouse, int $quantity, float $unitCost, string $reference, ?Model $source, User $user): StockMovement
    {
        $product = $this->lockProduct($product);
        $totalBefore = $this->totalQuantity($product);

        $newAvg = $totalBefore + $quantity > 0
            ? (($totalBefore * (float) $product->avg_cost) + ($quantity * $unitCost)) / ($totalBefore + $quantity)
            : $unitCost;
        $product->forceFill(['avg_cost' => round($newAvg, 2)])->save();

        return $this->apply($product, $warehouse, $quantity, MovementType::Receipt, $unitCost, $reference, $source, $user);
    }

    /** Barang keluar dari gudang. Dinilai dengan harga pokok rata-rata saat ini. */
    public function issue(Product $product, Warehouse $warehouse, int $quantity, string $reference, ?Model $source, User $user): StockMovement
    {
        $product = $this->lockProduct($product);
        $totalBefore = $this->totalQuantity($product);

        $movement = $this->apply($product, $warehouse, -$quantity, MovementType::Issue, (float) $product->avg_cost, $reference, $source, $user);
        $this->notifyIfLowStock($product, $totalBefore, $totalBefore - $quantity);

        return $movement;
    }

    /**
     * Pindah antargudang: keluar dari gudang asal lalu masuk ke gudang tujuan.
     * Total stok perusahaan dan harga pokok tidak berubah.
     *
     * @return array{0: StockMovement, 1: StockMovement}
     */
    public function transfer(Product $product, Warehouse $from, Warehouse $to, int $quantity, string $reference, ?Model $source, User $user): array
    {
        $product = $this->lockProduct($product);
        $cost = (float) $product->avg_cost;

        return [
            $this->apply($product, $from, -$quantity, MovementType::TransferOut, $cost, $reference, $source, $user),
            $this->apply($product, $to, $quantity, MovementType::TransferIn, $cost, $reference, $source, $user),
        ];
    }

    /**
     * Samakan stok sistem dengan hasil hitung fisik (stock opname).
     * Mengembalikan null bila tidak ada selisih.
     */
    public function adjustTo(Product $product, Warehouse $warehouse, int $countedQuantity, string $reference, ?Model $source, User $user): ?StockMovement
    {
        $product = $this->lockProduct($product);
        $current = $this->lockStock($product, $warehouse)->quantity;
        $delta = $countedQuantity - $current;
        if ($delta === 0) {
            return null;
        }

        $totalBefore = $this->totalQuantity($product);
        $movement = $this->apply($product, $warehouse, $delta, MovementType::Adjustment, (float) $product->avg_cost, $reference, $source, $user);
        if ($delta < 0) {
            $this->notifyIfLowStock($product, $totalBefore, $totalBefore + $delta);
        }

        return $movement;
    }

    /** Jumlah stok satu produk di satu gudang (tanpa mengunci). */
    public function quantityAt(Product|int $product, Warehouse|int $warehouse): int
    {
        return (int) Stock::query()
            ->where('product_id', $product instanceof Product ? $product->id : $product)
            ->where('warehouse_id', $warehouse instanceof Warehouse ? $warehouse->id : $warehouse)
            ->value('quantity');
    }

    // ------------------------------------------------------------------

    private function apply(Product $product, Warehouse $warehouse, int $delta, MovementType $type, float $unitCost, string $reference, ?Model $source, User $user): StockMovement
    {
        $stock = $this->lockStock($product, $warehouse);

        if ($stock->quantity + $delta < 0) {
            // Pesan ini ditampilkan apa adanya di form, jadi dibuat jelas untuk pengguna gudang
            throw ValidationException::withMessages([
                'items' => "Stok {$product->name} di {$warehouse->name} tidak cukup. Tersedia {$stock->quantity} {$product->unit}, diminta ".abs($delta).'.',
            ]);
        }

        $stock->quantity += $delta;
        $stock->save();

        return StockMovement::create([
            'product_id' => $product->id,
            'warehouse_id' => $warehouse->id,
            'type' => $type,
            'quantity' => $delta,
            'unit_cost' => round($unitCost, 2),
            'balance_after' => $stock->quantity,
            'reference' => $reference,
            'source_type' => $source?->getMorphClass(),
            'source_id' => $source?->getKey(),
            'user_id' => $user->id,
        ]);
    }

    private function lockProduct(Product $product): Product
    {
        return Product::query()->lockForUpdate()->findOrFail($product->id);
    }

    private function lockStock(Product $product, Warehouse $warehouse): Stock
    {
        // Buat baris saldo 0 bila produk belum pernah ada di gudang ini, lalu kunci
        Stock::query()->firstOrCreate(['product_id' => $product->id, 'warehouse_id' => $warehouse->id], ['quantity' => 0]);

        return Stock::query()
            ->where('product_id', $product->id)
            ->where('warehouse_id', $warehouse->id)
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function totalQuantity(Product $product): int
    {
        return (int) Stock::query()->where('product_id', $product->id)->sum('quantity');
    }

    /**
     * Kirim notifikasi hanya saat stok MELEWATI batas minimum (dari atas ke bawah),
     * bukan setiap kali barang keluar, supaya tidak membanjiri lonceng notifikasi.
     */
    private function notifyIfLowStock(Product $product, int $before, int $after): void
    {
        if (! config('inventory.low_stock_notify') || $product->min_stock <= 0) {
            return;
        }
        if ($before > $product->min_stock && $after <= $product->min_stock) {
            DB::afterCommit(fn () => Notification::send(
                User::query()->activeWithRole(Role::Purchasing, Role::Admin)->get(),
                new InventoryNotification(
                    'low_stock',
                    'Stok menipis',
                    "{$product->name} tersisa {$after} {$product->unit} (batas minimum {$product->min_stock}).",
                    'products.show',
                    ['product' => $product->id],
                ),
            ));
        }
    }
}
