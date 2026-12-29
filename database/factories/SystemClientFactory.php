<?php

namespace Database\Factories;

use App\Models\SystemClient;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<SystemClient>
 */
class SystemClientFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $plainKey = 'arsk_'.Str::lower(Str::random(40));

        return [
            'name' => fake()->company().' Integration',
            'client_id' => 'client-'.Str::lower(Str::random(8)),
            'key_hash' => SystemClient::hashKey($plainKey),
            'key_prefix' => substr($plainKey, 0, 14),
            'signing_secret' => null,
            'scopes' => ['*'],
            'allowed_ips' => null,
            'is_active' => true,
            'revoked_at' => null,
        ];
    }

    public function withCredentials(string $plainKey, ?string $secret = null): static
    {
        return $this->state(fn () => [
            'key_hash' => SystemClient::hashKey($plainKey),
            'key_prefix' => substr($plainKey, 0, 14),
            'signing_secret' => $secret,
        ]);
    }

    public function revoked(): static
    {
        return $this->state(fn () => [
            'is_active' => false,
            'revoked_at' => now(),
        ]);
    }
}
