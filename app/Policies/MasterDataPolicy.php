<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class MasterDataPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['Admin', 'Supply Officer', 'Property Custodian', 'Accounting Staff', 'Requesting Officer', 'Department Head/Requesting Officer', 'Auditor', 'Approving Authority']);
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(['Admin', 'Supply Officer', 'Property Custodian']);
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
