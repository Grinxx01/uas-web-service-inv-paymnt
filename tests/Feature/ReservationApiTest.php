<?php

use App\Enums\ReservationStatus;
use App\Models\Invoice;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

it('creates a reservation with server-side totals and hold expiry', function () {
    $guest = User::factory()->tamu()->create();
    $room = Room::factory()->priced(675000)->create(['capacity' => 3]);
    Sanctum::actingAs($guest);

    $response = $this->postJson('/api/v1/reservations', [
        'room_id' => $room->id,
        'check_in' => now()->addDays(3)->toDateString(),
        'check_out' => now()->addDays(6)->toDateString(),
        'guests' => 2,
        'notes' => 'Kamar tenang',
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.status', 'PENDING')
        ->assertJsonPath('data.nights', 3)
        ->assertJsonPath('data.guests', 2)
        ->assertJsonPath('data.rate_per_night', 675000)
        ->assertJsonPath('data.total_amount', 2025000)
        ->assertJsonPath('data.guest_name', $guest->name)
        ->assertJsonPath('data.user_id', $guest->id);

    expect($response->json('data.hold_expires_at'))->not->toBeNull();
    expect($response->json('data.version'))->toBe(1);
});

it('validates stay range, capacity and overlapping room bookings', function () {
    $guest = User::factory()->tamu()->create();
    $room = Room::factory()->priced(450000)->create(['capacity' => 2]);
    Sanctum::actingAs($guest);

    $checkIn = now()->addDays(5)->toDateString();
    $checkOut = now()->addDays(7)->toDateString();

    $this->postJson('/api/v1/reservations', [
        'room_id' => $room->id,
        'check_in' => $checkIn,
        'check_out' => $checkIn,
    ])->assertStatus(422)->assertJsonPath('error', 'VALIDATION_ERROR');

    $this->postJson('/api/v1/reservations', [
        'room_id' => $room->id,
        'check_in' => $checkIn,
        'check_out' => $checkOut,
        'guests' => 5,
    ])->assertStatus(422)->assertJsonPath('error', 'CAPACITY_EXCEEDED');

    $this->postJson('/api/v1/reservations', [
        'room_id' => $room->id,
        'check_in' => $checkIn,
        'check_out' => $checkOut,
        'guests' => 2,
    ])->assertCreated();

    $this->postJson('/api/v1/reservations', [
        'room_id' => $room->id,
        'check_in' => $checkIn,
        'check_out' => $checkOut,
        'guests' => 1,
    ])->assertStatus(409)->assertJsonPath('error', 'ROOM_UNAVAILABLE');
});

it('enforces ownership isolation for guest reservations', function () {
    $owner = User::factory()->tamu()->create();
    $other = User::factory()->tamu()->create();
    $reservation = Reservation::factory()->forUser($owner)->create();

    Sanctum::actingAs($owner);
    $this->getJson("/api/v1/reservations/{$reservation->code}")->assertOk();
    $this->getJson('/api/v1/reservations')->assertOk()->assertJsonCount(1, 'data');

    Sanctum::actingAs($other);
    $this->getJson("/api/v1/reservations/{$reservation->code}")->assertForbidden();
    $this->getJson('/api/v1/reservations')->assertOk()->assertJsonCount(0, 'data');
    $this->putJson("/api/v1/reservations/{$reservation->code}", ['notes' => 'x'])->assertForbidden();

    $staff = User::factory()->frontDesk()->create();
    Sanctum::actingAs($staff);
    $this->getJson("/api/v1/reservations/{$reservation->code}")->assertOk();
    $this->getJson('/api/v1/reservations')->assertOk()->assertJsonCount(1, 'data');
});

it('rejects stale optimistic versions when updating a reservation', function () {
    $owner = User::factory()->tamu()->create();
    $roomA = Room::factory()->priced(450000)->create(['capacity' => 2]);
    $roomB = Room::factory()->priced(675000)->create(['capacity' => 2]);
    $reservation = Reservation::factory()->forUser($owner)->forRoom($roomA)->create([
        'check_in' => now()->addDays(10)->toDateString(),
        'check_out' => now()->addDays(12)->toDateString(),
        'version' => 1,
    ]);

    Sanctum::actingAs($owner);

    $this->putJson("/api/v1/reservations/{$reservation->code}", [
        'room_id' => $roomB->id,
        'version' => 1,
    ])->assertOk()
        ->assertJsonPath('data.version', 2)
        ->assertJsonPath('data.rate_per_night', 675000)
        ->assertJsonPath('data.total_amount', 1350000);

    $this->putJson("/api/v1/reservations/{$reservation->code}", [
        'room_id' => $roomA->id,
        'version' => 1,
    ])->assertStatus(409)->assertJsonPath('error', 'STALE_RESERVATION');
});

it('lets staff check in and check out confirmed reservations only', function () {
    $staff = User::factory()->adminReservasi()->create();
    $reservation = Reservation::factory()->confirmed()->create([
        'check_in' => now()->toDateString(),
        'check_out' => now()->addDays(2)->toDateString(),
        'nights' => 2,
        'rate_per_night' => 450000,
        'total_amount' => 900000,
    ]);
    Invoice::factory()->forReservation($reservation)->paid()->create();
    Sanctum::actingAs($staff);

    $this->postJson("/api/v1/reservations/{$reservation->code}/transition", [
        'status' => 'CHECKED_IN',
        'version' => $reservation->version,
    ])->assertOk()->assertJsonPath('data.status', 'CHECKED_IN');

    expect($reservation->fresh()->checked_in_at)->not->toBeNull();

    $version = $reservation->fresh()->version;

    $this->postJson("/api/v1/reservations/{$reservation->code}/transition", [
        'status' => 'CHECKED_OUT',
        'version' => $version,
    ])->assertOk()->assertJsonPath('data.status', 'CHECKED_OUT');

    $this->postJson("/api/v1/reservations/{$reservation->code}/transition", [
        'status' => 'CHECKED_IN',
        'version' => $version + 1,
    ])->assertStatus(409);
});

it('cancels a pending reservation and frees the room dates', function () {
    $guest = User::factory()->tamu()->create();
    $room = Room::factory()->priced(450000)->create();
    $checkIn = now()->addDays(14)->toDateString();
    $checkOut = now()->addDays(16)->toDateString();

    Sanctum::actingAs($guest);
    $created = $this->postJson('/api/v1/reservations', [
        'room_id' => $room->id,
        'check_in' => $checkIn,
        'check_out' => $checkOut,
    ])->assertCreated();

    $code = $created->json('data.code');

    $this->postJson("/api/v1/reservations/{$code}/transition", [
        'status' => 'CANCELLED',
        'reason' => 'Berubah rencana',
        'version' => 1,
    ])->assertOk()
        ->assertJsonPath('data.status', 'CANCELLED')
        ->assertJsonPath('data.cancellation_reason', 'Berubah rencana');

    expect(Reservation::where('code', $code)->first()->status)->toBe(ReservationStatus::Cancelled);

    $this->postJson('/api/v1/reservations', [
        'room_id' => $room->id,
        'check_in' => $checkIn,
        'check_out' => $checkOut,
    ])->assertCreated();
});

it('prevents tamu from staff-only transitions', function () {
    $guest = User::factory()->tamu()->create();
    $reservation = Reservation::factory()->forUser($guest)->confirmed()->create();
    Sanctum::actingAs($guest);

    $this->postJson("/api/v1/reservations/{$reservation->code}/transition", [
        'status' => 'CHECKED_IN',
        'version' => $reservation->version,
    ])->assertForbidden();
});
