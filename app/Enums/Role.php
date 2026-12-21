<?php

namespace App\Enums;

/**
 * Peran pengguna. Hak akses tiap peran dijaga di routes/web.php (middleware `role`)
 * dan di Policy untuk aturan yang lebih rinci.
 */
enum Role: string
{
    case Admin = 'admin';           // Manajer gudang: menyetujui PO, memposting opname, kelola master
    case Purchasing = 'purchasing'; // Staf pembelian: pemasok dan purchase order
    case Warehouse = 'warehouse';   // Staf gudang: terima, keluarkan, pindahkan, hitung stok

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Manajer Gudang',
            self::Purchasing => 'Staf Pembelian',
            self::Warehouse => 'Staf Gudang',
        };
    }
}
