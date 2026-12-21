<?php

namespace App\Policies;

use App\Enums\PurchaseOrderStatus;
use App\Enums\Role;
use App\Models\PurchaseOrder;
use App\Models\User;

/**
 * Siapa boleh melakukan apa terhadap purchase order.
 * Aturan status (mis. hanya draf yang bisa diubah) juga dicek ulang di PurchaseOrderService.
 */
class PurchaseOrderPolicy
{
    public function viewAny(User $user): bool
    {
        return true; // semua peran perlu melihat PO (gudang butuh untuk menerima barang)
    }

    public function view(User $user, PurchaseOrder $po): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->hasRole(Role::Purchasing, Role::Admin);
    }

    /** Ubah isi atau ajukan: pembuat PO atau manajer, selama masih draf. */
    public function update(User $user, PurchaseOrder $po): bool
    {
        return $po->status === PurchaseOrderStatus::Draft
            && ($user->isAdmin() || ($user->isPurchasing() && $po->created_by === $user->id));
    }

    public function submit(User $user, PurchaseOrder $po): bool
    {
        return $this->update($user, $po);
    }

    /** Hanya manajer, dan bukan pembuat PO itu sendiri. */
    public function approve(User $user, PurchaseOrder $po): bool
    {
        return $user->isAdmin() && $po->status === PurchaseOrderStatus::Submitted && $po->created_by !== $user->id;
    }

    public function reject(User $user, PurchaseOrder $po): bool
    {
        return $user->isAdmin() && $po->status === PurchaseOrderStatus::Submitted;
    }

    /** Batal hanya sebelum ada barang yang diterima. */
    public function cancel(User $user, PurchaseOrder $po): bool
    {
        return $user->hasRole(Role::Purchasing, Role::Admin)
            && in_array($po->status, [PurchaseOrderStatus::Draft, PurchaseOrderStatus::Submitted, PurchaseOrderStatus::Approved], true);
    }

    public function receive(User $user, PurchaseOrder $po): bool
    {
        return $user->hasRole(Role::Warehouse, Role::Admin) && $po->status->canReceive();
    }
}
