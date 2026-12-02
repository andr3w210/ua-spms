<?php

namespace App\Policies;

use App\Models\User;
use App\Support\Roles;

class SupplyDocumentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(Roles::viewRoles());
    }

    public function view(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(Roles::supplyOfficeRoles());
    }

    public function update(User $user): bool
    {
        return $this->create($user);
    }
}
