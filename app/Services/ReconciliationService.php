<?php

namespace App\Services;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\ReconciliationRun;
use App\Models\Reservation;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ReconciliationService
{
    public function __construct(
        private readonly DocumentNumberService $numbers,
        private readonly AuditLogger $audit,
        private readonly InvoiceService $invoices,
    ) {}

    /**
     * Compare reservation, invoice, and payment state and optionally repair
     * the discrepancies that can be resolved deterministically.
     *
     * @return array{run: ReconciliationRun, repaired: int, discrepancies: list<array<string, mixed>>}
     */
    public function run(?CarbonInterface $periodStart = null, ?CarbonInterface $periodEnd = null, ?User $actor = null, bool $repair = false): array
    {
        $start = ($periodStart ?? now()->subDays(30))->copy()->startOfDay();
        $end = ($periodEnd ?? now()->addDay())->copy()->endOfDay();

        $startedAt = now();
        $discrepancies = [];
        $summary = [
            'reservations_checked' => 0,
            'invoices_checked' => 0,
            'payments_checked' => 0,
            'matched' => 0,
            'discrepancies' => 0,
            'repaired' => 0,
            'unresolved' => 0,
            'by_code' => [],
            'repair_requested' => $repair,
        ];
        $repaired = 0;

        /*
         * 1. Payment PAID but invoice is not PAID, or reservation is still
         *    PENDING while its invoice is already PAID.
         */
        $paidPayments = Payment::query()
            ->with(['invoice.reservation'])
            ->where('status', PaymentStatus::Paid->value)
            ->whereBetween('paid_at', [$start, $end])
            ->orderBy('id')
            ->get();

        $summary['payments_checked'] += $paidPayments->count();

        foreach ($paidPayments as $payment) {
            $invoice = $payment->invoice;

            if (! $invoice) {
                $discrepancies[] = $this->discrepancy(
                    'PAYMENT_WITHOUT_INVOICE',
                    'Payment',
                    $payment->id,
                    $payment->number,
                    'Pembayaran lunas tidak memiliki tagihan.',
                );

                continue;
            }

            if ($invoice->status !== InvoiceStatus::Paid) {
                $resolved = false;

                if ($repair) {
                    $resolved = DB::transaction(function () use ($invoice, $payment): bool {
                        $lockedInvoice = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->first();

                        if (! $lockedInvoice || $lockedInvoice->status === InvoiceStatus::Paid) {
                            return false;
                        }

                        if (! $lockedInvoice->status->isPayable() && $lockedInvoice->status !== InvoiceStatus::Expired) {
                            return false;
                        }

                        $lockedInvoice->fill([
                            'status' => InvoiceStatus::Paid,
                            'amount_paid' => $lockedInvoice->total_amount,
                            'paid_at' => $payment->paid_at ?? now(),
                            'failed_at' => null,
                            'last_failure_reason' => null,
                        ])->save();

                        Payment::query()
                            ->where('invoice_id', $lockedInvoice->id)
                            ->where('id', '<>', $payment->id)
                            ->where('status', PaymentStatus::Pending->value)
                            ->update([
                                'status' => PaymentStatus::Failed->value,
                                'failed_at' => now(),
                                'failure_reason' => 'INVOICE_PAID_BY_OTHER_PAYMENT',
                                'updated_at' => now(),
                            ]);

                        $this->audit->log(
                            'reconciliation.invoice_repaired',
                            "Rekonsiliasi menandai tagihan {$lockedInvoice->number} lunas sesuai pembayaran {$payment->number}.",
                            $lockedInvoice,
                            ['payment' => $payment->number],
                            'system',
                        );

                        return true;
                    });
                }

                $discrepancies[] = $this->discrepancy(
                    'PAID_PAYMENT_INVOICE_NOT_PAID',
                    'Invoice',
                    $invoice->id,
                    $invoice->number,
                    "Pembayaran {$payment->number} berstatus PAID tetapi tagihan berstatus {$invoice->status->value}.",
                    $resolved,
                );

                if ($resolved) {
                    $repaired++;
                    $invoice->refresh();
                } else {
                    continue;
                }
            }

            $reservation = $invoice->reservation;

            if (! $reservation) {
                $discrepancies[] = $this->discrepancy(
                    'INVOICE_WITHOUT_RESERVATION',
                    'Invoice',
                    $invoice->id,
                    $invoice->number,
                    'Tagihan tidak terhubung ke reservasi mana pun.',
                );

                continue;
            }

            if ($reservation->status === ReservationStatus::Pending) {
                $resolved = false;

                if ($repair) {
                    $resolved = DB::transaction(function () use ($reservation): bool {
                        $locked = Reservation::query()->whereKey($reservation->id)->lockForUpdate()->first();

                        if (! $locked || $locked->status !== ReservationStatus::Pending) {
                            return false;
                        }

                        $locked->fill([
                            'status' => ReservationStatus::Confirmed,
                            'confirmed_at' => now(),
                            'version' => $locked->version + 1,
                        ])->save();

                        $this->audit->log(
                            'reconciliation.reservation_repaired',
                            "Rekonsiliasi mengonfirmasi reservasi {$locked->code} karena tagihannya sudah lunas.",
                            $locked,
                            ['source' => 'reconciliation'],
                            'system',
                        );

                        return true;
                    });
                }

                if ($reservation->status === ReservationStatus::Expired || $reservation->status === ReservationStatus::Cancelled) {
                    $discrepancies[] = $this->discrepancy(
                        'PAID_INVOICE_ON_PENDING_RESERVATION',
                        'Reservation',
                        $reservation->id,
                        $reservation->code,
                        "Tagihan {$invoice->number} lunas tetapi reservasi berstatus {$reservation->status->label()}; perlu peninjauan pengembalian dana.",
                    );
                } else {
                    $discrepancies[] = $this->discrepancy(
                        'RESERVATION_NOT_SYNCED',
                        'Reservation',
                        $reservation->id,
                        $reservation->code,
                        "Tagihan {$invoice->number} sudah lunas tetapi reservasi masih berstatus PENDING (notifikasi sistem pembayaran belum diterima).",
                        $resolved,
                    );

                    if ($resolved) {
                        $repaired++;
                    }
                }
            } elseif (! in_array($reservation->status, [ReservationStatus::Confirmed, ReservationStatus::CheckedIn, ReservationStatus::CheckedOut], true)) {
                $discrepancies[] = $this->discrepancy(
                    'PAID_INVOICE_ON_PENDING_RESERVATION',
                    'Reservation',
                    $reservation->id,
                    $reservation->code,
                    "Tagihan {$invoice->number} lunas tetapi reservasi berstatus {$reservation->status->label()}; perlu peninjauan pengembalian dana.",
                );
            }
        }

        /*
         * 2. Reservation CONFIRMED or CHECKED_IN while its invoice is not PAID
         *    (or missing). This is a serious inconsistency and is reported only.
         */
        $confirmedWithoutPaid = Reservation::query()
            ->with('invoice')
            ->whereIn('status', [
                ReservationStatus::Confirmed->value,
                ReservationStatus::CheckedIn->value,
            ])
            ->whereBetween('created_at', [$start, $end])
            ->orderBy('id')
            ->get();

        foreach ($confirmedWithoutPaid as $reservation) {
            $invoice = $reservation->invoice;

            if (! $invoice) {
                $discrepancies[] = $this->discrepancy(
                    'RESERVATION_CONFIRMED_WITHOUT_INVOICE',
                    'Reservation',
                    $reservation->id,
                    $reservation->code,
                    'Reservasi sudah dikonfirmasi tetapi belum memiliki tagihan.',
                );

                continue;
            }

            if ($invoice->status !== InvoiceStatus::Paid) {
                $discrepancies[] = $this->discrepancy(
                    'RESERVATION_CONFIRMED_INVOICE_UNPAID',
                    'Reservation',
                    $reservation->id,
                    $reservation->code,
                    "Reservasi berstatus {$reservation->status->value} tetapi tagihan {$invoice->number} berstatus {$invoice->status->value}.",
                );
            }
        }

        /*
         * 3. Invoice PAID whose amount_paid does not equal total_amount or
         *    that has no PAID payment backing it.
         */
        $paidInvoices = Invoice::query()
            ->with(['payments', 'reservation'])
            ->where('status', InvoiceStatus::Paid->value)
            ->whereBetween('updated_at', [$start, $end])
            ->orderBy('id')
            ->get();

        $summary['invoices_checked'] += $paidInvoices->count();

        foreach ($paidInvoices as $invoice) {
            $paidPayment = $invoice->payments->firstWhere('status', PaymentStatus::Paid);

            if (! $paidPayment) {
                $discrepancies[] = $this->discrepancy(
                    'PAID_INVOICE_WITHOUT_PAYMENT',
                    'Invoice',
                    $invoice->id,
                    $invoice->number,
                    'Tagihan berstatus PAID tetapi tidak ada transaksi pembayaran berstatus PAID.',
                );
            } elseif ($invoice->amount_paid !== $invoice->total_amount) {
                $discrepancies[] = $this->discrepancy(
                    'INVOICE_AMOUNT_PAID_MISMATCH',
                    'Invoice',
                    $invoice->id,
                    $invoice->number,
                    "Nominal terbayar ({$invoice->amount_paid}) tidak sama dengan total tagihan ({$invoice->total_amount}).",
                );
            }
        }

        /*
         * 4. Invoice payable and overdue -> expire so the room is released.
         */
        $expiredCount = 0;

        if ($repair) {
            $result = $this->invoices->expireDue($start, $end);
            $expiredCount = $result['expired_invoices'];

            if ($expiredCount > 0) {
                $repaired += $expiredCount;
                $discrepancies[] = $this->discrepancy(
                    'OVERDUE_INVOICES_EXPIRED',
                    'Invoice',
                    null,
                    null,
                    "{$expiredCount} tagihan lewat jatuh tempo telah di kedaluwarsakan.",
                    true,
                );
            }
        } else {
            $overdue = Invoice::query()
                ->payable()
                ->where('due_date', '<=', now())
                ->whereBetween('created_at', [$start, $end])
                ->count();

            if ($overdue > 0) {
                $discrepancies[] = $this->discrepancy(
                    'OVERDUE_INVOICE_PENDING',
                    'Invoice',
                    null,
                    null,
                    "{$overdue} tagihan sudah lewat jatuh tempo tetapi belum kedaluwarsa.",
                );
            }
        }

        $reservationsChecked = Reservation::query()
            ->whereBetween('created_at', [$start, $end])
            ->count();

        $summary['reservations_checked'] = $reservationsChecked;
        $summary['payments_checked'] += Payment::query()
            ->whereBetween('created_at', [$start, $end])
            ->whereNotIn('id', $paidPayments->pluck('id'))
            ->count();
        $summary['discrepancies'] = count($discrepancies);
        $summary['repaired'] = $repaired;
        $summary['unresolved'] = count(array_filter($discrepancies, fn (array $item) => ! $item['resolved']));
        $summary['matched'] = max(0, $summary['invoices_checked'] - collect($discrepancies)
            ->where('entity_type', 'Invoice')
            ->whereNotNull('entity_id')
            ->count());
        $summary['by_code'] = collect($discrepancies)
            ->countBy('code')
            ->sortKeys()
            ->all();

        $run = ReconciliationRun::query()->create([
            'code' => $this->numbers->next('reconciliation'),
            'period_start' => $start->toDateString(),
            'period_end' => $end->toDateString(),
            'status' => $summary['unresolved'] > 0 ? 'COMPLETED_WITH_FINDINGS' : 'COMPLETED',
            'summary' => $summary,
            'discrepancies' => $discrepancies,
            'repaired_count' => $repaired,
            'run_by' => $actor?->id,
            'started_at' => $startedAt,
            'finished_at' => now(),
        ]);

        $this->audit->log(
            'reconciliation.completed',
            "Rekonsiliasi {$run->code} selesai: {$summary['discrepancies']} temuan, {$repaired} diperbaiki.",
            $run,
            [
                'repair' => $repair,
                'period_start' => $start->toDateString(),
                'period_end' => $end->toDateString(),
            ],
            $actor?->id ? 'user' : 'system',
            $actor?->id,
            $actor?->name,
        );

        return [
            'run' => $run->fresh(),
            'repaired' => $repaired,
            'discrepancies' => $discrepancies,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function discrepancy(
        string $code,
        string $entityType,
        ?int $entityId,
        ?string $reference,
        string $message,
        ?bool $resolved = null,
    ): array {
        return [
            'id' => (string) Str::uuid(),
            'code' => $code,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'reference' => $reference,
            'message' => $message,
            'resolved' => $resolved ?? false,
            'detected_at' => now()->toIso8601String(),
        ];
    }
}
