<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Resources\AuditLogResource;
use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AuditLogController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', AuditLog::class);

        $page = $this->pageParams(20, 100);

        $logs = AuditLog::query()
            ->when($request->filled('action'), fn ($query) => $query->where('action', $request->string('action')->toString()))
            ->when($request->filled('actor_type'), fn ($query) => $query->where('actor_type', $request->string('actor_type')->toString()))
            ->when($request->filled('search'), function ($query) use ($request): void {
                $term = '%'.$request->string('search')->toString().'%';
                $query->where(fn ($inner) => $inner
                    ->whereLike('description', $term)
                    ->orWhereLike('actor_name', $term)
                    ->orWhereLike('action', $term));
            })
            ->latest('id')
            ->paginate($page['per_page'], ['*'], 'page', $page['page']);

        return $this->paginated(AuditLogResource::collection($logs), 'Log audit.');
    }
}
