<?php

namespace Database\Factories;

use App\Enums\ReservationStatus;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * @extends Factory<Reservation>
 */
class ReservationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $checkIn = Carbon::today()->addDays(fake()->numberBetween(1, 20));
        $checkOut = $checkIn->copy()->addDays(2);
        $rate = 450000;

        return [
            'code' => 'RSV-'.now()->year.'-'.fake()->unique()->numerify('#####'),
            'user_id' => User::factory(),
            'room_id' => Room::factory()->priced($rate),
            'guest_name' => fake()->name(),
            'guest_email' => fake()->safeEmail(),
            'guest_phone' => '08'.fake()->numerify('##########'),
            'check_in' => $checkIn->toDateString(),
            'check_out' => $checkOut->toDateString(),
            'nights' => 2,
            'rate_per_night' => $rate,
            'total_amount' => $rate * 2,
            'status' => ReservationStatus::Pending,
            'notes' => null,
            'created_by' => null,
            'hold_expires_at' => now()->addHours(24),
            'version' => 1,
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (Reservation $reservation): void {
            if ($reservation->room_id && $reservation->rate_per_night === 450000) {
                $room = Room::query()->find($reservation->room_id);

                if ($room && $room->rate_per_night !== 450000) {
                    $reservation->rate_per_night = $room->rate_per_night;
                }
            }

            if ($reservation->check_in && $reservation->check_out) {
                $checkIn = Carbon::parse($reservation->check_in)->startOfDay();
                $checkOut = Carbon::parse($reservation->check_out)->startOfDay();
                $nights = max(1, (int) $checkIn->diffInDays($checkOut));
                $reservation->nights = $nights;
                $reservation->total_amount = $nights * (int) $reservation->rate_per_night;
            }
        });
    }

    public function forStay(Carbon $checkIn, int $nights = 2): static
    {
        return $this->state(function () use ($checkIn, $nights) {
            return [
                'check_in' => $checkIn->toDateString(),
                'check_out' => $checkIn->copy()->addDays($nights)->toDateString(),
                'nights' => $nights,
            ];
        });
    }

    public function forRoom(Room $room): static
    {
        return $this->state(fn () => [
            'room_id' => $room->id,
            'rate_per_night' => $room->rate_per_night,
            'nights' => 2,
            'total_amount' => $room->rate_per_night * 2,
        ]);
    }

    public function forUser(User $user): static
    {
        return $this->state(fn () => [
            'user_id' => $user->id,
            'guest_name' => $user->name,
            'guest_email' => $user->email,
            'guest_phone' => $user->phone,
        ]);
    }

    public function confirmed(): static
    {
        return $this->state(fn () => [
            'status' => ReservationStatus::Confirmed,
            'confirmed_at' => now(),
        ]);
    }

    public function checkedIn(): static
    {
        return $this->state(fn () => [
            'status' => ReservationStatus::CheckedIn,
            'confirmed_at' => now()->subDay(),
            'checked_in_at' => now(),
        ]);
    }

    public function checkedOut(): static
    {
        return $this->state(fn () => [
            'status' => ReservationStatus::CheckedOut,
            'confirmed_at' => now()->subDays(3),
            'checked_in_at' => now()->subDays(2),
            'checked_out_at' => now(),
        ]);
    }

    public function cancelled(): static
    {
        return $this->state(fn () => [
            'status' => ReservationStatus::Cancelled,
            'cancelled_at' => now(),
            'cancellation_reason' => 'Dibatalkan oleh tamu',
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn () => [
            'status' => ReservationStatus::Expired,
            'expired_at' => now(),
        ]);
    }
}
