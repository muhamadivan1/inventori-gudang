# ADR-0003: Saldo stok tersimpan + kartu stok append-only, diubah hanya lewat StockService dengan penguncian baris

- Status: Diterima
- Tanggal: 2026-12-21

## Konteks

Dua kebutuhan yang saling tarik:

1. Daftar barang dan form harus cepat menampilkan stok per gudang.
2. Auditor dan manajer harus bisa menelusuri asal setiap angka stok.

Selain itu, dua staf bisa mengeluarkan barang yang sama pada detik yang sama. Tanpa pengamanan, keduanya membaca stok 10, masing-masing mengeluarkan 8, dan stok menjadi −6.

## Keputusan

1. **Dua tabel**: `stocks` (saldo per produk per gudang, kolom `quantity` UNSIGNED) dan `stock_movements` (buku besar append-only dengan `balance_after`).
2. **Satu pintu**: hanya `App\Services\StockService` yang boleh mengubah `stocks`, dan setiap perubahan pasti menulis `stock_movements`.
3. **Penguncian pesimistis**: di dalam transaksi, `SELECT … FOR UPDATE` pada baris produk lalu baris stok. Barang dalam satu dokumen diproses berurutan menurut `product_id` agar urutan kunci selalu sama dan tidak terjadi deadlock.
4. **Dokumen atomik**: service dokumen membungkus semua baris dalam satu `DB::transaction`. Satu baris gagal, seluruh dokumen batal.
5. **Notifikasi setelah commit** (`DB::afterCommit`) supaya tidak ada notifikasi untuk transaksi yang dibatalkan.

## Alternatif yang ditolak

- **Hanya kartu stok, saldo dihitung dengan SUM**: paling murni, tetapi lambat untuk daftar barang dan rawan race condition saat mengecek kecukupan stok.
- **Hanya saldo tanpa riwayat**: cepat, tetapi tidak bisa diaudit.
- **Optimistic locking (kolom versi)**: perlu logika retry di semua dokumen. Untuk volume transaksi gudang, kunci pesimistis lebih sederhana dan cukup cepat.

## Konsekuensi

- Tes Feature (`StockServiceTest`) memastikan stok tidak negatif, dokumen dibatalkan utuh, dan saldo akhir di kartu stok benar.
- `UNSIGNED` di MySQL menjadi pengaman terakhir bila ada kode yang melewati `StockService`.
- Konsistensi `stocks` dan `stock_movements` bisa diverifikasi kapan saja: `SUM(stock_movements.quantity)` per produk per gudang harus sama dengan `stocks.quantity`.
