<?php

namespace App\Providers\Filament;

use App\Auth\FortiTokenAuthentication;
use App\Filament\Resources\Applications\Pages\Dashboard;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->favicon(asset('cnfcpp.png'))
            ->brandLogo(fn () => view('logo'))
            ->login()
            ->profile()
            ->strictAuthorization()
            ->multiFactorAuthentication([
                FortiTokenAuthentication::make()
                    ->brandName('CNFCPP - Administration')
                    ->recoverable()
                    ->recoveryCodeCount(8)
                    ->codeWindow(2),
            ], isRequired: true)
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn () => new \Illuminate\Support\HtmlString(
                    '<style>.fi-one-time-code-input-ctn{direction:ltr !important;text-align:left !important;}.fi-one-time-code-input-ctn input.fi-one-time-code-input{direction:ltr !important;text-align:left !important;}.fi-one-time-code-input-digit-field{border:2px solid #94a3b8 !important;background:#f8fafc !important;}.fi-main,.fi-page,.fi-ta,.fi-ta-ctn{min-width:0 !important;max-width:100% !important;}.fi-ta-content-ctn{overflow-x:auto !important;max-width:100% !important;-webkit-overflow-scrolling:touch;scrollbar-width:auto !important;}.fi-ta-content-ctn::-webkit-scrollbar{height:10px;}.fi-ta-content-ctn::-webkit-scrollbar-thumb{background:#94a3b8;border-radius:9999px;}.fi-ta-content-ctn::-webkit-scrollbar-track{background:#f1f5f9;}</style>'
                )
            )
            ->databaseNotifications()
            ->renderHook(
                PanelsRenderHook::FOOTER,
                fn () => view('filament.footer')
            )
            ->colors([
                'primary' => Color::Teal,
            ])
            ->maxContentWidth(Width::Full)
            ->sidebarCollapsibleOnDesktop()
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}

