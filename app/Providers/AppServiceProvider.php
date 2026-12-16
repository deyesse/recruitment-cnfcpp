<?php

namespace App\Providers;

use Filament\Tables\Table;
use Illuminate\Support\Facades\App;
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
    }
}
