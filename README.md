# Inventori Gudang

Aplikasi **manajemen stok multi-gudang** untuk distributor atau perusahaan dengan beberapa lokasi penyimpanan: purchase order dengan persetujuan manajer, penerimaan barang bertahap, pengeluaran, transfer antargudang, stock opname, kartu stok yang bisa ditelusuri, dan nilai persediaan dengan metode **rata-rata bergerak**.

Dibangun dengan **Laravel 13 + Inertia.js v3 + Vue 3 (TypeScript) + MySQL 8 + Tailwind CSS v4**, dites dengan **Pest, Vitest, dan Playwright**, dan siap jalan di **Docker** serta **GitHub Actions**.

> _English summary:_ A multi-warehouse inventory system built with Laravel 13, Inertia v3, Vue 3 + TypeScript and MySQL 8. Every stock change goes through a single service that locks rows (`SELECT … FOR UPDATE`), rejects negative stock and writes an append-only stock ledger with running balances. It covers purchase orders with an approval workflow and segregation of duties (creators cannot approve their own PO), partial goods receipts, moving-average costing, stock issues, inter-warehouse transfers, two-step stock counts (count → post), low-stock alerts with reorder suggestions that account for quantities already on order, dashboards, CSV exports with formula-injection protection, and a scheduled overdue-PO reminder. 88 Pest tests run against real MySQL, plus Vitest and Playwright suites.

![Dashboard manajer](docs/screenshots/02-dashboard.png)

## Coba demonya

- **Demo online (tanpa server):** setelah GitHub Pages diaktifkan, demo ada di `https://muhamadivan1.github.io/inventori-gudang/`. Demo memakai halaman Vue yang sama dengan aplikasi asli, tetapi aturan bisnisnya dijalankan di browser dengan data contoh dari database asli. Lihat [ADR-0004](docs/adr/0004-mode-demo-tanpa-server.md).
- **Jalankan lengkap secara lokal:** lihat [Menjalankan secara lokal](#menjalankan-secara-lokal) atau `docker compose up`.

Akun contoh (password semua `Password123`):

| Peran          | Email                       | Nama                    |
| -------------- | --------------------------- | ----------------------- |
| Manajer Gudang | `admin@inventori.test`      | Rina Kusumawati         |
| Staf Pembelian | `purchasing@inventori.test` | Fajar Nugraha           |
| Staf Gudang    | `gudang@inventori.test`     | Agus Setiawan (Bandung) |

## Masalah yang diselesaikan

Banyak usaha distribusi masih mencatat stok di Excel per gudang. Akibatnya angka stok sering berbeda dengan fisik, tidak jelas siapa yang mengeluarkan barang, barang yang sama dipesan dua kali, dan nilai persediaan baru diketahui saat tutup buku. Aplikasi ini membuat setiap perubahan stok tercatat dengan dokumen, pelaku, dan saldo akhirnya, sehingga stok selalu bisa ditelusuri dan diaudit.

## Fitur utama

| Fitur                  | Penjelasan singkat                                                                                               |
| ---------------------- | ---------------------------------------------------------------------------------------------------------------- |
| Tiga peran             | **Manajer Gudang**, **Staf Pembelian**, **Staf Gudang**. Hak akses dijaga middleware dan Policy di server        |
| Stok multi-gudang      | Saldo per gudang, total per barang, penanda stok habis dan stok di bawah minimum                                 |
| Kartu stok             | Setiap perubahan stok tercatat (append-only) lengkap dengan nomor dokumen, petugas, harga pokok, dan saldo akhir |
| Purchase order         | Draf → diajukan → disetujui → diterima sebagian/lengkap. **Pembuat PO tidak bisa menyetujui PO-nya sendiri**     |
| Penerimaan barang      | Bukti Penerimaan Barang (BPB) bertahap, tidak boleh melebihi sisa pesanan, mencatat nomor surat jalan            |
| Harga pokok rata-rata  | Dihitung ulang otomatis setiap barang masuk (metode moving average)                                              |
| Pengeluaran & transfer | Bukti Keluar Barang (BKB) dan transfer antargudang. Stok tidak pernah bisa minus                                 |
| Stock opname           | Staf gudang menghitung, manajer memposting selisihnya sebagai penyesuaian stok                                   |
| Saran pemesanan        | Tombol "Isi dari stok menipis" di form PO, memperhitungkan barang yang sudah dipesan                             |
| Notifikasi             | PO diajukan/disetujui/dikembalikan/diterima, stok menipis, PO terlambat                                          |
| Dashboard & laporan    | Nilai persediaan per gudang dan kategori, arus barang 30 hari, barang paling banyak keluar, ekspor CSV           |
| Penjadwal              | `purchase-orders:remind-overdue` mengingatkan PO yang barangnya terlambat datang                                 |

Tangkapan layar lain ada di [`docs/screenshots`](docs/screenshots).

## Tech stack

| Lapisan       | Teknologi                                                                                 |
| ------------- | ----------------------------------------------------------------------------------------- |
| Backend       | PHP 8.3, Laravel 13, Inertia Laravel v3, Ziggy                                            |
| Frontend      | Vue 3.5 + TypeScript, Inertia Vue v3, Tailwind CSS v4, Chart.js, Lucide icons, Vite 8     |
| Database      | MySQL 8 (InnoDB, row locking untuk transaksi stok)                                        |
| Testing       | Pest 4 (unit & feature), Vitest + Vue Test Utils, Playwright (E2E)                        |
| Kualitas kode | Laravel Pint, ESLint, Prettier, vue-tsc                                                   |
| DevOps        | Docker (Nginx + PHP-FPM + Supervisor), Docker Compose, GitHub Actions (CI + GitHub Pages) |

## Arsitektur singkat

```mermaid
flowchart LR
    B[Browser<br/>Vue 3 + Inertia] -- "request Inertia" --> R[Routes + Middleware<br/>auth, role]
    R --> C[Controller tipis<br/>+ Form Request + Policy]
    C --> S[Service dokumen<br/>PurchaseOrderService,<br/>StockDocumentService,<br/>StockOpnameService]
    S --> K[StockService<br/>satu-satunya pengubah stok]
    K --> M[(MySQL 8<br/>stocks + stock_movements)]
    S --> N[Notifikasi database]
    C -- "Inertia::render(props)" --> B
    J[Scheduler<br/>remind-overdue] --> N
```

Semua dokumen (penerimaan, pengeluaran, transfer, opname) mengubah stok **hanya** lewat `StockService`, yang mengunci baris, menolak stok negatif, dan menulis kartu stok. Penjelasan lengkap di [ARCHITECTURE.md](docs/ARCHITECTURE.md).

## Menjalankan secara lokal

Prasyarat: PHP 8.3 (ekstensi `pdo_mysql`, `intl`), Composer 2, Node.js 22, MySQL 8.

```bash
git clone https://github.com/muhamadivan1/inventori-gudang.git
cd inventori-gudang
composer install
npm ci
cp .env.example .env
php artisan key:generate

# buat database dulu, contoh:
# CREATE DATABASE inventori; CREATE USER 'inventori'@'localhost' IDENTIFIED BY 'secret';
# GRANT ALL ON inventori.* TO 'inventori'@'localhost';
php artisan migrate --seed   # mensimulasikan 60 hari operasional (± 5 detik)

npm run build                # atau `npm run dev` saat mengembangkan
php artisan serve            # buka http://127.0.0.1:8000
```

Dengan Docker (belum diuji di lingkungan pembuat, lihat [DEPLOYMENT.md](docs/DEPLOYMENT.md)):

```bash
export APP_KEY="base64:$(openssl rand -base64 32)"
docker compose up -d --build                        # buka http://localhost:8080
docker compose exec app php artisan db:seed --force # opsional: data contoh
```

## Testing

```bash
vendor/bin/pest                 # 88 tes unit & feature (butuh DB inventori_test)
npm test                        # 18 tes Vitest
npx playwright test             # 6 skenario E2E di browser
vendor/bin/pint --test && npm run lint && npm run format:check && npm run typecheck
```

Strategi dan hasil lengkap ada di [TESTING.md](docs/TESTING.md).

## Dokumentasi

| Dokumen                                      | Isi                                                                                                  |
| -------------------------------------------- | ---------------------------------------------------------------------------------------------------- |
| [PRD](docs/PRD.md)                           | Latar belakang, persona, kebutuhan fungsional dan non-fungsional, aturan bisnis, kriteria penerimaan |
| [Arsitektur](docs/ARCHITECTURE.md)           | Lapisan aplikasi, alur transaksi stok, struktur folder                                               |
| [ADR](docs/adr)                              | Keputusan arsitektur: monolith Inertia, rata-rata bergerak, kartu stok + penguncian baris, mode demo |
| [Database](docs/DATABASE.md)                 | ERD dan kamus data                                                                                   |
| [Rute](docs/API.md)                          | Semua rute, method, dan peran yang boleh mengakses                                                   |
| [UML](docs/UML.md)                           | Use case, class, sequence, state, activity, deployment                                               |
| [BPMN](docs/BPMN.md)                         | Proses pengadaan as-is dan to-be, file `.bpmn` di [docs/bpmn](docs/bpmn)                             |
| [Testing](docs/TESTING.md)                   | Piramida tes, daftar skenario, cara menjalankan                                                      |
| [Keamanan](docs/SECURITY.md)                 | Kontrol keamanan, kontrol internal, dan batasannya                                                   |
| [Deployment](docs/DEPLOYMENT.md)             | Docker, server biasa, penjadwal, GitHub Pages                                                        |
| [Panduan pengguna](docs/USER_GUIDE.md)       | Cara pakai per peran                                                                                 |
| [Panduan wawancara](docs/INTERVIEW_GUIDE.md) | Cara menjelaskan proyek ini saat interview                                                           |
| [Panduan GitHub](PANDUAN_GITHUB.md)          | Urutan commit dari `git init` sampai push                                                            |

## Struktur folder (ringkas)

```text
app/
├── Enums/            # Role, PurchaseOrderStatus (state machine), OpnameStatus, MovementType
├── Http/             # Controller tipis, Form Request, Middleware
├── Models/           # Eloquent model + scope (lowStock, withTotalStock, search)
├── Policies/         # PurchaseOrderPolicy, StockOpnamePolicy
├── Services/         # StockService, PurchaseOrderService, StockDocumentService, StockOpnameService
└── Support/          # DocumentNumber (penomoran dokumen), Options (data dropdown)
resources/js/
├── pages/            # Halaman Inertia (Vue SFC)
├── components/       # LineItemsEditor, StatusBadge, StockLevel, Card, Modal, ...
├── layouts/          # AppLayout (sidebar, notifikasi)
└── demo/             # Mode demo tanpa server (untuk GitHub Pages)
tests/                # Pest: Unit, Feature
e2e/                  # Playwright
docs/                 # Semua dokumentasi
```

## Lisensi

[MIT](LICENSE) © 2026 Muhamad Ivan Fadilah
