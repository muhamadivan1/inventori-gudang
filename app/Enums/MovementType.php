<?php

namespace App\Enums;

/** Jenis pergerakan stok yang dicatat di kartu stok. */
enum MovementType: string
{
    case Receipt = 'receipt';           // penerimaan dari pemasok (PO)
    case Issue = 'issue';               // pengeluaran barang
    case TransferIn = 'transfer_in';    // masuk dari gudang lain
    case TransferOut = 'transfer_out';  // keluar ke gudang lain
    case Adjustment = 'adjustment';     // penyesuaian hasil stock opname

    public function label(): string
    {
        return match ($this) {
            self::Receipt => 'Penerimaan',
            self::Issue => 'Pengeluaran',
            self::TransferIn => 'Transfer Masuk',
            self::TransferOut => 'Transfer Keluar',
            self::Adjustment => 'Penyesuaian',
        };
    }
}
