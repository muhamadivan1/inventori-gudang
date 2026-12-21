# Changelog

Format mengikuti [Keep a Changelog](https://keepachangelog.com/id-ID/1.1.0/) dan versi mengikuti [Semantic Versioning](https://semver.org/lang/id/).

## [1.0.0] - 2026-12-21

### Ditambahkan

- Login berbasis peran: Manajer Gudang, Staf Pembelian, Staf Gudang.
- Master data barang, pemasok, gudang, kategori, dan pengguna.
- Stok per gudang dengan kartu stok append-only dan saldo akhir per pergerakan.
- `StockService` dengan penguncian baris, penolakan stok negatif, dan dokumen atomik.
- Harga pokok rata-rata bergerak yang dihitung ulang setiap penerimaan.
- Purchase order: draf, pengajuan, persetujuan (pembuat tidak boleh menyetujui), pengembalian dengan alasan, pembatalan.
- Penerimaan barang bertahap (BPB) dengan nomor surat jalan.
- Pengeluaran barang (BKB) dan transfer antargudang (TRF).
- Stock opname dua tahap (hitung oleh gudang, posting oleh manajer).
- Saran pemesanan dari stok menipis yang memperhitungkan pesanan berjalan.
- Notifikasi di aplikasi dan pengingat harian PO terlambat.
- Dashboard per peran, laporan nilai persediaan dan pergerakan, ekspor CSV aman.
- Mode demo tanpa server dan workflow GitHub Pages.
- Tes Pest, Vitest, Playwright, CI GitHub Actions, Docker image dan Docker Compose.
- Dokumentasi lengkap: PRD, arsitektur, ADR, database, rute, UML, BPMN, testing, keamanan, deployment, panduan pengguna, panduan wawancara.
