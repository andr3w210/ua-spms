<?php

namespace App\Policies;

use App\Models\Ris;
use App\Models\User;

class RisPolicy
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
        if ($user->hasAnyRole(['Admin', 'Supply Officer'])) {
            return true;
        }

        return $user->hasAnyRole(['Requesting Officer', 'Department Head/Requesting Officer'])
            && $user->employee !== null && $user->employee->office()->whereNull('deleted_at')->exists();
    }

    public function createForOffice(User $user, int $officeId): bool
    {
        if ($user->hasAnyRole(['Admin', 'Supply Officer'])) {
            return true;
        }

        return $this->create($user) && $user->employee !== null
            && (int) $user->employee->office_id === $officeId
            && $user->employee->office()->whereNull('deleted_at')->exists();
    }

    public function submit(User $user, Ris $ris): bool
    {
        return $this->createForOffice($user, (int) $ris->document->office_id);
    }

    public function approve(User $user): bool
    {
        return $user->hasRole('Approving Authority');
    }

    public function issue(User $user, Ris $ris): bool
    {
        return $user->hasRole('Supply Officer')
            && $ris->approved_by_user_id !== null
            && (int) $ris->approved_by_user_id !== (int) $user->id;
    }

    public function reverse(User $user): bool
    {
        return $user->hasAnyRole(['Admin', 'Supply Officer']);
    }
}
