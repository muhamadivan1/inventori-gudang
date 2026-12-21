# Keamanan dan Kontrol Internal

Dokumen ini mencatat kontrol yang **sudah diterapkan** dan **batasan yang diketahui**. Acuan: OWASP Top 10 (2021), ditambah kontrol internal yang lazim untuk proses persediaan.

## 1. Kontrol keamanan aplikasi

| Risiko (OWASP)             | Kontrol                                                                                                                                                      | Lokasi                                                        |
| -------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------- |
| A01 Broken Access Control  | Rute dikelompokkan per peran dengan middleware `role:…`, aturan per dokumen di Policy, dan tombol di UI hanya muncul bila `can.*` dari server bernilai benar | `routes/web.php`, `app/Policies`, `AppServiceProvider` (Gate) |
| A01                        | Staf pembelian hanya bisa mengubah/mengajukan PO buatannya sendiri                                                                                           | `PurchaseOrderPolicy::update`                                 |
| A02 Cryptographic Failures | Password di-hash bcrypt (cast `hashed`), cookie dienkripsi                                                                                                   | `User` model, middleware bawaan                               |
| A03 Injection              | Query lewat Eloquent/Query Builder dengan parameter binding. Ekspresi mentah (`selectRaw`) tidak memakai input pengguna                                      | Model & controller                                            |
| A03 XSS                    | Vue meng-escape semua interpolasi, tidak ada `v-html` di aplikasi                                                                                            | `resources/js`                                                |
| A03 CSV/formula injection  | Sel CSV teks yang diawali `=`, `+`, `-`, `@`, tab, atau CR diberi awalan `'`. Angka negatif (barang keluar) tetap angka                                      | `ReportController::safeCell`                                  |
| A04 Insecure Design        | State machine PO menolak transisi ilegal walau request dikirim manual. Stok negatif ditolak di service **dan** kolom `UNSIGNED`                              | `PurchaseOrderStatus`, `StockService`, migrasi                |
| A05 Misconfiguration       | `APP_DEBUG=false` di Docker, header `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, `server_tokens off`                                      | `docker-compose.yml`, `docker/nginx.conf`                     |
| A05                        | `Model::shouldBeStrict()` di luar produksi (lazy loading, atribut tak dikenal, mass assignment diam-diam)                                                    | `AppServiceProvider`                                          |
| A07 Auth Failures          | 5 percobaan gagal per email + IP, pesan error umum, regenerasi sesi setelah login, akun nonaktif ditolak                                                     | `Auth\LoginController`                                        |
| A07                        | Password minimal 8 karakter berisi huruf dan angka; ganti password wajib password lama                                                                       | `UserRequest`, `ProfileController`                            |
| A08 Integrity              | CSRF aktif untuk semua request yang mengubah data                                                                                                            | Middleware bawaan                                             |
| A09 Logging                | Kartu stok append-only mencatat siapa, kapan, dokumen apa, dan saldo akhirnya                                                                                | `stock_movements`                                             |

## 2. Kontrol internal proses persediaan

| Risiko bisnis                                        | Kontrol                                                                                                               |
| ---------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------- |
| Pembelian fiktif / tidak sah                         | PO wajib disetujui manajer; **pembuat tidak boleh menyetujui PO-nya sendiri** (pemisahan tugas)                       |
| Penerimaan melebihi pesanan                          | Jumlah diterima dibatasi sisa pesanan, baris PO dikunci saat penerimaan                                               |
| Barang hilang ditutupi dengan koreksi stok           | Stok tidak bisa diedit langsung. Koreksi hanya lewat stock opname yang **dihitung staf gudang dan diposting manajer** |
| Selisih stok tanpa jejak                             | Setiap perubahan punya nomor dokumen, petugas, waktu, harga pokok, dan saldo akhir                                    |
| Data ganda karena klik dua kali / pengguna bersamaan | Transaksi database + kunci baris + nomor dokumen UNIQUE                                                               |
| Pemesanan ganda                                      | Saran pemesanan memperhitungkan PO yang masih berjalan                                                                |

## 3. Rahasia dan konfigurasi

- `.env` tidak di-commit, hanya `.env.example`.
- `APP_KEY` dibuat per lingkungan (`php artisan key:generate`).
- Password akun contoh `Password123` hanya untuk seeder. Jangan menjalankan seeder di produksi.

## 4. Batasan yang diketahui

| Batasan                                                                             | Rencana                                                             |
| ----------------------------------------------------------------------------------- | ------------------------------------------------------------------- |
| Belum ada 2FA                                                                       | Laravel Fortify bila dibutuhkan                                     |
| Belum ada Content-Security-Policy                                                   | CSP dengan nonce Vite                                               |
| Batas nilai PO untuk persetujuan bertingkat belum ada (semua PO cukup satu manajer) | Tambah aturan nominal → persetujuan direktur                        |
| Penghapusan/pengubahan master data belum dicatat di log audit tersendiri            | Tambah tabel `audit_logs` atau paket activity log                   |
| HTTPS tidak diatur di dalam kontainer                                               | Pakai reverse proxy dengan TLS dan set `SESSION_SECURE_COOKIE=true` |

## 5. Melaporkan celah

Laporkan lewat GitHub Issues berlabel `security` tanpa detail eksploit di judul, atau hubungi pemilik repositori secara pribadi.
