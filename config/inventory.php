<?php

/*
| Pengaturan khusus aplikasi Inventori Gudang.
| Nilai bisa diubah lewat .env tanpa menyentuh kode.
*/

return [
    // Kirim notifikasi ke staf pembelian & manajer saat stok total turun di bawah batas minimum
    'low_stock_notify' => (bool) env('INVENTORY_LOW_STOCK_NOTIFY', true),

    // Satuan barang yang bisa dipilih di form produk
    'units' => ['pcs', 'box', 'pak', 'rim', 'roll', 'botol', 'liter', 'kg', 'meter', 'set', 'unit'],

    // Batas jumlah baris barang dalam satu dokumen (mencegah form yang terlalu besar)
    'max_document_lines' => 50,
];
