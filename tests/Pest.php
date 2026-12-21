<?php

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/*
| Tes Feature memakai database MySQL "inventori_test" (lihat phpunit.xml)
| dan di-reset setiap tes dengan RefreshDatabase (setiap tes dibungkus transaksi).
| Tes Unit tidak menyentuh database.
*/
pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature');
pest()->extend(TestCase::class)->in('Unit');

/** Bekukan waktu, contoh: freezeAt('2026-12-14 09:00'). */
function freezeAt(string $datetime): void
{
    Carbon::setTestNow(Carbon::parse($datetime, 'Asia/Jakarta'));
}

function makeWarehouse(string $code = 'BDG', string $name = 'Gudang Bandung'): Warehouse
{
    return Warehouse::create(['code' => $code, 'name' => $name]);
}

function makeProduct(array $overrides = []): Product
{
    return Product::factory()->create($overrides);
}

function makeSupplier(array $overrides = []): Supplier
{
    return Supplier::factory()->create($overrides);
}

function makeCategory(string $name = 'Alat Tulis Kantor'): Category
{
    return Category::create(['name' => $name]);
}

/** Masukkan stok awal lewat StockService (seolah barang diterima dari pemasok). */
function stockIn(Product $product, Warehouse $warehouse, int $qty, float $cost = 10000, ?User $user = null): void
{
    $user ??= User::factory()->create();
    DB::transaction(fn () => app(StockService::class)->receive($product, $warehouse, $qty, $cost, 'SALDO-AWAL', null, $user));
}

function qtyAt(Product $product, Warehouse $warehouse): int
{
    return app(StockService::class)->quantityAt($product, $warehouse);
}
