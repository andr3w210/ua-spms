<?php

namespace App\Policies;

use App\Models\User;

class PurchaseOrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['Admin', 'Supply Officer', 'Property Custodian', 'Accounting Staff', 'Requesting Officer', 'Department Head/Requesting Officer', 'Auditor', 'Approving Authority']);
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(['Admin', 'Supply Officer']);
    }
}
