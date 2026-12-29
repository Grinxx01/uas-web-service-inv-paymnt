<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Exceptions\ApiException;
use App\Models\SystemClient;
use Illuminate\Http\Request;

class SystemClientAuthenticator
{
    /**
     * @param  list<string>  $scopes
     */
    public function authenticate(Request $request, array $scopes = []): SystemClient
    {
        $clientId = trim((string) $request->header('X-Client-Id', ''));
        $apiKey = trim((string) $request->header('X-API-Key', ''));

        if ($clientId === '' || $apiKey === '') {
            throw ApiException::unauthorized(
                'MISSING_API_KEY',
                'Header X-Client-Id dan X-API-Key wajib dikirim untuk endpoint sistem.',
            );
        }

        $client = SystemClient::query()
            ->where('client_id', $clientId)
            ->first();

        if (! $client || ! $client->verifyKey($apiKey)) {
            throw ApiException::unauthorized(
                'INVALID_API_KEY',
                'Kredensial sistem tidak valid atau sudah dicabut.',
            );
        }

        if (! $client->is_active || $client->revoked_at !== null) {
            throw ApiException::unauthorized(
                'CLIENT_REVOKED',
                'Kredensial sistem telah dinonaktifkan. Hubungi administrator pembayaran.',
            );
        }

        if ($client->allowed_ips !== null && $client->allowed_ips !== []) {
            $allowed = collect($client->allowed_ips)->contains(fn (string $ip) => $ip === $request->ip());

            if (! $allowed) {
                throw ApiException::forbidden(
                    'IP_NOT_ALLOWED',
                    'Alamat IP pemanggil tidak termasuk daftar yang diizinkan.',
                );
            }
        }

        foreach ($scopes as $scope) {
            if (! $client->hasScope($scope)) {
                throw ApiException::forbidden(
                    'INSUFFICIENT_SCOPE',
                    "Kredensial sistem tidak memiliki scope [{$scope}].",
                );
            }
        }

        $client->forceFill(['last_used_at' => now()])->saveQuietly();

        return $client;
    }

    public function canUseSystemClient(Request $request): bool
    {
        return $request->hasHeader('X-API-Key') && $request->hasHeader('X-Client-Id');
    }

    public function isStaffRole(UserRole $role): bool
    {
        return $role->isStaff();
    }
}
