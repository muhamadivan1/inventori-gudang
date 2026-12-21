<?php

namespace App\Enums;

/**
 * Status purchase order (PO) beserta transisi yang sah.
 *
 *   draft ──kirim──▶ submitted ──setujui──▶ approved ──terima sebagian──▶ partially_received
 *     │                 │  └──tolak (kembali ke draft)                         │
 *     └──batal──────────┴──────────────────────────────▶ cancelled           └──terima sisa──▶ received
 *
 * Status "partially_received" dan "received" hanya diatur oleh sistem saat barang diterima.
 */
enum PurchaseOrderStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Approved = 'approved';
    case PartiallyReceived = 'partially_received';
    case Received = 'received';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draf',
            self::Submitted => 'Menunggu Persetujuan',
            self::Approved => 'Disetujui',
            self::PartiallyReceived => 'Diterima Sebagian',
            self::Received => 'Diterima Lengkap',
            self::Cancelled => 'Dibatalkan',
        };
    }

    /** @return list<self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Draft => [self::Submitted, self::Cancelled],
            self::Submitted => [self::Approved, self::Draft, self::Cancelled],
            self::Approved => [self::PartiallyReceived, self::Received, self::Cancelled],
            self::PartiallyReceived => [self::PartiallyReceived, self::Received],
            self::Received, self::Cancelled => [],
        };
    }

    public function canTransitionTo(self $to): bool
    {
        return in_array($to, $this->allowedTransitions(), true);
    }

    /** Barang boleh diterima ke gudang hanya bila PO sudah disetujui. */
    public function canReceive(): bool
    {
        return in_array($this, [self::Approved, self::PartiallyReceived], true);
    }

    /** Isi PO (pemasok, barang, harga) hanya boleh diubah saat masih draf. */
    public function isEditable(): bool
    {
        return $this === self::Draft;
    }

    /** PO yang masih "berjalan" (belum selesai / batal). */
    public static function openValues(): array
    {
        return [self::Submitted->value, self::Approved->value, self::PartiallyReceived->value];
    }
}
