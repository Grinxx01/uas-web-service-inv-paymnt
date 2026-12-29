<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\ApiResponse;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

class HealthController extends Controller
{
    use ApiResponse;

    public function index(): JsonResponse
    {
        $database = 'connected';

        try {
            DB::select('select 1');
        } catch (Throwable) {
            $database = 'disconnected';
        }

        $ok = $database === 'connected';

        return $this->respond([
            'status' => $ok ? 'ok' : 'degraded',
            'service' => config('app.name'),
            'version' => '1.0.0',
            'database' => $database,
            'timezone' => config('app.timezone'),
            'server_time' => now()->toIso8601String(),
        ], $ok ? 'Layanan berjalan normal.' : 'Layanan terganggu.', $ok ? 200 : 503);
    }
}
