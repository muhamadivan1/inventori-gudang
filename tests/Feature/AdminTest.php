<?php

use App\Enums\Role;
use App\Models\Category;
use App\Models\User;
use App\Models\Warehouse;

beforeEach(function () {
    $this->manager = User::factory()->admin()->create();
});

it('manajer menambah pengguna yang langsung bisa login', function () {
    $this->actingAs($this->manager)->post('/admin/users', [
        'name' => 'Dewi Lestari', 'email' => 'dewi@contoh.test', 'role' => 'warehouse', 'department' => 'Gudang Jakarta',
        'password' => 'Rahasia123', 'is_active' => true,
    ])->assertSessionHasNoErrors();

    auth()->logout();
    $this->post('/login', ['email' => 'dewi@contoh.test', 'password' => 'Rahasia123'])->assertRedirect('/');
    expect(auth()->user()->role)->toBe(Role::Warehouse);
});

it('manajer tidak bisa menurunkan perannya sendiri', function () {
    $this->actingAs($this->manager)->put("/admin/users/{$this->manager->id}", [
        'name' => $this->manager->name, 'email' => $this->manager->email, 'role' => 'warehouse', 'is_active' => true,
    ])->assertSessionHasErrors('role');
});

it('gudang yang masih berisi barang tidak bisa dinonaktifkan', function () {
    $bdg = makeWarehouse();
    stockIn(makeProduct(), $bdg, 5);

    $this->actingAs($this->manager)->put("/admin/warehouses/{$bdg->id}", ['code' => 'BDG', 'name' => 'Gudang Bandung', 'is_active' => false])
        ->assertSessionHasErrors(['is_active' => 'Pindahkan atau keluarkan semua barang sebelum menonaktifkan gudang.']);

    $empty = makeWarehouse('CMH', 'Gudang Cimahi');
    $this->actingAs($this->manager)->put("/admin/warehouses/{$empty->id}", ['code' => 'cmh', 'name' => 'Gudang Cimahi', 'is_active' => false])
        ->assertSessionHasNoErrors();
    expect(Warehouse::find($empty->id)->is_active)->toBeFalse();
});

it('kode gudang disimpan huruf besar dan harus unik', function () {
    makeWarehouse('BDG');

    $this->actingAs($this->manager)->post('/admin/warehouses', ['code' => 'bdg', 'name' => 'Gudang Lain'])
        ->assertSessionHasErrors('code');
});

it('kategori yang dipakai barang tidak bisa dihapus', function () {
    $used = makeCategory('Kertas');
    makeProduct(['category_id' => $used->id]);
    $unused = makeCategory('Kosong');

    $this->actingAs($this->manager)->delete("/admin/categories/{$used->id}")->assertSessionHas('error');
    $this->actingAs($this->manager)->delete("/admin/categories/{$unused->id}")->assertSessionHas('success');
    expect(Category::pluck('name')->all())->toBe(['Kertas']);
});

it('staf pembelian menambah barang dengan SKU yang dinormalkan', function () {
    $buyer = User::factory()->purchasing()->create();
    $cat = makeCategory();

    $this->actingAs($buyer)->post('/products', [
        'sku' => ' atk-011 ', 'name' => 'Penghapus Pensil', 'category_id' => $cat->id, 'unit' => 'box',
        'min_stock' => 5, 'reorder_qty' => 20, 'is_active' => true,
    ])->assertSessionHasNoErrors();

    $this->actingAs($buyer)->post('/products', [
        'sku' => 'ATK 012', 'name' => 'Penggaris', 'category_id' => $cat->id, 'unit' => 'pcs', 'min_stock' => 1, 'reorder_qty' => 1,
    ])->assertSessionHasErrors(['sku' => 'SKU hanya boleh berisi huruf, angka, dan tanda minus.']);

    $this->assertDatabaseHas('products', ['sku' => 'ATK-011', 'name' => 'Penghapus Pensil']);
});
