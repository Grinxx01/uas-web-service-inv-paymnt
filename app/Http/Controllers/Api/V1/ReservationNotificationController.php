<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreReservationNotificationRequest;
use App\Http\Resources\ReservationResource;
use App\Models\Reservation;
use App\Models\SystemClient;
use App\Services\ReservationNotificationService;
use Illuminate\Http\JsonResponse;

class ReservationNotificationController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly ReservationNotificationService $notifications) {}

    public function store(StoreReservationNotificationRequest $request, Reservation $reservation): JsonResponse
    {
        /** @var SystemClient $client */
        $client = $request->attributes->get('system_client');
        $signatureValid = (bool) $request->attributes->get('signature_valid', false);

        $result = $this->notifications->handle($reservation, $request->validated(), $client, $signatureValid);
        $fresh = $result['reservation']->fresh(['room', 'user', 'invoice.payments']);

        return $this->respond(
            new ReservationResource($fresh),
            $result['idempotent'] ? 'Notifikasi pembayaran sudah pernah diproses (idempoten).' : 'Notifikasi pembayaran diterima dan reservasi dikonfirmasi.',
            200,
            ['idempotent' => $result['idempotent']],
        );
    }
}
