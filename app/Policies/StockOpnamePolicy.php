<?php

namespace App\Policies;

use App\Enums\OpnameStatus;
use App\Enums\Role;
use App\Models\StockOpname;
use App\Models\User;

/**
 * Staf gudang menghitung, manajer memposting (pemisahan tugas).
 */
class StockOpnamePolicy
{
    public function create(User $user): bool
    {
        return $user->hasRole(Role::Warehouse, Role::Admin);
    }

    public function count(User $user, StockOpname $opname): bool
    {
        return $user->hasRole(Role::Warehouse, Role::Admin) && $opname->status === OpnameStatus::Counting;
    }

    public function post(User $user, StockOpname $opname): bool
    {
        return $user->isAdmin() && $opname->status === OpnameStatus::Submitted;
    }

    public function cancel(User $user, StockOpname $opname): bool
    {
        return in_array($opname->status, [OpnameStatus::Counting, OpnameStatus::Submitted], true)
            && ($user->isAdmin() || ($opname->status === OpnameStatus::Counting && $opname->created_by === $user->id));
    }
}
