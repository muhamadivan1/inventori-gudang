# Database

MySQL 8.0, engine InnoDB, charset `utf8mb4`. Skema dibuat lewat migrasi di `database/migrations` (tabel inventori ada di `2026_12_21_000010_create_inventory_tables.php`).

## ERD

```mermaid
erDiagram
    categories ||--o{ products : mengelompokkan
    suppliers ||--o{ products : "pemasok utama"
    products ||--o{ stocks : "saldo per gudang"
    warehouses ||--o{ stocks : menyimpan
    products ||--o{ stock_movements : "kartu stok"
    warehouses ||--o{ stock_movements : "terjadi di"
    users ||--o{ stock_movements : mencatat

    suppliers ||--o{ purchase_orders : menerima
    warehouses ||--o{ purchase_orders : "gudang tujuan"
    users ||--o{ purchase_orders : "membuat / menyetujui"
    purchase_orders ||--|{ purchase_order_items : berisi
    products ||--o{ purchase_order_items : dipesan
    purchase_orders ||--o{ goods_receipts : "diterima lewat"
    goods_receipts ||--|{ goods_receipt_items : berisi
    purchase_order_items ||--o{ goods_receipt_items : "dipenuhi oleh"

    warehouses ||--o{ stock_issues : "keluar dari"
    stock_issues ||--|{ stock_issue_items : berisi
    stock_transfers ||--|{ stock_transfer_items : berisi
    warehouses ||--o{ stock_transfers : "asal / tujuan"
    warehouses ||--o{ stock_opnames : dihitung
    stock_opnames ||--|{ stock_opname_items : berisi
    users ||--o{ notifications : menerima

    products {
        bigint id PK
        string sku UK
        string name
        bigint category_id FK
        bigint supplier_id FK
        string unit
        int min_stock
        int reorder_qty
        decimal avg_cost "harga pokok rata-rata"
        boolean is_active
    }
    stocks {
        bigint id PK
        bigint product_id FK
        bigint warehouse_id FK
        int quantity "UNSIGNED"
    }
    stock_movements {
        bigint id PK
        bigint product_id FK
        bigint warehouse_id FK
        string type
        int quantity "+ masuk / - keluar"
        decimal unit_cost
        int balance_after
        string reference "nomor dokumen"
        string source_type
        bigint source_id
        bigint user_id FK
        timestamp created_at
    }
    purchase_orders {
        bigint id PK
        string number UK
        bigint supplier_id FK
        bigint warehouse_id FK
        string status
        date order_date
        date expected_date
        decimal total
        bigint created_by FK
        bigint approved_by FK
    }
    purchase_order_items {
        bigint id PK
        bigint purchase_order_id FK
        bigint product_id FK
        int quantity
        int received_quantity
        decimal unit_cost
    }
    goods_receipts {
        bigint id PK
        string number UK
        bigint purchase_order_id FK
        string delivery_note
        timestamp received_at
    }
    stock_opnames {
        bigint id PK
        string number UK
        bigint warehouse_id FK
        string status
        bigint created_by FK
        bigint posted_by FK
    }
    stock_opname_items {
        bigint id PK
        bigint stock_opname_id FK
        bigint product_id FK
        int system_quantity
        int counted_quantity
    }
```

## Kamus data

### Master data

| Tabel        | Kolom penting                                                                             | Keterangan                                                               |
| ------------ | ----------------------------------------------------------------------------------------- | ------------------------------------------------------------------------ |
| `users`      | `role` (`admin`, `purchasing`, `warehouse`), `department`, `is_active`                    | Akun nonaktif tidak bisa login dan tidak menerima notifikasi             |
| `warehouses` | `code` UNIQUE (mis. `BDG`), `name`, `address`, `is_active`                                | Gudang berisi barang tidak bisa dinonaktifkan                            |
| `categories` | `name` UNIQUE                                                                             | Tidak bisa dihapus bila dipakai barang (`RESTRICT`)                      |
| `suppliers`  | `code` UNIQUE, `contact_person`, `phone`, `email`, `lead_time_days`                       | `lead_time_days` mengisi otomatis perkiraan tiba PO                      |
| `products`   | `sku` UNIQUE, `unit`, `min_stock`, `reorder_qty`, `avg_cost` DECIMAL(15,2), `supplier_id` | Stok tidak disimpan di sini. `avg_cost` hanya diubah oleh `StockService` |

### Stok

| Kolom                             | Tipe                                                   | Keterangan                                                                   |
| --------------------------------- | ------------------------------------------------------ | ---------------------------------------------------------------------------- |
| `stocks.product_id, warehouse_id` | UNIQUE bersama                                         | Satu baris saldo per produk per gudang                                       |
| `stocks.quantity`                 | INT UNSIGNED                                           | Tidak bisa negatif bahkan di tingkat database                                |
| `stock_movements.type`            | VARCHAR(20)                                            | `receipt`, `issue`, `transfer_in`, `transfer_out`, `adjustment`              |
| `stock_movements.quantity`        | INT                                                    | Positif = masuk, negatif = keluar                                            |
| `stock_movements.unit_cost`       | DECIMAL(15,2)                                          | Harga beli (penerimaan) atau harga pokok rata-rata (lainnya)                 |
| `stock_movements.balance_after`   | INT UNSIGNED                                           | Saldo gudang setelah pergerakan, untuk audit                                 |
| `stock_movements.reference`       | VARCHAR(20)                                            | Nomor dokumen sumber, mis. `BKB-202612-0058`                                 |
| `stock_movements.source_type/id`  | morph                                                  | `goods_receipt`, `stock_issue`, `stock_transfer`, `stock_opname` (morph map) |
| Indeks                            | `(product_id, warehouse_id, id)`, `created_at`, `type` | Kartu stok per barang dan laporan per periode                                |

Invarian yang selalu berlaku (diuji di `StockServiceTest`):

```sql
-- saldo = jumlah seluruh pergerakan
stocks.quantity = SUM(stock_movements.quantity) per (product_id, warehouse_id)
-- saldo akhir pergerakan terakhir = saldo tersimpan
stocks.quantity = balance_after pergerakan terakhir
```

### Dokumen

| Tabel                  | Nomor             | Kolom penting                                                                                                                                                                      |
| ---------------------- | ----------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `purchase_orders`      | `PO-YYYYMM-NNNN`  | `status` (draft, submitted, approved, partially_received, received, cancelled), `order_date`, `expected_date`, `total`, `created_by`, `approved_by`, `submitted_at`, `approved_at` |
| `purchase_order_items` |                   | `quantity`, `received_quantity`, `unit_cost`. UNIQUE `(purchase_order_id, product_id)`                                                                                             |
| `goods_receipts`       | `BPB-YYYYMM-NNNN` | `purchase_order_id`, `warehouse_id`, `delivery_note` (surat jalan), `received_at`, `user_id`                                                                                       |
| `goods_receipt_items`  |                   | `purchase_order_item_id`, `quantity`, `unit_cost`                                                                                                                                  |
| `stock_issues`         | `BKB-YYYYMM-NNNN` | `warehouse_id`, `recipient`, `purpose`, `issued_at`, `user_id`                                                                                                                     |
| `stock_issue_items`    |                   | `quantity`, `unit_cost` (harga pokok saat keluar)                                                                                                                                  |
| `stock_transfers`      | `TRF-YYYYMM-NNNN` | `from_warehouse_id`, `to_warehouse_id`, `transferred_at`                                                                                                                           |
| `stock_transfer_items` |                   | `quantity`                                                                                                                                                                         |
| `stock_opnames`        | `SOP-YYYYMM-NNNN` | `status` (counting, submitted, posted, cancelled), `created_by`, `posted_by`, `submitted_at`, `posted_at`                                                                          |
| `stock_opname_items`   |                   | `system_quantity` (diperbarui saat posting), `counted_quantity`. UNIQUE `(stock_opname_id, product_id)`                                                                            |

Nomor dokumen dibuat oleh `App\Support\DocumentNumber` di dalam transaksi dengan mengunci nomor terakhir bulan itu, ditambah UNIQUE pada kolom `number` sebagai pengaman terakhir.

### Tabel bawaan Laravel

`notifications` (data: `kind`, `title`, `message`, `route`, `params`), `sessions`, `cache`, `jobs`, `password_reset_tokens`.

## Data contoh (seeder)

`php artisan migrate:fresh --seed` (± 5 detik) membuat 6 pengguna, 3 gudang, 6 kategori, 6 pemasok, dan 39 barang perlengkapan kantor, lalu **memutar ulang 60 hari operasional** lewat service yang sama dengan aplikasi:

- PO saldo awal per pemasok dan gudang, disetujui lalu diterima;
- 3–6 pengeluaran per hari kerja, transfer rutin Bandung → Jakarta setiap Senin;
- PO otomatis dari stok menipis setiap Selasa dan Kamis, disetujui keesokan paginya, sebagian datang bertahap, satu PO pernah dikembalikan;
- stock opname bulanan di Jakarta yang diposting, dan satu opname di Cimahi yang sedang berjalan;
- kondisi akhir: PO draf, menunggu persetujuan, terlambat sekaligus diterima sebagian, dan dibatalkan.

Angka acak memakai seed tetap sehingga hasilnya selalu sama.
