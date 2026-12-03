<?php

namespace App\Support\Pdf;

use App\Models\User;
use App\Support\Roles;
use Illuminate\Authorization\Access\AuthorizationException;

class PdfOfficeFilter
{
    public static function restrict(array $filters, User $user): array
    {
        if (! $user->hasAnyRole(Roles::requesterRoles())) {
            return $filters;
        }

        $office = $user->employee?->office;
        if (! $office || $office->trashed()) {
            throw new AuthorizationException;
        }
        $officeId = (int) $office->id;
        if (isset($filters['office_id']) && (int) $filters['office_id'] !== $officeId) {
            throw new AuthorizationException;
        }

        $filters['office_id'] = $officeId;

        return $filters;
    }
}
