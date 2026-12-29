<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        abort_if($user === null, 401, 'Autentikasi diperlukan.');

        abort_unless(in_array($user->role->value, $roles, true), 403, 'Anda tidak memiliki izin untuk mengakses resource ini.');

        return $next($request);
    }
}
