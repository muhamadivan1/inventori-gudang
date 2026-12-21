<?php

namespace App\Providers;

use App\Enums\Role;
use App\Models\GoodsReceipt;
use App\Models\StockIssue;
use App\Models\StockOpname;
use App\Models\StockTransfer;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Tangkap N+1 query & atribut yang tidak ada saat development dan tes
        Model::shouldBeStrict(! app()->isProduction());

        // Nama pendek untuk kolom source_type di kartu stok (bukan nama class PHP lengkap)
        Relation::enforceMorphMap([
            'goods_receipt' => GoodsReceipt::class,
            'stock_issue' => StockIssue::class,
            'stock_transfer' => StockTransfer::class,
            'stock_opname' => StockOpname::class,
            'user' => User::class, // dipakai tabel notifications
        ]);

        // Izin umum yang tidak terikat satu dokumen tertentu (dipakai untuk menampilkan/menyembunyikan tombol)
        Gate::define('manage-master-data', fn (User $user) => $user->hasRole(Role::Admin, Role::Purchasing));
        Gate::define('move-stock', fn (User $user) => $user->hasRole(Role::Admin, Role::Warehouse));
    }
}
