# Proses Bisnis (BPMN)

Dokumen ini membandingkan proses pengadaan dan pengelolaan stok **sebelum** (as-is) dan **sesudah** (to-be) aplikasi dipakai.

## 1. Proses as-is (Excel + WhatsApp)

```mermaid
flowchart LR
    subgraph Gudang["Staf Gudang"]
        A([Stok terlihat sedikit]) --> B[Kabari pembelian lewat chat]
        H[Barang datang] --> I[Ketik ulang ke Excel gudang]
    end
    subgraph Pembelian["Staf Pembelian"]
        B --> C[Pesan ke pemasok via WhatsApp]
        C --> D[Catat di Excel pembelian]
    end
    subgraph Manajer["Manajer"]
        E[Tahu pembelian saat tagihan datang]
    end
    C --> H
    D -.-> E
    I --> J([Akhir bulan: hitung nilai persediaan manual])
```

| Masalah                                | Dampak                                                       |
| -------------------------------------- | ------------------------------------------------------------ |
| Pembelian tanpa persetujuan tertulis   | Pengeluaran tidak terkendali, rawan penyalahgunaan           |
| Tidak ada daftar pesanan berjalan      | Barang yang sama dipesan dua kali, atau sisa pesanan terlupa |
| Stok di Excel per gudang               | Angka tidak sinkron, tidak tahu siapa mengubah apa           |
| Barang datang sebagian dicatat lengkap | Stok di catatan lebih besar dari fisik                       |
| Nilai persediaan dihitung akhir bulan  | Manajer tidak punya angka saat butuh keputusan               |

## 2. Proses to-be (dengan Inventori Gudang)

![BPMN to-be](bpmn/pengadaan-barang-to-be.png)

File BPMN 2.0 yang bisa dibuka di [bpmn.io](https://demo.bpmn.io) atau Camunda Modeler: [`bpmn/pengadaan-barang-to-be.bpmn`](bpmn/pengadaan-barang-to-be.bpmn) (divalidasi dengan `bpmn-moddle`, 0 peringatan, dan dirender dengan `bpmn-js`).

Versi Mermaid, termasuk proses keluar barang dan opname:

```mermaid
flowchart LR
    subgraph Pembelian["Staf Pembelian"]
        P1[Isi PO dari stok menipis] --> P2[Ajukan PO]
        P5[Perbaiki PO]
        P6[Kirim PO ke pemasok]
    end
    subgraph Manajer["Manajer Gudang"]
        M1{Setujui?}
        M2[Posting selisih opname]
    end
    subgraph Gudang["Staf Gudang"]
        G1[Terima barang + surat jalan]
        G2[Keluarkan / transfer barang]
        G3[Hitung fisik opname]
    end
    subgraph Sistem["Sistem"]
        S1[Kunci stok, tolak stok minus,<br/>tulis kartu stok]
        S2[Hitung harga pokok rata-rata]
        S3[[Notifikasi stok menipis<br/>& PO terlambat]]
    end
    P2 --> M1
    M1 -- Tidak --> P5 --> M1
    M1 -- Ya --> P6 --> G1 --> S2 --> S1
    G2 --> S1
    S1 -.-> S3 -.-> P1
    G3 --> M2 --> S1
```

## 3. Perbandingan

| Aspek                    | As-is                  | To-be                                                      |
| ------------------------ | ---------------------- | ---------------------------------------------------------- |
| Permintaan beli          | Chat, tanpa jejak      | PO bernomor dengan saran jumlah otomatis                   |
| Persetujuan              | Tidak ada              | Wajib manajer, pembuat tidak bisa menyetujui sendiri       |
| Pesanan ganda            | Sering terjadi         | Saran pemesanan memperhitungkan barang yang sudah dipesan  |
| Barang datang sebagian   | Sisa terlupa           | Status "Diterima Sebagian", sisa pesanan terlihat          |
| Pencatatan stok          | Diketik ulang di Excel | Otomatis dari dokumen, lengkap dengan saldo akhir          |
| Stok minus / salah ketik | Mungkin                | Ditolak sistem                                             |
| Selisih opname           | Diketik langsung       | Dihitung, diperiksa manajer, dibukukan sebagai penyesuaian |
| Nilai persediaan         | Akhir bulan, manual    | Real-time per gudang dan kategori, bisa diekspor           |
| Barang terlambat         | Diketahui saat ditanya | Pengingat otomatis setiap pagi hari kerja                  |
