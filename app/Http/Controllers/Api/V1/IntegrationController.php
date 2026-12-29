<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Concerns\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSystemClientRequest;
use App\Http\Requests\UpdateSystemClientRequest;
use App\Http\Resources\IntegrationLogResource;
use App\Http\Resources\SystemClientResource;
use App\Models\IntegrationLog;
use App\Models\SystemClient;
use App\Services\AuditLogger;
use App\Services\SystemIntegrationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class IntegrationController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly SystemIntegrationService $integration,
    ) {}

    public function logs(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', IntegrationLog::class);

        $page = $this->pageParams(15, 100);

        $logs = IntegrationLog::query()
            ->when($request->filled('system'), fn ($query) => $query->where('system', $request->string('system')->toString()))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')->toString()))
            ->when($request->filled('direction'), fn ($query) => $query->where('direction', $request->string('direction')->toString()))
            ->when($request->filled('search'), function ($query) use ($request): void {
                $term = '%'.$request->string('search')->toString().'%';
                $query->where(fn ($inner) => $inner->whereLike('endpoint', $term)->orWhereLike('error', $term)->orWhereLike('system', $term));
            })
            ->latest('id')
            ->paginate($page['per_page'], ['*'], 'page', $page['page']);

        return $this->paginated(IntegrationLogResource::collection($logs), 'Log integrasi sistem.');
    }

    public function clients(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', SystemClient::class);

        $clients = SystemClient::query()->orderBy('name')->get();

        return $this->respond(SystemClientResource::collection($clients)->resolve($request), 'Daftar klien sistem.');
    }

    public function storeClient(StoreSystemClientRequest $request): JsonResponse
    {
        Gate::authorize('create', SystemClient::class);

        $data = $request->validated();
        $plainKey = 'arsk_'.Str::lower(Str::random(40));
        $requiresSecret = in_array('payments:callback', $data['scopes'], true)
            || in_array('reservations:write', $data['scopes'], true)
            || $request->boolean('signing_secret');
        $secret = $requiresSecret ? 'whsec_'.Str::lower(Str::random(40)) : null;

        $client = SystemClient::query()->create([
            'name' => $data['name'],
            'client_id' => $data['client_id'],
            'key_hash' => SystemClient::hashKey($plainKey),
            'key_prefix' => substr($plainKey, 0, 14),
            'signing_secret' => $secret,
            'scopes' => $data['scopes'],
            'allowed_ips' => $data['allowed_ips'] ?? null,
            'is_active' => true,
        ]);

        $this->audit->log(
            'system_client.created',
            "Klien sistem {$client->name} ({$client->client_id}) dibuat.",
            $client,
            ['scopes' => $client->scopes, 'has_signing_secret' => $secret !== null],
        );

        return $this->respond([
            'client' => new SystemClientResource($client),
            'api_key' => $plainKey,
            'signing_secret' => $secret,
        ], 'Klien sistem dibuat. Simpan API key dan signing secret sekarang; keduanya tidak akan ditampilkan lagi.', 201);
    }

    public function updateClient(UpdateSystemClientRequest $request, SystemClient $client): JsonResponse
    {
        Gate::authorize('update', $client);

        $data = $request->validated();

        if (array_key_exists('is_active', $data)) {
            $data['revoked_at'] = $data['is_active'] ? null : now();
        }

        if (array_key_exists('allowed_ips', $data) && $data['allowed_ips'] === []) {
            $data['allowed_ips'] = null;
        }

        $client->fill($data)->save();

        $this->audit->log(
            'system_client.updated',
            "Klien sistem {$client->name} ({$client->client_id}) diperbarui.",
            $client,
            ['scopes' => $client->scopes, 'is_active' => $client->is_active],
        );

        return $this->respond(new SystemClientResource($client->fresh()), 'Klien sistem berhasil diperbarui.');
    }

    public function rotateClient(SystemClient $client): JsonResponse
    {
        Gate::authorize('rotate', $client);

        $result = $this->integration->rotateClient($client, request()->user());

        return $this->respond([
            'client' => new SystemClientResource($result['client']),
            'api_key' => $result['api_key'],
            'signing_secret' => $result['signing_secret'],
        ], 'Kredensial klien sistem berhasil dirotasi. Simpan kredensial baru sekarang; tidak akan ditampilkan lagi.');
    }

    public function revokeClient(SystemClient $client): JsonResponse
    {
        Gate::authorize('revoke', $client);

        if ($client->isRevoked()) {
            throw ApiException::conflict('CLIENT_ALREADY_REVOKED', "Klien sistem {$client->name} sudah dicabut.");
        }

        $client->fill(['is_active' => false, 'revoked_at' => now()])->save();

        $this->audit->log(
            'system_client.revoked',
            "Klien sistem {$client->name} ({$client->client_id}) dicabut aksesnya.",
            $client,
        );

        return $this->respond(new SystemClientResource($client->fresh()), 'Akses klien sistem berhasil dicabut.');
    }
}
