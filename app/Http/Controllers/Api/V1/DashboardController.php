<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Enums\RoomStatus;
use App\Http\Controllers\Concerns\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Resources\PaymentResource;
use App\Http\Resources\ReservationResource;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\Room;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    use ApiResponse;

    public function summary(Request $request): JsonResponse
    {
        $user = $request->user();

        $reservationQuery = Reservation::query()->visibleTo($user);
        $invoiceQuery = Invoice::query()->visibleTo($user);
        $paymentQuery = Payment::query()->whereHas('invoice', fn ($query) => $query->visibleTo($user));

        $reservationByStatus = array_fill_keys(array_column(ReservationStatus::cases(), 'value'), 0);

        foreach ((clone $reservationQuery)->selectRaw('status, COUNT(*) as aggregate')->groupBy('status')->pluck('aggregate', 'status') as $status => $count) {
            $reservationByStatus[$status] = (int) $count;
        }

        $invoiceByStatus = array_fill_keys(array_column(InvoiceStatus::cases(), 'value'), 0);
        $invoiceTotals = ['outstanding' => 0, 'paid' => 0, 'billed' => 0];

        $invoiceRows = (clone $invoiceQuery)->selectRaw('status, COUNT(*) as aggregate, SUM(total_amount) as total, SUM(amount_paid) as paid')->groupBy('status')->get();

        foreach ($invoiceRows as $row) {
            $status = $row->status instanceof InvoiceStatus ? $row->status->value : (string) $row->status;
            $invoiceByStatus[$status] = (int) $row->aggregate;
            $invoiceTotals['billed'] += (int) $row->total;
            $invoiceTotals['paid'] += (int) $row->paid;

            if (in_array($status, [InvoiceStatus::Unpaid->value, InvoiceStatus::Failed->value], true)) {
                $invoiceTotals['outstanding'] += max(0, (int) $row->total - (int) $row->paid);
            }
        }

        $paymentByStatus = array_fill_keys(array_column(PaymentStatus::cases(), 'value'), 0);
        $paymentTotals = ['collected' => 0];

        $paymentRows = (clone $paymentQuery)->selectRaw('status, COUNT(*) as aggregate, SUM(amount) as total')->groupBy('status')->get();

        foreach ($paymentRows as $row) {
            $status = $row->status instanceof PaymentStatus ? $row->status->value : (string) $row->status;
            $paymentByStatus[$status] = (int) $row->aggregate;

            if ($status === PaymentStatus::Paid->value) {
                $paymentTotals['collected'] = (int) $row->total;
            }
        }

        $monthStart = now()->startOfMonth()->subMonths(5);
        $paidPayments = (clone $paymentQuery)
            ->where('status', PaymentStatus::Paid->value)
            ->where('paid_at', '>=', $monthStart)
            ->get(['amount', 'paid_at']);

        $revenueByMonth = [];

        for ($i = 5; $i >= 0; $i--) {
            $month = now()->startOfMonth()->subMonths($i);
            $revenueByMonth[$month->format('Y-m')] = [
                'label' => $month->translatedFormat('M Y'),
                'total' => 0,
            ];
        }

        foreach ($paidPayments as $payment) {
            $key = $payment->paid_at?->format('Y-m');

            if ($key !== null && isset($revenueByMonth[$key])) {
                $revenueByMonth[$key]['total'] += (int) $payment->amount;
            }
        }

        $roomCounts = Room::query()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $rooms = [
            'total' => Room::query()->count(),
            'available' => (int) ($roomCounts[RoomStatus::Available->value] ?? 0),
            'maintenance' => (int) ($roomCounts[RoomStatus::Maintenance->value] ?? 0),
            'inactive' => (int) ($roomCounts[RoomStatus::Inactive->value] ?? 0),
        ];

        $recentReservations = (clone $reservationQuery)
            ->with(['room', 'invoice'])
            ->latest('id')
            ->limit(5)
            ->get();

        $recentPayments = (clone $paymentQuery)
            ->with(['invoice.reservation.room', 'initiator'])
            ->latest('id')
            ->limit(5)
            ->get();

        $upcoming = (clone $reservationQuery)
            ->with(['room', 'invoice'])
            ->whereIn('status', [ReservationStatus::Confirmed->value, ReservationStatus::CheckedIn->value])
            ->where('check_in', '>=', today()->subDays(1))
            ->orderBy('check_in')
            ->limit(4)
            ->get();

        return $this->respond([
            'scope' => $user->role->value,
            'role_label' => $user->role->label(),
            'metrics' => [
                'reservations_total' => array_sum($reservationByStatus),
                'reservations_active' => $reservationByStatus[ReservationStatus::Pending->value]
                    + $reservationByStatus[ReservationStatus::Confirmed->value]
                    + $reservationByStatus[ReservationStatus::CheckedIn->value],
                'invoices_total' => array_sum($invoiceByStatus),
                'payments_total' => array_sum($paymentByStatus),
                'revenue_collected' => $paymentTotals['collected'],
                'outstanding_amount' => $invoiceTotals['outstanding'],
                'billed_amount' => $invoiceTotals['billed'],
                'payment_success_rate' => ($paymentByStatus[PaymentStatus::Paid->value] + $paymentByStatus[PaymentStatus::Failed->value]) > 0
                    ? round(($paymentByStatus[PaymentStatus::Paid->value] / ($paymentByStatus[PaymentStatus::Paid->value] + $paymentByStatus[PaymentStatus::Failed->value])) * 100, 1)
                    : 0,
            ],
            'reservations_by_status' => $reservationByStatus,
            'invoices_by_status' => $invoiceByStatus,
            'payments_by_status' => $paymentByStatus,
            'rooms' => $rooms,
            'revenue_by_month' => array_values($revenueByMonth),
            'recent_reservations' => ReservationResource::collection($recentReservations)->resolve($request),
            'recent_payments' => PaymentResource::collection($recentPayments)->resolve($request),
            'upcoming_stays' => ReservationResource::collection($upcoming)->resolve($request),
        ], 'Ringkasan dashboard.');
    }
}
