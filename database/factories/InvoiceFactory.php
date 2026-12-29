<?php

namespace Database\Factories;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\Reservation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Invoice>
 */
class InvoiceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'number' => 'INV-'.now()->year.'-'.fake()->unique()->numerify('#####'),
            'reservation_id' => Reservation::factory(),
            'reservation_code' => 'RSV-DUMMY',
            'guest_name' => fake()->name(),
            'guest_email' => fake()->safeEmail(),
            'room_type' => 'STANDARD',
            'check_in' => now()->addDay()->toDateString(),
            'check_out' => now()->addDays(3)->toDateString(),
            'nights' => 2,
            'rate_per_night' => 450000,
            'subtotal' => 900000,
            'tax_amount' => 0,
            'total_amount' => 900000,
            'amount_paid' => 0,
            'status' => InvoiceStatus::Unpaid,
            'due_date' => now()->addHours(24),
            'notes' => null,
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (Invoice $invoice): void {
            if ($invoice->reservation_id && $invoice->reservation_code === 'RSV-DUMMY') {
                $reservation = Reservation::query()->with('room')->find($invoice->reservation_id);

                if ($reservation) {
                    $this->fillFromReservation($invoice, $reservation);
                }
            }
        });
    }

    public function forReservation(Reservation $reservation): static
    {
        $reservation->loadMissing('room');

        return $this->state(fn () => [
            'reservation_id' => $reservation->id,
            'reservation_code' => $reservation->code,
            'guest_name' => $reservation->guest_name,
            'guest_email' => $reservation->guest_email,
            'room_type' => $reservation->room->type->value,
            'check_in' => $reservation->check_in->toDateString(),
            'check_out' => $reservation->check_out->toDateString(),
            'nights' => $reservation->nights,
            'rate_per_night' => $reservation->rate_per_night,
            'subtotal' => $reservation->total_amount,
            'tax_amount' => 0,
            'total_amount' => $reservation->total_amount,
            'amount_paid' => 0,
        ]);
    }

    public function paid(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => InvoiceStatus::Paid,
            'amount_paid' => $attributes['total_amount'] ?? 900000,
            'paid_at' => now(),
        ]);
    }

    public function failed(): static
    {
        return $this->state(fn () => [
            'status' => InvoiceStatus::Failed,
            'failed_at' => now(),
            'last_failure_reason' => 'INSUFFICIENT_FUNDS',
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn () => [
            'status' => InvoiceStatus::Expired,
            'expired_at' => now(),
            'due_date' => now()->subHour(),
        ]);
    }

    public function cancelled(): static
    {
        return $this->state(fn () => [
            'status' => InvoiceStatus::Cancelled,
            'last_failure_reason' => 'Reservasi dibatalkan',
        ]);
    }

    private function fillFromReservation(Invoice $invoice, Reservation $reservation): void
    {
        $invoice->fill([
            'reservation_code' => $reservation->code,
            'guest_name' => $reservation->guest_name,
            'guest_email' => $reservation->guest_email,
            'room_type' => $reservation->room->type->value,
            'check_in' => $reservation->check_in->toDateString(),
            'check_out' => $reservation->check_out->toDateString(),
            'nights' => $reservation->nights,
            'rate_per_night' => $reservation->rate_per_night,
            'subtotal' => $reservation->total_amount,
            'tax_amount' => 0,
            'total_amount' => $reservation->total_amount,
        ]);

        if ($invoice->status === InvoiceStatus::Paid) {
            $invoice->amount_paid = $reservation->total_amount;
        }
    }
}
