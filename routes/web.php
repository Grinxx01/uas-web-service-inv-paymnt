<?php

use App\Http\Controllers\Web\AuthController;
use App\Http\Controllers\Web\PageController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web routes (Blade + Bootstrap, tanpa build step)
|--------------------------------------------------------------------------
*/

Route::get('/', [PageController::class, 'landing'])->name('landing');

Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login')->name('login.attempt');
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

Route::middleware('auth')->group(function (): void {
    Route::get('/app', [PageController::class, 'app'])->name('app');
    Route::get('/app/{any?}', [PageController::class, 'app'])->where('any', '.*')->name('app.fallback');
});

Route::get('/docs', [PageController::class, 'docs'])->name('docs');
Route::get('/api/openapi.yaml', [PageController::class, 'openapi'])->name('openapi');
