<?php

use App\Enums\PurchaseOrderStatus;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\GoodsReceipt;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Notifications\InventoryNotification;
use App\Services\PurchaseOrderService;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    freezeAt('2026-12-14 09:00');
    $this->warehouse = makeWarehouse();
    $this->supplier = makeSupplier(['lead_time_days' => 4]);
    $this->paper = makeProduct(['name' => 'Kertas HVS A4', 'unit' => 'rim', 'supplier_id' => $this->supplier->id]);
    $this->pen = makeProduct(['name' => 'Pulpen Gel', 'unit' => 'box', 'supplier_id' => $this->supplier->id]);
    $this->buyer = User::factory()->purchasing()->create(['name' => 'Fajar']);
    $this->manager = User::factory()->admin()->create(['name' => 'Rina']);
    $this->storekeeper = User::factory()->warehouse()->create();
});

/** Data form PO standar. */
function poPayload(array $overrides = []): array
{
    return $overrides + [
        'supplier_id' => test()->supplier->id,
        'warehouse_id' => test()->warehouse->id,
        'order_date' => '2026-12-14',
        'items' => [
            ['product_id' => test()->paper->id, 'quantity' => 100, 'unit_cost' => 46500],
            ['product_id' => test()->pen->id, 'quantity' => 10, 'unit_cost' => 42000],
        ],
    ];
}

function createPo(array $overrides = []): PurchaseOrder
{
    test()->actingAs(test()->buyer)->post('/purchase-orders', poPayload($overrides))->assertSessionHasNoErrors();

    return PurchaseOrder::query()->latest('id')->firstOrFail();
}

function approvedPo(): PurchaseOrder
{
    $po = createPo(['and_submit' => true]);
    test()->actingAs(test()->manager)->post("/purchase-orders/{$po->id}/approve")->assertSessionHasNoErrors();

    return $po->refresh();
}

it('membuat PO draf dengan nomor, total, dan perkiraan tiba dari lama pengiriman pemasok', function () {
    $po = createPo();

    expect($po->number)->toBe('PO-202612-0001')
        ->and($po->status)->toBe(PurchaseOrderStatus::Draft)
        ->and((float) $po->total)->toBe(5070000.0) // 100 × 46.500 + 10 × 42.000
        ->and($po->expected_date->toDateString())->toBe('2026-12-18');
});

it('memvalidasi isi PO dengan pesan Bahasa Indonesia', function () {
    $this->actingAs($this->buyer)->post('/purchase-orders', poPayload(['items' => []]))
        ->assertSessionHasErrors(['items' => 'Daftar barang wajib diisi.']);

    $this->actingAs($this->buyer)->post('/purchase-orders', poPayload(['items' => [
        ['product_id' => $this->paper->id, 'quantity' => 1, 'unit_cost' => 1000],
        ['product_id' => $this->paper->id, 'quantity' => 2, 'unit_cost' => 1000],
    ]]))->assertSessionHasErrors(['items.1.product_id' => 'Barang yang sama tercantum lebih dari sekali.']);
});

it('memberi tahu manajer saat PO diajukan', function () {
    Notification::fake();
    $po = createPo(['and_submit' => true]);

    expect($po->refresh()->status)->toBe(PurchaseOrderStatus::Submitted);
    Notification::assertSentTo($this->manager, InventoryNotification::class, fn ($n) => $n->kind === 'po_submitted' && str_contains($n->message, 'Rp 5.070.000'));
});

it('tidak mengizinkan pembuat PO menyetujui PO-nya sendiri', function () {
    $this->actingAs($this->manager)->post('/purchase-orders', poPayload(['and_submit' => true]));
    $po = PurchaseOrder::query()->latest('id')->first();

    $this->actingAs($this->manager)->post("/purchase-orders/{$po->id}/approve")->assertForbidden();
    expect($po->refresh()->status)->toBe(PurchaseOrderStatus::Submitted);

    $this->actingAs($this->manager)->get("/purchase-orders/{$po->id}")
        ->assertInertia(fn (Assert $page) => $page->where('can.approve', false)->where('ownOrderPendingApproval', true));
});

it('manajer menyetujui PO dan pembuat mendapat notifikasi', function () {
    $po = createPo(['and_submit' => true]);

    $this->actingAs($this->manager)->post("/purchase-orders/{$po->id}/approve")->assertSessionHas('success');

    $po->refresh();
    expect($po->status)->toBe(PurchaseOrderStatus::Approved)
        ->and($po->approved_by)->toBe($this->manager->id)
        ->and($this->buyer->notifications()->first()->data['kind'])->toBe('po_approved');
});

it('PO yang dikembalikan menjadi draf lagi dengan alasan', function () {
    $po = createPo(['and_submit' => true]);

    $this->actingAs($this->manager)->post("/purchase-orders/{$po->id}/reject", ['reason' => 'x'])->assertSessionHasErrors('reason');
    $this->actingAs($this->manager)->post("/purchase-orders/{$po->id}/reject", ['reason' => 'Harga di atas pembelian terakhir'])->assertSessionHasNoErrors();

    expect($po->refresh()->status)->toBe(PurchaseOrderStatus::Draft)
        ->and($this->buyer->notifications()->first()->data['message'])->toContain('Harga di atas pembelian terakhir');
});

it('hanya draf yang bisa diubah, dan hanya oleh pembuat atau manajer', function () {
    $po = createPo();
    $other = User::factory()->purchasing()->create();

    $this->actingAs($other)->put("/purchase-orders/{$po->id}", poPayload())->assertForbidden();
    $this->actingAs($this->buyer)->put("/purchase-orders/{$po->id}", poPayload(['items' => [['product_id' => $this->pen->id, 'quantity' => 5, 'unit_cost' => 40000]]]))
        ->assertRedirect("/purchase-orders/{$po->id}");
    expect((float) $po->refresh()->total)->toBe(200000.0);

    $this->actingAs($this->buyer)->post("/purchase-orders/{$po->id}/submit");
    $this->actingAs($this->buyer)->put("/purchase-orders/{$po->id}", poPayload())->assertForbidden();
});

it('menerima barang sebagian lalu lengkap, menambah stok dan memperbarui status', function () {
    stockIn($this->paper, $this->warehouse, 50, 44000); // stok lama dengan harga berbeda
    $po = approvedPo();
    $items = $po->items()->get()->keyBy('product_id');

    $this->actingAs($this->storekeeper)->post("/purchase-orders/{$po->id}/receive", [
        'quantities' => [$items[$this->paper->id]->id => 60],
        'delivery_note' => 'SJ-001',
    ])->assertSessionHasNoErrors();

    expect($po->refresh()->status)->toBe(PurchaseOrderStatus::PartiallyReceived)
        ->and(qtyAt($this->paper, $this->warehouse))->toBe(110)
        // (50 × 44.000 + 60 × 46.500) / 110 = 45.363,64
        ->and((float) $this->paper->refresh()->avg_cost)->toBe(45363.64);

    $this->actingAs($this->storekeeper)->post("/purchase-orders/{$po->id}/receive", [
        'quantities' => [$items[$this->paper->id]->id => 40, $items[$this->pen->id]->id => 10],
    ])->assertSessionHasNoErrors();

    expect($po->refresh()->status)->toBe(PurchaseOrderStatus::Received)
        ->and(GoodsReceipt::count())->toBe(2)
        ->and(GoodsReceipt::query()->orderBy('id')->pluck('number')->all())->toBe(['BPB-202612-0001', 'BPB-202612-0002'])
        ->and(qtyAt($this->pen, $this->warehouse))->toBe(10);
});

it('menolak penerimaan melebihi sisa pesanan', function () {
    $po = approvedPo();
    $item = $po->items()->where('product_id', $this->pen->id)->first();

    $this->actingAs($this->storekeeper)->post("/purchase-orders/{$po->id}/receive", ['quantities' => [$item->id => 11]])
        ->assertSessionHasErrors(['items' => 'Jumlah Pulpen Gel melebihi sisa pesanan (10 box).']);
    expect(qtyAt($this->pen, $this->warehouse))->toBe(0);
});

it('menolak penerimaan untuk PO yang belum disetujui', function () {
    $po = createPo(['and_submit' => true]);
    $item = $po->items()->first();

    $this->actingAs($this->storekeeper)->post("/purchase-orders/{$po->id}/receive", ['quantities' => [$item->id => 1]])->assertForbidden();
});

it('PO yang sudah ada penerimaan tidak bisa dibatalkan', function () {
    $po = approvedPo();
    $item = $po->items()->first();
    $this->actingAs($this->storekeeper)->post("/purchase-orders/{$po->id}/receive", ['quantities' => [$item->id => 1]]);

    $this->actingAs($this->buyer)->post("/purchase-orders/{$po->id}/cancel")->assertForbidden(); // status sudah diterima sebagian
    expect($po->refresh()->status)->toBe(PurchaseOrderStatus::PartiallyReceived);
});

it('staf pembelian membatalkan PO yang belum ada penerimaannya', function () {
    $po = approvedPo();

    $this->actingAs($this->buyer)->post("/purchase-orders/{$po->id}/cancel")->assertSessionHas('success');
    expect($po->refresh()->status)->toBe(PurchaseOrderStatus::Cancelled);
});

it('menyarankan isi PO dari barang pemasok yang stoknya menipis', function () {
    $this->paper->update(['min_stock' => 60, 'reorder_qty' => 100]);
    $this->pen->update(['min_stock' => 5, 'reorder_qty' => 20]);
    stockIn($this->paper, $this->warehouse, 30, 46000); // menipis
    stockIn($this->pen, $this->warehouse, 50, 42000);   // aman

    $this->actingAs($this->buyer)
        ->get("/purchase-orders/create?supplier={$this->supplier->id}", ['X-Inertia' => 'true', 'X-Inertia-Partial-Component' => 'PurchaseOrders/Form', 'X-Inertia-Partial-Data' => 'suggestions', 'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request())])
        ->assertOk()
        ->assertJsonPath('props.suggestions', [[
            'product_id' => $this->paper->id,
            'quantity' => 100, // max(100, 2 × 60 − 30 = 90)
            'unit_cost' => 46000,
        ]]);
});

it('tidak menyarankan barang yang sudah cukup dipesan di PO lain', function () {
    $this->paper->update(['min_stock' => 60, 'reorder_qty' => 100]);
    stockIn($this->paper, $this->warehouse, 30, 46000);
    createPo(['items' => [['product_id' => $this->paper->id, 'quantity' => 100, 'unit_cost' => 46000]]]); // draf: 30 + 100 > 60

    $suggested = collect(app(PurchaseOrderService::class)->suggestionsFor($this->supplier))->pluck('product_id');
    expect($suggested)->not->toContain($this->paper->id)->toContain($this->pen->id); // pulpen menipis & belum dipesan
});

it('staf gudang tidak bisa membuat PO', function () {
    $this->actingAs($this->storekeeper)->get('/purchase-orders/create')->assertForbidden();
    $this->actingAs($this->storekeeper)->post('/purchase-orders', poPayload())->assertForbidden();
});

it('daftar PO bisa difilter dan menandai PO terlambat', function () {
    $po = approvedPo(); // perkiraan tiba 18 Des
    freezeAt('2026-12-21 09:00');

    $this->actingAs($this->storekeeper)->get('/purchase-orders?status=approved')
        ->assertInertia(fn (Assert $page) => $page
            ->component('PurchaseOrders/Index')
            ->has('orders.data', 1)
            ->where('orders.data.0.number', $po->number)
            ->where('orders.data.0.is_overdue', true));
});
