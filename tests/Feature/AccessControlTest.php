<?php

use App\Models\User;

/*
| Matriks hak akses per peran. Setiap baris: [peran, method, url, boleh?]
| "boleh" berarti tidak 403 (bisa 200, 302, atau 422 karena data kosong).
*/
it('menjaga hak akses tiap peran', function (string $role, string $method, string $url, bool $allowed) {
    $user = User::factory()->{$role}()->create();
    $response = $this->actingAs($user)->{$method}($url);

    $allowed ? expect($response->status())->not->toBe(403) : $response->assertForbidden();
})->with([
    'gudang tidak bisa membuat barang' => ['warehouse', 'get', '/products/create', false],
    'pembelian bisa membuat barang' => ['purchasing', 'get', '/products/create', true],
    'gudang tidak bisa menambah pemasok' => ['warehouse', 'post', '/suppliers', false],
    'pembelian tidak bisa membuat pengeluaran' => ['purchasing', 'get', '/issues/create', false],
    'pembelian tidak bisa transfer' => ['purchasing', 'post', '/transfers', false],
    'pembelian tidak bisa memulai opname' => ['purchasing', 'post', '/opnames', false],
    'gudang bisa membuat pengeluaran' => ['warehouse', 'get', '/issues/create', true],
    'gudang tidak bisa melihat laporan' => ['warehouse', 'get', '/reports', false],
    'pembelian tidak bisa melihat laporan' => ['purchasing', 'get', '/reports', false],
    'manajer bisa melihat laporan' => ['admin', 'get', '/reports', true],
    'pembelian tidak bisa kelola pengguna' => ['purchasing', 'get', '/admin/users', false],
    'gudang tidak bisa kelola gudang' => ['warehouse', 'get', '/admin/warehouses', false],
    'semua peran bisa melihat daftar barang' => ['warehouse', 'get', '/products', true],
    'semua peran bisa melihat daftar PO' => ['warehouse', 'get', '/purchase-orders', true],
]);

it('tamu diarahkan ke login', function (string $url) {
    $this->get($url)->assertRedirect('/login');
})->with(['/', '/products', '/purchase-orders', '/reports']);
