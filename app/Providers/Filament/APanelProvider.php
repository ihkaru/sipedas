<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Auth\Login;
use App\Filament\Pages\JadwalTerpadu;
use App\Filament\Pages\KalenderPerjadin;
use App\Filament\Pages\MatriksPerjadinPegawai;
use App\Filament\Pages\MonitorHonorMitra;
use App\Filament\Pages\RekapPerjadin;
use App\Filament\Resources\PenugasanResource\Widgets\PenugasanDisetujuiTable;
use App\Filament\Resources\PenugasanResource\Widgets\PenugasanTable;
use App\Filament\Resources\PenugasanResource\Widgets\StatusSuratTugasAndaChart;
use App\Filament\Resources\PenugasanResource\Widgets\StatusSuratTugasChart;
use App\Filament\Resources\RiwayatPengajuanResource\Widgets\RiwayatPengajuanTable;
use App\Http\Middleware\ApplyUserAppearanceMiddleware;
use App\Support\AppearanceCatalog;
use BezhanSalleh\FilamentShield\FilamentShieldPlugin;
use Filament\FontProviders\SpatieGoogleFontProvider;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\MenuItem;
use Filament\Pages;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\View\PanelsRenderHook;
use Filament\Widgets;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class APanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('a')
            ->spa()
            ->spaUrlExceptions([
                '*/saml/*',
                '*/cetak/*',
                '*/download/*',
            ])
            ->path('a')
            ->login(Login::class)
            ->userMenuItems([
                'security' => MenuItem::make()
                    ->label('Keamanan & Ganti Password (SSO)')
                    ->url('https://auth.dvlpid.my.id/account/security?tenant=bps')
                    ->icon('heroicon-o-shield-check')
                    ->openUrlInNewTab(),
            ])
            // ->font('Inter', provider: SpatieGoogleFontProvider::class)
            ->favicon(asset('favicon.ico'))
            // ->brandLogo(env('APP_URL')."/logo.svg")
            ->brandName('Dokter V')
            ->colors([
                'primary' => AppearanceCatalog::defaultPalette(),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->pages([
                Pages\Dashboard::class,
                RekapPerjadin::class,
                KalenderPerjadin::class,
                MatriksPerjadinPegawai::class,
                MonitorHonorMitra::class,
                JadwalTerpadu::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\\Filament\\Widgets')
            ->widgets([
                StatusSuratTugasChart::class,
                StatusSuratTugasAndaChart::class,
                RiwayatPengajuanTable::class,
                PenugasanDisetujuiTable::class,
                PenugasanTable::class,
                // Widgets\AccountWidget::class,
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
                ApplyUserAppearanceMiddleware::class,
            ])
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn (): string => Blade::render("@vite('resources/css/app.css')").view('filament.hooks.appearance-head')->render()
            )
            ->renderHook(
                PanelsRenderHook::USER_MENU_BEFORE,
                fn (): string => view('filament.hooks.appearance-switcher')->render()
            )
            ->renderHook(
                PanelsRenderHook::SCRIPTS_AFTER,
                fn (): string => '<script>
                    if (window.location.protocol === "https:" && window.livewireScriptConfig) {
                        if (window.livewireScriptConfig.uri && window.livewireScriptConfig.uri.startsWith("http:")) {
                            window.livewireScriptConfig.uri = window.livewireScriptConfig.uri.replace(/^http:/, "https:");
                        }
                        if (window.livewireScriptConfig.moduleUrl && window.livewireScriptConfig.moduleUrl.startsWith("http:")) {
                            window.livewireScriptConfig.moduleUrl = window.livewireScriptConfig.moduleUrl.replace(/^http:/, "https:");
                        }
                    }
                </script><script defer src="'.e(asset('js/filament-telemetry.js')).'"></script>'
            )
            ->authMiddleware([
                Authenticate::class,
            ])
            ->plugins([
                FilamentShieldPlugin::make(),
            ]);
    }
}
