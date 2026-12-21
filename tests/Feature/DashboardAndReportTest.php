<?php

use App\Http\Controllers\ReportController;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Services\PurchaseOrderService;
use App\Services\StockDocumentService;
use Illuminate\Support\Facades\Artisan;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    freezeAt('2026-12-14 09:00');
    $this->bdg = makeWarehouse('BDG', 'Gudang Bandung');
    $this->jkt = makeWarehouse('JKT', 'Gudang Jakarta');
    $this->supplier = makeSupplier(['name' => 'CV Sumber Alat Tulis', 'lead_time_days' => 2]);
    $this->paper = makeProduct(['name' => 'Kertas HVS A4', 'unit' => 'rim', 'min_stock' => 20, 'supplier_id' => $this->supplier->id]);
    $this->pen = makeProduct(['name' => '=HYPERLINK("http://jahat")', 'unit' => 'box', 'min_stock' => 0]);
    stockIn($this->paper, $this->bdg, 15, 40000); // menipis (15 ≤ 20)
    stockIn($this->pen, $this->jkt, 10, 25000);
    $this->manager = User::factory()->admin()->create();
    $this->buyer = User::factory()->purchasing()->create();
    $this->storekeeper = User::factory()->warehouse()->create();
});

it('dashboard menampilkan nilai persediaan, stok menipis, dan arus barang', function () {
    app(StockDocumentService::class)->issue(['warehouse_id' => $this->bdg->id, 'recipient' => 'SDM', 'items' => [['product_id' => $this->paper->id, 'quantity' => 5]]], $this->storekeeper);

    $this->actingAs($this->manager)->get('/')
        ->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('stats.inventory_value', 650000) // 10 × 40.000 + 10 × 25.000
            ->where('stats.low_stock', 1)
            ->where('lowStock.0.name', 'Kertas HVS A4')
            ->where('lowStock.0.suggested_qty', 50) // max(reorder 50, 2 × 20 − 10)
            ->where('valueByWarehouse.0.value', 400000)
            ->has('flow.labels', 30)
            ->where('flow.out.29', 200000)
            ->where('recentMovements.0.type', 'issue'));
});

it('menampilkan tugas sesuai peran', function () {
    $service = app(PurchaseOrderService::class);
    $po = $service->create(['supplier_id' => $this->supplier->id, 'warehouse_id' => $this->bdg->id, 'items' => [['product_id' => $this->paper->id, 'quantity' => 50, 'unit_cost' => 40000]]], $this->buyer);
    $service->submit($po, $this->buyer);

    $this->actingAs($this->manager)->get('/')
        ->assertInertia(fn (Assert $page) => $page->where('tasks.0.title', $po->number)->where('tasks.0.subtitle', 'CV Sumber Alat Tulis · perlu disetujui'));

    $service->approve($po->refresh(), $this->manager);
    $this->actingAs($this->storekeeper)->get('/')
        ->assertInertia(fn (Assert $page) => $page->where('tasks.0.subtitle', 'CV Sumber Alat Tulis · menunggu barang datang'));
});

it('laporan menghitung nilai persediaan per kategori dan rekap pergerakan', function () {
    app(StockDocumentService::class)->transfer(['from_warehouse_id' => $this->bdg->id, 'to_warehouse_id' => $this->jkt->id, 'items' => [['product_id' => $this->paper->id, 'quantity' => 5]]], $this->storekeeper);

    $this->actingAs($this->manager)->get('/reports')
        ->assertInertia(fn (Assert $page) => $page
            ->component('Reports/Index')
            ->where('valuation.total', 850000)
            ->where('movementSummary.0.type', 'receipt')
            ->where('movementSummary.0.documents', 1) // dua saldo awal memakai referensi yang sama
            ->where('movementSummary.0.quantity', 25)
            ->where('movementSummary.2.type', 'transfer_in')
            ->where('movementSummary.2.quantity', 5));
});

it('ekspor CSV pergerakan stok aman dari formula injection', function () {
    $csv = $this->actingAs($this->manager)->get('/reports/movements.csv')->assertOk()->streamedContent();

    expect($csv)->toStartWith("\xEF\xBB\xBF")
        ->toContain('Kertas HVS A4')
        ->toContain("\"'=HYPERLINK(\"\"http://jahat\"\")\"");
    expect(ReportController::safeCell('-5'))->toBe('-5') // angka negatif tetap angka
        ->and(ReportController::safeCell('@SUM(A1)'))->toBe("'@SUM(A1)");
});

it('ekspor CSV nilai persediaan per gudang', function () {
    $csv = $this->actingAs($this->manager)->get("/reports/valuation.csv?warehouse={$this->bdg->id}")->streamedContent();

    expect($csv)->toContain('BDG')->toContain('600000')->not->toContain('JKT');
});

it('mengirim pengingat untuk PO yang barangnya terlambat', function () {
    $service = app(PurchaseOrderService::class);
    $po = $service->create(['supplier_id' => $this->supplier->id, 'warehouse_id' => $this->bdg->id, 'items' => [['product_id' => $this->paper->id, 'quantity' => 10, 'unit_cost' => 40000]]], $this->buyer);
    $service->submit($po, $this->buyer);
    $service->approve($po->refresh(), $this->manager); // perkiraan tiba 16 Des

    freezeAt('2026-12-19 07:30');
    Artisan::call('purchase-orders:remind-overdue');

    expect($this->buyer->notifications()->where('data->kind', 'po_overdue')->first()->data['message'])
        ->toBe("{$po->number} dari CV Sumber Alat Tulis terlambat 3 hari dari perkiraan tiba.");
    expect(PurchaseOrder::count())->toBe(1);
});

it('notifikasi membuka dokumen terkait lalu ditandai dibaca', function () {
    $service = app(PurchaseOrderService::class);
    $po = $service->create(['supplier_id' => $this->supplier->id, 'warehouse_id' => $this->bdg->id, 'items' => [['product_id' => $this->paper->id, 'quantity' => 10, 'unit_cost' => 40000]]], $this->buyer);
    $service->submit($po, $this->buyer);
    $notification = $this->manager->notifications()->first();

    $this->actingAs($this->manager)->get("/notifications/{$notification->id}")->assertRedirect("/purchase-orders/{$po->id}");
    expect($notification->refresh()->read_at)->not->toBeNull();
});
