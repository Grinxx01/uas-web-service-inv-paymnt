<?php

namespace App\Services;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Exceptions\ApiException;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\SystemClient;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class InvoiceService
{
    public function __construct(
        private readonly DocumentNumberService $numbers,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Create exactly one invoice for a reservation. The caller is the payment
     * API endpoint or the local integration transport.
     *
     * @param  array<string, mixed>  $payload
     * @return array{invoice: Invoice, created: bool}
     */
    public function issueFromReservation(
        Reservation $reservation,
        array $payload,
        SystemClient $client,
        ?string $idempotencyKey = null,
    ): array {
        $claimedTotal = isset($payload['total_amount']) ? (int) $payload['total_amount'] : null;
        $claimedNights = isset($payload['nights']) ? (int) $payload['nights'] : null;
        $claimedRate = isset($payload['rate_per_night']) ? (int) $payload['rate_per_night'] : null;
        $claimedCheckIn = isset($payload['check_in']) ? Carbon::parse((string) $payload['check_in'])->toDateString() : null;
        $claimedCheckOut = isset($payload['check_out']) ? Carbon::parse((string) $payload['check_out'])->toDateString() : null;

        if ($idempotencyKey !== null) {
            $existing = Invoice::query()->where('idempotency_key', $idempotencyKey)->first();

            if ($existing) {
                if ($existing->reservation_id !== $reservation->id || ($claimedTotal !== null && $claimedTotal !== $existing->total_amount)) {
                    throw ApiException::conflict(
                        'IDEMPOTENCY_KEY_CONFLICT',
                        'Idempotency-Key sudah digunakan untuk permintaan tagihan yang berbeda.',
                    );
                }

                return ['invoice' => $existing->load(['reservation.room', 'payments']), 'created' => false];
            }
        }

        return DB::transaction(function () use (
            $reservation,
            $claimedTotal,
            $claimedNights,
            $claimedRate,
            $claimedCheckIn,
            $claimedCheckOut,
            $client,
            $idempotencyKey,
        ): array {
            $locked = Reservation::query()->whereKey($reservation->id)->lockForUpdate()->firstOrFail();
            $locked->load('room');

            $existing = Invoice::query()->where('reservation_id', $locked->id)->first();

            if ($existing) {
                throw ApiException::conflict(
                    'DUPLICATE_INVOICE',
                    "Tagihan untuk reservasi {$locked->code} sudah ada.",
                    [
                        'existing_invoice_id' => $existing->number,
                        'existing_status' => $existing->status->value,
                    ],
                );
            }

            if ($locked->status !== ReservationStatus::Pending) {
                throw ApiException::conflict(
                    'RESERVATION_NOT_BILLABLE',
                    'Tagihan hanya dapat diterbitkan untuk reservasi berstatus menunggu pembayaran.',
                    ['status' => $locked->status->value],
                );
            }

            $checkIn = $locked->check_in->copy()->startOfDay();
            $checkOut = $locked->check_out->copy()->startOfDay();
            $computedNights = (int) $checkIn->diffInDays($checkOut);
            $computedTotal = $computedNights * (int) $locked->rate_per_night;

            if ($computedNights < 1 || $locked->nights !== $computedNights || $locked->total_amount !== $computedTotal) {
                throw ApiException::unprocessable(
                    'RESERVATION_TOTAL_INVALID',
                    'Nominal reservasi tidak konsisten dengan tanggal menginap dan tarif kamar.',
                    [
                        'expected_nights' => $computedNights,
                        'expected_amount' => $computedTotal,
                        'stored_amount' => $locked->total_amount,
                    ],
                );
            }

            $mismatches = [];

            if ($claimedTotal !== null && $claimedTotal !== $computedTotal) {
                $mismatches['total_amount'] = ['claimed' => $claimedTotal, 'expected' => $computedTotal];
            }

            if ($claimedNights !== null && $claimedNights !== $computedNights) {
                $mismatches['nights'] = ['claimed' => $claimedNights, 'expected' => $computedNights];
            }

            if ($claimedRate !== null && $claimedRate !== (int) $locked->rate_per_night) {
                $mismatches['rate_per_night'] = ['claimed' => $claimedRate, 'expected' => (int) $locked->rate_per_night];
            }

            if ($claimedCheckIn !== null && $claimedCheckIn !== $checkIn->toDateString()) {
                $mismatches['check_in'] = ['claimed' => $claimedCheckIn, 'expected' => $checkIn->toDateString()];
            }

            if ($claimedCheckOut !== null && $claimedCheckOut !== $checkOut->toDateString()) {
                $mismatches['check_out'] = ['claimed' => $claimedCheckOut, 'expected' => $checkOut->toDateString()];
            }

            if ($mismatches !== []) {
                throw ApiException::unprocessable(
                    'AMOUNT_MISMATCH',
                    'Data tagihan yang dikirim tidak sesuai dengan perhitungan server.',
                    [
                        'expected_amount' => $computedTotal,
                        'expected_nights' => $computedNights,
                        'mismatches' => $mismatches,
                    ],
                );
            }

            $invoice = Invoice::query()->create([
                'number' => $this->numbers->next('invoice'),
                'reservation_id' => $locked->id,
                'reservation_code' => $locked->code,
                'guest_name' => $locked->guest_name,
                'guest_email' => $locked->guest_email,
                'room_type' => $locked->room->type->value,
                'check_in' => $checkIn->toDateString(),
                'check_out' => $checkOut->toDateString(),
                'nights' => $computedNights,
                'rate_per_night' => (int) $locked->rate_per_night,
                'subtotal' => $computedTotal,
                'tax_amount' => 0,
                'total_amount' => $computedTotal,
                'amount_paid' => 0,
                'status' => InvoiceStatus::Unpaid,
                'due_date' => now()->addHours((int) config('integration.invoice_due_hours', 24)),
                'created_by_client_id' => $client->id,
                'idempotency_key' => $idempotencyKey,
            ]);

            $this->audit->log(
                'invoice.issued',
                "Tagihan {$invoice->number} diterbitkan untuk reservasi {$locked->code} sebesar Rp ".number_format($invoice->total_amount, 0, ',', '.').'.',
                $invoice,
                [
                    'reservation_code' => $locked->code,
                    'total_amount' => $invoice->total_amount,
                    'client_id' => $client->client_id,
                ],
                'system_client',
                $client->id,
                $client->name,
            );

            return [
                'invoice' => $invoice->load(['reservation.room', 'payments', 'client']),
                'created' => true,
            ];
        });
    }

    /**
     * Cancel an unpaid invoice when its reservation is cancelled.
     * Must be called inside the reservation cancellation transaction.
     */
    public function cancelForReservation(Reservation $reservation, Invoice $invoice, string $reason): void
    {
        $locked = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->first();

        if (! $locked || ! $locked->status->isPayable()) {
            return;
        }

        $locked->fill([
            'status' => InvoiceStatus::Cancelled,
            'last_failure_reason' => mb_substr($reason, 0, 255),
        ])->save();

        Payment::query()
            ->where('invoice_id', $locked->id)
            ->where('status', PaymentStatus::Pending->value)
            ->update([
                'status' => PaymentStatus::Failed->value,
                'failed_at' => now(),
                'failure_reason' => 'RESERVATION_CANCELLED',
                'updated_at' => now(),
            ]);

        $this->audit->log(
            'invoice.cancelled',
            "Tagihan {$locked->number} dibatalkan karena reservasi {$reservation->code} dibatalkan.",
            $locked,
            ['reason' => $reason],
        );
    }

    /**
     * Expire a single overdue invoice. Returns true when the invoice was expired.
     */
    public function expireInvoice(Invoice $invoice): bool
    {
        return DB::transaction(function () use ($invoice): bool {
            $reservation = Reservation::query()
                ->whereKey($invoice->reservation_id)
                ->lockForUpdate()
                ->first();

            $locked = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->first();

            if (! $locked || ! $locked->status->isPayable() || $locked->due_date->isFuture()) {
                return false;
            }

            $hasPendingPayment = Payment::query()
                ->where('invoice_id', $locked->id)
                ->where('status', PaymentStatus::Pending->value)
                ->exists();

            if ($hasPendingPayment) {
                return false;
            }

            $this->markExpired($locked, $reservation);

            return true;
        });
    }

    /**
     * @return array{expired_invoices: int, expired_reservations: int, failed_payments: int}
     */
    public function expireDue(?CarbonInterface $periodStart = null, ?CarbonInterface $periodEnd = null): array
    {
        $counts = [
            'expired_invoices' => 0,
            'expired_reservations' => 0,
            'failed_payments' => 0,
        ];

        $timeoutMinutes = (int) config('integration.payment_timeout_minutes', 20);

        /*
         * 1. Pending payments that never received a gateway callback are
         *    failed first so their invoice is not blocked forever.
         */
        $stalePayments = Payment::query()
            ->where('status', PaymentStatus::Pending->value)
            ->where('created_at', '<=', now()->subMinutes($timeoutMinutes))
            ->when($periodStart !== null, fn ($query) => $query->where('created_at', '>=', $periodStart))
            ->when($periodEnd !== null, fn ($query) => $query->where('created_at', '<=', $periodEnd))
            ->orderBy('id')
            ->get(['id', 'invoice_id']);

        foreach ($stalePayments as $candidate) {
            $invoiceSnapshot = Invoice::query()->find($candidate->invoice_id);
            $reservationId = $invoiceSnapshot?->reservation_id;

            $result = DB::transaction(function () use ($candidate, $reservationId): ?bool {
                $reservation = $reservationId !== null
                    ? Reservation::query()->whereKey($reservationId)->lockForUpdate()->first()
                    : null;
                $invoice = Invoice::query()->whereKey($candidate->invoice_id)->lockForUpdate()->first();
                $payment = Payment::query()->whereKey($candidate->id)->lockForUpdate()->first();

                if (! $payment || $payment->status !== PaymentStatus::Pending) {
                    return null;
                }

                $payment->fill([
                    'status' => PaymentStatus::Failed,
                    'failed_at' => now(),
                    'failure_reason' => 'PAYMENT_TIMEOUT',
                ])->save();

                if ($invoice && $invoice->status->isPayable()) {
                    $hasOtherPending = Payment::query()
                        ->where('invoice_id', $invoice->id)
                        ->where('status', PaymentStatus::Pending->value)
                        ->exists();

                    if (! $hasOtherPending) {
                        $invoice->fill([
                            'status' => InvoiceStatus::Failed,
                            'failed_at' => now(),
                            'last_failure_reason' => 'PAYMENT_TIMEOUT',
                        ])->save();
                    }
                }

                $this->audit->log(
                    'payment.timed_out',
                    "Transaksi {$payment->number} kedaluwarsa karena tidak ada konfirmasi gateway.",
                    $payment,
                    ['invoice' => $invoice?->number],
                    'system',
                );

                return true;
            });

            if ($result === true) {
                $counts['failed_payments']++;
            }
        }

        /*
         * 2. Expire unpaid/FAILED invoices that passed their due date and no
         *    longer have a pending payment attempt.
         */
        $overdueInvoices = Invoice::query()
            ->payable()
            ->where('due_date', '<=', now())
            ->when($periodStart !== null, fn ($query) => $query->where('created_at', '>=', $periodStart))
            ->when($periodEnd !== null, fn ($query) => $query->where('created_at', '<=', $periodEnd))
            ->whereDoesntHave('payments', fn ($query) => $query->where('status', PaymentStatus::Pending->value))
            ->orderBy('id')
            ->get(['id', 'number', 'reservation_id']);

        foreach ($overdueInvoices as $candidate) {
            $expired = DB::transaction(function () use ($candidate) {
                $reservation = Reservation::query()->whereKey($candidate->reservation_id)->lockForUpdate()->first();
                $invoice = Invoice::query()->whereKey($candidate->id)->lockForUpdate()->first();

                if (! $invoice || ! $invoice->status->isPayable() || $invoice->due_date->isFuture()) {
                    return false;
                }

                $hasPendingPayment = Payment::query()
                    ->where('invoice_id', $invoice->id)
                    ->where('status', PaymentStatus::Pending->value)
                    ->exists();

                if ($hasPendingPayment) {
                    return false;
                }

                $reservationExpired = $this->markExpired($invoice, $reservation);

                return $reservationExpired ? 'reservation' : 'invoice';
            });

            if ($expired !== false) {
                $counts['expired_invoices']++;

                if ($expired === 'reservation') {
                    $counts['expired_reservations']++;
                }
            }
        }

        /*
         * 3. Pending reservations without any invoice expire after their hold.
         */
        $staleHolds = Reservation::query()
            ->where('status', ReservationStatus::Pending->value)
            ->whereNotNull('hold_expires_at')
            ->where('hold_expires_at', '<=', now())
            ->whereDoesntHave('invoice')
            ->orderBy('id')
            ->get(['id', 'code']);

        foreach ($staleHolds as $candidate) {
            $expired = DB::transaction(function () use ($candidate): bool {
                $reservation = Reservation::query()->whereKey($candidate->id)->lockForUpdate()->first();

                if (! $reservation || $reservation->status !== ReservationStatus::Pending) {
                    return false;
                }

                if (Invoice::query()->where('reservation_id', $reservation->id)->exists()) {
                    return false;
                }

                $reservation->fill([
                    'status' => ReservationStatus::Expired,
                    'expired_at' => now(),
                    'version' => $reservation->version + 1,
                ])->save();

                $this->audit->log(
                    'reservation.expired',
                    "Reservasi {$reservation->code} kedaluwarsa karena melewati batas tahan kamar.",
                    $reservation,
                    ['reason' => 'HOLD_EXPIRED'],
                    'system',
                );

                return true;
            });

            if ($expired) {
                $counts['expired_reservations']++;
            }
        }

        return $counts;
    }

    /**
     * @return bool True when the related reservation was also expired.
     */
    private function markExpired(Invoice $invoice, ?Reservation $reservation): bool
    {
        $invoice->fill([
            'status' => InvoiceStatus::Expired,
            'expired_at' => now(),
        ])->save();

        Payment::query()
            ->where('invoice_id', $invoice->id)
            ->where('status', PaymentStatus::Pending->value)
            ->update([
                'status' => PaymentStatus::Failed->value,
                'failed_at' => now(),
                'failure_reason' => 'INVOICE_EXPIRED',
                'updated_at' => now(),
            ]);

        $this->audit->log(
            'invoice.expired',
            "Tagihan {$invoice->number} kedaluwarsa dan kamar dilepaskan kembali.",
            $invoice,
            ['due_date' => $invoice->due_date?->toIso8601String()],
            'system',
        );

        $reservationExpired = false;

        if ($reservation && $reservation->status === ReservationStatus::Pending) {
            $reservation->fill([
                'status' => ReservationStatus::Expired,
                'expired_at' => now(),
                'version' => $reservation->version + 1,
            ])->save();

            $this->audit->log(
                'reservation.expired',
                "Reservasi {$reservation->code} kedaluwarsa karena tagihan {$invoice->number} tidak dibayar.",
                $reservation,
                ['invoice' => $invoice->number],
                'system',
            );

            $reservationExpired = true;
        }

        return $reservationExpired;
    }
}
