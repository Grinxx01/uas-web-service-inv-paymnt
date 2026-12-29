<?php

use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentCallback;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\SystemClient;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\Sanctum;

/**
 * Send a raw JSON request with arbitrary headers (needed for HMAC signatures).
 */
function rawJsonCall($test, string $method, string $uri, array $payload, array $headers = [])
{
    $body = json_encode($payload);
    $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];

    foreach ($headers as $key => $value) {
        $server['HTTP_'.strtoupper(str_replace('-', '_', $key))] = $value;
    }

    return $test->call($method, $uri, [], [], [], $server, $body);
}

function signedRawCall($test, string $method, string $uri, array $payload, string $clientKey, array $extraHeaders = [], ?int $timestamp = null)
{
    $body = json_encode($payload);
    $headers = signedHeaders($clientKey, $body, $timestamp) + $extraHeaders;

    return rawJsonCall($test, $method, $uri, $payload, $headers);
}

function makeReservationWithInvoice(User $guest, int $rate = 450000, int $nights = 2): array
{
    $room = Room::factory()->priced($rate)->create(['capacity' => 2]);
    Sanctum::actingAs($guest);
    $created = test()->postJson('/api/v1/reservations', [
        'room_id' => $room->id,
        'check_in' => now()->addDays(5)->toDateString(),
        'check_out' => now()->addDays(5 + $nights)->toDateString(),
        'guests' => 2,
    ])->assertCreated();

    $code = $created->json('data.code');
    $invoice = test()->postJson("/api/v1/reservations/{$code}/invoice")->assertCreated();

    return [Reservation::where('code', $code)->firstOrFail(), Invoice::findOrFail($invoice->json('data.id'))];
}

it('completes the reservation -> invoice -> payment -> simulate -> confirmed flow', function () {
    seedSystemClients();
    $guest = User::factory()->tamu()->create();
    $admin = User::factory()->adminPembayaran()->create();

    [$reservation, $invoice] = makeReservationWithInvoice($guest, 450000, 2);

    expect($invoice->status)->toBe(InvoiceStatus::Unpaid)
        ->and($invoice->total_amount)->toBe(900000)
        ->and($invoice->created_by_client_id)->not->toBeNull();

    // Guest cannot pay a wrong amount.
    Sanctum::actingAs($guest);
    $this->postJson("/api/v1/invoices/{$invoice->id}/payments", [
        'amount' => 800000,
        'method' => 'QRIS',
    ])->assertStatus(422)->assertJsonPath('error', 'AMOUNT_MISMATCH');

    $this->postJson("/api/v1/invoices/{$invoice->id}/payments", [
        'amount' => 950000,
        'method' => 'QRIS',
    ])->assertStatus(422)->assertJsonPath('error', 'OVERPAYMENT');

    $payment = $this->withHeaders(['Idempotency-Key' => 'pay-key-001'])
        ->postJson("/api/v1/invoices/{$invoice->id}/payments", [
            'amount' => 900000,
            'method' => 'QRIS',
        ])->assertCreated()
        ->assertJsonPath('data.status', 'PENDING')
        ->assertJsonPath('data.amount', 900000);

    $paymentId = $payment->json('data.id');

    // Replaying the same Idempotency-Key returns the same transaction.
    $this->withHeaders(['Idempotency-Key' => 'pay-key-001'])
        ->postJson("/api/v1/invoices/{$invoice->id}/payments", [
            'amount' => 900000,
            'method' => 'QRIS',
        ])->assertOk()
        ->assertJsonPath('data.id', $paymentId)
        ->assertJsonPath('idempotent', true);

    // Another key while a pending payment is active is rejected.
    $this->withHeaders(['Idempotency-Key' => 'pay-key-002'])
        ->postJson("/api/v1/invoices/{$invoice->id}/payments", [
            'amount' => 900000,
            'method' => 'QRIS',
        ])->assertStatus(409)->assertJsonPath('error', 'PAYMENT_IN_PROGRESS');

    // Guest cannot simulate the gateway.
    $this->postJson("/api/v1/payments/{$paymentId}/simulate", ['outcome' => 'success'])->assertForbidden();

    Sanctum::actingAs($admin);
    $sim = $this->postJson("/api/v1/payments/{$paymentId}/simulate", ['outcome' => 'success']);

    $sim->assertOk()->assertJsonPath('data.payment.status', 'PAID');

    expect($reservation->fresh()->status)->toBe(ReservationStatus::Confirmed)
        ->and($invoice->fresh()->status)->toBe(InvoiceStatus::Paid)
        ->and($invoice->fresh()->amount_paid)->toBe(900000)
        ->and($invoice->fresh()->outstandingAmount())->toBe(0)
        ->and(Payment::find($paymentId)->status)->toBe(PaymentStatus::Paid);
});

it('enforces the invoice API ownership matrix and validates claimed amounts', function () {
    seedSystemClients();
    $guest = User::factory()->tamu()->create();
    $other = User::factory()->tamu()->create();
    $room = Room::factory()->priced(500000)->create();

    Sanctum::actingAs($guest);
    $code = $this->postJson('/api/v1/reservations', [
        'room_id' => $room->id,
        'check_in' => now()->addDays(3)->toDateString(),
        'check_out' => now()->addDays(5)->toDateString(),
    ])->assertCreated()->json('data.code');

    // Simulate a machine-to-machine request with no browser user session.
    Auth::forgetGuards();

    $payload = [
        'reservation_id' => $code,
        'total_amount' => 1000000,
        'nights' => 2,
        'rate_per_night' => 500000,
    ];

    // Missing credentials.
    rawJsonCall($this, 'POST', '/api/v1/invoices', $payload)
        ->assertStatus(401)->assertJsonPath('error', 'MISSING_API_KEY');

    // Wrong scope.
    rawJsonCall($this, 'POST', '/api/v1/invoices', $payload, systemAuthHeaders('gateway'))
        ->assertForbidden();

    // Claimed amount does not match server calculation.
    rawJsonCall($this, 'POST', '/api/v1/invoices', ['total_amount' => 999999] + $payload, systemAuthHeaders('reservation'))
        ->assertStatus(422)
        ->assertJsonPath('error', 'AMOUNT_MISMATCH')
        ->assertJsonPath('mismatches.total_amount.expected', 1000000);

    // Valid request creates invoice.
    $created = rawJsonCall($this, 'POST', '/api/v1/invoices', $payload, systemAuthHeaders('reservation') + ['Idempotency-Key' => 'inv-key-1'])
        ->assertCreated()
        ->assertJsonPath('created', true);

    $invoiceId = $created->json('data.id');

    // Idempotent replay.
    rawJsonCall($this, 'POST', '/api/v1/invoices', $payload, systemAuthHeaders('reservation') + ['Idempotency-Key' => 'inv-key-1'])
        ->assertOk()
        ->assertJsonPath('data.id', $invoiceId)
        ->assertJsonPath('idempotent', true);

    // Duplicate without idempotency key.
    rawJsonCall($this, 'POST', '/api/v1/invoices', $payload, systemAuthHeaders('reservation'))
        ->assertStatus(409)->assertJsonPath('error', 'DUPLICATE_INVOICE');

    // GET invoice: system client with scope works.
    rawJsonCall($this, 'GET', "/api/v1/invoices/{$invoiceId}", [], systemAuthHeaders('reservation'))
        ->assertOk()->assertJsonPath('data.total_amount', 1000000);

    // Gateway client lacks invoices:read.
    rawJsonCall($this, 'GET', "/api/v1/invoices/{$invoiceId}", [], systemAuthHeaders('gateway'))
        ->assertForbidden();

    // Owner can view; other tamu cannot.
    Sanctum::actingAs($guest);
    $this->getJson("/api/v1/invoices/{$invoiceId}")->assertOk();

    Sanctum::actingAs($other);
    $this->getJson("/api/v1/invoices/{$invoiceId}")->assertForbidden();
});

it('verifies gateway callback signatures, timestamp, amount and idempotent replay', function () {
    seedSystemClients();
    $guest = User::factory()->tamu()->create();

    [$reservation, $invoice] = makeReservationWithInvoice($guest, 450000, 2);

    Sanctum::actingAs($guest);
    $paymentId = $this->withHeaders(['Idempotency-Key' => 'cb-pay-1'])
        ->postJson("/api/v1/invoices/{$invoice->id}/payments", [
            'amount' => 900000,
            'method' => 'VIRTUAL_ACCOUNT',
        ])->assertCreated()->json('data.id');

    $payment = Payment::findOrFail($paymentId);
    $uri = "/api/v1/payments/{$payment->number}/status";
    $callback = [
        'event_id' => 'evt-001',
        'status' => 'PAID',
        'amount' => 900000,
        'paid_at' => now()->toIso8601String(),
        'reference' => 'VA-123',
    ];

    // Missing signature headers.
    rawJsonCall($this, 'PUT', $uri, $callback, systemAuthHeaders('gateway'))
        ->assertStatus(401)->assertJsonPath('error', 'MISSING_SIGNATURE');

    // Wrong signature.
    rawJsonCall($this, 'PUT', $uri, $callback, systemAuthHeaders('gateway') + [
        'X-Timestamp' => (string) now()->timestamp,
        'X-Signature' => str_repeat('a', 64),
    ])->assertStatus(401)->assertJsonPath('error', 'INVALID_SIGNATURE');

    // Stale timestamp.
    signedRawCall($this, 'PUT', $uri, $callback, 'gateway', [], now()->subMinutes(20)->timestamp)
        ->assertStatus(401)->assertJsonPath('error', 'STALE_TIMESTAMP');

    // Valid signature but wrong amount is recorded as rejected.
    signedRawCall($this, 'PUT', $uri, ['event_id' => 'evt-wrong', 'amount' => 123] + $callback, 'gateway')
        ->assertStatus(422)->assertJsonPath('error', 'CALLBACK_AMOUNT_MISMATCH');

    expect(PaymentCallback::where('event_id', 'evt-wrong')->where('outcome', 'rejected')->exists())->toBeTrue();

    // A rejected event id cannot later be replayed as valid.
    signedRawCall($this, 'PUT', $uri, ['event_id' => 'evt-wrong'] + $callback, 'gateway')
        ->assertStatus(409)->assertJsonPath('error', 'EVENT_ALREADY_REJECTED');
    expect($payment->fresh()->status)->toBe(PaymentStatus::Pending);

    // Valid callback.
    signedRawCall($this, 'PUT', $uri, $callback, 'gateway')
        ->assertOk()
        ->assertJsonPath('idempotent', false)
        ->assertJsonPath('data.payment.status', 'PAID');

    expect($payment->fresh()->status)->toBe(PaymentStatus::Paid)
        ->and($invoice->fresh()->status)->toBe(InvoiceStatus::Paid)
        ->and($reservation->fresh()->status)->toBe(ReservationStatus::Confirmed);

    // Replaying the same event id returns idempotent success.
    signedRawCall($this, 'PUT', $uri, $callback, 'gateway')
        ->assertOk()
        ->assertJsonPath('idempotent', true);

    // The same event id cannot be reused for another payment.
    [$reservation2, $invoice2] = makeReservationWithInvoice($guest, 450000, 1);
    Sanctum::actingAs($guest);
    $payment2Id = $this->withHeaders(['Idempotency-Key' => 'cb-pay-2'])
        ->postJson("/api/v1/invoices/{$invoice2->id}/payments", [
            'amount' => 450000,
            'method' => 'QRIS',
        ])->assertCreated()->json('data.id');
    $payment2 = Payment::findOrFail($payment2Id);

    signedRawCall($this, 'PUT', "/api/v1/payments/{$payment2->number}/status", $callback, 'gateway')
        ->assertStatus(409)->assertJsonPath('error', 'EVENT_ID_CONFLICT');
});

it('handles callback sandbox tests for signature and amount tampering', function () {
    seedSystemClients();
    $guest = User::factory()->tamu()->create();
    $admin = User::factory()->adminPembayaran()->create();

    [, $invoice] = makeReservationWithInvoice($guest, 450000, 2);
    Sanctum::actingAs($guest);
    $paymentId = $this->withHeaders(['Idempotency-Key' => 'sb-pay-1'])
        ->postJson("/api/v1/invoices/{$invoice->id}/payments", ['amount' => 900000, 'method' => 'QRIS'])
        ->assertCreated()->json('data.id');

    // Non-admin cannot use sandbox.
    $this->postJson("/api/v1/payments/{$paymentId}/callback-sandbox", [
        'status' => 'PAID', 'valid_signature' => true,
    ])->assertForbidden();

    Sanctum::actingAs($admin);

    $this->postJson("/api/v1/payments/{$paymentId}/callback-sandbox", [
        'status' => 'PAID', 'valid_signature' => false, 'amount' => 900000,
    ])->assertOk()->assertJsonPath('data.sandbox.http_status', 401)
        ->assertJsonPath('data.sandbox.error', 'INVALID_SIGNATURE');

    $this->postJson("/api/v1/payments/{$paymentId}/callback-sandbox", [
        'status' => 'PAID', 'valid_signature' => true, 'amount' => 1,
    ])->assertOk()->assertJsonPath('data.sandbox.http_status', 422)
        ->assertJsonPath('data.sandbox.error', 'CALLBACK_AMOUNT_MISMATCH');

    expect(Payment::find($paymentId)->status)->toBe(PaymentStatus::Pending);

    $this->postJson("/api/v1/payments/{$paymentId}/callback-sandbox", [
        'status' => 'PAID', 'valid_signature' => true, 'amount' => 900000,
    ])->assertOk()->assertJsonPath('data.sandbox.http_status', 200);

    expect(Payment::find($paymentId)->status)->toBe(PaymentStatus::Paid)
        ->and($invoice->fresh()->status)->toBe(InvoiceStatus::Paid);
});

it('accepts signed payment notifications on reservations and enforces amount validation', function () {
    seedSystemClients();
    $guest = User::factory()->tamu()->create();
    $reservation = Reservation::factory()->forUser($guest)->create([
        'status' => ReservationStatus::Pending,
        'check_in' => now()->addDays(2)->toDateString(),
        'check_out' => now()->addDays(4)->toDateString(),
        'nights' => 2,
        'rate_per_night' => 450000,
        'total_amount' => 900000,
    ]);
    $invoice = Invoice::factory()->forReservation($reservation)->paid()->create();
    $payment = Payment::factory()->forInvoice($invoice)->paid()->create();

    $payload = [
        'event_id' => 'ntf-001',
        'invoice_number' => $invoice->number,
        'payment_number' => $payment->number,
        'status' => 'PAID',
        'amount' => 900000,
    ];
    $uri = "/api/v1/reservations/{$reservation->code}/payment-notifications";

    rawJsonCall($this, 'POST', $uri, $payload, systemAuthHeaders('payment-inbound'))
        ->assertStatus(401)->assertJsonPath('error', 'MISSING_SIGNATURE');

    rawJsonCall($this, 'POST', $uri, $payload, systemAuthHeaders('gateway'))
        ->assertForbidden();

    signedRawCall($this, 'POST', $uri, ['amount' => 1000] + $payload, 'payment-inbound', [], null)
        ->assertStatus(422)->assertJsonPath('error', 'NOTIFICATION_AMOUNT_MISMATCH');

    signedRawCall($this, 'POST', $uri, $payload, 'payment-inbound')
        ->assertOk()
        ->assertJsonPath('idempotent', false)
        ->assertJsonPath('data.status', 'CONFIRMED');

    signedRawCall($this, 'POST', $uri, $payload, 'payment-inbound')
        ->assertOk()
        ->assertJsonPath('idempotent', true);
});

it('runs reconciliation in report and repair modes with proper authorization', function () {
    seedSystemClients();
    $guest = User::factory()->tamu()->create();
    $reservation = Reservation::factory()->forUser($guest)->create([
        'status' => ReservationStatus::Pending,
        'check_in' => now()->addDay()->toDateString(),
        'check_out' => now()->addDays(3)->toDateString(),
        'nights' => 2,
        'rate_per_night' => 450000,
        'total_amount' => 900000,
    ]);
    $invoice = Invoice::factory()->forReservation($reservation)->paid()->create();
    Payment::factory()->forInvoice($invoice)->paid()->create();

    $manajemen = User::factory()->manajemen()->create();
    $budi = User::factory()->adminPembayaran()->create();

    // Manajemen can run reports but not repairs.
    Sanctum::actingAs($manajemen);
    $report = $this->postJson('/api/v1/reconciliation', ['repair' => false])
        ->assertCreated();

    expect($report->json('data.summary.discrepancies'))->toBeGreaterThan(0);
    expect($report->json('data.summary.unresolved'))->toBeGreaterThan(0);
    expect(collect($report->json('data.discrepancies'))->pluck('code'))->toContain('RESERVATION_NOT_SYNCED');
    expect($reservation->fresh()->status)->toBe(ReservationStatus::Pending);

    $this->postJson('/api/v1/reconciliation', ['repair' => true])->assertForbidden();

    // Admin Pembayaran can repair.
    Sanctum::actingAs($budi);
    $repair = $this->postJson('/api/v1/reconciliation', ['repair' => true])->assertCreated();

    expect($repair->json('data.summary.repaired'))->toBeGreaterThan(0);
    expect($repair->json('data.summary.unresolved'))->toBe(0);
    expect($reservation->fresh()->status)->toBe(ReservationStatus::Confirmed);

    // History endpoints.
    $runId = $repair->json('data.id');
    $this->getJson('/api/v1/reconciliation')->assertOk();
    $this->getJson("/api/v1/reconciliation/{$runId}")->assertOk()->assertJsonPath('data.id', $runId);
});

it('expires overdue invoices, reservations and stale pending payments via command', function () {
    seedSystemClients();
    $guest = User::factory()->tamu()->create();
    $reservation = Reservation::factory()->forUser($guest)->create(['status' => ReservationStatus::Pending]);
    $invoice = Invoice::factory()->forReservation($reservation)->create([
        'status' => InvoiceStatus::Unpaid,
        'due_date' => now()->subHours(2),
    ]);
    $payment = Payment::factory()->forInvoice($invoice)->create([
        'status' => PaymentStatus::Pending,
        'created_at' => now()->subMinutes(60),
        'updated_at' => now()->subMinutes(60),
    ]);

    Artisan::call('invoices:expire');

    expect($invoice->fresh()->status)->toBe(InvoiceStatus::Expired)
        ->and($reservation->fresh()->status)->toBe(ReservationStatus::Expired)
        ->and($payment->fresh()->status)->toBe(PaymentStatus::Failed);
});

it('allows only payment admins to manage system clients and secrets', function () {
    seedSystemClients();
    $admin = User::factory()->adminPembayaran()->create();
    $guest = User::factory()->tamu()->create();

    Sanctum::actingAs($guest);
    $this->postJson('/api/v1/integration/clients', [
        'name' => 'Klien Liar',
        'client_id' => 'klien-liar',
        'scopes' => ['invoices:read'],
    ])->assertForbidden();

    Sanctum::actingAs($admin);
    $created = $this->postJson('/api/v1/integration/clients', [
        'name' => 'Klien OTA',
        'client_id' => 'ota-partner',
        'scopes' => ['invoices:read', 'payments:callback'],
        'allowed_ips' => ['127.0.0.1'],
    ])->assertCreated();

    expect($created->json('data.api_key'))->toBeString()->toStartWith('arsk_');
    expect($created->json('data.signing_secret'))->toBeString()->toStartWith('whsec_');
    $clientId = $created->json('data.client.id');
    $client = SystemClient::findOrFail($clientId);
    expect($client->key_hash)->not->toBe($created->json('data.api_key'));

    // Listing hides secrets and hashes.
    $list = $this->getJson('/api/v1/integration/clients')->assertOk();
    expect(json_encode($list->json('data')))->not->toContain($created->json('data.api_key'));
    expect(json_encode($list->json('data')))->not->toContain('key_hash');

    // Rotate returns fresh credentials; old key is rejected.
    $oldKey = $created->json('data.api_key');
    $rotated = $this->postJson("/api/v1/integration/clients/{$clientId}/rotate")->assertOk();
    $newKey = $rotated->json('data.api_key');
    expect($newKey)->not->toBe($oldKey);

    rawJsonCall($this, 'POST', '/api/v1/invoices', [
        'reservation_id' => 'x', 'total_amount' => 1,
    ], ['X-Client-Id' => 'ota-partner', 'X-API-Key' => $oldKey])
        ->assertStatus(401);

    // Revoke disables the client.
    $this->postJson("/api/v1/integration/clients/{$clientId}/revoke")->assertOk();
    expect($client->fresh()->is_active)->toBeFalse();

    rawJsonCall($this, 'POST', '/api/v1/invoices', [
        'reservation_id' => 'x', 'total_amount' => 1,
    ], ['X-Client-Id' => 'ota-partner', 'X-API-Key' => $newKey])
        ->assertStatus(401);
});
