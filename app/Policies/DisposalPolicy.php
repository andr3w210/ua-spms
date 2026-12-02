<?php

namespace App\Policies;

use App\Models\User;
use App\Support\Roles;

class DisposalPolicy
{
    public function viewAny(User $user): bool
    {
        return (new SupplyDocumentPolicy)->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(Roles::supplyOfficeRoles());
    }

    public function review(User $user): bool
    {
        return $user->hasAnyRole(Roles::supplyOfficeRoles());
    }

    public function approve(User $user): bool
    {
        return $user->hasRole(Roles::APPROVER);
    }

    public function reverse(User $user): bool
    {
        return $user->hasAnyRole(Roles::supplyOfficeRoles());
    }

    public function recordRelief(User $user): bool
    {
        return $user->hasRole(Roles::ADMIN);
    }

    public function accounting(User $user): bool
    {
        return $user->hasAnyRole(Roles::supplyOfficeRoles());
    }
}
