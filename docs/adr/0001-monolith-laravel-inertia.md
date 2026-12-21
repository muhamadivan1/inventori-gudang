# ADR-0001: Monolith Laravel + Inertia, bukan REST API + SPA terpisah

- Status: Diterima
- Tanggal: 2026-12-21

## Konteks

Aplikasi dipakai internal oleh satu perusahaan dan hanya punya satu klien (web). Tim butuh tampilan interaktif (form dokumen dengan banyak baris, filter tanpa reload, partial reload saran pemesanan) tetapi tidak butuh API publik.

Pilihan:

1. **Laravel API + SPA Vue terpisah** (token, CORS, dua deploy).
2. **Laravel + Blade + Livewire** (server-rendered).
3. **Laravel + Inertia + Vue 3** (satu aplikasi, halaman Vue, routing di server).

## Keputusan

Opsi 3: **Laravel 13 + Inertia v3 + Vue 3 TypeScript**.

## Alasan

- Routing, validasi, dan otorisasi tetap di satu tempat (server).
- Sesi + CSRF bawaan Laravel, tanpa mengelola token di browser.
- Ekosistem Vue (komponen seperti `LineItemsEditor`, TypeScript, Vitest) tetap bisa dipakai.
- Satu deploy, satu pipeline CI.
- Stack ini umum dipakai di lowongan PHP di Indonesia.

## Konsekuensi

- Untuk aplikasi mobile (misalnya pemindai barcode gudang) perlu menambah API (Laravel Sanctum). Logika bisnis sudah ada di Service sehingga bisa dipakai ulang.
- Bentuk props dijaga dengan tipe TypeScript dan tes Feature yang memeriksa props (`assertInertia`).
