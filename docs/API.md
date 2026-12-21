# Rute dan Endpoint

Aplikasi memakai Inertia, jadi rute berikut adalah **rute web**, bukan REST API publik. GET mengembalikan halaman Inertia (HTML pada kunjungan pertama, JSON `{component, props, url, version}` pada navigasi berikutnya). POST/PUT/DELETE mengembalikan redirect + pesan flash, atau error validasi yang ditampilkan di form.

Semua request yang mengubah data butuh token CSRF (otomatis lewat cookie `XSRF-TOKEN`). Di frontend URL dibuat dengan Ziggy, misalnya `route('purchase-orders.show', po.id)`.

Daftar lengkap: `php artisan route:list --except-vendor` (57 rute).

**Peran:** M = Manajer Gudang, P = Staf Pembelian, G = Staf Gudang.

## Autentikasi, dashboard, profil, notifikasi

| Method | URI                       | Nama                     | Peran | Keterangan                                                      |
| ------ | ------------------------- | ------------------------ | ----- | --------------------------------------------------------------- |
| GET    | `/login`                  | `login`                  | Tamu  |                                                                 |
| POST   | `/login`                  | `login.store`            | Tamu  | `email`, `password`, `remember`. 5 percobaan gagal per email+IP |
| POST   | `/logout`                 | `logout`                 | M P G |                                                                 |
| GET    | `/`                       | `dashboard`              | M P G | Statistik, arus barang, stok menipis, tugas per peran           |
| GET    | `/profile`                | `profile.edit`           | M P G |                                                                 |
| PUT    | `/profile/password`       | `profile.password`       | M P G | `current_password`, `password`, `password_confirmation`         |
| GET    | `/notifications`          | `notifications.index`    | M P G | 20 per halaman                                                  |
| POST   | `/notifications/read-all` | `notifications.read-all` | M P G |                                                                 |
| GET    | `/notifications/{id}`     | `notifications.open`     | M P G | Tandai dibaca lalu buka dokumen terkait                         |

## Barang dan pemasok

| Method | URI                        | Nama               | Peran | Keterangan                                                                                                                              |
| ------ | -------------------------- | ------------------ | ----- | --------------------------------------------------------------------------------------------------------------------------------------- |
| GET    | `/products`                | `products.index`   | M P G | Query: `q` (nama/SKU), `category`, `status` (`active` default, `low`, `inactive`, `all`). Stok per gudang                               |
| GET    | `/products/{product}`      | `products.show`    | M P G | Stok per gudang, sedang dipesan, saran pesan, kartu stok (`warehouse` untuk filter)                                                     |
| GET    | `/products/create`         | `products.create`  | M P   |                                                                                                                                         |
| POST   | `/products`                | `products.store`   | M P   | `sku` (huruf besar, angka, minus), `name`, `category_id`, `supplier_id`, `unit`, `min_stock`, `reorder_qty`, `description`, `is_active` |
| GET    | `/products/{product}/edit` | `products.edit`    | M P   |                                                                                                                                         |
| PUT    | `/products/{product}`      | `products.update`  | M P   |                                                                                                                                         |
| GET    | `/suppliers`               | `suppliers.index`  | M P G | Query `q`. Jumlah barang dan PO berjalan per pemasok                                                                                    |
| POST   | `/suppliers`               | `suppliers.store`  | M P   | `code`, `name`, `contact_person`, `phone`, `email`, `address`, `lead_time_days` (0–90), `is_active`                                     |
| PUT    | `/suppliers/{supplier}`    | `suppliers.update` | M P   |                                                                                                                                         |

## Purchase order

| Method | URI                             | Nama                      | Siapa (PurchaseOrderPolicy)         | Keterangan                                                                                                                                                          |
| ------ | ------------------------------- | ------------------------- | ----------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| GET    | `/purchase-orders`              | `purchase-orders.index`   | M P G                               | Query: `q`, `status` (`open` default, `all`, atau status), `supplier`                                                                                               |
| GET    | `/purchase-orders/create`       | `purchase-orders.create`  | M P                                 | Prop opsional `suggestions` lewat partial reload `?supplier=ID`                                                                                                     |
| POST   | `/purchase-orders`              | `purchase-orders.store`   | M P                                 | `supplier_id`, `warehouse_id`, `order_date`, `expected_date`, `notes`, `items[]` (`product_id` unik, `quantity` ≥ 1, `unit_cost` ≥ 0, maks. 50 baris), `and_submit` |
| GET    | `/purchase-orders/{po}`         | `purchase-orders.show`    | M P G                               | Berisi `can.*` untuk menampilkan tombol                                                                                                                             |
| GET    | `/purchase-orders/{po}/edit`    | `purchase-orders.edit`    | Pembuat (P) atau M, status draf     |                                                                                                                                                                     |
| PUT    | `/purchase-orders/{po}`         | `purchase-orders.update`  | idem                                | Item diganti seluruhnya, total dihitung ulang                                                                                                                       |
| POST   | `/purchase-orders/{po}/submit`  | `purchase-orders.submit`  | idem                                | Notifikasi ke semua manajer selain pengaju                                                                                                                          |
| POST   | `/purchase-orders/{po}/approve` | `purchase-orders.approve` | M, **bukan pembuat**                | Hanya status diajukan                                                                                                                                               |
| POST   | `/purchase-orders/{po}/reject`  | `purchase-orders.reject`  | M                                   | `reason` (5–500 karakter). PO kembali ke draf                                                                                                                       |
| POST   | `/purchase-orders/{po}/cancel`  | `purchase-orders.cancel`  | M P                                 | Draf/diajukan/disetujui, belum ada penerimaan                                                                                                                       |
| POST   | `/purchase-orders/{po}/receive` | `purchase-orders.receive` | M G, PO disetujui/diterima sebagian | `quantities[po_item_id]`, `delivery_note`, `notes`. Membuat BPB dan menambah stok                                                                                   |

## Dokumen gudang

| Method | URI                        | Nama               | Peran                               | Keterangan                                                                      |
| ------ | -------------------------- | ------------------ | ----------------------------------- | ------------------------------------------------------------------------------- |
| GET    | `/issues`                  | `issues.index`     | M P G                               | Query: `q` (nomor/penerima), `warehouse`                                        |
| GET    | `/issues/create`           | `issues.create`    | M G                                 | Menyertakan peta stok tersedia per gudang                                       |
| POST   | `/issues`                  | `issues.store`     | M G                                 | `warehouse_id`, `recipient`, `purpose`, `items[]` (`product_id`, `quantity`)    |
| GET    | `/issues/{issue}`          | `issues.show`      | M P G                               | Nilai keluar per baris                                                          |
| GET    | `/transfers`               | `transfers.index`  | M P G                               | Query `q`                                                                       |
| GET    | `/transfers/create`        | `transfers.create` | M G                                 |                                                                                 |
| POST   | `/transfers`               | `transfers.store`  | M G                                 | `from_warehouse_id`, `to_warehouse_id` (harus berbeda), `notes`, `items[]`      |
| GET    | `/transfers/{transfer}`    | `transfers.show`   | M P G                               |                                                                                 |
| GET    | `/opnames`                 | `opnames.index`    | M P G                               | Progres hitung per opname                                                       |
| POST   | `/opnames`                 | `opnames.store`    | M G                                 | `warehouse_id`, `category_id` (opsional), `notes`. Satu opname aktif per gudang |
| GET    | `/opnames/{opname}`        | `opnames.show`     | M P G                               | Lembar hitung, `can.count/post/cancel`                                          |
| PUT    | `/opnames/{opname}/counts` | `opnames.counts`   | M G, status dihitung                | `counts[item_id]`, `and_submit`                                                 |
| POST   | `/opnames/{opname}/cancel` | `opnames.cancel`   | M, atau pembuat saat masih dihitung |                                                                                 |
| POST   | `/opnames/{opname}/post`   | `opnames.post`     | M                                   | Membukukan selisih                                                              |
| POST   | `/opnames/{opname}/reopen` | `opnames.reopen`   | M                                   | Kembali ke status dihitung                                                      |

## Laporan dan administrasi (Manajer)

| Method              | URI                      | Nama                 | Keterangan                                                               |
| ------------------- | ------------------------ | -------------------- | ------------------------------------------------------------------------ |
| GET                 | `/reports`               | `reports.index`      | Query: `from`, `to` (default 30 hari), `warehouse`                       |
| GET                 | `/reports/movements.csv` | `reports.movements`  | CSV kartu stok periode (UTF-8 BOM, aman dari formula injection)          |
| GET                 | `/reports/valuation.csv` | `reports.valuation`  | CSV nilai persediaan per barang per gudang                               |
| GET/POST/PUT        | `/admin/users` …         | `admin.users.*`      | Kelola pengguna. Tidak bisa menurunkan peran/menonaktifkan diri sendiri  |
| GET/POST/PUT        | `/admin/warehouses` …    | `admin.warehouses.*` | Kode disimpan huruf besar. Tidak bisa menonaktifkan gudang berisi barang |
| GET/POST/PUT/DELETE | `/admin/categories` …    | `admin.categories.*` | Hapus ditolak bila dipakai barang                                        |

## Command Artisan

| Perintah                                                | Jadwal            | Keterangan                                                       |
| ------------------------------------------------------- | ----------------- | ---------------------------------------------------------------- |
| `php artisan purchase-orders:remind-overdue`            | Senin–Jumat 07.30 | Notifikasi ke pembuat PO yang barangnya lewat perkiraan tiba     |
| `php artisan demo:export [path]`                        | Manual            | Ekspor data ke `resources/js/demo/snapshot.json` untuk mode demo |
| `php artisan ziggy:generate resources/js/demo/ziggy.js` | Manual            | Perbarui daftar rute mode demo bila rute berubah                 |
