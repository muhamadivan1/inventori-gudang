<?php

use App\Enums\MovementType;
use App\Models\StockIssue;
use App\Models\StockMovement;
use App\Models\User;
use App\Notifications\InventoryNotification;
use App\Services\StockDocumentService;
use App\Services\StockService;
use App\Support\DocumentNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->bdg = makeWarehouse('BDG', 'Gudang Bandung');
    $this->jkt = makeWarehouse('JKT', 'Gudang Jakarta');
    $this->product = makeProduct(['name' => 'Kertas HVS A4', 'unit' => 'rim', 'min_stock' => 20]);
    $this->user = User::factory()->create();
    $this->stock = app(StockService::class);
});

it('menghitung harga pokok rata-rata bergerak saat barang masuk', function () {
    stockIn($this->product, $this->bdg, 100, 40000);
    stockIn($this->product, $this->jkt, 50, 46000); // rata-rata dihitung dari total semua gudang

    // (100 × 40.000 + 50 × 46.000) / 150 = 42.000
    expect((float) $this->product->refresh()->avg_cost)->toBe(42000.0)
        ->and(qtyAt($this->product, $this->bdg))->toBe(100)
        ->and(qtyAt($this->product, $this->jkt))->toBe(50);
});

it('mencatat setiap pergerakan di kartu stok beserta saldo akhirnya', function () {
    stockIn($this->product, $this->bdg, 30, 40000);
    DB::transaction(fn () => $this->stock->issue($this->product, $this->bdg, 12, 'BKB-TES', null, $this->user));

    $rows = StockMovement::query()->orderBy('id')->get();
    expect($rows)->toHaveCount(2)
        ->and($rows[1]->type)->toBe(MovementType::Issue)
        ->and($rows[1]->quantity)->toBe(-12)
        ->and($rows[1]->balance_after)->toBe(18)
        ->and((float) $rows[1]->unit_cost)->toBe(40000.0); // keluar dinilai dengan harga pokok rata-rata
});

it('menolak pengeluaran yang melebihi stok dan membatalkan seluruh dokumen', function () {
    $pen = makeProduct(['name' => 'Pulpen']);
    stockIn($this->product, $this->bdg, 10);
    stockIn($pen, $this->bdg, 5);

    expect(fn () => app(StockDocumentService::class)->issue([
        'warehouse_id' => $this->bdg->id,
        'recipient' => 'Divisi Keuangan',
        'items' => [
            ['product_id' => $this->product->id, 'quantity' => 4], // cukup
            ['product_id' => $pen->id, 'quantity' => 9],           // tidak cukup
        ],
    ], $this->user))->toThrow(ValidationException::class, 'Stok Pulpen di Gudang Bandung tidak cukup');

    // Baris pertama yang sempat diproses ikut dibatalkan (rollback)
    expect(qtyAt($this->product, $this->bdg))->toBe(10)
        ->and(StockIssue::count())->toBe(0);
});

it('transfer memindahkan stok tanpa mengubah total maupun harga pokok', function () {
    stockIn($this->product, $this->bdg, 40, 45000);

    app(StockDocumentService::class)->transfer([
        'from_warehouse_id' => $this->bdg->id,
        'to_warehouse_id' => $this->jkt->id,
        'items' => [['product_id' => $this->product->id, 'quantity' => 15]],
    ], $this->user);

    expect(qtyAt($this->product, $this->bdg))->toBe(25)
        ->and(qtyAt($this->product, $this->jkt))->toBe(15)
        ->and($this->product->refresh()->totalStock())->toBe(40)
        ->and((float) $this->product->avg_cost)->toBe(45000.0)
        ->and(StockMovement::where('type', MovementType::TransferIn)->value('reference'))->toStartWith('TRF-');
});

it('menolak transfer ke gudang yang sama', function () {
    app(StockDocumentService::class)->transfer([
        'from_warehouse_id' => $this->bdg->id, 'to_warehouse_id' => $this->bdg->id,
        'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
    ], $this->user);
})->throws(ValidationException::class, 'Gudang tujuan harus berbeda');

it('menggabungkan baris dengan barang yang sama dalam satu dokumen', function () {
    stockIn($this->product, $this->bdg, 20);

    $issue = app(StockDocumentService::class)->issue([
        'warehouse_id' => $this->bdg->id, 'recipient' => 'Divisi SDM',
        'items' => [['product_id' => $this->product->id, 'quantity' => 3], ['product_id' => $this->product->id, 'quantity' => 2]],
    ], $this->user);

    expect($issue->items()->count())->toBe(1)
        ->and($issue->items()->value('quantity'))->toBe(5)
        ->and(qtyAt($this->product, $this->bdg))->toBe(15);
});

it('mengirim notifikasi stok menipis hanya saat melewati batas minimum', function () {
    Notification::fake();
    $buyer = User::factory()->purchasing()->create();
    User::factory()->warehouse()->create(); // staf gudang tidak menerima notifikasi ini
    stockIn($this->product, $this->bdg, 25);

    $issue = fn (int $qty) => DB::transaction(fn () => $this->stock->issue($this->product, $this->bdg, $qty, 'BKB', null, $this->user));
    $issue(3);  // 22: masih di atas minimum 20
    $issue(4);  // 18: melewati batas → notifikasi
    $issue(2);  // 16: sudah di bawah, tidak perlu notifikasi lagi

    Notification::assertSentToTimes($buyer, InventoryNotification::class, 1);
    Notification::assertSentTo($buyer, InventoryNotification::class, fn ($n) => $n->kind === 'low_stock' && str_contains($n->message, 'tersisa 18 rim'));
});

it('membuat nomor dokumen berurutan dan mulai dari 1 setiap bulan', function () {
    freezeAt('2026-11-30 10:00');
    $make = fn () => DB::transaction(fn () => StockIssue::create([
        'number' => DocumentNumber::next(StockIssue::class, 'BKB'),
        'warehouse_id' => $this->bdg->id, 'recipient' => 'X', 'user_id' => $this->user->id, 'issued_at' => now(),
    ]))->number;

    expect($make())->toBe('BKB-202611-0001')->and($make())->toBe('BKB-202611-0002');

    freezeAt('2026-12-01 08:00');
    expect($make())->toBe('BKB-202612-0001');
});

it('saldo di tabel stocks selalu sama dengan jumlah kartu stok', function () {
    stockIn($this->product, $this->bdg, 40, 40000);
    $docs = app(StockDocumentService::class);
    $docs->issue(['warehouse_id' => $this->bdg->id, 'recipient' => 'SDM', 'items' => [['product_id' => $this->product->id, 'quantity' => 7]]], $this->user);
    $docs->transfer(['from_warehouse_id' => $this->bdg->id, 'to_warehouse_id' => $this->jkt->id, 'items' => [['product_id' => $this->product->id, 'quantity' => 10]]], $this->user);
    DB::transaction(fn () => $this->stock->adjustTo($this->product, $this->jkt, 9, 'SOP-TES', null, $this->user));

    foreach ([$this->bdg, $this->jkt] as $warehouse) {
        $ledger = (int) StockMovement::where('product_id', $this->product->id)->where('warehouse_id', $warehouse->id)->sum('quantity');
        $last = StockMovement::where('product_id', $this->product->id)->where('warehouse_id', $warehouse->id)->latest('id')->value('balance_after');
        expect(qtyAt($this->product, $warehouse))->toBe($ledger)->toBe($last);
    }
    expect(qtyAt($this->product, $this->bdg))->toBe(23)->and(qtyAt($this->product, $this->jkt))->toBe(9);
});
