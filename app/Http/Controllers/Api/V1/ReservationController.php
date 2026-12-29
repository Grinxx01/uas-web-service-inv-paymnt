<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreReservationRequest;
use App\Http\Requests\TransitionReservationRequest;
use App\Http\Requests\UpdateReservationRequest;
use App\Http\Resources\InvoiceResource;
use App\Http\Resources\ReservationResource;
use App\Models\Reservation;
use App\Services\ReservationService;
use App\Services\SystemIntegrationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ReservationController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly ReservationService $reservations,
        private readonly SystemIntegrationService $integration,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $page = $this->pageParams(10, 50);
        $user = $request->user();

        $reservations = Reservation::query()
            ->with(['room', 'user', 'invoice'])
            ->visibleTo($user)
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')->toString()))
            ->when($request->filled('room_id'), fn ($query) => $query->where('room_id', $request->integer('room_id')))
            ->when($request->filled('search'), fn ($query) => $query->search($request->string('search')->toString()))
            ->latest('id')
            ->paginate($page['per_page'], ['*'], 'page', $page['page']);

        return $this->paginated(ReservationResource::collection($reservations), 'Daftar reservasi.');
    }

    public function store(StoreReservationRequest $request): JsonResponse
    {
        $reservation = $this->reservations->create($request->validated(), $request->user());

        return $this->respond(new ReservationResource($reservation), 'Reservasi berhasil dibuat. Selesaikan pembayaran untuk konfirmasi.', 201);
    }

    public function show(Reservation $reservation, Request $request): JsonResponse
    {
        Gate::authorize('view', $reservation);

        $reservation->load(['room', 'user', 'invoice.payments', 'invoice.reservation', 'payments']);

        return $this->respond(new ReservationResource($reservation), 'Detail reservasi.');
    }

    public function update(UpdateReservationRequest $request, Reservation $reservation): JsonResponse
    {
        Gate::authorize('update', $reservation);

        $updated = $this->reservations->update($reservation, $request->validated(), $request->user());

        return $this->respond(new ReservationResource($updated), 'Reservasi berhasil diperbarui.');
    }

    public function transition(TransitionReservationRequest $request, Reservation $reservation): JsonResponse
    {
        $data = $request->validated();
        $status = $data['status'];

        match ($status) {
            'CANCELLED' => Gate::authorize('cancel', $reservation),
            'CHECKED_IN' => Gate::authorize('checkIn', $reservation),
            'CHECKED_OUT' => Gate::authorize('checkOut', $reservation),
        };

        $updated = $this->reservations->transition($reservation, $status, $data, $request->user());

        $message = match ($status) {
            'CANCELLED' => 'Reservasi berhasil dibatalkan.',
            'CHECKED_IN' => 'Tamu berhasil check-in.',
            'CHECKED_OUT' => 'Tamu berhasil check-out.',
        };

        return $this->respond(new ReservationResource($updated), $message);
    }

    public function issueInvoice(Reservation $reservation, Request $request): JsonResponse
    {
        Gate::authorize('issueInvoice', $reservation);

        $result = $this->integration->requestInvoice($reservation, 'reservation:'.$reservation->code.':invoice');
        $invoice = $result['invoice']->fresh(['reservation.room', 'reservation.invoice', 'payments', 'client']);

        return $this->respond(
            new InvoiceResource($invoice),
            $result['created'] ? 'Tagihan berhasil diterbitkan oleh sistem pembayaran.' : 'Tagihan untuk reservasi ini sudah pernah diterbitkan.',
            $result['created'] ? 201 : 200,
            [
                'created' => $result['created'],
                'integration_log_id' => $result['log']->id,
            ],
        );
    }
}
