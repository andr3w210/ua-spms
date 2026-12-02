<?php

namespace App\Policies;

use App\Models\User;
use App\Support\Roles;

class SettingPolicy
{
    public function manage(User $user): bool
    {
        return $user->hasRole(Roles::ADMIN);
    }
}
