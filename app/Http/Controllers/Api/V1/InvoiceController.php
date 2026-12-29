<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Concerns\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreInvoiceRequest;
use App\Http\Resources\InvoiceResource;
use App\Models\Invoice;
use App\Models\Reservation;
use App\Models\SystemClient;
use App\Services\InvoiceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class InvoiceController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly InvoiceService $invoices) {}

    public function index(Request $request): JsonResponse
    {
        $page = $this->pageParams(10, 50);
        $user = $request->user();

        $invoices = Invoice::query()
            ->with(['reservation.room', 'payments'])
            ->visibleTo($user)
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')->toString()))
            ->when($request->boolean('payable'), fn ($query) => $query->payable())
            ->when($request->filled('search'), fn ($query) => $query->search($request->string('search')->toString()))
            ->latest('id')
            ->paginate($page['per_page'], ['*'], 'page', $page['page']);

        return $this->paginated(InvoiceResource::collection($invoices), 'Daftar tagihan.');
    }

    public function show(Invoice $invoice, Request $request): JsonResponse
    {
        /** @var SystemClient|null $client */
        $client = $request->attributes->get('system_client');

        if (! $client instanceof SystemClient) {
            Gate::authorize('view', $invoice);
        }

        $invoice->load(['reservation.room', 'payments', 'client']);

        return $this->respond(new InvoiceResource($invoice), 'Detail tagihan.');
    }

    public function store(StoreInvoiceRequest $request): JsonResponse
    {
        /** @var SystemClient $client */
        $client = $request->attributes->get('system_client');
        $data = $request->validated();

        $reservation = Reservation::query()->where('code', $data['reservation_id'])->first();

        if (! $reservation && ctype_digit((string) $data['reservation_id'])) {
            $reservation = Reservation::query()->find((int) $data['reservation_id']);
        }

        if (! $reservation) {
            throw ApiException::unprocessable(
                'RESERVATION_NOT_FOUND',
                'Reservasi yang diminta tidak ditemukan.',
                ['reservation_id' => $data['reservation_id']],
            );
        }

        $idempotencyKey = $request->header('Idempotency-Key');
        $idempotencyKey = is_string($idempotencyKey) && trim($idempotencyKey) !== '' ? trim($idempotencyKey) : null;

        $result = $this->invoices->issueFromReservation($reservation, $data, $client, $idempotencyKey);
        $invoice = $result['invoice']->fresh(['reservation.room', 'payments', 'client']);

        return $this->respond(
            new InvoiceResource($invoice),
            $result['created'] ? 'Tagihan berhasil diterbitkan.' : 'Permintaan tagihan sudah pernah diproses (idempoten).',
            $result['created'] ? 201 : 200,
            ['created' => $result['created'], 'idempotent' => ! $result['created']],
        );
    }
}
