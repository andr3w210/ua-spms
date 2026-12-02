<?php

namespace App\Policies;

use App\Models\PhysicalCount;
use App\Models\User;
use App\Support\Roles;

class PropertyRecordPolicy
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
        return $user->hasAnyRole(Roles::supplyOfficeRoles());
    }

    public function approveCount(User $user, PhysicalCount $count): bool
    {
        return $user->hasRole(Roles::APPROVER)
            && (int) $count->document->created_by !== (int) $user->id
            && (int) $count->submitted_by_user_id !== (int) $user->id;
    }

    public function manageDepreciation(User $user): bool
    {
        return $user->hasAnyRole(Roles::manageDepreciationRoles());
    }
}
