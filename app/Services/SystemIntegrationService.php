<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\IntegrationLog;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\SystemClient;
use App\Models\User;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class SystemIntegrationService
{
    public function __construct(
        private readonly InvoiceService $invoices,
        private readonly PaymentCallbackService $paymentCallbacks,
        private readonly ReservationNotificationService $reservationNotifications,
        private readonly SignatureService $signatures,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Reservation System -> Payment System: request an invoice.
     *
     * @return array{invoice: Invoice, created: bool, log: IntegrationLog}
     */
    public function requestInvoice(Reservation $reservation, ?string $idempotencyKey = null): array
    {
        $client = $this->client('reservation-system');
        $idempotencyKey ??= 'reservation:'.$reservation->code.':invoice';
        $reservation->loadMissing('room');

        $payload = [
            'reservation_id' => $reservation->code,
            'guest_name' => $reservation->guest_name,
            'guest_email' => $reservation->guest_email,
            'room_type' => $reservation->room->type->value,
            'check_in' => $reservation->check_in->toDateString(),
            'check_out' => $reservation->check_out->toDateString(),
            'nights' => $reservation->nights,
            'rate_per_night' => $reservation->rate_per_night,
            'total_amount' => $reservation->total_amount,
        ];

        $started = hrtime(true);

        if (config('integration.driver', 'local') === 'http') {
            $apiKey = (string) config('integration.clients.reservation.key');
            $this->ensureHttpKey($apiKey, 'reservation-system');

            $response = $this->sendHttp(
                'post',
                rtrim((string) config('integration.payment_base_url'), '/').'/invoices',
                [
                    'Accept' => 'application/json',
                    'Content-Type' => 'application/json',
                    'X-Client-Id' => $client->client_id,
                    'X-API-Key' => $apiKey,
                    'Idempotency-Key' => $idempotencyKey,
                ],
                json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            );

            $duration = $this->elapsedMs($started);
            $json = $response->json();
            $status = $response->status();

            $log = $this->logIntegration([
                'direction' => 'inbound',
                'system' => $client->client_id,
                'method' => 'POST',
                'endpoint' => '/api/v1/invoices',
                'request_headers' => [
                    'client_id' => $client->client_id,
                    'idempotency_key' => $idempotencyKey,
                ],
                'request_body' => $payload,
                'response_status' => $status,
                'response_body' => is_array($json) ? $this->sanitizeResponse($json) : null,
                'signature_valid' => null,
                'status' => $response->successful() ? 'success' : 'rejected',
                'error' => $response->successful() ? null : ($json['error'] ?? 'HTTP_'.$status),
                'duration_ms' => $duration,
                'correlation_id' => (string) Str::uuid(),
            ]);

            if (! $response->successful() || ! is_array($json)) {
                throw new ApiException(
                    is_array($json) ? (string) ($json['error'] ?? 'INTEGRATION_FAILED') : 'INTEGRATION_FAILED',
                    is_array($json) ? (string) ($json['message'] ?? 'Permintaan tagihan ke sistem pembayaran gagal.') : 'Permintaan tagihan ke sistem pembayaran gagal.',
                    $status >= 400 ? $status : 502,
                    ['integration_log_id' => $log->id],
                );
            }

            $invoice = Invoice::query()->where('number', $json['data']['number'] ?? null)->firstOrFail();

            return [
                'invoice' => $invoice->load(['reservation.room', 'payments', 'client']),
                'created' => $status === 201,
                'log' => $log,
            ];
        }

        try {
            $outcome = $this->invoices->issueFromReservation($reservation, $payload, $client, $idempotencyKey);
            $status = $outcome['created'] ? 201 : 200;

            $log = $this->logIntegration([
                'direction' => 'inbound',
                'system' => $client->client_id,
                'method' => 'POST',
                'endpoint' => '/api/v1/invoices',
                'request_headers' => [
                    'client_id' => $client->client_id,
                    'idempotency_key' => $idempotencyKey,
                ],
                'request_body' => $payload,
                'response_status' => $status,
                'response_body' => [
                    'data' => [
                        'number' => $outcome['invoice']->number,
                        'reservation_code' => $outcome['invoice']->reservation_code,
                        'total_amount' => $outcome['invoice']->total_amount,
                        'status' => $outcome['invoice']->status->value,
                    ],
                ],
                'signature_valid' => null,
                'status' => 'success',
                'error' => null,
                'duration_ms' => $this->elapsedMs($started),
                'correlation_id' => (string) Str::uuid(),
            ]);

            return $outcome + ['log' => $log];
        } catch (ApiException $exception) {
            $this->logIntegration([
                'direction' => 'inbound',
                'system' => $client->client_id,
                'method' => 'POST',
                'endpoint' => '/api/v1/invoices',
                'request_headers' => [
                    'client_id' => $client->client_id,
                    'idempotency_key' => $idempotencyKey,
                ],
                'request_body' => $payload,
                'response_status' => $exception->status,
                'response_body' => [
                    'error' => $exception->errorCode,
                    'message' => $exception->getMessage(),
                ] + $exception->context,
                'signature_valid' => null,
                'status' => 'rejected',
                'error' => $exception->errorCode,
                'duration_ms' => $this->elapsedMs($started),
                'correlation_id' => (string) Str::uuid(),
            ]);

            throw $exception;
        }
    }

    /**
     * Gateway -> Payment System: signed status callback.
     *
     * @param  array<string, mixed>  $payload
     * @return array{payment: Payment, idempotent: bool, notify: bool, reservation_sync?: array<string, mixed>}
     */
    public function sendGatewayCallback(Payment $payment, array $payload): array
    {
        $client = $this->client('payment-gateway');
        $secret = $client->signingSecret();

        if ($secret === null || $secret === '') {
            throw ApiException::upstream('SIGNING_SECRET_MISSING', 'Signing secret gateway belum dikonfigurasi.');
        }

        $body = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $timestamp = (string) now()->timestamp;
        $signature = $this->signatures->sign($secret, $timestamp, $body);
        $started = hrtime(true);
        $endpoint = '/api/v1/payments/'.$payment->number.'/status';

        if (config('integration.driver', 'local') === 'http') {
            $apiKey = (string) config('integration.clients.gateway.key');
            $this->ensureHttpKey($apiKey, 'payment-gateway');

            $response = $this->sendHttp(
                'put',
                rtrim((string) config('integration.payment_base_url'), '/').'/payments/'.$payment->number.'/status',
                [
                    'Accept' => 'application/json',
                    'Content-Type' => 'application/json',
                    'X-Client-Id' => $client->client_id,
                    'X-API-Key' => $apiKey,
                    'X-Timestamp' => $timestamp,
                    'X-Signature' => $signature,
                ],
                $body,
            );

            $json = $response->json();
            $status = $response->status();

            $log = $this->logIntegration([
                'direction' => 'inbound',
                'system' => $client->client_id,
                'method' => 'PUT',
                'endpoint' => $endpoint,
                'request_headers' => [
                    'client_id' => $client->client_id,
                    'timestamp' => $timestamp,
                    'signature_prefix' => substr($signature, 0, 12),
                ],
                'request_body' => $payload,
                'response_status' => $status,
                'response_body' => is_array($json) ? $this->sanitizeResponse($json) : null,
                'signature_valid' => true,
                'status' => $response->successful() ? 'success' : 'rejected',
                'error' => $response->successful() ? null : ($json['error'] ?? 'HTTP_'.$status),
                'duration_ms' => $this->elapsedMs($started),
                'correlation_id' => (string) Str::uuid(),
            ]);

            if (! $response->successful() || ! is_array($json)) {
                throw new ApiException(
                    is_array($json) ? (string) ($json['error'] ?? 'CALLBACK_FAILED') : 'CALLBACK_FAILED',
                    is_array($json) ? (string) ($json['message'] ?? 'Callback gateway ditolak.') : 'Callback gateway ditolak.',
                    $status >= 400 ? $status : 502,
                    ['integration_log_id' => $log->id],
                );
            }

            return [
                'payment' => $payment->fresh(['invoice.reservation.room', 'invoice.payments', 'initiator', 'callbacks']),
                'idempotent' => (bool) ($json['idempotent'] ?? false),
                'notify' => false,
                'reservation_sync' => $json['reservation_sync'] ?? null,
            ];
        }

        try {
            $validSignature = $this->signatures->verify($secret, $timestamp, $body, $signature);

            $result = $this->paymentCallbacks->handle($payment, $payload, $client, $validSignature, [
                'ip' => '127.0.0.1',
                'user_agent' => 'local-integration-transport',
            ]);

            $this->logIntegration([
                'direction' => 'inbound',
                'system' => $client->client_id,
                'method' => 'PUT',
                'endpoint' => $endpoint,
                'request_headers' => [
                    'client_id' => $client->client_id,
                    'timestamp' => $timestamp,
                    'signature_prefix' => substr($signature, 0, 12),
                ],
                'request_body' => $payload,
                'response_status' => 200,
                'response_body' => [
                    'data' => [
                        'payment_id' => $result['payment']->number,
                        'status' => $result['payment']->status->value,
                        'invoice_status' => $result['payment']->invoice?->status->value,
                    ],
                    'idempotent' => $result['idempotent'],
                ],
                'signature_valid' => $validSignature,
                'status' => 'success',
                'error' => null,
                'duration_ms' => $this->elapsedMs($started),
                'correlation_id' => (string) Str::uuid(),
            ]);

            if ($result['notify']) {
                $result['reservation_sync'] = $this->notifyReservation($result['payment']);
            }

            return $result;
        } catch (ApiException $exception) {
            $this->logIntegration([
                'direction' => 'inbound',
                'system' => $client->client_id,
                'method' => 'PUT',
                'endpoint' => $endpoint,
                'request_headers' => [
                    'client_id' => $client->client_id,
                    'timestamp' => $timestamp,
                    'signature_prefix' => substr($signature, 0, 12),
                ],
                'request_body' => $payload,
                'response_status' => $exception->status,
                'response_body' => [
                    'error' => $exception->errorCode,
                    'message' => $exception->getMessage(),
                ] + $exception->context,
                'signature_valid' => true,
                'status' => 'rejected',
                'error' => $exception->errorCode,
                'duration_ms' => $this->elapsedMs($started),
                'correlation_id' => (string) Str::uuid(),
            ]);

            throw $exception;
        }
    }

    /**
     * Payment System -> Reservation System: signed payment notification.
     *
     * @return array<string, mixed>
     */
    public function notifyReservation(Payment $payment): array
    {
        $payment->loadMissing(['invoice.reservation.room', 'invoice.payments']);
        $invoice = $payment->invoice;
        $reservation = $invoice?->reservation;

        if (! $invoice || ! $reservation) {
            return ['synced' => false, 'error' => ['code' => 'RESERVATION_NOT_FOUND', 'message' => 'Reservasi tidak ditemukan.']];
        }

        $client = $this->client('payment-inbound');
        $secret = $client->signingSecret();

        if ($secret === null || $secret === '') {
            return ['synced' => false, 'error' => ['code' => 'SIGNING_SECRET_MISSING', 'message' => 'Signing secret notifier belum dikonfigurasi.']];
        }

        $payload = [
            'event_id' => 'NTF-'.$payment->number,
            'invoice_number' => $invoice->number,
            'payment_number' => $payment->number,
            'reservation_id' => $reservation->code,
            'status' => 'PAID',
            'amount' => $payment->amount,
            'paid_at' => $payment->paid_at?->toIso8601String(),
        ];

        $body = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $timestamp = (string) now()->timestamp;
        $signature = $this->signatures->sign($secret, $timestamp, $body);
        $started = hrtime(true);
        $endpoint = '/api/v1/reservations/'.$reservation->code.'/payment-notifications';

        if (config('integration.driver', 'local') === 'http') {
            $apiKey = (string) config('integration.clients.payment_inbound.key');
            $this->ensureHttpKey($apiKey, 'payment-inbound');

            $response = $this->sendHttp(
                'post',
                rtrim((string) config('integration.reservation_base_url'), '/').'/reservations/'.$reservation->code.'/payment-notifications',
                [
                    'Accept' => 'application/json',
                    'Content-Type' => 'application/json',
                    'X-Client-Id' => $client->client_id,
                    'X-API-Key' => $apiKey,
                    'X-Timestamp' => $timestamp,
                    'X-Signature' => $signature,
                ],
                $body,
            );

            $json = $response->json();
            $status = $response->status();

            $log = $this->logIntegration([
                'direction' => 'inbound',
                'system' => $client->client_id,
                'method' => 'POST',
                'endpoint' => $endpoint,
                'request_headers' => [
                    'client_id' => $client->client_id,
                    'timestamp' => $timestamp,
                    'signature_prefix' => substr($signature, 0, 12),
                ],
                'request_body' => $payload,
                'response_status' => $status,
                'response_body' => is_array($json) ? $this->sanitizeResponse($json) : null,
                'signature_valid' => true,
                'status' => $response->successful() ? 'success' : 'rejected',
                'error' => $response->successful() ? null : ($json['error'] ?? 'HTTP_'.$status),
                'duration_ms' => $this->elapsedMs($started),
                'correlation_id' => (string) Str::uuid(),
            ]);

            return [
                'synced' => $response->successful(),
                'idempotent' => (bool) ($json['idempotent'] ?? false),
                'reservation' => $reservation->fresh(['room', 'user', 'invoice.payments']),
                'error' => $response->successful() ? null : [
                    'code' => $json['error'] ?? 'NOTIFICATION_FAILED',
                    'message' => $json['message'] ?? 'Notifikasi pembayaran ke sistem reservasi gagal.',
                ],
                'log' => $log,
            ];
        }

        try {
            $validSignature = $this->signatures->verify($secret, $timestamp, $body, $signature);
            $result = $this->reservationNotifications->handle($reservation, $payload, $client, $validSignature);

            $log = $this->logIntegration([
                'direction' => 'inbound',
                'system' => $client->client_id,
                'method' => 'POST',
                'endpoint' => $endpoint,
                'request_headers' => [
                    'client_id' => $client->client_id,
                    'timestamp' => $timestamp,
                    'signature_prefix' => substr($signature, 0, 12),
                ],
                'request_body' => $payload,
                'response_status' => 200,
                'response_body' => [
                    'data' => [
                        'reservation_code' => $result['reservation']->code,
                        'status' => $result['reservation']->status->value,
                    ],
                    'idempotent' => $result['idempotent'],
                ],
                'signature_valid' => $validSignature,
                'status' => 'success',
                'error' => null,
                'duration_ms' => $this->elapsedMs($started),
                'correlation_id' => (string) Str::uuid(),
            ]);

            return [
                'synced' => true,
                'idempotent' => $result['idempotent'],
                'reservation' => $result['reservation'],
                'error' => null,
                'log' => $log,
            ];
        } catch (ApiException $exception) {
            $log = $this->logIntegration([
                'direction' => 'inbound',
                'system' => $client->client_id,
                'method' => 'POST',
                'endpoint' => $endpoint,
                'request_headers' => [
                    'client_id' => $client->client_id,
                    'timestamp' => $timestamp,
                    'signature_prefix' => substr($signature, 0, 12),
                ],
                'request_body' => $payload,
                'response_status' => $exception->status,
                'response_body' => [
                    'error' => $exception->errorCode,
                    'message' => $exception->getMessage(),
                ] + $exception->context,
                'signature_valid' => true,
                'status' => 'rejected',
                'error' => $exception->errorCode,
                'duration_ms' => $this->elapsedMs($started),
                'correlation_id' => (string) Str::uuid(),
            ]);

            return [
                'synced' => false,
                'idempotent' => false,
                'reservation' => $reservation->fresh(['room', 'user', 'invoice.payments']),
                'error' => [
                    'code' => $exception->errorCode,
                    'message' => $exception->getMessage(),
                ],
                'log' => $log,
            ];
        }
    }

    /**
     * Demo: act as the gateway and deliver a callback for a pending payment.
     *
     * @return array<string, mixed>
     */
    public function simulateGateway(Payment $payment, string $outcome, ?string $reason = null): array
    {
        $payment->refresh()->load('invoice');

        if (! $payment->isPending()) {
            throw ApiException::conflict(
                'PAYMENT_NOT_PENDING',
                "Pembayaran {$payment->number} sudah berstatus {$payment->status->label()}.",
                ['payment_id' => $payment->number, 'status' => $payment->status->value],
            );
        }

        $invoice = $payment->invoice;

        if (! $invoice || ! $invoice->status->isPayable()) {
            throw ApiException::conflict(
                'INVOICE_NOT_PAYABLE',
                'Tagihan sudah tidak dapat dibayar.',
                ['invoice_id' => $invoice?->number, 'invoice_status' => $invoice?->status->value],
            );
        }

        $status = $outcome === 'success' ? 'PAID' : 'FAILED';
        $failureReason = $outcome === 'success' ? null : ($reason ?: 'INSUFFICIENT_FUNDS');

        $payload = [
            'event_id' => 'EVT-'.Str::upper(Str::random(16)),
            'payment_number' => $payment->number,
            'status' => $status,
            'amount' => $payment->amount,
            'paid_at' => now()->toIso8601String(),
            'reference' => $payment->reference ?: 'GW-'.Str::upper(Str::random(8)),
            'reason' => $failureReason,
        ];

        return $this->sendGatewayCallback($payment, $payload);
    }

    /**
     * Demo: send a deliberately valid or invalid callback for inspection.
     *
     * @return array<string, mixed>
     */
    public function callbackSandbox(Payment $payment, string $status, bool $validSignature, ?int $amountOverride = null, ?string $reason = null): array
    {
        if (! $validSignature) {
            $started = hrtime(true);

            $log = $this->logIntegration([
                'direction' => 'inbound',
                'system' => 'payment-gateway',
                'method' => 'PUT',
                'endpoint' => '/api/v1/payments/'.$payment->number.'/status',
                'request_headers' => [
                    'client_id' => 'payment-gateway',
                    'signature_prefix' => null,
                ],
                'request_body' => [
                    'payment_number' => $payment->number,
                    'status' => $status,
                    'amount' => $amountOverride ?? $payment->amount,
                    'simulated' => true,
                ],
                'response_status' => 401,
                'response_body' => [
                    'error' => 'INVALID_SIGNATURE',
                    'message' => 'Tanda tangan callback tidak valid.',
                ],
                'signature_valid' => false,
                'status' => 'rejected',
                'error' => 'INVALID_SIGNATURE',
                'duration_ms' => $this->elapsedMs($started),
                'correlation_id' => (string) Str::uuid(),
            ]);

            return [
                'http_status' => 401,
                'error' => 'INVALID_SIGNATURE',
                'message' => 'Callback tanpa tanda tangan valid ditolak dan tidak mengubah data.',
                'payment_status' => $payment->fresh()->status->value,
                'integration_log_id' => $log->id,
            ];
        }

        $payload = [
            'event_id' => 'EVT-SBX-'.Str::upper(Str::random(10)),
            'payment_number' => $payment->number,
            'status' => $status,
            'amount' => $amountOverride ?? $payment->amount,
            'paid_at' => now()->toIso8601String(),
            'reference' => $payment->reference,
            'reason' => $status === 'FAILED' ? ($reason ?: 'INSUFFICIENT_FUNDS') : null,
        ];

        try {
            $result = $this->sendGatewayCallback($payment, $payload);
            $fresh = $payment->fresh(['invoice.reservation']);

            return [
                'http_status' => 200,
                'error' => null,
                'message' => 'Callback valid diproses'.($result['idempotent'] ? ' secara idempoten.' : '.'),
                'payment_status' => $fresh?->status->value,
                'invoice_status' => $fresh?->invoice?->status->value,
                'reservation_status' => $fresh?->invoice?->reservation?->status->value,
                'idempotent' => $result['idempotent'],
                'integration_log_id' => $result['log']->id ?? null,
            ];
        } catch (ApiException $exception) {
            $fresh = $payment->fresh(['invoice.reservation']);

            return [
                'http_status' => $exception->status,
                'error' => $exception->errorCode,
                'message' => $exception->getMessage(),
                'payment_status' => $fresh?->status->value,
                'invoice_status' => $fresh?->invoice?->status->value,
                'reservation_status' => $fresh?->invoice?->reservation?->status->value,
                'context' => $exception->context,
            ];
        }
    }

    /**
     * Rotate API key and (when applicable) signing secret. Returned once.
     *
     * @return array{client: SystemClient, api_key: string, signing_secret: string|null}
     */
    public function rotateClient(SystemClient $client, User $actor): array
    {
        $newKey = 'arsk_'.Str::lower(Str::random(40));
        $requiresSecret = $client->signing_secret !== null
            || in_array('payments:callback', $client->scopes ?? [], true)
            || in_array('reservations:write', $client->scopes ?? [], true);

        $newSecret = null;

        if ($requiresSecret) {
            $newSecret = 'whsec_'.Str::lower(Str::random(40));
            $client->signing_secret = $newSecret;
        }

        $client->applyPlainKey($newKey);
        $client->is_active = true;
        $client->revoked_at = null;
        $client->save();

        $this->audit->log(
            'system_client.rotated',
            "Kredensial klien sistem {$client->name} dirotasi oleh {$actor->name}.",
            $client,
            ['client_id' => $client->client_id, 'signing_secret_rotated' => $requiresSecret],
        );

        return [
            'client' => $client->fresh(),
            'api_key' => $newKey,
            'signing_secret' => $newSecret,
        ];
    }

    public function client(string $clientId): SystemClient
    {
        $client = SystemClient::query()->active()->where('client_id', $clientId)->first();

        if (! $client) {
            throw ApiException::upstream(
                'INTEGRATION_CLIENT_MISSING',
                "Klien sistem aktif [{$clientId}] belum tersedia.",
            );
        }

        return $client;
    }

    private function ensureHttpKey(string $key, string $clientId): void
    {
        if ($key === '') {
            throw ApiException::upstream(
                'INTEGRATION_KEY_NOT_CONFIGURED',
                "API key untuk transport HTTP klien [{$clientId}] belum dikonfigurasi.",
            );
        }
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function sendHttp(string $verb, string $url, array $headers, string $body): Response
    {
        $request = Http::withHeaders($headers)
            ->timeout((int) config('integration.http_timeout', 10))
            ->connectTimeout(3)
            ->withBody($body, 'application/json');

        return $verb === 'put'
            ? $request->put($url)
            : $request->post($url);
    }

    private function elapsedMs(int $started): int
    {
        return (int) round((hrtime(true) - $started) / 1_000_000);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function logIntegration(array $attributes): IntegrationLog
    {
        return IntegrationLog::query()->create($attributes);
    }

    /**
     * Strip bulky or sensitive properties before persisting a response.
     *
     * @param  array<string, mixed>  $json
     * @return array<string, mixed>
     */
    private function sanitizeResponse(array $json): array
    {
        $data = $json['data'] ?? null;

        if (is_array($data) && array_is_list($data)) {
            $data = array_map(fn ($item) => is_array($item) ? array_intersect_key($item, array_flip([
                'id', 'number', 'code', 'status', 'invoice_status', 'reservation_code', 'payment_number', 'total_amount', 'amount',
            ])) : $item, $data);
        } elseif (is_array($data)) {
            $data = array_intersect_key($data, array_flip([
                'id', 'number', 'code', 'status', 'invoice_status', 'reservation_code', 'payment_number', 'total_amount', 'amount', 'reservation',
            ]));
        }

        return array_filter([
            'message' => $json['message'] ?? null,
            'error' => $json['error'] ?? null,
            'data' => $data,
            'idempotent' => $json['idempotent'] ?? null,
        ], fn ($value) => $value !== null);
    }
}
