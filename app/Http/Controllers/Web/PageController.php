<?php

namespace App\Http\Controllers\Web;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Enums\RoomStatus;
use App\Enums\RoomType;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\Invoice;
use App\Models\Reservation;
use App\Models\Room;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class PageController extends Controller
{
    public function landing(): View
    {
        $rooms = Room::query()
            ->where('status', RoomStatus::Available->value)
            ->orderBy('floor')
            ->orderBy('number')
            ->get();

        $stats = [
            'rooms' => Room::query()->count(),
            'available' => Room::query()->where('status', RoomStatus::Available->value)->count(),
            'reservations' => Reservation::query()->count(),
            'paid_invoices' => Invoice::query()->where('status', InvoiceStatus::Paid->value)->count(),
        ];

        return view('landing', [
            'rooms' => $rooms,
            'stats' => $stats,
            'roomTypes' => RoomType::options(),
        ]);
    }

    public function app(Request $request): View
    {
        $user = $request->user();

        $meta = [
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
            'docs' => ['page' => '/docs', 'openapi' => '/api/openapi.yaml'],
            'server_time' => now()->toIso8601String(),
        ];

        return view('app', [
            'bootstrap' => [
                'user' => (new UserResource($user))->resolve($request),
                'meta' => $meta,
                'csrf' => csrf_token(),
                'urls' => [
                    'api' => url('/api/v1'),
                    'landing' => route('landing'),
                    'docs' => route('docs'),
                    'logout' => route('logout'),
                ],
            ],
        ]);
    }

    public function docs(): View
    {
        return view('docs');
    }

    public function openapi(): Response
    {
        $path = base_path('docs/openapi.yaml');

        abort_unless(is_file($path), 404);

        return response(file_get_contents($path), 200, [
            'Content-Type' => 'application/yaml; charset=UTF-8',
            'Cache-Control' => 'no-cache',
        ]);
    }
}
