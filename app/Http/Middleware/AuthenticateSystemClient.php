<?php

namespace App\Http\Middleware;

use App\Services\SystemClientAuthenticator;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateSystemClient
{
    public function __construct(private readonly SystemClientAuthenticator $authenticator) {}

    public function handle(Request $request, Closure $next, string ...$scopes): Response
    {
        $client = $this->authenticator->authenticate($request, array_values(array_filter($scopes)));

        $request->attributes->set('system_client', $client);

        return $next($request);
    }
}
