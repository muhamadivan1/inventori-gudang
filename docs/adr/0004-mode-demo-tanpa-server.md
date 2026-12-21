# ADR-0004: Mode demo tanpa server untuk portofolio

- Status: Diterima
- Tanggal: 2026-12-21

## Konteks

Perekrut ingin mencoba aplikasi dalam hitungan detik tanpa memasang PHP dan MySQL. GitHub Pages hanya melayani file statis.

## Keputusan

Membangun **mode demo** yang menjalankan halaman Vue yang sama persis, dengan server tiruan di browser:

- `resources/js/demo/domain.ts`: port TypeScript dari `StockService`, `PurchaseOrderService`, `StockDocumentService`, `StockOpnameService`, dan `DocumentNumber` (pesan error dibuat identik).
- `resources/js/demo/server.ts`: meniru setiap controller (rute, peran, validasi, flash, partial reload) dan mengembalikan objek halaman Inertia.
- `install.ts`: memasang server tiruan sebagai HTTP client Inertia (`createInertiaApp({ http })`), mengatur Ziggy agar URL berbentuk `index.html?p=/products/5`, dan menangani unduhan CSV (kapabilitas `downloads` di artefak Claude, Blob di GitHub Pages).
- Data awal diekspor dari database hasil seeder dengan `php artisan demo:export`. Waktu dan tanggal digeser maju per kelipatan 7 hari agar data selalu terlihat baru tanpa merusak pola hari kerja.
- Perubahan pengunjung disimpan di `localStorage` dan bisa di-reset dari bilah demo.
- `vite-plugin-singlefile` menghasilkan satu file `demo/dist/index.html` yang diterbitkan ke GitHub Pages oleh workflow `demo-pages.yml`.

## Konsekuensi

- Ada dua implementasi aturan bisnis (PHP dan TypeScript). Risiko perbedaan dikurangi dengan `demo-domain.test.ts` yang memakai kasus yang sama dengan tes Pest.
- Kode demo terisolasi di `resources/js/demo` dan tidak ikut ke build produksi.
- Penguncian baris tidak relevan di demo karena hanya ada satu pengguna di satu browser.
