<?php

namespace App\Policies;

use App\Models\ReconciliationRun;
use App\Models\User;

class ReconciliationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canViewManagement();
    }

    public function view(User $user, ReconciliationRun $run): bool
    {
        return $user->canViewManagement();
    }

    public function run(User $user): bool
    {
        return $user->canViewManagement();
    }

    public function repair(User $user): bool
    {
        return $user->canManagePayments();
    }
}
