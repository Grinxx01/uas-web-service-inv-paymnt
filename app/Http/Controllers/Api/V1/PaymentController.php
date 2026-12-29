<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Concerns\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\CallbackSandboxRequest;
use App\Http\Requests\SimulatePaymentRequest;
use App\Http\Requests\StorePaymentRequest;
use App\Http\Resources\PaymentResource;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\PaymentService;
use App\Services\SystemIntegrationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class PaymentController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly PaymentService $payments,
        private readonly SystemIntegrationService $integration,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $page = $this->pageParams(10, 50);
        $user = $request->user();

        $payments = Payment::query()
            ->with(['invoice.reservation.room', 'initiator'])
            ->whereHas('invoice', fn ($query) => $query->visibleTo($user))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')->toString()))
            ->when($request->filled('method'), fn ($query) => $query->where('method', $request->string('method')->toString()))
            ->when($request->filled('invoice_id'), fn ($query) => $query->where('invoice_id', $request->integer('invoice_id')))
            ->when($request->filled('search'), fn ($query) => $query->search($request->string('search')->toString()))
            ->latest('id')
            ->paginate($page['per_page'], ['*'], 'page', $page['page']);

        return $this->paginated(PaymentResource::collection($payments), 'Daftar transaksi pembayaran.');
    }

    public function show(Payment $payment, Request $request): JsonResponse
    {
        Gate::authorize('view', $payment);

        $payment->load(['invoice.reservation.room', 'initiator', 'callbacks']);

        return $this->respond(new PaymentResource($payment), 'Detail transaksi pembayaran.');
    }

    public function store(StorePaymentRequest $request, Invoice $invoice): JsonResponse
    {
        Gate::authorize('pay', $invoice);

        $idempotencyKey = $request->header('Idempotency-Key');
        $idempotencyKey = is_string($idempotencyKey) && trim($idempotencyKey) !== '' ? trim($idempotencyKey) : null;

        $result = $this->payments->initiate($invoice, $request->user(), $request->validated(), $idempotencyKey);
        $payment = $result['payment'];

        return $this->respond(
            new PaymentResource($payment),
            $result['idempotent'] ? 'Transaksi pembayaran yang sama sudah pernah dibuat (idempoten).' : 'Transaksi pembayaran dibuat dan menunggu konfirmasi gateway.',
            $result['idempotent'] ? 200 : 201,
            ['idempotent' => $result['idempotent']],
        );
    }

    public function simulate(SimulatePaymentRequest $request, Payment $payment): JsonResponse
    {
        Gate::authorize('simulate', $payment);

        if (! config('integration.demo_mode')) {
            throw ApiException::forbidden('DEMO_DISABLED', 'Mode simulasi pembayaran sedang dinonaktifkan.');
        }

        $data = $request->validated();
        $result = $this->integration->simulateGateway($payment, $data['outcome'], $data['reason'] ?? null);

        /** @var Payment $fresh */
        $fresh = $result['payment'];
        $fresh->load(['invoice.reservation.room', 'invoice.payments', 'initiator', 'callbacks']);

        $message = $data['outcome'] === 'success'
            ? 'Simulasi gateway berhasil: pembayaran lunas dan reservasi dikonfirmasi.'
            : 'Simulasi gateway menolak pembayaran. Tagihan dapat dicoba kembali.';

        return $this->respond(
            [
                'payment' => new PaymentResource($fresh),
                'idempotent' => $result['idempotent'] ?? false,
                'reservation_sync' => $result['reservation_sync'] ?? null,
            ],
            $message,
        );
    }

    public function callbackSandbox(CallbackSandboxRequest $request, Payment $payment): JsonResponse
    {
        Gate::authorize('callbackSandbox', $payment);

        if (! config('integration.demo_mode')) {
            throw ApiException::forbidden('DEMO_DISABLED', 'Mode simulasi callback sedang dinonaktifkan.');
        }

        $data = $request->validated();
        $validSignature = $request->has('valid_signature') ? $request->boolean('valid_signature') : true;

        $result = $this->integration->callbackSandbox(
            $payment,
            $data['status'],
            $validSignature,
            isset($data['amount']) ? (int) $data['amount'] : null,
            $data['reason'] ?? null,
        );

        $fresh = $payment->fresh(['invoice.reservation.room', 'invoice.payments', 'initiator', 'callbacks']);

        return $this->respond([
            'sandbox' => $result,
            'payment' => $fresh ? new PaymentResource($fresh) : null,
        ], $result['message'] ?? 'Simulasi callback selesai.');
    }
}
