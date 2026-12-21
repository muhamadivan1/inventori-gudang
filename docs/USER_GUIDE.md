# Panduan Pengguna

## Masuk

1. Buka alamat Inventori Gudang kantor Anda, masukkan email dan password, klik **Masuk**.
2. Setelah 5 kali salah, login dikunci sementara.
3. Ganti password lewat menu profil (nama Anda di kiri bawah sidebar, atau menu ☰ di HP).

Menu di sidebar menyesuaikan peran. Tombol biru di atas menu adalah aksi utama peran Anda: **Buat PO** (pembelian/manajer) atau **Barang Keluar** (gudang).

![Login](screenshots/01-login.png)

## Untuk Staf Pembelian

### Mengecek barang yang perlu dipesan

- **Dashboard → Stok menipis** menampilkan barang di bawah stok minimum beserta saran jumlah pesan. Klik nama pemasok untuk langsung membuat PO ke pemasok itu.
- **Barang & Stok**, filter **Stok menipis**, untuk daftar lengkap.

### Membuat purchase order

1. Klik **Buat PO**, pilih **Pemasok** dan **Gudang tujuan**. Perkiraan tiba terisi otomatis dari lama pengiriman pemasok.
2. Klik **Isi dari stok menipis** agar barang yang perlu dipesan langsung masuk beserta saran jumlahnya. Barang yang sudah dipesan di PO lain tidak disarankan lagi.
3. Tambah atau ubah baris lewat **Tambah barang**. Harga satuan terisi dengan harga pokok rata-rata sebagai acuan, ubah sesuai penawaran pemasok.
4. Klik **Simpan & ajukan** untuk langsung meminta persetujuan, atau **Simpan draf** bila belum selesai.

![Buat PO](screenshots/06-buat-po.png)

### Setelah diajukan

- Anda mendapat notifikasi saat PO **disetujui** (kirim PO ke pemasok) atau **dikembalikan** (baca alasannya, klik **Ubah**, lalu ajukan lagi).
- PO yang barangnya terlambat datang ditandai merah dan Anda mendapat pengingat setiap pagi hari kerja.
- PO bisa **dibatalkan** selama belum ada barang yang diterima.

## Untuk Manajer Gudang

### Menyetujui PO

1. Buka PO dari **Dashboard → Perlu ditindaklanjuti** atau dari notifikasi.
2. Periksa barang, jumlah, dan harga. Klik **Setujui**, atau **Kembalikan** dengan alasan.
3. PO yang Anda buat sendiri tidak bisa Anda setujui. Minta manajer lain.

![PO menunggu persetujuan](screenshots/05-po-persetujuan.png)

### Memposting stock opname

1. Opname yang dikirim staf gudang muncul di daftar tugas dashboard.
2. Periksa kolom **Selisih** dan **Nilai selisih**. Centang **Hanya yang berselisih** untuk fokus.
3. Klik **Posting** untuk membukukan penyesuaian, atau **Hitung ulang** untuk mengembalikan ke staf gudang.

### Laporan dan administrasi

| Menu         | Kegunaan                                                                                                      |
| ------------ | ------------------------------------------------------------------------------------------------------------- |
| **Laporan**  | Nilai persediaan per kategori, rekap pergerakan per periode/gudang, 10 barang paling banyak keluar, unduh CSV |
| **Gudang**   | Tambah/ubah gudang. Gudang yang masih berisi barang tidak bisa dinonaktifkan                                  |
| **Kategori** | Tambah, ubah nama, hapus kategori yang tidak dipakai                                                          |
| **Pengguna** | Tambah akun dan atur peran, nonaktifkan karyawan yang keluar                                                  |

![Laporan](screenshots/09-laporan.png)

## Untuk Staf Gudang

### Menerima barang dari pemasok

1. Buka PO dari **Dashboard → Perlu ditindaklanjuti** ("menunggu barang datang") atau menu **Purchase Order**.
2. Klik **Terima barang**. Jumlah terisi otomatis dengan sisa pesanan; ubah sesuai fisik yang benar-benar datang.
3. Isi nomor **surat jalan** pemasok dan catatan bila ada barang rusak, lalu **Simpan penerimaan**.
4. Bila belum lengkap, status menjadi **Diterima Sebagian** dan sisanya bisa diterima nanti.

![Terima barang](screenshots/07-terima-barang.png)

### Mengeluarkan barang

1. Klik **Barang Keluar**, pilih gudang, isi penerima dan keperluan.
2. Pilih barang. Kolom **Tersedia** menampilkan stok di gudang itu; bila jumlah melebihi stok muncul peringatan **Melebihi stok** dan sistem akan menolak saat disimpan.
3. Klik **Simpan pengeluaran**. Stok langsung berkurang.

### Transfer antargudang

Menu **Transfer Gudang → Transfer baru**, pilih gudang asal dan tujuan, isi barang, simpan. Stok gudang asal berkurang dan gudang tujuan bertambah saat itu juga.

### Stock opname

1. **Stock Opname → Mulai opname**, pilih gudang dan kategori (kosongkan untuk semua barang).
2. Isi kolom **Hitung fisik** sesuai hasil hitung di rak. Klik **Simpan hasil hitung** untuk menyimpan sementara.
3. Setelah semua terisi, klik **Kirim ke manajer**.

![Stock opname](screenshots/08-stock-opname.png)

## Membaca kartu stok

Buka barang mana pun dari **Barang & Stok**. Kartu stok menampilkan setiap perubahan dengan:

| Kolom   | Arti                                                                 |
| ------- | -------------------------------------------------------------------- |
| Jenis   | Penerimaan, Pengeluaran, Transfer Masuk/Keluar, Penyesuaian (opname) |
| Dokumen | Nomor BPB, BKB, TRF, atau SOP sumber perubahan                       |
| Jumlah  | `+` masuk, `−` keluar                                                |
| Saldo   | Stok gudang itu setelah perubahan                                    |
| Harga   | Harga beli (penerimaan) atau harga pokok rata-rata (lainnya)         |

![Kartu stok](screenshots/04-kartu-stok.png)
