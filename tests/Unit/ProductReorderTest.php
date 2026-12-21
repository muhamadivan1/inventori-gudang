<?php

use App\Models\Product;

/*
| Saran jumlah pesan ulang = maksimum dari:
|   - jumlah pesan ulang standar (reorder_qty)
|   - kekurangan untuk kembali ke 2 × stok minimum
*/

it('memakai jumlah pesan ulang standar bila sudah cukup', function () {
    $p = new Product(['min_stock' => 10, 'reorder_qty' => 50]);

    expect($p->suggestedOrderQty(5))->toBe(50);
});

it('menambah jumlah bila stok sangat kurang dari minimum', function () {
    $p = new Product(['min_stock' => 100, 'reorder_qty' => 50]);

    expect($p->suggestedOrderQty(20))->toBe(180); // 2 × 100 − 20
});

it('selalu menyarankan minimal 1', function () {
    $p = new Product(['min_stock' => 0, 'reorder_qty' => 0]);

    expect($p->suggestedOrderQty(0))->toBe(1);
});
