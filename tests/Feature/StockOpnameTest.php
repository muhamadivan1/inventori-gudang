<?php

use App\Enums\MovementType;
use App\Enums\OpnameStatus;
use App\Models\StockMovement;
use App\Models\StockOpname;
use App\Models\User;
use App\Services\StockDocumentService;

beforeEach(function () {
    $this->warehouse = makeWarehouse('JKT', 'Gudang Jakarta');
    $this->a = makeProduct(['name' => 'Tisu Gulung', 'unit' => 'pak']);
    $this->b = makeProduct(['name' => 'Sabun Cair', 'unit' => 'botol']);
    makeProduct(['name' => 'Barang Lama', 'is_active' => false]); // tidak ikut dihitung
    stockIn($this->a, $this->warehouse, 40, 39500);
    stockIn($this->b, $this->warehouse, 12, 47000);
    $this->counter = User::factory()->warehouse()->create();
    $this->manager = User::factory()->admin()->create();
});

function startOpname(): StockOpname
{
    test()->actingAs(test()->counter)->post('/opnames', ['warehouse_id' => test()->warehouse->id])->assertSessionHasNoErrors();

    return StockOpname::query()->latest('id')->firstOrFail()->load('items');
}

/** Isi hasil hitung: [product_id => jumlah fisik]. */
function countOpname(StockOpname $opname, array $byProduct, bool $submit = false)
{
    $counts = $opname->items->mapWithKeys(fn ($i) => [$i->id => $byProduct[$i->product_id] ?? null])->all();

    return test()->actingAs(test()->counter)->put("/opnames/{$opname->id}/counts", ['counts' => $counts, 'and_submit' => $submit]);
}

it('membuat lembar hitung berisi barang aktif dan stok sistem saat ini', function () {
    $opname = startOpname();

    expect($opname->number)->toStartWith('SOP-')
        ->and($opname->status)->toBe(OpnameStatus::Counting)
        ->and($opname->items)->toHaveCount(2)
        ->and($opname->items->firstWhere('product_id', $this->a->id)->system_quantity)->toBe(40);
});

it('menolak opname kedua di gudang yang sama selama yang pertama belum selesai', function () {
    startOpname();

    $this->actingAs($this->counter)->post('/opnames', ['warehouse_id' => $this->warehouse->id])
        ->assertSessionHasErrors(['warehouse_id' => 'Masih ada stock opname yang belum selesai di Gudang Jakarta.']);
});

it('tidak bisa dikirim sebelum semua barang dihitung', function () {
    $opname = startOpname();

    countOpname($opname, [$this->a->id => 38], submit: true)->assertSessionHasErrors(['counts' => 'Masih ada barang yang belum dihitung.']);
    expect($opname->refresh()->status)->toBe(OpnameStatus::Counting);
});

it('manajer memposting selisih terhadap stok saat posting', function () {
    $opname = startOpname();
    countOpname($opname, [$this->a->id => 37, $this->b->id => 12], submit: true)->assertSessionHasNoErrors();

    // Sambil menunggu posting, 5 tisu keluar (stok sistem 40 → 35).
    // Aturan: stok akhir = hasil hitung fisik, jadi penyesuaian dihitung dari stok saat posting (35 → 37 = +2).
    app(StockDocumentService::class)->issue(['warehouse_id' => $this->warehouse->id, 'recipient' => 'Divisi SDM', 'items' => [['product_id' => $this->a->id, 'quantity' => 5]]], $this->counter);

    $this->actingAs($this->manager)->post("/opnames/{$opname->id}/post")->assertSessionHas('success', 'Diposting. 1 barang disesuaikan.');

    $adjustment = StockMovement::query()->where('type', MovementType::Adjustment)->sole();
    expect(qtyAt($this->a, $this->warehouse))->toBe(37)
        ->and($adjustment->quantity)->toBe(2) // 35 → 37
        ->and($adjustment->reference)->toBe($opname->number)
        ->and($opname->refresh()->status)->toBe(OpnameStatus::Posted)
        ->and($opname->items()->where('product_id', $this->a->id)->value('system_quantity'))->toBe(35);
});

it('staf gudang tidak bisa memposting opname', function () {
    $opname = startOpname();
    countOpname($opname, [$this->a->id => 40, $this->b->id => 12], submit: true);

    $this->actingAs($this->counter)->post("/opnames/{$opname->id}/post")->assertForbidden();
    expect(StockMovement::where('type', MovementType::Adjustment)->count())->toBe(0);
});

it('manajer bisa mengembalikan opname untuk dihitung ulang', function () {
    $opname = startOpname();
    countOpname($opname, [$this->a->id => 10, $this->b->id => 12], submit: true);

    $this->actingAs($this->manager)->post("/opnames/{$opname->id}/reopen")->assertSessionHas('success');
    expect($opname->refresh()->status)->toBe(OpnameStatus::Counting);
    countOpname($opname, [$this->a->id => 40])->assertSessionHasNoErrors();
});

it('opname yang dibatalkan tidak mengubah stok', function () {
    $opname = startOpname();
    countOpname($opname, [$this->a->id => 1, $this->b->id => 1]);

    $this->actingAs($this->counter)->post("/opnames/{$opname->id}/cancel")->assertSessionHas('success');
    expect($opname->refresh()->status)->toBe(OpnameStatus::Cancelled)
        ->and(qtyAt($this->a, $this->warehouse))->toBe(40);
});
