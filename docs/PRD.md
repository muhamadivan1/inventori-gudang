# Product Requirements Document: Inventori Gudang

|               |                                                |
| ------------- | ---------------------------------------------- |
| Produk        | Inventori Gudang (manajemen stok multi-gudang) |
| Versi dokumen | 1.0                                            |
| Pemilik       | Muhamad Ivan Fadilah                           |
| Status        | Disetujui untuk rilis v1.0.0                   |

## 1. Latar belakang

PT Sinar Niaga Nusantara (perusahaan fiktif) adalah distributor perlengkapan kantor dengan tiga gudang: Bandung (utama), Jakarta, dan Cimahi. Kondisi saat ini:

- Stok dicatat di file Excel terpisah per gudang. Angka sering berbeda dengan fisik dan tidak jelas penyebabnya.
- Pemesanan ke pemasok lewat WhatsApp tanpa persetujuan tertulis. Pernah terjadi barang yang sama dipesan dua kali.
- Barang datang sebagian tetapi dicatat lengkap, sehingga sisa pesanan terlupa.
- Nilai persediaan untuk laporan keuangan baru dihitung manual setiap akhir bulan.
- Stock opname dilakukan, tetapi selisihnya langsung diketik ulang ke Excel tanpa jejak.

## 2. Tujuan dan ukuran keberhasilan

| Tujuan                                | Ukuran (3 bulan setelah dipakai)                              |
| ------------------------------------- | ------------------------------------------------------------- |
| Stok sistem sesuai fisik              | Selisih nilai opname < 0,5% dari nilai persediaan             |
| Setiap perubahan stok bisa ditelusuri | 100% pergerakan stok punya nomor dokumen dan petugas          |
| Pembelian terkendali                  | 100% PO disetujui manajer sebelum dikirim ke pemasok          |
| Tidak ada pesanan ganda               | 0 kasus barang yang sama dipesan dua kali dalam satu siklus   |
| Stok tidak habis mendadak             | Jumlah barang di bawah stok minimum turun 50%                 |
| Nilai persediaan siap kapan saja      | Laporan nilai persediaan tersedia real-time dan bisa diekspor |

## 3. Persona

| Persona                   | Kebutuhan utama                                                                           | Kekhawatiran                                           |
| ------------------------- | ----------------------------------------------------------------------------------------- | ------------------------------------------------------ |
| **Rina, Manajer Gudang**  | Menyetujui pembelian, memantau nilai persediaan, memastikan hasil opname valid            | Pembelian tanpa kontrol, selisih stok tanpa penjelasan |
| **Fajar, Staf Pembelian** | Tahu barang apa yang perlu dipesan dan berapa banyak, melacak PO yang terlambat           | Lupa memesan, memesan dua kali, harga tidak terkontrol |
| **Agus, Staf Gudang**     | Mencatat barang masuk/keluar dengan cepat, tahu stok tersedia sebelum mengeluarkan barang | Disalahkan bila stok selisih, form yang rumit          |

## 4. Ruang lingkup

**Termasuk (v1.0):** login berbasis peran, master barang/pemasok/gudang/kategori, stok per gudang, kartu stok, purchase order dengan persetujuan, penerimaan bertahap, harga pokok rata-rata bergerak, pengeluaran barang, transfer antargudang, stock opname dua tahap, saran pemesanan, notifikasi di aplikasi, dashboard, laporan dan ekspor CSV, pengingat PO terlambat.

**Tidak termasuk (kandidat versi berikutnya):** penjualan/faktur pelanggan, retur ke pemasok, nomor seri/lot/kedaluwarsa, lokasi rak (bin), barcode scanner, transfer dengan status "dalam perjalanan", multi-satuan (dus ↔ pcs), integrasi akuntansi.

## 5. Kebutuhan fungsional

| ID   | Kebutuhan                                                                                                     | Peran               | Prioritas |
| ---- | ------------------------------------------------------------------------------------------------------------- | ------------------- | --------- |
| F-01 | Login email + password, akun nonaktif ditolak, percobaan gagal dibatasi                                       | Semua               | Wajib     |
| F-02 | Kelola barang: SKU unik, kategori, satuan, pemasok utama, stok minimum, jumlah pesan ulang                    | Pembelian, Manajer  | Wajib     |
| F-03 | Kelola pemasok beserta kontak dan lama pengiriman                                                             | Pembelian, Manajer  | Wajib     |
| F-04 | Kelola gudang, kategori, dan pengguna                                                                         | Manajer             | Wajib     |
| F-05 | Melihat stok per gudang, total, harga pokok, dan nilai persediaan setiap barang                               | Semua               | Wajib     |
| F-06 | Kartu stok per barang, bisa difilter per gudang                                                               | Semua               | Wajib     |
| F-07 | Membuat PO berisi banyak barang, nomor otomatis `PO-YYYYMM-NNNN`, perkiraan tiba dari lama pengiriman pemasok | Pembelian, Manajer  | Wajib     |
| F-08 | Mengisi PO otomatis dari barang menipis milik pemasok terpilih                                                | Pembelian           | Sebaiknya |
| F-09 | Mengajukan PO, menyetujui, atau mengembalikan dengan alasan                                                   | Pembelian / Manajer | Wajib     |
| F-10 | Menerima barang untuk PO yang disetujui, sebagian atau lengkap, dengan nomor surat jalan                      | Gudang, Manajer     | Wajib     |
| F-11 | Membatalkan PO yang belum ada penerimaan                                                                      | Pembelian, Manajer  | Wajib     |
| F-12 | Mengeluarkan barang dengan penerima dan keperluan, stok berkurang langsung                                    | Gudang, Manajer     | Wajib     |
| F-13 | Mentransfer barang antargudang                                                                                | Gudang, Manajer     | Wajib     |
| F-14 | Stock opname: membuat lembar hitung, mengisi hasil hitung, mengirim, memposting selisih                       | Gudang / Manajer    | Wajib     |
| F-15 | Notifikasi: PO diajukan/disetujui/dikembalikan/diterima, stok menipis, PO terlambat                           | Semua               | Wajib     |
| F-16 | Dashboard: nilai persediaan, stok menipis, PO berjalan, arus barang, tugas per peran                          | Semua               | Wajib     |
| F-17 | Laporan nilai persediaan per kategori, rekap pergerakan, 10 barang paling banyak keluar, ekspor CSV           | Manajer             | Wajib     |
| F-18 | Mengganti password sendiri                                                                                    | Semua               | Wajib     |

## 6. Aturan bisnis

| Kode  | Aturan                                                                                                                                    |
| ----- | ----------------------------------------------------------------------------------------------------------------------------------------- |
| BR-01 | Stok tidak pernah negatif. Pengeluaran/transfer yang melebihi stok ditolak dan seluruh dokumen dibatalkan                                 |
| BR-02 | Setiap perubahan stok wajib menghasilkan satu baris kartu stok yang tidak bisa diubah atau dihapus                                        |
| BR-03 | Harga pokok memakai rata-rata bergerak dari total semua gudang: `(stok × avg + qty masuk × harga) / (stok + qty masuk)`                   |
| BR-04 | Barang keluar, transfer, dan penyesuaian dinilai dengan harga pokok rata-rata saat itu                                                    |
| BR-05 | PO hanya bisa diubah saat draf. Pembuat PO tidak boleh menyetujui PO-nya sendiri                                                          |
| BR-06 | Barang hanya bisa diterima untuk PO yang disetujui, dan tidak boleh melebihi sisa pesanan                                                 |
| BR-07 | PO yang sudah ada penerimaannya tidak bisa dibatalkan                                                                                     |
| BR-08 | Barang "menipis" bila total stok ≤ stok minimum (dan stok minimum > 0)                                                                    |
| BR-09 | Saran pesan = `max(jumlah pesan ulang, 2 × stok minimum − (stok + sudah dipesan))`. Barang yang sudah cukup dipesan tidak disarankan lagi |
| BR-10 | Notifikasi stok menipis dikirim sekali, saat stok melewati batas dari atas ke bawah                                                       |
| BR-11 | Hanya satu stock opname aktif per gudang. Selisih dihitung terhadap stok sistem saat posting                                              |
| BR-12 | Gudang yang masih berisi barang tidak bisa dinonaktifkan. Kategori yang dipakai barang tidak bisa dihapus                                 |
| BR-13 | Nomor dokumen berurutan per bulan per jenis: PO, BPB (penerimaan), BKB (keluar), TRF (transfer), SOP (opname)                             |

## 7. Kebutuhan non-fungsional

| Aspek            | Kebutuhan                                                                                                                          |
| ---------------- | ---------------------------------------------------------------------------------------------------------------------------------- |
| Konsistensi data | Transaksi stok dalam `DB::transaction` dengan penguncian baris (`SELECT … FOR UPDATE`), urutan kunci tetap untuk mencegah deadlock |
| Keamanan         | Password bcrypt, CSRF, pembatasan login, otorisasi server untuk setiap aksi, CSV aman dari formula injection                       |
| Kinerja          | Daftar dipaginasi, eager loading, total stok dihitung dengan subquery, indeks pada kunci pencarian                                 |
| Kegunaan         | Bahasa Indonesia, responsif sampai 360 px, peringatan stok kurang sebelum dikirim, pesan error jelas                               |
| Kualitas         | Semua tes otomatis lulus di CI. Gaya kode dicek Pint, ESLint, Prettier, vue-tsc                                                    |
| Keterlacakan     | Kartu stok append-only, setiap dokumen menyimpan petugas dan waktu                                                                 |

## 8. Kriteria penerimaan (contoh)

1. **Given** stok kertas 50 rim seharga Rp44.000, **when** diterima 60 rim seharga Rp46.500, **then** harga pokok menjadi Rp45.363,64 dan kartu stok mencatat saldo 110.
2. **Given** staf gudang mengeluarkan 4 rim kertas dan 9 box pulpen padahal pulpen hanya 5, **when** disimpan, **then** muncul pesan "Stok Pulpen di Gudang Bandung tidak cukup. Tersedia 5 …" dan stok kertas tidak berubah.
3. **Given** manajer membuat PO sendiri dan mengajukannya, **when** ia mencoba menyetujui, **then** ditolak (403) dan halaman menjelaskan bahwa manajer lain harus menyetujui.
4. **Given** PO 100 rim disetujui, **when** diterima 60 rim, **then** status "Diterima Sebagian", dan penerimaan 41 rim berikutnya ditolak karena melebihi sisa 40.
5. **Given** hasil hitung 37 dan selama menunggu posting ada 5 barang keluar (stok 40 → 35), **when** manajer memposting, **then** stok akhir 37 dan penyesuaian +2.

Seluruh kriteria di atas diuji otomatis (lihat [TESTING.md](TESTING.md)).
