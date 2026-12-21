<?php

use App\Models\StockIssue;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->bdg = makeWarehouse('BDG', 'Gudang Bandung');
    $this->jkt = makeWarehouse('JKT', 'Gudang Jakarta');
    $this->paper = makeProduct(['name' => 'Kertas HVS A4', 'unit' => 'rim']);
    stockIn($this->paper, $this->bdg, 30, 46000);
    $this->storekeeper = User::factory()->warehouse()->create();
});

it('staf gudang mencatat pengeluaran barang dan stok berkurang', function () {
    $this->actingAs($this->storekeeper)->post('/issues', [
        'warehouse_id' => $this->bdg->id,
        'recipient' => 'Divisi Keuangan',
        'purpose' => 'Kebutuhan bulanan',
        'items' => [['product_id' => $this->paper->id, 'quantity' => 8]],
    ])->assertRedirect('/issues/'.StockIssue::first()->id);

    expect(qtyAt($this->paper, $this->bdg))->toBe(22);
    $this->actingAs($this->storekeeper)->get('/issues/'.StockIssue::first()->id)
        ->assertInertia(fn (Assert $page) => $page->where('issue.items.0.value', 368000)); // 8 × 46.000
});

it('menampilkan pesan jelas bila stok tidak cukup', function () {
    $this->actingAs($this->storekeeper)->post('/issues', [
        'warehouse_id' => $this->bdg->id, 'recipient' => 'Divisi Keuangan',
        'items' => [['product_id' => $this->paper->id, 'quantity' => 31]],
    ])->assertSessionHasErrors(['items' => 'Stok Kertas HVS A4 di Gudang Bandung tidak cukup. Tersedia 30 rim, diminta 31.']);
});

it('memindahkan barang antargudang lewat form transfer', function () {
    $this->actingAs($this->storekeeper)->post('/transfers', [
        'from_warehouse_id' => $this->bdg->id, 'to_warehouse_id' => $this->jkt->id,
        'items' => [['product_id' => $this->paper->id, 'quantity' => 10]],
    ])->assertSessionHasNoErrors();

    expect(qtyAt($this->paper, $this->bdg))->toBe(20)->and(qtyAt($this->paper, $this->jkt))->toBe(10);
});

it('form menolak gudang asal dan tujuan yang sama', function () {
    $this->actingAs($this->storekeeper)->post('/transfers', [
        'from_warehouse_id' => $this->bdg->id, 'to_warehouse_id' => $this->bdg->id,
        'items' => [['product_id' => $this->paper->id, 'quantity' => 1]],
    ])->assertSessionHasErrors(['to_warehouse_id' => 'Gudang tujuan harus berbeda dengan gudang asal.']);
});

it('barang nonaktif tidak bisa dikeluarkan', function () {
    $this->paper->update(['is_active' => false]);

    $this->actingAs($this->storekeeper)->post('/issues', [
        'warehouse_id' => $this->bdg->id, 'recipient' => 'Divisi SDM',
        'items' => [['product_id' => $this->paper->id, 'quantity' => 1]],
    ])->assertSessionHasErrors('items.0.product_id');
});

it('kartu stok di halaman barang menampilkan pergerakan terbaru lebih dulu', function () {
    $this->actingAs($this->storekeeper)->post('/issues', [
        'warehouse_id' => $this->bdg->id, 'recipient' => 'Divisi SDM',
        'items' => [['product_id' => $this->paper->id, 'quantity' => 2]],
    ]);

    $this->actingAs($this->storekeeper)->get("/products/{$this->paper->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->component('Products/Show')
            ->where('product.total_stock', 28)
            ->where('product.stock_value', 1288000)
            ->where('movements.data.0.type', 'issue')
            ->where('movements.data.0.balance_after', 28)
            ->where('movements.data.1.type', 'receipt'));
});
