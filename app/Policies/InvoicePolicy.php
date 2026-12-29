<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Invoice;
use App\Models\User;

class InvoicePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Invoice $invoice): bool
    {
        return $user->isStaff() || $invoice->belongsToUser($user);
    }

    public function pay(User $user, Invoice $invoice): bool
    {
        if ($invoice->status->isPayable() === false) {
            return $user->canManagePayments();
        }

        if ($user->canManagePayments()) {
            return true;
        }

        return $user->role === UserRole::Tamu && $invoice->belongsToUser($user);
    }

    public function refund(User $user, Invoice $invoice): bool
    {
        return $user->canManagePayments();
    }

    public function expire(User $user, Invoice $invoice): bool
    {
        return $user->canManagePayments();
    }
}
