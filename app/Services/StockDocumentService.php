<?php

namespace App\Services;

use App\Models\Product;
use App\Models\StockIssue;
use App\Models\StockTransfer;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\DocumentNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Dokumen yang langsung mengubah stok saat disimpan:
 * pengeluaran barang (BKB) dan transfer antargudang (TRF).
 */
class StockDocumentService
{
    public function __construct(private StockService $stock) {}

    /**
     * @param  array{warehouse_id:int, recipient:string, purpose?:?string, items: list<array{product_id:int, quantity:int}>}  $data
     */
    public function issue(array $data, User $user): StockIssue
    {
        return DB::transaction(function () use ($data, $user) {
            $warehouse = Warehouse::query()->findOrFail($data['warehouse_id']);
            $issue = StockIssue::create([
                'number' => DocumentNumber::next(StockIssue::class, 'BKB'),
                'warehouse_id' => $warehouse->id,
                'recipient' => $data['recipient'],
                'purpose' => $data['purpose'] ?? null,
                'user_id' => $user->id,
                'issued_at' => now(),
            ]);

            foreach ($this->products($data['items']) as [$product, $qty]) {
                // StockService menolak bila stok tidak cukup, dan seluruh dokumen dibatalkan (rollback)
                $movement = $this->stock->issue($product, $warehouse, $qty, $issue->number, $issue, $user);
                $issue->items()->create(['product_id' => $product->id, 'quantity' => $qty, 'unit_cost' => $movement->unit_cost]);
            }

            return $issue;
        });
    }

    /**
     * @param  array{from_warehouse_id:int, to_warehouse_id:int, notes?:?string, items: list<array{product_id:int, quantity:int}>}  $data
     */
    public function transfer(array $data, User $user): StockTransfer
    {
        if ((int) $data['from_warehouse_id'] === (int) $data['to_warehouse_id']) {
            throw ValidationException::withMessages(['to_warehouse_id' => 'Gudang tujuan harus berbeda dengan gudang asal.']);
        }

        return DB::transaction(function () use ($data, $user) {
            $from = Warehouse::query()->findOrFail($data['from_warehouse_id']);
            $to = Warehouse::query()->findOrFail($data['to_warehouse_id']);
            $transfer = StockTransfer::create([
                'number' => DocumentNumber::next(StockTransfer::class, 'TRF'),
                'from_warehouse_id' => $from->id,
                'to_warehouse_id' => $to->id,
                'notes' => $data['notes'] ?? null,
                'user_id' => $user->id,
                'transferred_at' => now(),
            ]);

            foreach ($this->products($data['items']) as [$product, $qty]) {
                $this->stock->transfer($product, $from, $to, $qty, $transfer->number, $transfer, $user);
                $transfer->items()->create(['product_id' => $product->id, 'quantity' => $qty]);
            }

            return $transfer;
        });
    }

    /**
     * Gabungkan baris dengan produk yang sama lalu ambil modelnya sekaligus (1 query).
     *
     * @return list<array{0: Product, 1: int}>
     */
    private function products(array $items): array
    {
        $qty = [];
        foreach ($items as $line) {
            $qty[(int) $line['product_id']] = ($qty[(int) $line['product_id']] ?? 0) + (int) $line['quantity'];
        }
        // Urutkan menurut id produk: semua transaksi mengunci baris dengan urutan yang sama
        // sehingga dua dokumen yang berisi barang sama tidak saling menunggu (deadlock).
        ksort($qty);
        $products = Product::query()->whereKey(array_keys($qty))->get()->keyBy('id');

        return array_map(fn ($id) => [$products[$id], $qty[$id]], array_keys($qty));
    }
}
