# Arsitektur

## 1. Gambaran besar

Inventori Gudang adalah **monolith modern**: satu aplikasi Laravel yang melayani halaman Vue lewat **Inertia.js**. Controller mengembalikan `Inertia::render('PurchaseOrders/Show', $props)`, lalu Inertia di browser menampilkan komponen Vue yang sesuai. Navigasi berikutnya berjalan lewat XHR sehingga terasa seperti SPA, tetapi routing, validasi, dan otorisasi tetap di server. Alasannya di [ADR-0001](adr/0001-monolith-laravel-inertia.md).

```mermaid
flowchart TB
    subgraph Client["Browser"]
        V[Halaman Vue 3 + TypeScript]
        I[Inertia client]
    end
    subgraph Server["Laravel 13 (PHP 8.3)"]
        MW[Middleware<br/>auth, role, HandleInertiaRequests]
        FR[Form Request]
        CT[Controller tipis]
        PO[Policy & Gate]
        DS[Service dokumen<br/>PurchaseOrderService<br/>StockDocumentService<br/>StockOpnameService]
        SS[StockService]
        DN[DocumentNumber]
        NT[InventoryNotification]
        CMD[purchase-orders:remind-overdue]
    end
    DB[(MySQL 8<br/>stocks, stock_movements, dokumen)]

    V --> I -->|XHR + X-Inertia| MW --> CT
    CT --> FR
    CT --> PO
    CT --> DS
    DS --> DN
    DS --> SS --> DB
    DS --> NT --> DB
    SS --> NT
    CMD --> NT
    CT -->|JSON halaman| I
```

## 2. Lapisan dan tanggung jawab

| Lapisan         | Lokasi                               | Tanggung jawab                                                 | Contoh                                                |
| --------------- | ------------------------------------ | -------------------------------------------------------------- | ----------------------------------------------------- |
| Routing         | `routes/web.php`                     | URL → controller, kelompok middleware per peran                | `role:admin,warehouse` untuk dokumen gudang           |
| Middleware      | `app/Http/Middleware`                | Autentikasi, cek peran, props global (user, notifikasi, flash) | `EnsureRole`, `HandleInertiaRequests`                 |
| Form Request    | `app/Http/Requests`                  | Validasi input + normalisasi                                   | `ProductRequest` mengubah SKU menjadi huruf besar     |
| Controller      | `app/Http/Controllers`               | Tipis: validasi, otorisasi, panggil service, bentuk props      | `PurchaseOrderController@receive`                     |
| Policy & Gate   | `app/Policies`, `AppServiceProvider` | Aturan "siapa boleh apa" per dokumen                           | Pembuat PO tidak boleh menyetujui PO-nya              |
| Service dokumen | `app/Services`                       | Alur dokumen dalam transaksi database                          | `PurchaseOrderService::receive`                       |
| StockService    | `app/Services/StockService.php`      | Satu-satunya pengubah stok                                     | Kunci baris, tolak stok negatif, tulis kartu stok     |
| Domain          | `app/Enums`, `app/Support`           | Aturan murni tanpa database                                    | State machine `PurchaseOrderStatus`, `DocumentNumber` |
| Model           | `app/Models`                         | Relasi, cast, scope query                                      | `Product::lowStock()`, `withTotalStock()`             |
| Halaman Vue     | `resources/js/pages`                 | Tampilan & interaksi                                           | `Opnames/Show.vue` (lembar hitung)                    |

## 3. Inti: StockService dan kartu stok

Semua dokumen yang mengubah stok memanggil `StockService`. Tidak ada kode lain yang menulis ke tabel `stocks`.

```mermaid
sequenceDiagram
    autonumber
    participant D as Service dokumen
    participant S as StockService
    participant DB as MySQL
    D->>DB: BEGIN
    loop setiap barang (urut product_id)
        D->>S: issue(produk, gudang, qty, nomor dokumen)
        S->>DB: SELECT … FROM products WHERE id = ? FOR UPDATE
        S->>DB: SELECT … FROM stocks WHERE product_id = ? AND warehouse_id = ? FOR UPDATE
        alt stok + perubahan < 0
            S-->>D: ValidationException "Stok … tidak cukup"
            D->>DB: ROLLBACK (seluruh dokumen batal)
        else cukup
            S->>DB: UPDATE stocks SET quantity = …
            S->>DB: INSERT stock_movements (qty, harga pokok, saldo akhir, nomor dokumen)
        end
    end
    D->>DB: COMMIT
    D-->>D: notifikasi stok menipis (setelah commit)
```

Prinsip yang dijaga:

- **Penguncian baris**: produk dikunci dulu (melindungi harga pokok rata-rata), lalu baris stok. Barang dalam satu dokumen diproses berurutan menurut `product_id` sehingga dua dokumen bersamaan tidak saling mengunci (deadlock).
- **Atomik per dokumen**: satu dokumen berisi 10 barang tersimpan semua atau tidak sama sekali.
- **Kartu stok append-only**: `stock_movements` tidak pernah diubah. Koreksi dilakukan dengan dokumen baru (misalnya penyesuaian opname).
- **Saldo tersimpan + riwayat lengkap**: `stocks` untuk dibaca cepat, `stock_movements.balance_after` untuk audit. Detail di [ADR-0003](adr/0003-kartu-stok-dan-penguncian-baris.md).

## 4. Purchase order

```mermaid
stateDiagram-v2
    [*] --> draft: dibuat
    draft --> submitted: ajukan
    submitted --> approved: setujui (bukan pembuat)
    submitted --> draft: kembalikan + alasan
    draft --> cancelled
    submitted --> cancelled
    approved --> cancelled: belum ada penerimaan
    approved --> partially_received: terima sebagian
    approved --> received: terima lengkap
    partially_received --> partially_received: terima lagi
    partially_received --> received: sisa diterima
    received --> [*]
    cancelled --> [*]
```

Transisi yang sah ada di `App\Enums\PurchaseOrderStatus`. Penerimaan mengunci baris PO agar dua staf gudang yang menerima bersamaan tidak melebihi jumlah pesanan. Harga pokok rata-rata dihitung ulang di `StockService::receive` ([ADR-0002](adr/0002-harga-pokok-rata-rata-bergerak.md)).

## 5. Stock opname

1. `start`: membuat lembar hitung berisi semua barang aktif (opsional per kategori) beserta stok sistem saat itu.
2. `saveCounts`: staf gudang mengisi hasil hitung, boleh bertahap.
3. `submit`: semua baris wajib terisi.
4. `post` (manajer): selisih dihitung terhadap **stok sistem saat posting**, lalu `StockService::adjustTo` menyamakan stok dengan hasil hitung. Transaksi yang terjadi selama penghitungan tidak membuat stok terhitung dua kali.

## 6. Struktur folder

```text
app/
├── Console/Commands/      RemindOverduePurchaseOrders, ExportDemoSnapshot
├── Enums/                 Role, PurchaseOrderStatus, OpnameStatus, MovementType
├── Http/
│   ├── Controllers/       Product, Supplier, PurchaseOrder, StockIssue, StockTransfer,
│   │                      StockOpname, Dashboard, Report, Notification, Admin/*
│   ├── Middleware/        EnsureRole, HandleInertiaRequests
│   └── Requests/          ProductRequest, SupplierRequest, PurchaseOrderRequest, StockDocumentRequest, UserRequest
├── Models/                Product, Stock, StockMovement, PurchaseOrder(+Item), GoodsReceipt(+Item),
│                          StockIssue(+Item), StockTransfer(+Item), StockOpname(+Item), Supplier, Warehouse, ...
├── Notifications/         InventoryNotification
├── Policies/              PurchaseOrderPolicy, StockOpnamePolicy
├── Services/              StockService, PurchaseOrderService, StockDocumentService, StockOpnameService
└── Support/               DocumentNumber, Options
config/inventory.php       Satuan barang, notifikasi stok menipis, batas baris dokumen
database/seeders/          Simulasi 60 hari operasional lewat service
resources/js/
├── pages/                 Halaman Inertia
├── components/            LineItemsEditor, StatusBadge, StockLevel, PageHeader, Card, Modal, ...
├── layouts/AppLayout.vue  Sidebar per peran, notifikasi, toast
├── lib/format.ts          Format rupiah, tanggal, angka Indonesia
└── demo/                  Server tiruan di browser untuk mode demo
tests/                     Pest (Unit, Feature)
e2e/                       Playwright
```

## 7. Mode demo (tanpa server)

`npm run build:demo` menghasilkan **satu file HTML** yang memakai halaman Vue yang sama. "Server"-nya adalah `resources/js/demo/server.ts` (meniru controller) dan `domain.ts` (port TypeScript dari service), dipasang sebagai HTTP client Inertia. Data awalnya diekspor dari database hasil seeder (`php artisan demo:export`). Lihat [ADR-0004](adr/0004-mode-demo-tanpa-server.md).

## 8. Deployment

```mermaid
flowchart LR
    U[Pengguna] -->|HTTP :8080| N
    subgraph app["Kontainer app"]
        N[Nginx] -->|FastCGI| F[PHP-FPM<br/>Laravel]
        SC[schedule:work] --> F
        SUP[Supervisor] -.mengelola.-> N & F & SC
    end
    F --> M[(Kontainer mysql:8.0<br/>volume mysql)]
    F --> ST[(volume storage)]
```

Detail ada di [DEPLOYMENT.md](DEPLOYMENT.md).
