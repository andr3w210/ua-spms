<?php

namespace App\Policies;

use App\Models\User;
use App\Support\Roles;

class IarPolicy
{
    public function viewAny(User $user): bool
    {
        return (new SupplyDocumentPolicy)->viewAny($user);
    }

    public function view(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(Roles::supplyTransactionRoles());
    }

    public function submit(User $user): bool
    {
        return $this->create($user);
    }

    public function accept(User $user): bool
    {
        return $this->create($user);
    }

    public function post(User $user): bool
    {
        return $this->create($user);
    }

    public function reverse(User $user): bool
    {
        return $this->create($user);
    }
}
