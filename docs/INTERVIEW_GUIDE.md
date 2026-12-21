# Panduan Menjelaskan Proyek Saat Wawancara

## 1. Pitch 30 detik

> "Saya membangun aplikasi inventori multi-gudang dengan Laravel 13, Vue 3 lewat Inertia, dan MySQL. Masalahnya: stok di Excel tidak sesuai fisik, pembelian tanpa persetujuan, dan barang dipesan dua kali. Inti teknisnya adalah satu StockService yang mengunci baris database, menolak stok minus, dan menulis kartu stok untuk setiap perubahan, sehingga stok selalu bisa diaudit. Ada purchase order dengan persetujuan dan pemisahan tugas, penerimaan bertahap, harga pokok rata-rata bergerak, dan stock opname dua tahap. Ada 88 tes Pest di MySQL ditambah Vitest dan Playwright, semuanya jalan di GitHub Actions."

## 2. Pitch 2 menit

1. **Masalah**: distributor dengan 3 gudang mencatat stok di Excel. Selisih tidak bisa dijelaskan, pembelian lewat chat, nilai persediaan baru diketahui akhir bulan.
2. **Solusi**: setiap perubahan stok harus lewat dokumen (PO/BPB, BKB, TRF, SOP) dan tercatat di kartu stok dengan saldo akhir.
3. **Bagian yang menantang**:
    - **Race condition**: dua staf mengeluarkan barang yang sama bersamaan. Saya pakai transaksi + `SELECT … FOR UPDATE` dan mengurutkan barang menurut id agar tidak deadlock. Kolom `UNSIGNED` jadi pengaman terakhir.
    - **Harga pokok**: rata-rata bergerak dihitung ulang setiap penerimaan dari total semua gudang, baris produk dikunci saat menghitung.
    - **Opname**: selisih dihitung terhadap stok saat posting, bukan saat mulai menghitung, supaya transaksi di sela-sela tidak terhitung dua kali.
    - **Kontrol internal**: pembuat PO tidak bisa menyetujui PO-nya sendiri; stok tidak bisa diedit langsung, hanya lewat opname yang diposting manajer.
4. **Kualitas**: service layer terpisah, Policy untuk izin, state machine di enum. Seeder memutar ulang 60 hari operasional lewat service yang sama, jadi data contohnya konsisten.
5. **Hasil**: dashboard, laporan nilai persediaan, CSV, notifikasi, dan demo online tanpa server.

## 3. Pertanyaan yang mungkin muncul

**Bagaimana mencegah stok menjadi negatif saat dua orang mengeluarkan barang bersamaan?**
Semua perubahan stok lewat `StockService`. Di dalam transaksi, baris produk lalu baris stok dikunci dengan `lockForUpdate()`. Request kedua menunggu sampai yang pertama commit, lalu membaca saldo terbaru dan ditolak bila kurang. Kolom `quantity` juga `UNSIGNED`.

**Bagaimana menghindari deadlock?**
Urutan penguncian selalu sama: produk dulu lalu stok, dan barang dalam satu dokumen diproses berurutan menurut `product_id`. Dua dokumen yang berisi barang yang sama akan antre, bukan saling menunggu.

**Kenapa menyimpan saldo di tabel `stocks` padahal bisa dihitung dari kartu stok?**
Supaya daftar barang dan pengecekan stok cepat, dan pengecekan kecukupan stok bisa dikunci per baris. Kartu stok tetap menjadi sumber kebenaran untuk audit, dan ada tes yang memastikan saldo selalu sama dengan jumlah kartu stok. (ADR-0003)

**Kenapa rata-rata bergerak, bukan FIFO?**
Lebih sederhana dan cukup untuk barang yang tidak dilacak per lot; nilai persediaan bisa real-time. FIFO perlu tabel lapisan stok; itu pengembangan berikutnya bila ada barang berkedaluwarsa. (ADR-0002)

**Apa itu pemisahan tugas di aplikasi ini?**
Yang membuat PO tidak boleh menyetujuinya, dan yang menghitung opname (staf gudang) tidak bisa memposting selisihnya (manajer). Diuji di tes Feature dan ditolak di Policy, bukan hanya disembunyikan di UI.

**Bagaimana saran pemesanan dihitung?**
`max(jumlah pesan ulang, 2 × stok minimum − (stok + yang sudah dipesan))`. Barang yang total stok plus pesanan berjalannya sudah di atas minimum tidak disarankan, jadi tidak terjadi pesanan ganda.

**Bagaimana nomor dokumen dibuat tanpa bentrok?**
`DocumentNumber::next` mengunci nomor terakhir bulan itu di dalam transaksi, dan kolom `number` UNIQUE sebagai pengaman terakhir.

**Kalau volume naik jadi puluhan gudang dan ribuan transaksi per hari?**
Notifikasi ke queue (Redis + Horizon), laporan berat dijadikan tabel ringkasan harian, partisi `stock_movements` per tahun, dan API untuk aplikasi pemindai barcode di gudang.

**Apa yang paling sulit?**
Ceritakan satu kasus nyata, misalnya data seeder yang hasilnya berubah setiap dijalankan: ternyata `Collection::shuffle()` memakai generator acaknya sendiri sehingga mengabaikan `mt_srand()`. Solusinya fungsi acak sendiri berbasis `mt_rand()`. Pelajarannya: data uji harus deterministik.

## 4. Angka yang perlu diingat

| Hal          | Angka                                                                   |
| ------------ | ----------------------------------------------------------------------- |
| Rute         | 57                                                                      |
| Tabel domain | 16 (master, stok, 5 jenis dokumen + itemnya, kartu stok)                |
| Tes          | 88 Pest, 18 Vitest, 6 Playwright                                        |
| Dokumen      | PO, BPB, BKB, TRF, SOP (nomor `XXX-YYYYMM-NNNN`)                        |
| Data contoh  | 3 gudang, 39 barang, 6 pemasok, 60 hari simulasi, ± 590 pergerakan stok |

## 5. Demo langsung (3 menit)

1. Masuk sebagai **Staf Pembelian** → Buat PO → pilih pemasok → **Isi dari stok menipis** → **Simpan & ajukan**.
2. Ganti ke **Manajer** → tunjukkan PO di daftar tugas → **Setujui**. Sebutkan bahwa manajer tidak bisa menyetujui PO buatannya sendiri.
3. Ganti ke **Staf Gudang** → **Terima barang** sebagian → tunjukkan status "Diterima Sebagian".
4. Buka barangnya → kartu stok, harga pokok rata-rata berubah.
5. Coba **Barang Keluar** melebihi stok → tunjukkan penolakan dan bahwa stok lain tidak berubah.
6. Tutup dengan **Laporan** dan tab GitHub Actions yang hijau.
