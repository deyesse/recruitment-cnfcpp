<?php

namespace App\Providers;

use App\Support\SecurityAudit;
use Filament\Tables\Table;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Number;
use Illuminate\Support\ServiceProvider;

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
        App::setLocale('ar');
        Number::useLocale('fr');
        Table::configureUsing(function (Table $table) {
            $table->defaultNumberLocale('fr');
        });

        RateLimiter::for('apply', function (Request $request) {
            return Limit::perMinute(10)->by($request->ip());
        });

        RateLimiter::for('reprint', function (Request $request) {
            return [
                Limit::perMinute(5)->by($request->ip()),
                Limit::perMinute(5)->by('cin:' . (string) $request->input('cin', '')),
            ];
        });

        RateLimiter::for('test-unlock', function (Request $request) {
            return Limit::perMinute(5)->by($request->ip());
        });

        Event::listen(Login::class, function (Login $event) {
            SecurityAudit::log('auth_login_success', [
                'guard' => $event->guard,
            ], $event->user);
        });

        Event::listen(Failed::class, function (Failed $event) {
            SecurityAudit::log('auth_login_failed', [
                'guard' => $event->guard,
                'attempted_email' => $event->credentials['email'] ?? null,
            ], $event->user);
        });

        Event::listen(Lockout::class, function (Lockout $event) {
            SecurityAudit::log('auth_lockout', [
                'attempted_email' => $event->request->input('email'),
            ]);
        });
    }
}
