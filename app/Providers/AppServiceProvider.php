<?php

namespace App\Providers;

use Carbon\Carbon;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationGroup;
use Filament\Support\Assets\Js;
use Filament\Support\Facades\FilamentAsset;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Polyfill intl extension and NumberFormatter if missing
        if (file_exists(app_path('Support/IntlPolyfill.php'))) {
            require_once app_path('Support/IntlPolyfill.php');
        }

        // Backward compatibility fallback for older Filament vendor environments
        if (!class_exists('Filament\Schemas\Components\Tabs\Tab')) {
            if (class_exists('Filament\Resources\Components\Tab')) {
                class_alias('Filament\Resources\Components\Tab', 'Filament\Schemas\Components\Tabs\Tab');
            } elseif (class_exists('Filament\Resources\Pages\ListRecords\Tab')) {
                class_alias('Filament\Resources\Pages\ListRecords\Tab', 'Filament\Schemas\Components\Tabs\Tab');
            }
        }
        if (!enum_exists('Filament\Tables\Enums\RecordActionsPosition') && enum_exists('Filament\Tables\Enums\ActionsPosition')) {
            class_alias('Filament\Tables\Enums\ActionsPosition', 'Filament\Tables\Enums\RecordActionsPosition');
        }

        // Custom Filament Logout Response -> Arahkan ke SAML Single Logout (rIDM)
        $this->app->singleton(
            \Filament\Auth\Http\Responses\Contracts\LogoutResponse::class,
            \App\Http\Responses\LogoutResponse::class
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Guardrail Laravel 13 (Jan 2027): blokir perintah destruktif DB di produksi
        DB::prohibitDestructiveCommands(app()->isProduction());

        // Enforce HTTPS URL generation in production, when APP_URL is HTTPS, or when behind reverse proxy
        if (
            app()->environment('production') ||
            str_starts_with((string) config('app.url'), 'https://') ||
            (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https') ||
            (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on')
        ) {
            \Illuminate\Support\Facades\URL::forceScheme('https');
        }

        // Octane Watch Mode Test
        Carbon::setLocale('id');
        FilamentAsset::register([
            Js::make('chart-js-plugins', Vite::asset('resources/js/filament-chart-js-plugins.js'))->module(),
        ]);

        // Observer: propagasi perubahan tanggal_akhir_kegiatan ke alokasi & nomor surat
        \App\Models\Honor::observe(\App\Observers\HonorObserver::class);
    }
}

