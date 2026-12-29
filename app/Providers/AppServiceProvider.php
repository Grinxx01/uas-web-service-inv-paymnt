<?php

namespace App\Providers;

use App\Models\AuditLog;
use App\Models\IntegrationLog;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\ReconciliationRun;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\SystemClient;
use App\Policies\AuditLogPolicy;
use App\Policies\IntegrationLogPolicy;
use App\Policies\InvoicePolicy;
use App\Policies\PaymentPolicy;
use App\Policies\ReconciliationPolicy;
use App\Policies\ReservationPolicy;
use App\Policies\RoomPolicy;
use App\Policies\SystemClientPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Fortify\Fortify;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Fortify::ignoreRoutes();

        $this->configureDefaults();
        $this->configureStatefulDomains();
        $this->configureRateLimiting();
        $this->configurePolicies();
    }

    /**
     * Allow the SPA to use Sanctum's cookie session on whatever host/port the
     * application is currently served from (artisan serve, Valet, Docker, ...).
     */
    protected function configureStatefulDomains(): void
    {
        if (! $this->app->bound('request')) {
            return;
        }

        $host = request()->getHttpHost();

        if ($host === '') {
            return;
        }

        $stateful = (array) config('sanctum.stateful', []);
        $stateful[] = $host;

        config(['sanctum.stateful' => array_values(array_unique($stateful))]);
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }

    protected function configureRateLimiting(): void
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(120)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(10)->by(mb_strtolower((string) $request->input('email')).'|'.$request->ip());
        });

        RateLimiter::for('payments', function (Request $request) {
            return Limit::perMinute(30)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('callbacks', function (Request $request) {
            return Limit::perMinute(120)->by((string) $request->header('X-Client-Id').'|'.$request->ip());
        });

        RateLimiter::for('reconciliation', function (Request $request) {
            return Limit::perMinute(10)->by($request->user()?->id ?: $request->ip());
        });
    }

    protected function configurePolicies(): void
    {
        Gate::policy(Reservation::class, ReservationPolicy::class);
        Gate::policy(Room::class, RoomPolicy::class);
        Gate::policy(Invoice::class, InvoicePolicy::class);
        Gate::policy(Payment::class, PaymentPolicy::class);
        Gate::policy(SystemClient::class, SystemClientPolicy::class);
        Gate::policy(ReconciliationRun::class, ReconciliationPolicy::class);
        Gate::policy(AuditLog::class, AuditLogPolicy::class);
        Gate::policy(IntegrationLog::class, IntegrationLogPolicy::class);
    }
}
