<?php

namespace App\Policies;

use App\Models\Room;
use App\Models\User;

class RoomPolicy
{
    public function viewAny(?User $user = null): bool
    {
        return true;
    }

    public function view(?User $user = null, ?Room $room = null): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->canManageReservations();
    }

    public function update(User $user, Room $room): bool
    {
        return $user->canManageReservations();
    }

    public function delete(User $user, Room $room): bool
    {
        return $user->canManageReservations();
    }
}
