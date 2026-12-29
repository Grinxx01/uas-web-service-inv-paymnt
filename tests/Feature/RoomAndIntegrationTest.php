<?php

use App\Enums\ReservationStatus;
use App\Models\AuditLog;
use App\Models\IntegrationLog;
use App\Models\Invoice;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

function roomPayload(array $overrides = []): array
{
    return array_merge([
        'number' => '701',
        'name' => 'Cendana 701',
        'type' => 'DELUXE',
        'capacity' => 2,
        'rate_per_night' => 675000,
        'description' => 'Kamar menghadap taman.',
        'amenities' => ['Wi-Fi', 'AC', 'TV'],
        'image_variant' => 'deluxe',
        'status' => 'AVAILABLE',
        'floor' => 7,
    ], $overrides);
}

it('exposes public health, meta and room catalogue endpoints', function () {
    Room::factory()->priced(450000)->create(['capacity' => 2, 'type' => 'STANDARD']);
    Room::factory()->maintenance()->create();

    $this->getJson('/api/v1/health')
        ->assertOk()
        ->assertJsonPath('data.status', 'ok')
        ->assertJsonPath('data.database', 'connected');

    $meta = $this->getJson('/api/v1/meta')->assertOk();
    expect($meta->json('data.timezone'))->toBe('Asia/Makassar')
        ->and(collect($meta->json('data.reservation_statuses'))->pluck('value'))->toContain('PENDING', 'CHECKED_OUT')
        ->and(collect($meta->json('data.invoice_statuses'))->pluck('value'))->toContain('UNPAID', 'PAID', 'EXPIRED')
        ->and(collect($meta->json('data.payment_statuses'))->pluck('value'))->toContain('PENDING', 'PAID', 'FAILED')
        ->and($meta->json('data.demo_mode'))->toBeTrue();

    $this->getJson('/api/v1/rooms')->assertOk()->assertJsonCount(2, 'data');
    $this->getJson('/api/v1/rooms?bookable=1')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/rooms?status=MAINTENANCE')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/rooms?type=STANDARD&search=Cendana')->assertOk();

    $room = Room::first();
    $this->getJson("/api/v1/rooms/{$room->id}")->assertOk()
        ->assertJsonPath('data.id', $room->id)
        ->assertJsonPath('data.rate_per_night', $room->rate_per_night);
});

it('allows only reservation staff to manage rooms and validates input', function () {
    $tamu = User::factory()->tamu()->create();
    $frontDesk = User::factory()->frontDesk()->create();

    Sanctum::actingAs($tamu);
    $this->postJson('/api/v1/rooms', roomPayload())->assertForbidden();

    Sanctum::actingAs($frontDesk);
    $this->postJson('/api/v1/rooms', roomPayload(['capacity' => 99, 'type' => 'INVALID']))
        ->assertStatus(422)
        ->assertJsonPath('error', 'VALIDATION_ERROR');

    $created = $this->postJson('/api/v1/rooms', roomPayload())->assertCreated()
        ->assertJsonPath('data.number', '701')
        ->assertJsonPath('data.type_label', 'Deluxe');
    $roomId = $created->json('data.id');

    $this->postJson('/api/v1/rooms', roomPayload())->assertStatus(422);

    $this->putJson("/api/v1/rooms/{$roomId}", roomPayload(['rate_per_night' => 700000, 'status' => 'MAINTENANCE']))
        ->assertOk()->assertJsonPath('data.rate_per_night', 700000)->assertJsonPath('data.status', 'MAINTENANCE');

    $this->patchJson("/api/v1/rooms/{$roomId}", ['name' => 'Cendana 701 Baru'])
        ->assertOk()->assertJsonPath('data.name', 'Cendana 701 Baru');

    expect(AuditLog::where('action', 'room.created')->exists())->toBeTrue()
        ->and(AuditLog::where('action', 'room.updated')->exists())->toBeTrue();
});

it('deactivates rooms with reservation history and blocks deleting rooms in active use', function () {
    $staff = User::factory()->adminReservasi()->create();
    $room = Room::factory()->priced(450000)->create();
    $freshRoom = Room::factory()->priced(450000)->create();

    // Unused room can be hard deleted.
    Sanctum::actingAs($staff);
    $this->deleteJson("/api/v1/rooms/{$freshRoom->id}")->assertOk();
    expect(Room::find($freshRoom->id))->toBeNull();

    // Active reservation blocks deleting.
    $reservation = Reservation::factory()->forRoom($room)->create([
        'status' => ReservationStatus::Pending,
        'check_in' => now()->addDays(2)->toDateString(),
        'check_out' => now()->addDays(4)->toDateString(),
    ]);
    $this->deleteJson("/api/v1/rooms/{$room->id}")
        ->assertStatus(409)->assertJsonPath('error', 'ROOM_IN_USE');

    // Completed history keeps room row but marks it INACTIVE.
    $reservation->update(['status' => ReservationStatus::CheckedOut]);
    $this->deleteJson("/api/v1/rooms/{$room->id}")
        ->assertOk()->assertJsonPath('data.id', $room->id)->assertJsonPath('data.status', 'INACTIVE');
    expect(Room::find($room->id))->not->toBeNull();

    $this->postJson('/api/v1/reservations', [
        'room_id' => $room->id,
        'check_in' => now()->addDays(2)->toDateString(),
        'check_out' => now()->addDays(4)->toDateString(),
    ])->assertStatus(422);
});

it('guards integration logs and clients by role and filters logs', function () {
    $tamu = User::factory()->tamu()->create();
    $reservasi = User::factory()->adminReservasi()->create();
    $pembayaran = User::factory()->adminPembayaran()->create();
    $manajemen = User::factory()->manajemen()->create();

    IntegrationLog::create([
        'direction' => 'inbound',
        'system' => 'reservation-system',
        'method' => 'POST',
        'endpoint' => 'POST /api/v1/invoices',
        'response_status' => 201,
        'status' => 'success',
        'signature_valid' => true,
    ]);
    IntegrationLog::create([
        'direction' => 'inbound',
        'system' => 'payment-gateway',
        'method' => 'PUT',
        'endpoint' => 'PUT /api/v1/payments/PAY-1/status',
        'response_status' => 422,
        'status' => 'rejected',
        'error' => 'CALLBACK_AMOUNT_MISMATCH',
        'signature_valid' => true,
    ]);

    Sanctum::actingAs($tamu);
    $this->getJson('/api/v1/integration/logs')->assertForbidden();
    $this->getJson('/api/v1/integration/clients')->assertForbidden();

    // Admin Reservasi can view management reports (logs and clients) but cannot mutate clients.
    Sanctum::actingAs($reservasi);
    $this->getJson('/api/v1/integration/logs')->assertOk()->assertJsonCount(2, 'data');
    $this->getJson('/api/v1/integration/logs?status=rejected')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/integration/logs?direction=inbound&system=payment-gateway&search=PAY-1')
        ->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/integration/clients')->assertOk();
    $this->postJson('/api/v1/integration/clients', [
        'name' => 'Tidak Boleh', 'client_id' => 'nope', 'scopes' => ['invoices:read'],
    ])->assertForbidden();

    // Admin Pembayaran can manage clients.
    Sanctum::actingAs($pembayaran);
    $client = $this->postJson('/api/v1/integration/clients', [
        'name' => 'Sistem Reservasi Hotel',
        'client_id' => 'reservation-system',
        'scopes' => ['invoices:write', 'invoices:read'],
    ])->assertCreated();
    $clientId = $client->json('data.client.id');
    expect($client->json('data.client.has_signing_secret'))->toBeFalse()
        ->and($client->json('data.signing_secret'))->toBeNull();

    $updated = $this->putJson("/api/v1/integration/clients/{$clientId}", [
        'name' => 'Sistem Reservasi Hotel v2',
        'scopes' => ['invoices:write', 'invoices:read', 'reservations:read'],
        'allowed_ips' => ['10.0.0.1'],
    ])->assertOk();
    expect($updated->json('data.name'))->toBe('Sistem Reservasi Hotel v2')
        ->and($updated->json('data.allowed_ips'))->toBe(['10.0.0.1'])
        ->and($updated->json('data'))->not->toHaveKey('key_hash');

    $this->postJson("/api/v1/integration/clients/{$clientId}/revoke")->assertOk();
    $this->postJson("/api/v1/integration/clients/{$clientId}/revoke")
        ->assertStatus(409)->assertJsonPath('error', 'CLIENT_ALREADY_REVOKED');

    // Manajemen gets read-only report access.
    Sanctum::actingAs($manajemen);
    $this->getJson('/api/v1/integration/logs')->assertOk();
    $this->getJson('/api/v1/integration/clients')->assertOk();
    $this->postJson("/api/v1/integration/clients/{$clientId}/rotate")->assertForbidden();
});

it('returns dashboard summaries scoped to the authenticated role', function () {
    $guest = User::factory()->tamu()->create();
    $other = User::factory()->tamu()->create();
    $staff = User::factory()->frontDesk()->create();

    $mine = Reservation::factory()->forUser($guest)->create(['status' => ReservationStatus::Pending]);
    Reservation::factory()->forUser($other)->create(['status' => ReservationStatus::Pending]);
    Invoice::factory()->forReservation($mine)->create(['status' => 'UNPAID', 'total_amount' => 900000, 'amount_paid' => 0]);

    Sanctum::actingAs($guest);
    $own = $this->getJson('/api/v1/dashboard/summary')->assertOk();
    expect($own->json('data.metrics.reservations_total'))->toBe(1)
        ->and($own->json('data.metrics.invoices_total'))->toBe(1)
        ->and($own->json('data.metrics.outstanding_amount'))->toBe(900000)
        ->and($own->json('data.reservations_by_status.PENDING'))->toBe(1);

    Sanctum::actingAs($staff);
    $all = $this->getJson('/api/v1/dashboard/summary')->assertOk();
    expect($all->json('data.metrics.reservations_total'))->toBe(2)
        ->and($all->json('data.rooms'))->toHaveKeys(['total', 'available', 'maintenance', 'inactive'])
        ->and($all->json('data.revenue_by_month'))->toHaveCount(6)
        ->and($all->json('data.recent_reservations'))->toHaveCount(2);
});

it('lists audit logs for management roles and users directory for staff', function () {
    $guest = User::factory()->tamu()->create();
    $staff = User::factory()->adminReservasi()->create();
    $manajemen = User::factory()->manajemen()->create();
    AuditLog::create([
        'actor_type' => 'user',
        'actor_name' => $staff->name,
        'action' => 'reservation.created',
        'description' => 'Reservasi baru dibuat.',
    ]);

    Sanctum::actingAs($guest);
    $this->getJson('/api/v1/audit-logs')->assertForbidden();
    $this->getJson('/api/v1/users')->assertOk(); // directory endpoint is authenticated

    Sanctum::actingAs($staff);
    $this->getJson('/api/v1/audit-logs?action=reservation.created')->assertOk()->assertJsonCount(1, 'data');
    $users = $this->getJson('/api/v1/users?role=admin_reservasi')->assertOk();
    expect(collect($users->json('data'))->every(fn ($u) => $u['role'] === 'admin_reservasi'))->toBeTrue()
        ->and($users->json('meta.total'))->toBe(1);

    Sanctum::actingAs($manajemen);
    $this->getJson('/api/v1/audit-logs')->assertOk();
});
