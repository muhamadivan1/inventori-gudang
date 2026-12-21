# ADR-0002: Nilai persediaan memakai rata-rata bergerak per produk

- Status: Diterima
- Tanggal: 2026-12-21

## Konteks

Harga beli barang berubah dari waktu ke waktu. Perusahaan perlu satu angka harga pokok untuk menilai persediaan dan barang keluar. Metode yang umum: FIFO, rata-rata tertimbang periodik, dan rata-rata bergerak (moving average). PSAK 14 mengizinkan FIFO atau rata-rata tertimbang.

## Keputusan

Memakai **rata-rata bergerak per produk** (bukan per gudang), disimpan di `products.avg_cost` dan dihitung ulang setiap barang masuk dari pemasok:

```text
avg_baru = (stok_total × avg_lama + qty_masuk × harga_masuk) / (stok_total + qty_masuk)
```

- Barang keluar, transfer, dan penyesuaian opname dinilai dengan `avg_cost` saat itu, dan nilainya disimpan di setiap baris kartu stok.
- Transfer antargudang tidak mengubah `avg_cost` karena bukan pembelian.

## Alasan

- Sederhana dijelaskan dan dihitung, cocok untuk barang yang tidak dilacak per lot.
- Tidak perlu menyimpan "lapisan" stok per harga seperti FIFO.
- Harga per produk (bukan per gudang) sesuai praktik akuntansi umum: barang yang sama bernilai sama di gudang mana pun.

## Alternatif yang ditolak

- **FIFO**: lebih akurat untuk barang yang harganya naik terus, tetapi perlu tabel lapisan stok dan alokasi saat keluar. Bisa ditambahkan nanti bila ada kebutuhan kedaluwarsa/lot.
- **Rata-rata periodik**: harga pokok baru diketahui akhir periode, padahal manajer butuh nilai real-time.

## Konsekuensi

- Perhitungan `avg_cost` harus atomik: baris produk dikunci (`FOR UPDATE`) selama penerimaan, lihat [ADR-0003](0003-kartu-stok-dan-penguncian-baris.md).
- Pembulatan 2 desimal. Selisih pembulatan kecil dapat muncul di laporan dan dianggap wajar.
