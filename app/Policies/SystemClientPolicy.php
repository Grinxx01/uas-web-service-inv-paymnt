<?php

namespace App\Policies;

use App\Models\SystemClient;
use App\Models\User;

class SystemClientPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canViewManagement() || $user->canManagePayments();
    }

    public function view(User $user, SystemClient $client): bool
    {
        return $user->canViewManagement() || $user->canManagePayments();
    }

    public function create(User $user): bool
    {
        return $user->canManagePayments();
    }

    public function update(User $user, SystemClient $client): bool
    {
        return $user->canManagePayments();
    }

    public function rotate(User $user, SystemClient $client): bool
    {
        return $user->canManagePayments();
    }

    public function revoke(User $user, SystemClient $client): bool
    {
        return $user->canManagePayments();
    }
}
