<?php

namespace App\Policies;

use App\Models\User;
use App\Support\Roles;
use Illuminate\Database\Eloquent\Model;

class MasterDataPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(Roles::viewRoles());
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(Roles::supplyOfficeRoles());
    }

    public function update(User $user, Model $record): bool
    {
        return $this->create($user);
    }

    public function delete(User $user, Model $record): bool
    {
        return $this->create($user);
    }
}
