<?php

namespace App\Policies;

use App\Models\IntegrationLog;
use App\Models\User;

class IntegrationLogPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canViewManagement() || $user->canManagePayments();
    }

    public function view(User $user, IntegrationLog $log): bool
    {
        return $user->canViewManagement() || $user->canManagePayments();
    }
}
