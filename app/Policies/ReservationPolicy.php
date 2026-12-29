<?php

namespace App\Policies;

use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use App\Models\Reservation;
use App\Models\User;

class ReservationPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Reservation $reservation): bool
    {
        return $user->isStaff() || $reservation->belongsToUser($user);
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Reservation $reservation): bool
    {
        if ($user->canManageReservations()) {
            return true;
        }

        return $user->role === UserRole::Tamu
            && $reservation->belongsToUser($user)
            && $reservation->status === ReservationStatus::Pending;
    }

    public function cancel(User $user, Reservation $reservation): bool
    {
        if ($user->canManageReservations()) {
            return true;
        }

        return $user->role === UserRole::Tamu
            && $reservation->belongsToUser($user)
            && $reservation->status === ReservationStatus::Pending;
    }

    public function checkIn(User $user, Reservation $reservation): bool
    {
        return $user->canManageReservations();
    }

    public function checkOut(User $user, Reservation $reservation): bool
    {
        return $user->canManageReservations();
    }

    public function issueInvoice(User $user, Reservation $reservation): bool
    {
        if ($user->canManageReservations()) {
            return true;
        }

        return $user->role === UserRole::Tamu
            && $reservation->belongsToUser($user)
            && $reservation->status === ReservationStatus::Pending;
    }
}
