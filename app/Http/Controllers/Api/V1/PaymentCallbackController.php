<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\CallbackPaymentRequest;
use App\Http\Resources\PaymentResource;
use App\Models\Payment;
use App\Models\SystemClient;
use App\Services\PaymentCallbackService;
use App\Services\SystemIntegrationService;
use Illuminate\Http\JsonResponse;

class PaymentCallbackController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly PaymentCallbackService $callbacks,
        private readonly SystemIntegrationService $integration,
    ) {}

    public function update(CallbackPaymentRequest $request, Payment $payment): JsonResponse
    {
        /** @var SystemClient $client */
        $client = $request->attributes->get('system_client');
        $signatureValid = (bool) $request->attributes->get('signature_valid', false);

        $result = $this->callbacks->handle(
            $payment,
            $request->validated(),
            $client,
            $signatureValid,
            [
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ],
        );

        $sync = null;

        if ($result['notify']) {
            $sync = $this->integration->notifyReservation($result['payment']);
        }

        /** @var Payment $fresh */
        $fresh = $result['payment'];
        $fresh = $fresh->fresh(['invoice.reservation.room', 'invoice.payments', 'initiator', 'callbacks']);

        return $this->respond(
            [
                'payment' => new PaymentResource($fresh),
                'reservation_sync' => $sync,
            ],
            $result['idempotent'] ? 'Callback sudah pernah diproses sebelumnya (idempoten).' : 'Callback pembayaran berhasil diproses.',
            200,
            ['idempotent' => $result['idempotent']],
        );
    }
}
