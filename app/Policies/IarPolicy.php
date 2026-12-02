<?php

namespace App\Policies;

use App\Models\User;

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
        return $user->hasAnyRole(['Admin', 'Supply Officer']);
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
