# Diagram UML

Semua diagram ditulis dengan Mermaid sehingga tampil langsung di GitHub.

## 1. Use case diagram

```mermaid
flowchart LR
    P([Staf Pembelian])
    G([Staf Gudang])
    M([Manajer Gudang])
    S([Penjadwal sistem])

    subgraph Sistem["Inventori Gudang"]
        UC1(Melihat stok & kartu stok)
        UC2(Kelola barang & pemasok)
        UC3(Membuat & mengajukan PO)
        UC4(Mengisi PO dari stok menipis)
        UC5(Menyetujui / mengembalikan PO)
        UC6(Menerima barang)
        UC7(Mengeluarkan barang)
        UC8(Transfer antargudang)
        UC9(Menghitung stock opname)
        UC10(Memposting selisih opname)
        UC11(Laporan & ekspor CSV)
        UC12(Kelola gudang, kategori, pengguna)
        UC13(Menerima notifikasi)
        UC14(Mengingatkan PO terlambat)
    end

    P --- UC1 & UC2 & UC3 & UC4 & UC13
    G --- UC1 & UC6 & UC7 & UC8 & UC9 & UC13
    M --- UC5 & UC10 & UC11 & UC12
    M -. juga bisa .-> UC2 & UC3 & UC6 & UC7 & UC8 & UC9
    S --- UC14
```

## 2. Class diagram (domain)

```mermaid
classDiagram
    class Product {
        +string sku
        +string name
        +string unit
        +int min_stock
        +int reorder_qty
        +decimal avg_cost
        +scopeLowStock()
        +scopeWithTotalStock()
        +totalStock() int
        +suggestedOrderQty(current) int
    }
    class Stock {
        +int quantity
    }
    class StockMovement {
        +MovementType type
        +int quantity
        +decimal unit_cost
        +int balance_after
        +string reference
    }
    class Warehouse {
        +string code
        +string name
        +bool is_active
    }
    class Supplier {
        +string code
        +string name
        +int lead_time_days
    }
    class PurchaseOrder {
        +string number
        +PurchaseOrderStatus status
        +date expected_date
        +decimal total
        +isOverdue() bool
    }
    class PurchaseOrderItem {
        +int quantity
        +int received_quantity
        +decimal unit_cost
        +remaining() int
    }
    class GoodsReceipt {
        +string number
        +string delivery_note
    }
    class StockIssue {
        +string number
        +string recipient
    }
    class StockTransfer {
        +string number
    }
    class StockOpname {
        +string number
        +OpnameStatus status
    }
    class StockOpnameItem {
        +int system_quantity
        +int counted_quantity
        +difference() int
    }
    class PurchaseOrderStatus {
        <<enumeration>>
        draft
        submitted
        approved
        partially_received
        received
        cancelled
        +canTransitionTo(to) bool
        +canReceive() bool
    }
    class StockService {
        +receive(product, warehouse, qty, cost, ref, source, user)
        +issue(product, warehouse, qty, ref, source, user)
        +transfer(product, from, to, qty, ref, source, user)
        +adjustTo(product, warehouse, counted, ref, source, user)
        -apply(...) StockMovement
        -notifyIfLowStock(product, before, after)
    }
    class PurchaseOrderService {
        +create(data, user) PurchaseOrder
        +submit(po, user)
        +approve(po, approver)
        +reject(po, approver, reason)
        +cancel(po)
        +receive(po, quantities, note, notes, user) GoodsReceipt
        +suggestionsFor(supplier) array
    }
    class StockDocumentService {
        +issue(data, user) StockIssue
        +transfer(data, user) StockTransfer
    }
    class StockOpnameService {
        +start(warehouse, category, notes, user)
        +saveCounts(opname, counts)
        +submit(opname)
        +post(opname, user) int
    }

    Product "1" --> "*" Stock
    Warehouse "1" --> "*" Stock
    Product "1" --> "*" StockMovement
    Supplier "1" --> "*" Product : pemasok utama
    Supplier "1" --> "*" PurchaseOrder
    PurchaseOrder "1" *-- "*" PurchaseOrderItem
    PurchaseOrder "1" --> "*" GoodsReceipt
    StockOpname "1" *-- "*" StockOpnameItem
    PurchaseOrder ..> PurchaseOrderStatus
    PurchaseOrderService ..> StockService
    StockDocumentService ..> StockService
    StockOpnameService ..> StockService
    StockService ..> StockMovement : menulis
    StockService ..> Stock : mengunci & mengubah
```

## 3. Sequence diagram: penerimaan barang

```mermaid
sequenceDiagram
    autonumber
    actor G as Staf Gudang
    participant V as PurchaseOrders/Show.vue
    participant C as PurchaseOrderController
    participant P as PurchaseOrderPolicy
    participant S as PurchaseOrderService
    participant K as StockService
    participant DB as MySQL

    G->>V: Terima barang, isi jumlah & surat jalan
    V->>C: POST /purchase-orders/{id}/receive
    C->>P: authorize('receive')
    P-->>C: boleh (peran gudang, PO disetujui)
    C->>S: receive(po, quantities, SJ, catatan, user)
    S->>DB: BEGIN, kunci baris PO
    S->>S: cek jumlah ≤ sisa pesanan
    S->>DB: insert goods_receipts (BPB-YYYYMM-NNNN)
    loop tiap barang (urut product_id)
        S->>K: receive(produk, gudang, qty, harga PO)
        K->>DB: kunci produk, hitung ulang avg_cost
        K->>DB: kunci stok, tambah quantity
        K->>DB: insert stock_movements (saldo akhir)
        S->>DB: received_quantity += qty
    end
    S->>DB: status → partially_received / received, COMMIT
    S->>DB: notifikasi ke pembuat PO
    C-->>V: redirect back + "BPB-… dicatat"
```

## 4. Sequence diagram: pengeluaran ditolak karena stok kurang

```mermaid
sequenceDiagram
    autonumber
    actor G as Staf Gudang
    participant C as StockIssueController
    participant D as StockDocumentService
    participant K as StockService
    participant DB as MySQL
    G->>C: POST /issues (kertas 4, pulpen 9)
    C->>D: issue(data, user)
    D->>DB: BEGIN, insert stock_issues
    D->>K: issue(kertas, 4)
    K->>DB: stok 10 → 6, insert movement
    D->>K: issue(pulpen, 9)
    K-->>D: ValidationException (tersedia 5)
    D->>DB: ROLLBACK (kertas kembali 10, dokumen batal)
    C-->>G: pesan error di bawah daftar barang
```

## 5. State machine diagram

```mermaid
stateDiagram-v2
    state "Purchase Order" as PO {
        [*] --> Draf
        Draf --> Diajukan
        Diajukan --> Disetujui
        Diajukan --> Draf: dikembalikan
        Draf --> Dibatalkan
        Diajukan --> Dibatalkan
        Disetujui --> Dibatalkan
        Disetujui --> DiterimaSebagian
        Disetujui --> DiterimaLengkap
        DiterimaSebagian --> DiterimaLengkap
    }
    state "Stock Opname" as SO {
        [*] --> SedangDihitung
        SedangDihitung --> MenungguPosting: kirim (semua terisi)
        MenungguPosting --> SedangDihitung: hitung ulang
        MenungguPosting --> Diposting
        SedangDihitung --> Batal
        MenungguPosting --> Batal
    }
```

## 6. Activity diagram: stock opname

```mermaid
flowchart TD
    A([Mulai opname]) --> B[Pilih gudang & kategori]
    B --> C{Ada opname aktif di gudang ini?}
    C -- Ya --> X([Ditolak])
    C -- Tidak --> D[Sistem membuat lembar hitung + stok sistem]
    D --> E[Staf menghitung fisik, simpan bertahap]
    E --> F{Semua barang terisi?}
    F -- Tidak --> E
    F -- Ya --> G[Kirim ke manajer]
    G --> H{Manajer: selisih wajar?}
    H -- Tidak --> I[Kembalikan untuk hitung ulang] --> E
    H -- Ya --> J[Posting: stok disamakan dengan hasil hitung]
    J --> K[Kartu stok mencatat penyesuaian]
    K --> L([Selesai])
```

## 7. Deployment diagram

```mermaid
flowchart LR
    subgraph Client["Perangkat pengguna"]
        BR[Browser]
    end
    subgraph Host["Server / VM dengan Docker"]
        subgraph APP["Kontainer app"]
            NG[Nginx :8080]
            FPM[PHP-FPM 8.3<br/>Laravel 13]
            SCH[schedule:work]
        end
        subgraph DBC["Kontainer mysql:8.0"]
            MY[(MySQL :3306)]
        end
        V1[(volume storage)]
        V2[(volume mysql)]
    end
    subgraph GH["GitHub"]
        CI[Actions: CI]
        PG[Pages: mode demo statis]
    end
    BR -- HTTPS via reverse proxy --> NG
    NG --> FPM --> MY
    SCH --> FPM
    FPM --- V1
    MY --- V2
    BR -. demo .-> PG
```
