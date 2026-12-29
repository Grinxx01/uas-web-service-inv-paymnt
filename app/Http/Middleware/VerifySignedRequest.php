<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use App\Models\IntegrationLog;
use App\Models\SystemClient;
use App\Services\SignatureService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class VerifySignedRequest
{
    public function __construct(private readonly SignatureService $signatures) {}

    public function handle(Request $request, Closure $next): Response
    {
        /** @var SystemClient|null $client */
        $client = $request->attributes->get('system_client');

        if (! $client instanceof SystemClient) {
            throw ApiException::unauthorized('SYSTEM_CLIENT_REQUIRED', 'Kredensial sistem belum terautentikasi.');
        }

        $timestamp = (string) $request->header('X-Timestamp', '');
        $signature = (string) $request->header('X-Signature', '');
        $rawBody = $request->getContent();

        $reason = null;

        if ($timestamp === '' || $signature === '') {
            $reason = 'MISSING_SIGNATURE';
        } elseif (! ctype_digit($timestamp)) {
            $reason = 'INVALID_TIMESTAMP';
        } elseif (abs(now()->timestamp - (int) $timestamp) > (int) config('integration.signature_ttl_seconds', 300)) {
            $reason = 'STALE_TIMESTAMP';
        } elseif ($client->signing_secret === null || $client->signing_secret === '') {
            $reason = 'SIGNING_SECRET_NOT_CONFIGURED';
        } elseif (! $this->signatures->verify($client->signing_secret, $timestamp, $rawBody, $signature)) {
            $reason = 'INVALID_SIGNATURE';
        }

        if ($reason !== null) {
            $this->logRejection($request, $client, $reason);

            throw ApiException::unauthorized(
                $reason,
                match ($reason) {
                    'MISSING_SIGNATURE' => 'Header X-Timestamp dan X-Signature wajib dikirim.',
                    'INVALID_TIMESTAMP' => 'Format timestamp tidak valid.',
                    'STALE_TIMESTAMP' => 'Timestamp permintaan sudah kedaluwarsa. Kirim ulang dengan waktu server.',
                    'SIGNING_SECRET_NOT_CONFIGURED' => 'Signing secret belum dikonfigurasi untuk klien ini.',
                    default => 'Tanda tangan permintaan tidak valid.',
                },
                ['client_id' => $client->client_id],
            );
        }

        $request->attributes->set('signature_valid', true);

        return $next($request);
    }

    private function logRejection(Request $request, SystemClient $client, string $reason): void
    {
        try {
            IntegrationLog::create([
                'direction' => 'inbound',
                'system' => $client->client_id,
                'method' => $request->method(),
                'endpoint' => '/'.$request->path(),
                'request_headers' => [
                    'client_id' => $client->client_id,
                    'timestamp' => $request->header('X-Timestamp'),
                    'signature_prefix' => substr((string) $request->header('X-Signature'), 0, 12),
                    'content_type' => $request->header('Content-Type'),
                ],
                'request_body' => $this->safeJson($request->getContent()),
                'response_status' => 401,
                'response_body' => ['error' => $reason],
                'signature_valid' => false,
                'status' => 'rejected',
                'error' => $reason,
                'duration_ms' => 0,
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function safeJson(string $body): ?array
    {
        $decoded = json_decode($body, true);

        return is_array($decoded) ? $decoded : null;
    }
}
