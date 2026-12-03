<?php

namespace App\Policies;

use App\Models\PhysicalCount;
use App\Models\PropertyRecord;
use App\Models\User;
use App\Support\Roles;

class PropertyRecordPolicy
{
    public function viewAny(User $user): bool
    {
        return (new SupplyDocumentPolicy)->viewAny($user);
    }

    public function view(User $user, PropertyRecord $record): bool
    {
        if (! $this->viewAny($user)) {
            return false;
        }

        if ($user->hasAnyRole(Roles::requesterRoles())) {
            $officeId = $record->currentAssignment?->office_id;

            return $user->employee !== null
                && $user->employee->office()->whereNull('deleted_at')->exists()
                && $officeId !== null
                && (int) $user->employee->office_id === (int) $officeId;
        }

        return true;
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
