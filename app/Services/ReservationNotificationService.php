<?php

namespace App\Services;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Exceptions\ApiException;
use App\Models\Reservation;
use App\Models\SystemClient;
use Illuminate\Support\Facades\DB;

class ReservationNotificationService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Apply a payment status notification to the reservation system.
     *
     * @param  array<string, mixed>  $payload
     * @return array{reservation: Reservation, idempotent: bool}
     */
    public function handle(Reservation $reservation, array $payload, SystemClient $client, bool $signatureValid): array
    {
        if (! $signatureValid) {
            throw ApiException::unauthorized('INVALID_SIGNATURE', 'Tanda tangan notifikasi pembayaran tidak valid.');
        }

        $eventId = trim((string) ($payload['event_id'] ?? ''));
        $invoiceNumber = trim((string) ($payload['invoice_number'] ?? ''));
        $paymentNumber = trim((string) ($payload['payment_number'] ?? ''));
        $status = strtoupper(trim((string) ($payload['status'] ?? '')));
        $amount = isset($payload['amount']) ? (int) $payload['amount'] : null;

        if ($eventId === '' || $invoiceNumber === '' || $paymentNumber === '' || ! in_array($status, ['PAID', 'FAILED'], true) || $amount === null) {
            throw ApiException::unprocessable(
                'INVALID_NOTIFICATION_PAYLOAD',
                'Payload notifikasi memerlukan event_id, invoice_number, payment_number, status, dan amount.',
            );
        }

        $invoice = $reservation->invoice()->where('number', $invoiceNumber)->first();
        $payment = $invoice?->payments()->where('number', $paymentNumber)->first();

        if (! $invoice) {
            throw ApiException::unprocessable(
                'INVOICE_NOT_FOUND',
                'Tagihan tidak ditemukan untuk reservasi ini.',
                ['invoice_number' => $invoiceNumber],
            );
        }

        if (! $payment) {
            throw ApiException::unprocessable(
                'PAYMENT_NOT_FOUND',
                'Transaksi pembayaran tidak ditemukan untuk tagihan ini.',
                ['payment_number' => $paymentNumber],
            );
        }

        if ($amount !== $payment->amount || $amount !== $invoice->total_amount) {
            $this->audit->log(
                'notification.rejected',
                "Notifikasi {$eventId} ditolak karena nominal tidak sesuai.",
                $reservation,
                [
                    'event_id' => $eventId,
                    'invoice' => $invoice->number,
                    'payment' => $payment->number,
                    'expected_amount' => $invoice->total_amount,
                    'received_amount' => $amount,
                ],
                'system_client',
                $client->id,
                $client->name,
            );

            throw ApiException::unprocessable(
                'NOTIFICATION_AMOUNT_MISMATCH',
                'Nominal notifikasi tidak sesuai dengan tagihan dan transaksi pembayaran.',
                [
                    'expected_amount' => $invoice->total_amount,
                    'payment_amount' => $payment->amount,
                    'received_amount' => $amount,
                ],
            );
        }

        $result = DB::transaction(function () use ($reservation, $invoiceNumber, $paymentNumber, $status, $eventId, $client): array {
            // Lock order: reservation -> invoice -> payment.
            $locked = Reservation::query()->whereKey($reservation->id)->lockForUpdate()->firstOrFail();
            $lockedInvoice = $locked->invoice()->where('number', $invoiceNumber)->lockForUpdate()->firstOrFail();
            $lockedPayment = $lockedInvoice->payments()->where('number', $paymentNumber)->lockForUpdate()->firstOrFail();

            if ($status === 'FAILED') {
                $this->audit->log(
                    'reservation.payment_failed_notified',
                    "Notifikasi kegagalan pembayaran {$lockedPayment->number} diterima; status reservasi tidak berubah.",
                    $locked,
                    ['event_id' => $eventId, 'invoice' => $lockedInvoice->number, 'payment' => $lockedPayment->number],
                    'system_client',
                    $client->id,
                    $client->name,
                );

                return [
                    'reservation' => $locked->fresh(['room', 'user', 'invoice.payments']),
                    'idempotent' => true,
                ];
            }

            if ($lockedInvoice->status !== InvoiceStatus::Paid || $lockedPayment->status !== PaymentStatus::Paid) {
                return ['reject' => ApiException::conflict(
                    'INVOICE_NOT_PAID',
                    'Notifikasi PAID diterima sebelum tagihan dan transaksi tercatat lunas di sistem pembayaran.',
                    [
                        'invoice_status' => $lockedInvoice->status->value,
                        'payment_status' => $lockedPayment->status->value,
                    ],
                )];
            }

            if (in_array($locked->status, [ReservationStatus::Confirmed, ReservationStatus::CheckedIn, ReservationStatus::CheckedOut], true)) {
                return [
                    'reservation' => $locked->fresh(['room', 'user', 'invoice.payments']),
                    'idempotent' => true,
                ];
            }

            if ($locked->status !== ReservationStatus::Pending) {
                $this->audit->log(
                    'reservation.payment_after_terminal',
                    "Pembayaran lunas diterima untuk reservasi {$locked->code} yang berstatus {$locked->status->label()}.",
                    $locked,
                    ['event_id' => $eventId, 'invoice' => $lockedInvoice->number, 'payment' => $lockedPayment->number],
                    'system_client',
                    $client->id,
                    $client->name,
                );

                return ['reject' => ApiException::conflict(
                    'RESERVATION_NOT_PAYABLE',
                    "Reservasi berstatus {$locked->status->label()} tidak dapat dikonfirmasi. Pembayaran perlu ditinjau untuk pengembalian dana.",
                    [
                        'reservation_status' => $locked->status->value,
                        'invoice' => $lockedInvoice->number,
                        'payment' => $lockedPayment->number,
                    ],
                )];
            }

            $locked->fill([
                'status' => ReservationStatus::Confirmed,
                'confirmed_at' => now(),
                'version' => $locked->version + 1,
            ])->save();

            $this->audit->log(
                'reservation.confirmed',
                "Reservasi {$locked->code} dikonfirmasi otomatis setelah pembayaran {$lockedPayment->number} lunas.",
                $locked,
                [
                    'event_id' => $eventId,
                    'invoice' => $lockedInvoice->number,
                    'payment' => $lockedPayment->number,
                ],
                'system_client',
                $client->id,
                $client->name,
            );

            return [
                'reservation' => $locked->fresh(['room', 'user', 'invoice.payments']),
                'idempotent' => false,
            ];
        });

        if (isset($result['reject']) && $result['reject'] instanceof ApiException) {
            throw $result['reject'];
        }

        return $result;
    }
}
