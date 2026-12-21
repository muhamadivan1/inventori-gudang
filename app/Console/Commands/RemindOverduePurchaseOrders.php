<?php

namespace App\Console\Commands;

use App\Enums\PurchaseOrderStatus;
use App\Models\PurchaseOrder;
use App\Notifications\InventoryNotification;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Mengingatkan staf pembelian bila barang dari PO yang sudah disetujui belum datang
 * padahal sudah melewati tanggal perkiraan tiba, agar segera menghubungi pemasok.
 */
#[Signature('purchase-orders:remind-overdue')]
#[Description('Kirim pengingat untuk PO yang barangnya terlambat datang')]
class RemindOverduePurchaseOrders extends Command
{
    public function handle(): int
    {
        $orders = PurchaseOrder::query()
            ->with('supplier:id,name', 'creator')
            ->whereIn('status', [PurchaseOrderStatus::Approved->value, PurchaseOrderStatus::PartiallyReceived->value])
            ->whereDate('expected_date', '<', today())
            ->get();

        foreach ($orders as $po) {
            $days = (int) $po->expected_date->diffInDays(today());
            $po->creator->notify(new InventoryNotification(
                'po_overdue',
                'Barang PO terlambat',
                "{$po->number} dari {$po->supplier->name} terlambat {$days} hari dari perkiraan tiba.",
                'purchase-orders.show',
                ['purchase_order' => $po->id],
            ));
        }

        $this->info("{$orders->count()} pengingat PO terlambat dikirim.");

        return self::SUCCESS;
    }
}
