<?php

namespace App\Policies;

use App\Models\Payment;
use App\Models\User;

class PaymentPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Payment $payment): bool
    {
        return $user->isStaff() || $payment->invoice?->belongsToUser($user) === true;
    }

    public function simulate(User $user, Payment $payment): bool
    {
        return $user->canManagePayments();
    }

    public function callbackSandbox(User $user, Payment $payment): bool
    {
        return $user->canManagePayments();
    }
}
