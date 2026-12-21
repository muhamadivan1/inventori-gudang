<?php

use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\WarehouseController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PurchaseOrderController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\StockIssueController;
use App\Http\Controllers\StockOpnameController;
use App\Http\Controllers\StockTransferController;
use App\Http\Controllers\SupplierController;
use Illuminate\Support\Facades\Route;

/*
| Hak akses singkatnya:
|  - Semua peran   : dashboard, melihat barang, stok, PO, dokumen gudang, notifikasi
|  - Pembelian+Mgr : kelola barang & pemasok, buat/ajukan PO
|  - Gudang+Mgr    : terima barang, pengeluaran, transfer, stock opname
|  - Manajer       : setujui PO, posting opname, laporan, gudang, kategori, pengguna
| Aturan per dokumen (mis. hanya draf yang boleh diubah) ada di Policy & Service.
*/

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:20,1')->name('login.store');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::get('/', DashboardController::class)->name('dashboard');

    // Barang & pemasok
    Route::middleware('role:admin,purchasing')->group(function () {
        Route::get('/products/create', [ProductController::class, 'create'])->name('products.create');
        Route::post('/products', [ProductController::class, 'store'])->name('products.store');
        Route::get('/products/{product}/edit', [ProductController::class, 'edit'])->name('products.edit');
        Route::put('/products/{product}', [ProductController::class, 'update'])->name('products.update');
        Route::post('/suppliers', [SupplierController::class, 'store'])->name('suppliers.store');
        Route::put('/suppliers/{supplier}', [SupplierController::class, 'update'])->name('suppliers.update');
    });
    Route::get('/products', [ProductController::class, 'index'])->name('products.index');
    Route::get('/products/{product}', [ProductController::class, 'show'])->name('products.show');
    Route::get('/suppliers', [SupplierController::class, 'index'])->name('suppliers.index');

    // Purchase order (izin rinci di PurchaseOrderPolicy)
    Route::get('/purchase-orders', [PurchaseOrderController::class, 'index'])->name('purchase-orders.index');
    Route::get('/purchase-orders/create', [PurchaseOrderController::class, 'create'])->name('purchase-orders.create');
    Route::post('/purchase-orders', [PurchaseOrderController::class, 'store'])->name('purchase-orders.store');
    Route::get('/purchase-orders/{purchase_order}', [PurchaseOrderController::class, 'show'])->name('purchase-orders.show');
    Route::get('/purchase-orders/{purchase_order}/edit', [PurchaseOrderController::class, 'edit'])->name('purchase-orders.edit');
    Route::put('/purchase-orders/{purchase_order}', [PurchaseOrderController::class, 'update'])->name('purchase-orders.update');
    Route::post('/purchase-orders/{purchase_order}/submit', [PurchaseOrderController::class, 'submit'])->name('purchase-orders.submit');
    Route::post('/purchase-orders/{purchase_order}/approve', [PurchaseOrderController::class, 'approve'])->name('purchase-orders.approve');
    Route::post('/purchase-orders/{purchase_order}/reject', [PurchaseOrderController::class, 'reject'])->name('purchase-orders.reject');
    Route::post('/purchase-orders/{purchase_order}/cancel', [PurchaseOrderController::class, 'cancel'])->name('purchase-orders.cancel');
    Route::post('/purchase-orders/{purchase_order}/receive', [PurchaseOrderController::class, 'receive'])->name('purchase-orders.receive');

    // Dokumen gudang
    Route::get('/issues', [StockIssueController::class, 'index'])->name('issues.index');
    Route::get('/transfers', [StockTransferController::class, 'index'])->name('transfers.index');
    Route::get('/opnames', [StockOpnameController::class, 'index'])->name('opnames.index');
    Route::middleware('role:admin,warehouse')->group(function () {
        Route::get('/issues/create', [StockIssueController::class, 'create'])->name('issues.create');
        Route::post('/issues', [StockIssueController::class, 'store'])->name('issues.store');
        Route::get('/transfers/create', [StockTransferController::class, 'create'])->name('transfers.create');
        Route::post('/transfers', [StockTransferController::class, 'store'])->name('transfers.store');
        Route::post('/opnames', [StockOpnameController::class, 'store'])->name('opnames.store');
        Route::put('/opnames/{opname}/counts', [StockOpnameController::class, 'updateCounts'])->name('opnames.counts');
        Route::post('/opnames/{opname}/cancel', [StockOpnameController::class, 'cancel'])->name('opnames.cancel');
    });
    Route::get('/issues/{issue}', [StockIssueController::class, 'show'])->name('issues.show');
    Route::get('/transfers/{transfer}', [StockTransferController::class, 'show'])->name('transfers.show');
    Route::get('/opnames/{opname}', [StockOpnameController::class, 'show'])->name('opnames.show');

    // Notifikasi & profil
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::get('/notifications/{id}', [NotificationController::class, 'open'])->name('notifications.open');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');

    // Khusus manajer gudang
    Route::middleware('role:admin')->group(function () {
        Route::post('/opnames/{opname}/post', [StockOpnameController::class, 'post'])->name('opnames.post');
        Route::post('/opnames/{opname}/reopen', [StockOpnameController::class, 'reopen'])->name('opnames.reopen');
        Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('/reports/movements.csv', [ReportController::class, 'exportMovements'])->name('reports.movements');
        Route::get('/reports/valuation.csv', [ReportController::class, 'exportValuation'])->name('reports.valuation');
        Route::prefix('admin')->name('admin.')->group(function () {
            Route::get('/users', [UserController::class, 'index'])->name('users.index');
            Route::post('/users', [UserController::class, 'store'])->name('users.store');
            Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
            Route::get('/warehouses', [WarehouseController::class, 'index'])->name('warehouses.index');
            Route::post('/warehouses', [WarehouseController::class, 'store'])->name('warehouses.store');
            Route::put('/warehouses/{warehouse}', [WarehouseController::class, 'update'])->name('warehouses.update');
            Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
            Route::post('/categories', [CategoryController::class, 'store'])->name('categories.store');
            Route::put('/categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
            Route::delete('/categories/{category}', [CategoryController::class, 'destroy'])->name('categories.destroy');
        });
    });
});
