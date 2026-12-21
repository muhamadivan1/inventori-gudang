# Strategi dan Hasil Testing

## 1. Piramida tes

| Lapisan            | Alat                            | Jumlah | Database                          | Yang diuji                                                                            |
| ------------------ | ------------------------------- | ------ | --------------------------------- | ------------------------------------------------------------------------------------- |
| Unit (PHP)         | Pest 4                          | 12     | Tidak ada                         | State machine `PurchaseOrderStatus`, rumus saran pemesanan                            |
| Feature (PHP)      | Pest 4 + `RefreshDatabase`      | 76     | MySQL `inventori_test`            | Service stok, alur PO, dokumen gudang, opname, hak akses, laporan, admin, autentikasi |
| Unit/komponen (JS) | Vitest + Vue Test Utils + jsdom | 18     | Tidak ada                         | Format rupiah/tanggal, `LineItemsEditor`, badge, port aturan bisnis mode demo         |
| End-to-end         | Playwright (Chromium)           | 6      | MySQL `inventori` (di-seed ulang) | Alur nyata di browser terhadap `php artisan serve`                                    |

Total **112 tes otomatis**, ditambah Laravel Pint, ESLint, Prettier, dan `vue-tsc`.

### Mengapa tes memakai MySQL, bukan SQLite

Inti aplikasi adalah transaksi dengan penguncian baris (`SELECT … FOR UPDATE`), kolom `UNSIGNED`, dan fungsi seperti `greatest()`. SQLite tidak punya kunci baris dan aturan tipenya berbeda, jadi tes di SQLite bisa lolos padahal di produksi gagal. Tes lokal dan CI memakai MySQL 8.

### Data dibuat lewat service, bukan insert langsung

Helper `stockIn()` di `tests/Pest.php` memasukkan stok lewat `StockService::receive`, sehingga kartu stok dan harga pokok ikut terbentuk persis seperti pemakaian nyata. Waktu dibekukan dengan `freezeAt()` untuk tes yang bergantung tanggal (nomor dokumen, PO terlambat).

## 2. Daftar skenario

### Unit

- PO: alur normal sah, PO boleh dikembalikan ke draf, lompatan status tidak sah ditolak (dataset 5 kasus), hanya status disetujui/diterima sebagian yang bisa menerima barang, hanya draf yang bisa diubah
- Saran pemesanan: memakai jumlah pesan ulang, menambah bila stok jauh di bawah minimum, minimal 1

### Feature: StockServiceTest

- harga pokok rata-rata bergerak dari total semua gudang
- setiap pergerakan tercatat di kartu stok dengan saldo akhir dan harga pokok
- pengeluaran melebihi stok ditolak dengan pesan jelas **dan seluruh dokumen dibatalkan**
- transfer tidak mengubah total maupun harga pokok
- transfer ke gudang yang sama ditolak
- baris dengan barang yang sama digabung
- notifikasi stok menipis hanya saat melewati batas, hanya ke pembelian & manajer
- nomor dokumen berurutan dan mulai dari 1 setiap bulan
- saldo `stocks` selalu sama dengan jumlah kartu stok dan saldo akhir terakhir

### Feature: PurchaseOrderFlowTest

- PO draf dengan nomor, total, dan perkiraan tiba dari lama pengiriman pemasok
- validasi dalam Bahasa Indonesia (daftar kosong, barang ganda)
- manajer mendapat notifikasi saat PO diajukan
- **pembuat PO tidak bisa menyetujui PO-nya sendiri** (403 + penjelasan di halaman)
- manajer menyetujui, pembuat mendapat notifikasi
- PO dikembalikan dengan alasan menjadi draf lagi
- hanya draf yang bisa diubah, hanya oleh pembuat atau manajer
- penerimaan sebagian lalu lengkap: stok, harga pokok, status, nomor BPB
- penerimaan melebihi sisa pesanan ditolak
- penerimaan untuk PO yang belum disetujui ditolak
- PO dengan penerimaan tidak bisa dibatalkan, PO tanpa penerimaan bisa
- saran isi PO dari stok menipis (partial reload Inertia)
- barang yang sudah cukup dipesan di PO lain tidak disarankan lagi
- staf gudang tidak bisa membuat PO
- daftar PO bisa difilter dan menandai PO terlambat

### Feature: StockDocumentTest & StockOpnameTest

- pengeluaran mengurangi stok dan menilai dengan harga pokok
- pesan stok tidak cukup sesuai format
- transfer lewat form, gudang asal = tujuan ditolak
- barang nonaktif tidak bisa dikeluarkan
- kartu stok di halaman barang terurut terbaru
- opname: lembar hitung berisi barang aktif, satu opname aktif per gudang, wajib lengkap sebelum dikirim
- **posting menghitung selisih terhadap stok saat posting** (ada barang keluar selama menunggu)
- staf gudang tidak bisa memposting, manajer bisa mengembalikan untuk dihitung ulang, opname batal tidak mengubah stok

### Feature: AccessControlTest, AdminTest, DashboardAndReportTest, AuthTest

- matriks hak akses 14 kasus per peran + tamu diarahkan ke login (4 URL)
- tambah pengguna, larangan menurunkan peran sendiri, gudang berisi barang tidak bisa dinonaktifkan, kode gudang unik, kategori terpakai tidak bisa dihapus, SKU dinormalkan dan divalidasi
- dashboard: nilai persediaan, stok menipis + saran, arus barang, tugas per peran
- laporan: nilai per kategori, rekap pergerakan, CSV dengan BOM dan **aman dari formula injection**, CSV nilai persediaan per gudang
- pengingat PO terlambat, notifikasi membuka dokumen terkait
- login, password salah, akun nonaktif, penguncian setelah 5 kali gagal, logout, ganti password

### Vitest

- `format.test.ts`: rupiah, rupiah ringkas (jt/M), jumlah bertanda, tanggal tanpa geser hari
- `components.test.ts`: `StatusBadge`, `StockLevel`, `LineItemsEditor` (total, harga otomatis, peringatan stok, tambah/hapus baris, error server per baris)
- `demo-domain.test.ts`: versi TypeScript aturan bisnis memberi hasil sama dengan PHP (rata-rata bergerak, pesan stok kurang + rollback, notifikasi, alur PO, saran pemesanan, posting opname)

### Playwright

- PO dibuat staf pembelian → disetujui manajer dari daftar tugas dashboard → diterima sebagian oleh staf gudang → kartu stok mencatat penerimaan
- pengeluaran melebihi stok: peringatan di klien lalu ditolak server
- menu manajer tidak muncul untuk staf gudang dan `/reports` mengembalikan 403
- password salah, laporan dengan tautan CSV, filter stok menipis

## 3. Hasil terakhir

Dijalankan 21 Desember 2026, PHP 8.3, MySQL 8.0.46, Node 22, Chromium.

| Perintah                                      | Hasil                    |
| --------------------------------------------- | ------------------------ |
| `vendor/bin/pest`                             | 88 lulus (352 assertion) |
| `npm test`                                    | 18 lulus                 |
| `npx playwright test`                         | 6 lulus                  |
| `vendor/bin/pint --test`                      | Lulus                    |
| `npm run lint` / `format:check` / `typecheck` | Bersih                   |

Cakupan kode (coverage) belum diukur karena lingkungan pengembangan tidak memasang Xdebug atau PCOV. Untuk mengukurnya: pasang PCOV lalu `vendor/bin/pest --coverage`.

## 4. Cara menjalankan

```bash
# Sekali saja: database tes
mysql -uroot -e "CREATE DATABASE inventori_test; GRANT ALL ON inventori_test.* TO 'inventori'@'localhost';"

npm run build                         # tes yang memeriksa versi aset Inertia butuh build
vendor/bin/pest                       # semua tes PHP
vendor/bin/pest --filter="opname"     # berdasarkan nama
npm test                              # Vitest
npx playwright test                   # E2E (menjalankan migrate:fresh --seed pada DB inventori)
```

Di CI, semua langkah di atas berjalan otomatis setiap push dan pull request (`.github/workflows/ci.yml`).
