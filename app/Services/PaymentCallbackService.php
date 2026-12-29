<?php

namespace App\Services;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\ApiException;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentCallback;
use App\Models\SystemClient;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class PaymentCallbackService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Handle a gateway callback idempotently.
     *
     * @param  array<string, mixed>  $payload
     * @param  array{ip?: string|null, user_agent?: string|null}  $meta
     * @return array{payment: Payment, idempotent: bool, notify: bool}
     */
    public function handle(Payment $payment, array $payload, SystemClient $client, bool $signatureValid, array $meta = []): array
    {
        if (! $signatureValid) {
            throw ApiException::unauthorized('INVALID_SIGNATURE', 'Tanda tangan callback gateway tidak valid.');
        }

        $eventId = trim((string) ($payload['event_id'] ?? ''));
        $status = strtoupper(trim((string) ($payload['status'] ?? '')));
        $amount = isset($payload['amount']) ? (int) $payload['amount'] : null;
        $paidAtRaw = $payload['paid_at'] ?? null;
        $reference = isset($payload['reference']) ? trim((string) $payload['reference']) : null;
        $reason = isset($payload['reason']) ? trim((string) $payload['reason']) : null;
        $paymentNumber = isset($payload['payment_number']) ? trim((string) $payload['payment_number']) : null;

        if ($eventId === '' || ! in_array($status, ['PAID', 'FAILED'], true) || $amount === null) {
            throw ApiException::unprocessable(
                'INVALID_CALLBACK_PAYLOAD',
                'Payload callback memerlukan event_id, status (PAID/FAILED), dan amount.',
            );
        }

        if ($paymentNumber !== null && $paymentNumber !== '' && $paymentNumber !== $payment->number) {
            throw ApiException::unprocessable(
                'PAYMENT_REFERENCE_MISMATCH',
                'Nomor pembayaran pada payload tidak sesuai dengan endpoint callback.',
                ['expected' => $payment->number, 'received' => $paymentNumber],
            );
        }

        $existingEvent = PaymentCallback::query()->where('event_id', $eventId)->first();

        if ($existingEvent) {
            if ($existingEvent->payment_id !== $payment->id) {
                throw ApiException::conflict(
                    'EVENT_ID_CONFLICT',
                    'Event callback sudah pernah digunakan untuk pembayaran lain.',
                    ['event_id' => $eventId],
                );
            }

            if ($existingEvent->outcome === 'rejected') {
                throw ApiException::conflict(
                    'EVENT_ALREADY_REJECTED',
                    'Event callback ini sudah tercatat ditolak: '.($existingEvent->rejection_reason ?? 'tanpa alasan'),
                    ['event_id' => $eventId],
                );
            }

            return [
                'payment' => $payment->fresh(['invoice.reservation.room', 'invoice.payments', 'initiator', 'callbacks']),
                'idempotent' => true,
                'notify' => false,
            ];
        }

        if ($amount !== $payment->amount) {
            $this->recordRejected($payment, $payload, $client, $meta, 'CALLBACK_AMOUNT_MISMATCH');
            $this->audit->log(
                'callback.rejected',
                "Callback {$eventId} ditolak karena nominal tidak sesuai (diterima {$amount}, seharusnya {$payment->amount}).",
                $payment,
                ['event_id' => $eventId, 'expected_amount' => $payment->amount, 'received_amount' => $amount],
                'system_client',
                $client->id,
                $client->name,
            );

            throw ApiException::unprocessable(
                'CALLBACK_AMOUNT_MISMATCH',
                'Nominal pada callback gateway tidak sesuai dengan transaksi pembayaran.',
                [
                    'expected_amount' => $payment->amount,
                    'received_amount' => $amount,
                    'payment_id' => $payment->number,
                ],
            );
        }

        $result = DB::transaction(function () use ($payment, $payload, $client, $meta, $eventId, $status, $paidAtRaw, $reference, $reason): array {
            /*
             * Lock order is invoice -> payment everywhere. The reservation is
             * never modified here; the reservation system is notified through
             * its own signed endpoint after this transaction commits.
             */
            $invoice = Invoice::query()->whereKey($payment->invoice_id)->lockForUpdate()->firstOrFail();
            $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            $existingEvent = PaymentCallback::query()->where('event_id', $eventId)->first();

            if ($existingEvent) {
                if ($existingEvent->outcome === 'rejected') {
                    return ['reject' => ApiException::conflict(
                        'EVENT_ALREADY_REJECTED',
                        'Event callback ini sudah tercatat ditolak.',
                        ['event_id' => $eventId],
                    )];
                }

                return [
                    'payment' => $locked->fresh(['invoice.reservation.room', 'invoice.payments', 'initiator', 'callbacks']),
                    'idempotent' => true,
                    'notify' => false,
                ];
            }

            $callbackBase = [
                'event_id' => $eventId,
                'payment_id' => $locked->id,
                'client_id' => $client->id,
                'status' => $status,
                'payload' => $payload,
                'signature_valid' => true,
                'ip_address' => $meta['ip'] ?? null,
                'user_agent' => isset($meta['user_agent']) ? mb_substr((string) $meta['user_agent'], 0, 255) : null,
            ];

            if ($locked->status === PaymentStatus::Pending) {
                if ($status === 'PAID') {
                    if ($invoice->status === InvoiceStatus::Paid) {
                        PaymentCallback::query()->create($callbackBase + [
                            'outcome' => 'rejected',
                            'rejection_reason' => 'INVOICE_ALREADY_PAID',
                        ]);

                        $locked->fill([
                            'status' => PaymentStatus::Failed,
                            'failed_at' => now(),
                            'failure_reason' => 'INVOICE_ALREADY_PAID',
                        ])->save();

                        return ['reject' => ApiException::conflict(
                            'INVOICE_ALREADY_PAID',
                            'Tagihan sudah dilunasi oleh transaksi lain. Pembayaran kedua perlu ditinjau manual.',
                            ['invoice_id' => $invoice->number, 'payment_id' => $locked->number],
                        )];
                    }

                    if (! $invoice->status->isPayable()) {
                        PaymentCallback::query()->create($callbackBase + [
                            'outcome' => 'rejected',
                            'rejection_reason' => 'INVOICE_'.strtoupper($invoice->status->value),
                        ]);

                        $locked->fill([
                            'status' => PaymentStatus::Failed,
                            'failed_at' => now(),
                            'failure_reason' => 'INVOICE_'.strtoupper($invoice->status->value),
                        ])->save();

                        return ['reject' => ApiException::conflict(
                            'INVOICE_NOT_PAYABLE',
                            "Tagihan berstatus {$invoice->status->label()} sehingga konfirmasi pembayaran ditolak.",
                            ['invoice_id' => $invoice->number, 'invoice_status' => $invoice->status->value, 'payment_id' => $locked->number],
                        )];
                    }

                    if ($locked->amount !== $invoice->total_amount) {
                        PaymentCallback::query()->create($callbackBase + [
                            'outcome' => 'rejected',
                            'rejection_reason' => 'INVOICE_TOTAL_MISMATCH',
                        ]);

                        return ['reject' => ApiException::conflict(
                            'INVOICE_TOTAL_MISMATCH',
                            'Nominal transaksi tidak sama dengan total tagihan. Konfirmasi ditolak.',
                            ['invoice_id' => $invoice->number, 'payment_amount' => $locked->amount, 'invoice_total' => $invoice->total_amount],
                        )];
                    }

                    $paidAt = $paidAtRaw ? Carbon::parse((string) $paidAtRaw) : now();

                    $locked->fill([
                        'status' => PaymentStatus::Paid,
                        'paid_at' => $paidAt,
                        'gateway_reference' => $reference ?: $eventId,
                        'failure_reason' => null,
                    ])->save();

                    $invoice->fill([
                        'status' => InvoiceStatus::Paid,
                        'amount_paid' => $invoice->total_amount,
                        'paid_at' => $paidAt,
                        'failed_at' => null,
                        'last_failure_reason' => null,
                    ])->save();

                    PaymentCallback::query()->create($callbackBase + [
                        'outcome' => 'processed',
                        'processed_at' => now(),
                    ]);

                    Payment::query()
                        ->where('invoice_id', $invoice->id)
                        ->where('id', '<>', $locked->id)
                        ->where('status', PaymentStatus::Pending->value)
                        ->update([
                            'status' => PaymentStatus::Failed->value,
                            'failed_at' => now(),
                            'failure_reason' => 'INVOICE_PAID_BY_OTHER_PAYMENT',
                            'updated_at' => now(),
                        ]);

                    $this->audit->log(
                        'payment.paid',
                        "Gateway mengonfirmasi pembayaran {$locked->number} sebesar Rp ".number_format($locked->amount, 0, ',', '.').'.',
                        $locked,
                        ['event_id' => $eventId, 'invoice' => $invoice->number],
                        'system_client',
                        $client->id,
                        $client->name,
                    );

                    $this->audit->log(
                        'invoice.paid',
                        "Tagihan {$invoice->number} lunas dan siap dikonfirmasi ke sistem reservasi.",
                        $invoice,
                        ['payment' => $locked->number, 'paid_at' => $paidAt->toIso8601String()],
                        'system_client',
                        $client->id,
                        $client->name,
                    );

                    return [
                        'payment' => $locked->fresh(['invoice.reservation.room', 'invoice.payments', 'initiator', 'callbacks']),
                        'idempotent' => false,
                        'notify' => true,
                    ];
                }

                // FAILED callback
                if ($invoice->status === InvoiceStatus::Paid) {
                    PaymentCallback::query()->create($callbackBase + [
                        'outcome' => 'rejected',
                        'rejection_reason' => 'INVALID_STATUS_TRANSITION',
                    ]);

                    return ['reject' => ApiException::conflict(
                        'INVALID_STATUS_TRANSITION',
                        'Tagihan sudah lunas; callback gagal tidak dapat mengubah transaksi yang sudah berhasil.',
                        ['invoice_status' => $invoice->status->value],
                    )];
                }

                $locked->fill([
                    'status' => PaymentStatus::Failed,
                    'failed_at' => now(),
                    'failure_reason' => $reason ?: 'PAYMENT_DECLINED',
                ])->save();

                if ($invoice->status->isPayable()) {
                    $invoice->fill([
                        'status' => InvoiceStatus::Failed,
                        'failed_at' => now(),
                        'last_failure_reason' => $reason ?: 'PAYMENT_DECLINED',
                    ])->save();
                }

                PaymentCallback::query()->create($callbackBase + [
                    'outcome' => 'processed',
                    'processed_at' => now(),
                ]);

                $this->audit->log(
                    'payment.failed',
                    "Gateway menolak pembayaran {$locked->number}: ".($reason ?: 'PAYMENT_DECLINED').'.',
                    $locked,
                    ['event_id' => $eventId, 'invoice' => $invoice->number, 'reason' => $reason ?: 'PAYMENT_DECLINED'],
                    'system_client',
                    $client->id,
                    $client->name,
                );

                return [
                    'payment' => $locked->fresh(['invoice.reservation.room', 'invoice.payments', 'initiator', 'callbacks']),
                    'idempotent' => false,
                    'notify' => false,
                ];
            }

            // Payment already terminal.
            if (($locked->status === PaymentStatus::Paid && $status === 'PAID')
                || ($locked->status === PaymentStatus::Failed && $status === 'FAILED')) {
                PaymentCallback::query()->create($callbackBase + [
                    'outcome' => 'idempotent',
                    'processed_at' => now(),
                ]);

                return [
                    'payment' => $locked->fresh(['invoice.reservation.room', 'invoice.payments', 'initiator', 'callbacks']),
                    'idempotent' => true,
                    'notify' => false,
                ];
            }

            PaymentCallback::query()->create($callbackBase + [
                'outcome' => 'rejected',
                'rejection_reason' => 'INVALID_STATUS_TRANSITION',
            ]);

            return ['reject' => ApiException::conflict(
                'INVALID_STATUS_TRANSITION',
                "Status pembayaran tidak dapat berubah dari {$locked->status->value} menjadi {$status}. Buat transaksi pembayaran baru untuk mencoba ulang.",
                ['current_status' => $locked->status->value, 'requested_status' => $status],
            )];
        });

        if (isset($result['reject']) && $result['reject'] instanceof ApiException) {
            throw $result['reject'];
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array{ip?: string|null, user_agent?: string|null}  $meta
     */
    private function recordRejected(Payment $payment, array $payload, SystemClient $client, array $meta, string $reason): void
    {
        PaymentCallback::query()->create([
            'event_id' => (string) $payload['event_id'],
            'payment_id' => $payment->id,
            'client_id' => $client->id,
            'status' => strtoupper((string) ($payload['status'] ?? '')),
            'payload' => $payload,
            'signature_valid' => true,
            'ip_address' => $meta['ip'] ?? null,
            'user_agent' => isset($meta['user_agent']) ? mb_substr((string) $meta['user_agent'], 0, 255) : null,
            'outcome' => 'rejected',
            'rejection_reason' => $reason,
        ]);
    }
}
