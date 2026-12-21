<?php

namespace App\Providers;

use App\Support\SecurityAudit;
use Carbon\Carbon;
use Carbon\Translator as CarbonTranslator;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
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

        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        $trustedProxies = config('app.trusted_proxies');
        if (filled($trustedProxies)) {
            \Illuminate\Http\Middleware\TrustProxies::at($trustedProxies);
        }

        // Use Tunisian Arabic month names (جانفي، فيفري، مارس، أفريل، ماي، جوان، جويلية، أوت...) globally in Carbon
        $tunisianMonths = ['جانفي', 'فيفري', 'مارس', 'أفريل', 'ماي', 'جوان', 'جويلية', 'أوت', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر'];
        Carbon::setLocale('ar_TN');
        CarbonTranslator::get('ar')->setTranslations([
            'months' => $tunisianMonths,
            'months_standalone' => $tunisianMonths,
            'months_short' => $tunisianMonths,
        ]);

        Table::configureUsing(function (Table $table) {
            $table->defaultNumberLocale('fr')
                ->defaultDateDisplayFormat('j F Y')
                ->defaultDateTimeDisplayFormat('j F Y H:i:s');
        });

        Schema::configureUsing(function (Schema $schema) {
            $schema->defaultDateDisplayFormat('j F Y')
                ->defaultDateTimeDisplayFormat('j F Y H:i:s');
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
