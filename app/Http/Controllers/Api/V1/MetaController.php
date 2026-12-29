<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Enums\RoomStatus;
use App\Enums\RoomType;
use App\Enums\UserRole;
use App\Http\Controllers\Concerns\ApiResponse;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

class MetaController extends Controller
{
    use ApiResponse;

    public function index(): JsonResponse
    {
        return $this->respond([
            'app_name' => config('app.name'),
            'timezone' => config('app.timezone'),
            'locale' => config('app.locale'),
            'demo_mode' => (bool) config('integration.demo_mode'),
            'integration_driver' => config('integration.driver'),
            'signature_ttl_seconds' => (int) config('integration.signature_ttl_seconds'),
            'payment_timeout_minutes' => (int) config('integration.payment_timeout_minutes'),
            'invoice_due_hours' => (int) config('integration.invoice_due_hours'),
            'reservation_hold_hours' => (int) config('integration.reservation_hold_hours'),
            'roles' => UserRole::options(),
            'reservation_statuses' => ReservationStatus::options(),
            'invoice_statuses' => InvoiceStatus::options(),
            'payment_statuses' => PaymentStatus::options(),
            'payment_methods' => PaymentMethod::options(),
            'room_types' => RoomType::options(),
            'room_statuses' => RoomStatus::options(),
            'room_image_variants' => ['standard', 'deluxe', 'family', 'suite', 'executive'],
            'system_scopes' => ['invoices:write', 'invoices:read', 'payments:callback', 'payments:read', 'reservations:write', 'reservations:read'],
            'docs' => [
                'page' => '/docs',
                'openapi' => '/api/openapi.yaml',
            ],
            'server_time' => now()->toIso8601String(),
        ], 'Metadata aplikasi.');
    }
}
