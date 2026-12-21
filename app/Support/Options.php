<?php

namespace App\Support;

use App\Models\Category;
use App\Models\Product;
use App\Models\Stock;
use App\Models\Supplier;
use App\Models\Warehouse;

/**
 * Daftar pilihan (dropdown) yang dipakai banyak form.
 * Dikumpulkan di satu tempat agar bentuk datanya konsisten di semua halaman.
 */
class Options
{
    public static function warehouses(bool $onlyActive = true): array
    {
        return Warehouse::query()
            ->when($onlyActive, fn ($q) => $q->where('is_active', true))
            ->orderBy('code')
            ->get(['id', 'code', 'name'])
            ->toArray();
    }

    public static function categories(): array
    {
        return Category::query()->orderBy('name')->get(['id', 'name'])->toArray();
    }

    public static function suppliers(): array
    {
        return Supplier::query()->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name', 'lead_time_days'])->toArray();
    }

    /** Barang aktif untuk baris dokumen (dengan harga pokok sebagai saran harga). */
    public static function products(): array
    {
        return Product::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'sku', 'name', 'unit', 'avg_cost', 'supplier_id'])
            ->map(fn (Product $p) => [
                'id' => $p->id,
                'sku' => $p->sku,
                'name' => $p->name,
                'unit' => $p->unit,
                'avg_cost' => (float) $p->avg_cost,
                'supplier_id' => $p->supplier_id,
            ])
            ->all();
    }

    /** Stok per gudang: [warehouse_id => [product_id => qty]], untuk menampilkan "tersedia" di form. */
    public static function stockMap(): array
    {
        $map = [];
        foreach (Stock::query()->where('quantity', '>', 0)->get(['warehouse_id', 'product_id', 'quantity']) as $s) {
            $map[$s->warehouse_id][$s->product_id] = $s->quantity;
        }

        return $map;
    }
}
