<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use App\Services\SystemClientAuthenticator;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateAnyClient
{
    public function __construct(private readonly SystemClientAuthenticator $authenticator) {}

    public function handle(Request $request, Closure $next, string ...$scopes): Response
    {
        $user = Auth::guard('sanctum')->user();

        if ($user !== null) {
            Auth::shouldUse('sanctum');
            $request->setUserResolver(fn () => $user);

            return $next($request);
        }

        if (! $this->authenticator->canUseSystemClient($request)) {
            throw ApiException::unauthorized(
                'UNAUTHENTICATED',
                'Gunakan Bearer token pengguna atau kredensial sistem untuk mengakses resource ini.',
            );
        }

        $client = $this->authenticator->authenticate($request, array_values(array_filter($scopes)));
        $request->attributes->set('system_client', $client);

        return $next($request);
    }
}
