<?php

namespace App\Services;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\ApiException;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PaymentService
{
    public function __construct(
        private readonly DocumentNumberService $numbers,
        private readonly AuditLogger $audit,
        private readonly InvoiceService $invoices,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array{payment: Payment, idempotent: bool}
     */
    public function initiate(Invoice $invoice, User $actor, array $data, ?string $idempotencyKey = null): array
    {
        $amount = (int) $data['amount'];

        if ($idempotencyKey !== null) {
            $existing = Payment::query()->where('idempotency_key', $idempotencyKey)->first();

            if ($existing) {
                if ($existing->invoice_id !== $invoice->id || $existing->amount !== $amount) {
                    throw ApiException::conflict(
                        'IDEMPOTENCY_KEY_CONFLICT',
                        'Idempotency-Key sudah digunakan untuk transaksi pembayaran yang berbeda.',
                    );
                }

                return [
                    'payment' => $existing->load(['invoice.reservation.room', 'invoice.payments', 'initiator', 'callbacks']),
                    'idempotent' => true,
                ];
            }
        }

        if (! $invoice->status->isPayable()) {
            throw $this->invoiceNotPayable($invoice);
        }

        if ($invoice->due_date->isPast()) {
            $this->invoices->expireInvoice($invoice);
            $invoice->refresh();

            if (! $invoice->status->isPayable()) {
                throw $this->invoiceNotPayable($invoice);
            }
        }

        try {
            $payment = DB::transaction(function () use ($invoice, $actor, $data, $amount, $idempotencyKey): Payment {
                $locked = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();

                if (! $locked->status->isPayable()) {
                    throw $this->invoiceNotPayable($locked);
                }

                if ($locked->due_date->isPast()) {
                    throw ApiException::conflict(
                        'INVOICE_EXPIRED',
                        'Batas waktu pembayaran tagihan sudah lewat.',
                        ['invoice_id' => $locked->number, 'due_date' => $locked->due_date->toIso8601String()],
                    );
                }

                $expected = $locked->outstandingAmount();

                if ($amount !== $expected) {
                    if ($amount < $expected) {
                        throw ApiException::unprocessable(
                            'AMOUNT_MISMATCH',
                            'Nominal pembayaran kurang dari sisa tagihan.',
                            [
                                'expected_amount' => $expected,
                                'received_amount' => $amount,
                                'shortfall' => $expected - $amount,
                            ],
                        );
                    }

                    throw ApiException::unprocessable(
                        'OVERPAYMENT',
                        'Nominal pembayaran melebihi sisa tagihan.',
                        [
                            'expected_amount' => $expected,
                            'received_amount' => $amount,
                            'excess' => $amount - $expected,
                        ],
                    );
                }

                $timeoutMinutes = (int) config('integration.payment_timeout_minutes', 20);

                $stalePending = Payment::query()
                    ->where('invoice_id', $locked->id)
                    ->where('status', PaymentStatus::Pending->value)
                    ->where('created_at', '<=', now()->subMinutes($timeoutMinutes))
                    ->lockForUpdate()
                    ->get();

                foreach ($stalePending as $stale) {
                    $stale->fill([
                        'status' => PaymentStatus::Failed,
                        'failed_at' => now(),
                        'failure_reason' => 'PAYMENT_TIMEOUT',
                    ])->save();
                }

                $activePending = Payment::query()
                    ->where('invoice_id', $locked->id)
                    ->where('status', PaymentStatus::Pending->value)
                    ->where('created_at', '>', now()->subMinutes($timeoutMinutes))
                    ->lockForUpdate()
                    ->first();

                if ($activePending) {
                    throw ApiException::conflict(
                        'PAYMENT_IN_PROGRESS',
                        'Masih ada transaksi pembayaran yang menunggu konfirmasi gateway untuk tagihan ini.',
                        ['existing_payment_id' => $activePending->number],
                    );
                }

                if ($locked->status === InvoiceStatus::Failed) {
                    $locked->fill(['status' => InvoiceStatus::Unpaid])->save();
                }

                $payment = Payment::query()->create([
                    'number' => $this->numbers->next('payment'),
                    'invoice_id' => $locked->id,
                    'amount' => $amount,
                    'method' => $data['method'],
                    'reference' => ($data['reference'] ?? null) ?: 'TRX-'.Str::upper(Str::random(10)),
                    'status' => PaymentStatus::Pending,
                    'idempotency_key' => $idempotencyKey,
                    'initiated_by' => $actor->id,
                ]);

                $this->audit->log(
                    'payment.initiated',
                    "Pembayaran {$payment->number} sebesar Rp ".number_format($payment->amount, 0, ',', '.')." dibuat untuk tagihan {$locked->number}.",
                    $payment,
                    [
                        'invoice_id' => $locked->id,
                        'invoice_number' => $locked->number,
                        'amount' => $payment->amount,
                        'method' => $payment->method->value,
                    ],
                );

                return $payment;
            });
        } catch (QueryException $exception) {
            if ($idempotencyKey !== null) {
                $existing = Payment::query()->where('idempotency_key', $idempotencyKey)->first();

                if ($existing && $existing->invoice_id === $invoice->id && $existing->amount === $amount) {
                    return [
                        'payment' => $existing->load(['invoice.reservation.room', 'invoice.payments', 'initiator', 'callbacks']),
                        'idempotent' => true,
                    ];
                }
            }

            throw $exception;
        }

        return [
            'payment' => $payment->load(['invoice.reservation.room', 'invoice.payments', 'initiator', 'callbacks']),
            'idempotent' => false,
        ];
    }

    private function invoiceNotPayable(Invoice $invoice): ApiException
    {
        return match ($invoice->status) {
            InvoiceStatus::Paid => ApiException::conflict(
                'INVOICE_ALREADY_PAID',
                'Tagihan ini sudah lunas.',
                ['invoice_id' => $invoice->number, 'paid_at' => $invoice->paid_at?->toIso8601String()],
            ),
            InvoiceStatus::Expired => ApiException::conflict(
                'INVOICE_EXPIRED',
                'Tagihan ini sudah kedaluwarsa. Silakan buat reservasi baru.',
                ['invoice_id' => $invoice->number, 'due_date' => $invoice->due_date?->toIso8601String()],
            ),
            InvoiceStatus::Cancelled => ApiException::conflict(
                'INVOICE_CANCELLED',
                'Tagihan ini sudah dibatalkan karena reservasi dibatalkan.',
                ['invoice_id' => $invoice->number],
            ),
            default => ApiException::conflict(
                'INVOICE_NOT_PAYABLE',
                'Tagihan ini tidak dapat dibayar pada status saat ini.',
                ['invoice_id' => $invoice->number, 'status' => $invoice->status->value],
            ),
        };
    }
}
