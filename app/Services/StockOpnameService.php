<?php

namespace App\Services;

use App\Enums\OpnameStatus;
use App\Models\Product;
use App\Models\Stock;
use App\Models\StockOpname;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\DocumentNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Stock opname (penghitungan fisik) dalam tiga langkah:
 *  1. start  : staf gudang membuat lembar hitung berisi semua barang aktif di gudang itu,
 *  2. submit : hasil hitung dikirim untuk diperiksa,
 *  3. post   : manajer membukukan selisihnya sebagai penyesuaian stok.
 *
 * Selisih dihitung terhadap stok sistem SAAT POSTING, sehingga transaksi yang terjadi
 * selama penghitungan tidak membuat stok terhitung dua kali.
 */
class StockOpnameService
{
    public function __construct(private StockService $stock) {}

    public function start(Warehouse $warehouse, ?int $categoryId, ?string $notes, User $user): StockOpname
    {
        $running = StockOpname::query()
            ->where('warehouse_id', $warehouse->id)
            ->whereIn('status', [OpnameStatus::Counting->value, OpnameStatus::Submitted->value])
            ->exists();
        if ($running) {
            throw ValidationException::withMessages(['warehouse_id' => "Masih ada stock opname yang belum selesai di {$warehouse->name}."]);
        }

        return DB::transaction(function () use ($warehouse, $categoryId, $notes, $user) {
            $opname = StockOpname::create([
                'number' => DocumentNumber::next(StockOpname::class, 'SOP'),
                'warehouse_id' => $warehouse->id,
                'status' => OpnameStatus::Counting,
                'notes' => $notes,
                'created_by' => $user->id,
            ]);

            $stocks = Stock::query()->where('warehouse_id', $warehouse->id)->pluck('quantity', 'product_id');
            $products = Product::query()
                ->where('is_active', true)
                ->when($categoryId, fn ($q) => $q->where('category_id', $categoryId))
                ->orderBy('name')
                ->pluck('id');
            if ($products->isEmpty()) {
                throw ValidationException::withMessages(['category_id' => 'Tidak ada barang aktif untuk dihitung.']);
            }

            $opname->items()->createMany($products->map(fn ($id) => [
                'product_id' => $id,
                'system_quantity' => (int) ($stocks[$id] ?? 0),
            ])->all());

            return $opname;
        });
    }

    /**
     * Simpan hasil hitung (boleh bertahap).
     *
     * @param  array<int, int|null>  $counts  [stock_opname_item_id => jumlah fisik]
     */
    public function saveCounts(StockOpname $opname, array $counts): void
    {
        $this->ensure($opname, OpnameStatus::Counting, 'Hasil hitung hanya bisa diubah saat status Sedang Dihitung.');

        DB::transaction(function () use ($opname, $counts) {
            foreach ($opname->items()->whereKey(array_keys($counts))->get() as $item) {
                $value = $counts[$item->id];
                $item->update(['counted_quantity' => $value === null || $value === '' ? null : (int) $value]);
            }
        });
    }

    public function submit(StockOpname $opname): void
    {
        $this->ensure($opname, OpnameStatus::Counting, 'Stock opname ini sudah dikirim.');
        if ($opname->items()->whereNull('counted_quantity')->exists()) {
            throw ValidationException::withMessages(['counts' => 'Masih ada barang yang belum dihitung.']);
        }
        $opname->update(['status' => OpnameStatus::Submitted, 'submitted_at' => now()]);
    }

    /** Kembalikan ke penghitung untuk dihitung ulang. */
    public function reopen(StockOpname $opname): void
    {
        $this->ensure($opname, OpnameStatus::Submitted, 'Hanya opname yang menunggu posting yang bisa dikembalikan.');
        $opname->update(['status' => OpnameStatus::Counting, 'submitted_at' => null]);
    }

    /** Bukukan selisih. Mengembalikan jumlah barang yang disesuaikan. */
    public function post(StockOpname $opname, User $user): int
    {
        $this->ensure($opname, OpnameStatus::Submitted, 'Hanya opname yang menunggu posting yang bisa diposting.');

        return DB::transaction(function () use ($opname, $user) {
            $opname->load('items.product', 'warehouse');
            $adjusted = 0;
            foreach ($opname->items->sortBy('product_id') as $item) { // urutan kunci tetap
                // Perbarui angka sistem ke kondisi saat posting agar laporan selisih akurat
                $item->update(['system_quantity' => $this->stock->quantityAt($item->product_id, $opname->warehouse_id)]);
                if ($this->stock->adjustTo($item->product, $opname->warehouse, (int) $item->counted_quantity, $opname->number, $opname, $user)) {
                    $adjusted++;
                }
            }
            $opname->update(['status' => OpnameStatus::Posted, 'posted_by' => $user->id, 'posted_at' => now()]);

            return $adjusted;
        });
    }

    public function cancel(StockOpname $opname): void
    {
        if (! in_array($opname->status, [OpnameStatus::Counting, OpnameStatus::Submitted], true)) {
            throw ValidationException::withMessages(['status' => 'Stock opname ini sudah final.']);
        }
        $opname->update(['status' => OpnameStatus::Cancelled]);
    }

    private function ensure(StockOpname $opname, OpnameStatus $status, string $message): void
    {
        if ($opname->status !== $status) {
            throw ValidationException::withMessages(['status' => $message]);
        }
    }
}
