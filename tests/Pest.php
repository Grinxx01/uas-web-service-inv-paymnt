<?php

use App\Models\SystemClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/**
 * Create the three demo system clients with deterministic test credentials so
 * integration tests never depend on real secrets from .env.
 */
function seedSystemClients(): void
{
    config([
        'integration.demo_mode' => true,
        'integration.driver' => 'local',
        'integration.clients.reservation.key' => 'arsk_test_reservation_key_0001',
        'integration.clients.reservation.secret' => null,
        'integration.clients.gateway.key' => 'arsk_test_gateway_key_0001',
        'integration.clients.gateway.secret' => 'whsec_test_gateway_secret_0001',
        'integration.clients.payment_inbound.key' => 'arsk_test_inbound_key_0001',
        'integration.clients.payment_inbound.secret' => 'whsec_test_inbound_secret_0001',
    ]);

    foreach (config('integration.clients') as $client) {
        $plainKey = (string) $client['key'];

        SystemClient::query()->updateOrCreate(
            ['client_id' => $client['client_id']],
            [
                'name' => $client['name'],
                'key_hash' => SystemClient::hashKey($plainKey),
                'key_prefix' => substr($plainKey, 0, 14),
                'signing_secret' => $client['secret'] ?? null,
                'scopes' => $client['scopes'],
                'allowed_ips' => null,
                'is_active' => true,
                'revoked_at' => null,
            ],
        );
    }
}

/**
 * @return array<string, string>
 */
function systemTestClient(string $clientKey): array
{
    $client = config("integration.clients.{$clientKey}");

    if (! is_array($client)) {
        foreach ((array) config('integration.clients', []) as $candidate) {
            if (($candidate['client_id'] ?? null) === $clientKey) {
                return $candidate;
            }
        }

        throw new RuntimeException("Unknown test system client [{$clientKey}].");
    }

    return $client;
}

function systemAuthHeaders(string $clientKey): array
{
    $client = systemTestClient($clientKey);

    return [
        'X-Client-Id' => $client['client_id'],
        'X-API-Key' => $client['key'],
    ];
}

/**
 * Build timestamp + HMAC-SHA256 signature headers for a raw JSON body.
 *
 * @return array<string, string>
 */
function signedHeaders(string $clientKey, string $rawBody, ?int $timestamp = null): array
{
    $client = systemTestClient($clientKey);
    $timestamp ??= now()->timestamp;
    $signature = hash_hmac('sha256', $timestamp.'.'.$rawBody, (string) $client['secret']);

    return systemAuthHeaders($clientKey) + [
        'X-Timestamp' => (string) $timestamp,
        'X-Signature' => $signature,
    ];
}
