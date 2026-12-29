<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\ReconciliationRunRequest;
use App\Http\Resources\ReconciliationRunResource;
use App\Models\ReconciliationRun;
use App\Services\ReconciliationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

class ReconciliationController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly ReconciliationService $reconciliation) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', ReconciliationRun::class);

        $page = $this->pageParams(10, 50);

        $runs = ReconciliationRun::query()
            ->with('runner')
            ->latest('id')
            ->paginate($page['per_page'], ['*'], 'page', $page['page']);

        return $this->paginated(ReconciliationRunResource::collection($runs), 'Riwayat rekonsiliasi.');
    }

    public function show(ReconciliationRun $run): JsonResponse
    {
        Gate::authorize('view', $run);

        $run->load('runner');

        return $this->respond(new ReconciliationRunResource($run), 'Detail rekonsiliasi.');
    }

    public function store(ReconciliationRunRequest $request): JsonResponse
    {
        Gate::authorize('run', ReconciliationRun::class);

        $data = $request->validated();
        $repair = (bool) ($data['repair'] ?? false);

        if ($repair) {
            Gate::authorize('repair', ReconciliationRun::class);
        }

        $start = isset($data['period_start']) ? Carbon::parse($data['period_start']) : null;
        $end = isset($data['period_end']) ? Carbon::parse($data['period_end']) : null;

        $result = $this->reconciliation->run($start, $end, $request->user(), $repair);
        $run = $result['run']->load('runner');

        $message = $repair
            ? "Rekonsiliasi selesai: {$run->summary['discrepancies']} temuan, {$result['repaired']} diperbaiki."
            : "Rekonsiliasi selesai: {$run->summary['discrepancies']} temuan ditemukan (mode laporan).";

        return $this->respond(new ReconciliationRunResource($run), $message, 201);
    }
}
