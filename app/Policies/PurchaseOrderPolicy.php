<?php

namespace App\Policies;

use App\Models\User;
use App\Support\Roles;

class PurchaseOrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(Roles::viewRoles());
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(Roles::supplyTransactionRoles());
    }
}
