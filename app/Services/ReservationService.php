<?php

namespace App\Services;

use App\Enums\ReservationStatus;
use App\Enums\RoomStatus;
use App\Enums\UserRole;
use App\Exceptions\ApiException;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ReservationService
{
    public function __construct(
        private readonly DocumentNumberService $numbers,
        private readonly AuditLogger $audit,
        private readonly InvoiceService $invoices,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Reservation
    {
        return DB::transaction(function () use ($data, $actor): Reservation {
            $room = Room::query()->whereKey((int) $data['room_id'])->lockForUpdate()->first();

            if (! $room) {
                throw ApiException::unprocessable('ROOM_NOT_FOUND', 'Kamar yang dipilih tidak ditemukan.');
            }

            if ($room->status !== RoomStatus::Available) {
                throw ApiException::conflict(
                    'ROOM_UNAVAILABLE',
                    "Kamar {$room->number} sedang tidak dapat dipesan.",
                    ['room_id' => $room->id],
                );
            }

            $checkIn = Carbon::parse($data['check_in'])->startOfDay();
            $checkOut = Carbon::parse($data['check_out'])->startOfDay();
            $nights = (int) $checkIn->diffInDays($checkOut);

            if ($nights < 1) {
                throw ApiException::unprocessable(
                    'INVALID_STAY_RANGE',
                    'Tanggal check-out harus setelah tanggal check-in.',
                );
            }

            $guests = max(1, (int) ($data['guests'] ?? 1));

            if ($guests > $room->capacity) {
                throw ApiException::unprocessable(
                    'CAPACITY_EXCEEDED',
                    "Kamar ini maksimal untuk {$room->capacity} tamu.",
                    ['capacity' => $room->capacity, 'requested' => $guests],
                );
            }

            if ($this->hasOverlap($room->id, $checkIn, $checkOut)) {
                throw ApiException::conflict(
                    'ROOM_UNAVAILABLE',
                    'Kamar sudah dipesan pada rentang tanggal tersebut. Pilih kamar atau tanggal lain.',
                    [
                        'room_id' => $room->id,
                        'check_in' => $checkIn->toDateString(),
                        'check_out' => $checkOut->toDateString(),
                    ],
                );
            }

            $rate = $room->rate_per_night;
            $total = $nights * $rate;

            $isGuest = $actor->role === UserRole::Tamu;
            $guestName = $isGuest ? $actor->name : (string) ($data['guest_name'] ?? '');
            $guestEmail = $isGuest ? $actor->email : ($data['guest_email'] ?? null);
            $guestPhone = $data['guest_phone'] ?? ($isGuest ? $actor->phone : null);

            $linkedUser = $isGuest
                ? $actor
                : (filled($guestEmail) ? User::query()->where('email', $guestEmail)->first() : null);

            $reservation = Reservation::query()->create([
                'code' => $this->numbers->next('reservation'),
                'user_id' => $linkedUser?->id,
                'room_id' => $room->id,
                'guest_name' => $guestName,
                'guest_email' => $guestEmail,
                'guest_phone' => $guestPhone,
                'check_in' => $checkIn->toDateString(),
                'check_out' => $checkOut->toDateString(),
                'nights' => $nights,
                'guests' => $guests,
                'rate_per_night' => $rate,
                'total_amount' => $total,
                'status' => ReservationStatus::Pending,
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor->id,
                'hold_expires_at' => now()->addHours((int) config('integration.reservation_hold_hours', 24)),
                'version' => 1,
            ]);

            $this->audit->log(
                'reservation.created',
                "Reservasi {$reservation->code} dibuat untuk {$room->number} ({$nights} malam).",
                $reservation,
                [
                    'room_id' => $room->id,
                    'check_in' => $checkIn->toDateString(),
                    'check_out' => $checkOut->toDateString(),
                    'total_amount' => $total,
                ],
            );

            return $reservation->load(['room', 'user']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Reservation $reservation, array $data, User $actor): Reservation
    {
        return DB::transaction(function () use ($reservation, $data, $actor): Reservation {
            $fresh = Reservation::query()->whereKey($reservation->id)->lockForUpdate()->firstOrFail();
            $fresh->load('invoice');

            $this->assertVersion($fresh, isset($data['version']) ? (int) $data['version'] : null);

            if ($fresh->status !== ReservationStatus::Pending) {
                throw ApiException::conflict(
                    'RESERVATION_NOT_EDITABLE',
                    'Reservasi hanya dapat diubah saat statusnya masih menunggu pembayaran.',
                    ['status' => $fresh->status->value],
                );
            }

            $newRoomId = isset($data['room_id']) ? (int) $data['room_id'] : $fresh->room_id;
            $newCheckIn = isset($data['check_in'])
                ? Carbon::parse($data['check_in'])->startOfDay()
                : $fresh->check_in->copy()->startOfDay();
            $newCheckOut = isset($data['check_out'])
                ? Carbon::parse($data['check_out'])->startOfDay()
                : $fresh->check_out->copy()->startOfDay();

            $changesStay = $newRoomId !== $fresh->room_id
                || $newCheckIn->toDateString() !== $fresh->check_in->toDateString()
                || $newCheckOut->toDateString() !== $fresh->check_out->toDateString();

            if ($changesStay && $fresh->invoice !== null && $fresh->invoice->status->value !== 'CANCELLED') {
                throw ApiException::conflict(
                    'INVOICE_ALREADY_ISSUED',
                    'Tagihan untuk reservasi ini sudah diterbitkan. Batalkan reservasi lalu buat reservasi baru untuk mengubah kamar atau tanggal.',
                    ['invoice_id' => $fresh->invoice->number],
                );
            }

            $nights = (int) $newCheckIn->diffInDays($newCheckOut);

            if ($nights < 1) {
                throw ApiException::unprocessable(
                    'INVALID_STAY_RANGE',
                    'Tanggal check-out harus setelah tanggal check-in.',
                );
            }

            $room = $fresh->room;

            if ($changesStay) {
                $room = Room::query()->whereKey($newRoomId)->lockForUpdate()->first();

                if (! $room) {
                    throw ApiException::unprocessable('ROOM_NOT_FOUND', 'Kamar yang dipilih tidak ditemukan.');
                }

                if ($room->status !== RoomStatus::Available) {
                    throw ApiException::conflict(
                        'ROOM_UNAVAILABLE',
                        "Kamar {$room->number} sedang tidak dapat dipesan.",
                        ['room_id' => $room->id],
                    );
                }

                $guests = max(1, (int) ($data['guests'] ?? $fresh->guests ?? 1));

                if ($guests > $room->capacity) {
                    throw ApiException::unprocessable(
                        'CAPACITY_EXCEEDED',
                        "Kamar ini maksimal untuk {$room->capacity} tamu.",
                        ['capacity' => $room->capacity, 'requested' => $guests],
                    );
                }

                if ($this->hasOverlap($room->id, $newCheckIn, $newCheckOut, $fresh->id)) {
                    throw ApiException::conflict(
                        'ROOM_UNAVAILABLE',
                        'Kamar sudah dipesan pada rentang tanggal tersebut.',
                        [
                            'room_id' => $room->id,
                            'check_in' => $newCheckIn->toDateString(),
                            'check_out' => $newCheckOut->toDateString(),
                        ],
                    );
                }
            }

            $isGuest = $actor->role === UserRole::Tamu;

            $fresh->fill([
                'room_id' => $room->id,
                'guest_name' => $isGuest ? $actor->name : ($data['guest_name'] ?? $fresh->guest_name),
                'guest_email' => $isGuest ? $actor->email : ($data['guest_email'] ?? $fresh->guest_email),
                'guest_phone' => $data['guest_phone'] ?? $fresh->guest_phone,
                'check_in' => $newCheckIn->toDateString(),
                'check_out' => $newCheckOut->toDateString(),
                'nights' => $nights,
                'guests' => $guests,
                'rate_per_night' => $room->rate_per_night,
                'total_amount' => $nights * $room->rate_per_night,
                'notes' => array_key_exists('notes', $data) ? $data['notes'] : $fresh->notes,
            ]);
            $fresh->version = $fresh->version + 1;
            $fresh->save();

            $this->audit->log(
                'reservation.updated',
                "Reservasi {$fresh->code} diperbarui.",
                $fresh,
                ['changes_stay' => $changesStay, 'version' => $fresh->version],
            );

            return $fresh->fresh(['room', 'user', 'invoice.payments']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function transition(Reservation $reservation, string $to, array $data, User $actor): Reservation
    {
        $target = ReservationStatus::tryFrom($to);

        if (! in_array($target, [ReservationStatus::Cancelled, ReservationStatus::CheckedIn, ReservationStatus::CheckedOut], true)) {
            throw ApiException::conflict(
                'INVALID_STATUS_TRANSITION',
                'Status tersebut hanya dapat diubah oleh proses pembayaran atau sistem.',
                ['requested_status' => $to],
            );
        }

        return DB::transaction(function () use ($reservation, $target, $data, $actor): Reservation {
            $fresh = Reservation::query()->whereKey($reservation->id)->lockForUpdate()->firstOrFail();
            $fresh->load('invoice');

            $this->assertVersion($fresh, isset($data['version']) ? (int) $data['version'] : null);

            if ($target === ReservationStatus::Cancelled) {
                $this->cancelWithinTransaction($fresh, $data, $actor);
            } elseif ($target === ReservationStatus::CheckedIn) {
                $this->checkInWithinTransaction($fresh, $actor);
            } else {
                $this->checkOutWithinTransaction($fresh, $actor);
            }

            $fresh->version = $fresh->version + 1;
            $fresh->save();

            return $fresh->fresh(['room', 'user', 'invoice.payments']);
        });
    }

    public function cancel(Reservation $reservation, User $actor, ?string $reason = null, ?int $expectedVersion = null): Reservation
    {
        return $this->transition($reservation, ReservationStatus::Cancelled->value, [
            'version' => $expectedVersion,
            'reason' => $reason,
        ], $actor);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function cancelWithinTransaction(Reservation $fresh, array $data, User $actor): void
    {
        $isGuest = $actor->role === UserRole::Tamu;

        if (! in_array($fresh->status, [ReservationStatus::Pending, ReservationStatus::Confirmed], true)) {
            throw ApiException::conflict(
                'INVALID_STATUS_TRANSITION',
                "Reservasi berstatus {$fresh->status->label()} tidak dapat dibatalkan.",
                ['current_status' => $fresh->status->value],
            );
        }

        if ($isGuest && $fresh->status !== ReservationStatus::Pending) {
            throw ApiException::forbidden(
                'PAID_RESERVATION_REQUIRES_STAFF',
                'Reservasi yang sudah dikonfirmasi hanya dapat dibatalkan oleh staf hotel.',
            );
        }

        $invoice = $fresh->invoice;

        if ($invoice !== null && $invoice->status->value === 'PAID' && $isGuest) {
            throw ApiException::forbidden(
                'PAID_RESERVATION_REQUIRES_STAFF',
                'Reservasi yang sudah lunas hanya dapat dibatalkan oleh staf hotel.',
            );
        }

        if ($invoice !== null) {
            $this->invoices->cancelForReservation($fresh, $invoice, (string) ($data['reason'] ?? 'Reservasi dibatalkan'));
        }

        $fresh->fill([
            'status' => ReservationStatus::Cancelled,
            'cancelled_at' => now(),
            'cancellation_reason' => ($data['reason'] ?? null) ?: 'Dibatalkan oleh '.$actor->name,
        ]);

        $this->audit->log(
            'reservation.cancelled',
            "Reservasi {$fresh->code} dibatalkan.",
            $fresh,
            [
                'reason' => $fresh->cancellation_reason,
                'invoice_status' => $invoice?->fresh()?->status->value,
            ],
        );
    }

    private function checkInWithinTransaction(Reservation $fresh, User $actor): void
    {
        if ($fresh->status !== ReservationStatus::Confirmed) {
            throw ApiException::conflict(
                'INVALID_STATUS_TRANSITION',
                'Check-in hanya dapat dilakukan untuk reservasi yang sudah terkonfirmasi.',
                ['current_status' => $fresh->status->value],
            );
        }

        if ($fresh->invoice === null || $fresh->invoice->status->value !== 'PAID') {
            throw ApiException::conflict(
                'PAYMENT_REQUIRED',
                'Check-in memerlukan tagihan yang sudah lunas.',
                ['invoice_status' => $fresh->invoice?->status->value],
            );
        }

        if (today()->lt($fresh->check_in->copy()->startOfDay())) {
            throw ApiException::conflict(
                'CHECKIN_TOO_EARLY',
                'Tamu belum dapat check-in sebelum tanggal yang dipesan.',
                ['check_in' => $fresh->check_in->toDateString()],
            );
        }

        $fresh->fill([
            'status' => ReservationStatus::CheckedIn,
            'checked_in_at' => now(),
        ]);

        $this->audit->log(
            'reservation.checked_in',
            "Tamu {$fresh->guest_name} check-in di kamar {$fresh->room->number}.",
            $fresh,
            ['check_in' => $fresh->check_in->toDateString(), 'actor_role' => $actor->role->value],
        );
    }

    private function checkOutWithinTransaction(Reservation $fresh, User $actor): void
    {
        if ($fresh->status !== ReservationStatus::CheckedIn) {
            throw ApiException::conflict(
                'INVALID_STATUS_TRANSITION',
                'Check-out hanya dapat dilakukan untuk tamu yang sedang menginap.',
                ['current_status' => $fresh->status->value],
            );
        }

        $fresh->fill([
            'status' => ReservationStatus::CheckedOut,
            'checked_out_at' => now(),
        ]);

        $this->audit->log(
            'reservation.checked_out',
            "Tamu {$fresh->guest_name} check-out dari kamar {$fresh->room->number}.",
            $fresh,
            ['actor_role' => $actor->role->value],
        );
    }

    private function assertVersion(Reservation $reservation, ?int $version): void
    {
        if ($version === null) {
            return;
        }

        if ($version !== $reservation->version) {
            throw ApiException::conflict(
                'STALE_RESERVATION',
                'Data reservasi sudah diperbarui oleh proses lain. Muat ulang data sebelum mencoba lagi.',
                [
                    'current_version' => $reservation->version,
                    'received_version' => $version,
                ],
            );
        }
    }

    public function hasOverlap(int $roomId, CarbonInterface $checkIn, CarbonInterface $checkOut, ?int $ignoreReservationId = null): bool
    {
        return Reservation::query()
            ->where('room_id', $roomId)
            ->overlapping($checkIn, $checkOut)
            ->when($ignoreReservationId !== null, fn ($query) => $query->whereKeyNot($ignoreReservationId))
            ->exists();
    }
}
