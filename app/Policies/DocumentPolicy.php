<?php

namespace App\Policies;

use App\Models\Document;
use App\Models\User;
use App\Support\Roles;

class DocumentPolicy
{
    public function view(User $user, Document $document): bool
    {
        if (! $user->hasAnyRole(Roles::viewRoles())) {
            return false;
        }

        if ($user->hasAnyRole(Roles::requesterRoles())) {
            return $user->employee !== null
                && $user->employee->office()->whereNull('deleted_at')->exists()
                && (int) $user->employee->office_id === (int) $document->office_id;
        }

        return true;
    }
}
