<?php

use App\Http\Controllers\Api\V1\AuditLogController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\IntegrationController;
use App\Http\Controllers\Api\V1\InvoiceController;
use App\Http\Controllers\Api\V1\MetaController;
use App\Http\Controllers\Api\V1\PaymentCallbackController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\ReconciliationController;
use App\Http\Controllers\Api\V1\ReservationController;
use App\Http\Controllers\Api\V1\ReservationNotificationController;
use App\Http\Controllers\Api\V1\RoomController;
use App\Http\Controllers\Api\V1\UserController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| RESTful API v1
|--------------------------------------------------------------------------
|
| Ownership matrix:
| - POST   /invoices                              Reservation System -> Payment System (API key, scope invoices:write)
| - GET    /invoices/{invoice}                    User (Sanctum) atau Reservation System (API key, scope invoices:read)
| - PUT    /payments/{payment}/status             Payment Gateway -> Payment System (API key + HMAC signature)
| - POST   /reservations/{reservation}/payment-notifications  Payment System -> Reservation System (API key + HMAC)
|
*/

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::get('/health', [HealthController::class, 'index'])->name('health');
    Route::get('/meta', [MetaController::class, 'index'])->name('meta');

    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:login')->name('auth.login');
    Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:login')->name('auth.register');

    Route::get('/rooms', [RoomController::class, 'index'])->name('rooms.index');
    Route::get('/rooms/{room}', [RoomController::class, 'show'])->name('rooms.show');

    /*
    | System-to-system endpoints (API key; signed where required).
    */
    Route::post('/invoices', [InvoiceController::class, 'store'])
        ->middleware(['system.client:invoices:write', 'throttle:callbacks'])
        ->name('system.invoices.store');

    Route::get('/invoices/{invoice}', [InvoiceController::class, 'show'])
        ->middleware(['auth.any:invoices:read'])
        ->name('invoices.show');

    Route::put('/payments/{payment:number}/status', [PaymentCallbackController::class, 'update'])
        ->middleware(['system.client:payments:callback', 'signed.request', 'throttle:callbacks'])
        ->name('system.payments.callback');

    Route::post('/reservations/{reservation:code}/payment-notifications', [ReservationNotificationController::class, 'store'])
        ->middleware(['system.client:reservations:write', 'signed.request', 'throttle:callbacks'])
        ->name('system.reservations.notifications');

    /*
    | Authenticated user endpoints (Sanctum token atau cookie sesi stateful).
    */
    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('/auth/me', [AuthController::class, 'me'])->name('auth.me');
        Route::post('/auth/logout', [AuthController::class, 'logout'])->name('auth.logout');

        Route::get('/dashboard/summary', [DashboardController::class, 'summary'])->name('dashboard.summary');

        Route::post('/rooms', [RoomController::class, 'store'])->name('rooms.store');
        Route::put('/rooms/{room}', [RoomController::class, 'update'])->name('rooms.update');
        Route::patch('/rooms/{room}', [RoomController::class, 'update'])->name('rooms.patch');
        Route::delete('/rooms/{room}', [RoomController::class, 'destroy'])->name('rooms.destroy');

        Route::get('/reservations', [ReservationController::class, 'index'])->name('reservations.index');
        Route::post('/reservations', [ReservationController::class, 'store'])->name('reservations.store');
        Route::get('/reservations/{reservation:code}', [ReservationController::class, 'show'])->name('reservations.show');
        Route::put('/reservations/{reservation:code}', [ReservationController::class, 'update'])->name('reservations.update');
        Route::patch('/reservations/{reservation:code}', [ReservationController::class, 'update'])->name('reservations.patch');
        Route::post('/reservations/{reservation:code}/transition', [ReservationController::class, 'transition'])->name('reservations.transition');
        Route::post('/reservations/{reservation:code}/invoice', [ReservationController::class, 'issueInvoice'])->name('reservations.invoice');

        Route::get('/invoices', [InvoiceController::class, 'index'])->name('invoices.index');

        Route::get('/payments', [PaymentController::class, 'index'])->name('payments.index');
        Route::post('/invoices/{invoice}/payments', [PaymentController::class, 'store'])->middleware('throttle:payments')->name('invoices.payments.store');
        Route::get('/payments/{payment}', [PaymentController::class, 'show'])->name('payments.show');
        Route::post('/payments/{payment}/simulate', [PaymentController::class, 'simulate'])->middleware('throttle:payments')->name('payments.simulate');
        Route::post('/payments/{payment}/callback-sandbox', [PaymentController::class, 'callbackSandbox'])->middleware('throttle:payments')->name('payments.callback-sandbox');

        Route::get('/reconciliation', [ReconciliationController::class, 'index'])->name('reconciliation.index');
        Route::post('/reconciliation', [ReconciliationController::class, 'store'])->middleware('throttle:reconciliation')->name('reconciliation.store');
        Route::get('/reconciliation/{run}', [ReconciliationController::class, 'show'])->name('reconciliation.show');

        Route::get('/integration/logs', [IntegrationController::class, 'logs'])->name('integration.logs');
        Route::get('/integration/clients', [IntegrationController::class, 'clients'])->name('integration.clients');
        Route::post('/integration/clients', [IntegrationController::class, 'storeClient'])->name('integration.clients.store');
        Route::put('/integration/clients/{client}', [IntegrationController::class, 'updateClient'])->name('integration.clients.update');
        Route::post('/integration/clients/{client}/rotate', [IntegrationController::class, 'rotateClient'])->name('integration.clients.rotate');
        Route::post('/integration/clients/{client}/revoke', [IntegrationController::class, 'revokeClient'])->name('integration.clients.revoke');

        Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
        Route::get('/users', [UserController::class, 'index'])->name('users.index');
    });
});
