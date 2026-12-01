<?php

namespace App\Policies;

use App\Models\User;

class SupplyDocumentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['Admin', 'Supply Officer', 'Property Custodian', 'Accounting Staff', 'Requesting Officer', 'Department Head/Requesting Officer', 'Auditor', 'Approving Authority']);
    }

    public function view(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(['Admin', 'Supply Officer', 'Property Custodian']);
    }

    public function update(User $user): bool
    {
        return $this->create($user);
    }
}
