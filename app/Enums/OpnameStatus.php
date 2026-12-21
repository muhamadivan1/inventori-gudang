<?php

namespace App\Enums;

/**
 * Status stock opname.
 * counting  : staf gudang sedang mengisi hasil hitung fisik
 * submitted : hasil hitung dikirim, menunggu diperiksa manajer
 * posted    : selisih sudah dibukukan sebagai penyesuaian stok (final)
 * cancelled : dibatalkan, tidak ada perubahan stok
 */
enum OpnameStatus: string
{
    case Counting = 'counting';
    case Submitted = 'submitted';
    case Posted = 'posted';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Counting => 'Sedang Dihitung',
            self::Submitted => 'Menunggu Posting',
            self::Posted => 'Diposting',
            self::Cancelled => 'Dibatalkan',
        };
    }
}
