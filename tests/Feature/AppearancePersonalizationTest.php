<?php

namespace Tests\Feature;

use App\Http\Middleware\ApplyUserAppearanceMiddleware;
use App\Models\User;
use App\Support\AppearanceCatalog;
use Filament\Support\Facades\FilamentColor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class AppearancePersonalizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalog_defaults_to_bps_blue_and_sanitizes_injection_attempts(): void
    {
        $defaults = AppearanceCatalog::defaults();
        $this->assertSame('bps-blue', $defaults['accent_id']);
        $this->assertSame('#006aa3', AppearanceCatalog::primaryHexFor($defaults));
        $this->assertSame('google-sans', $defaults['font_id']);
        $this->assertSame('normal', $defaults['density']);
        $this->assertCount(11, AppearanceCatalog::defaultPalette());

        $sanitized = AppearanceCatalog::sanitize([
            'mode' => 'neon-purple',
            'accent_id' => 'bps-blue;background:red',
            'custom_hex' => 'javascript:alert(1)',
            'font_id' => 'Comic Sans; } body{display:none}',
            'density' => 'ultra',
        ]);

        $this->assertSame($defaults, $sanitized);
    }

    public function test_store_requires_authentication(): void
    {
        $this->postJson('/a/appearance', [
            'mode' => 'dark',
            'accent_id' => 'bps-green',
            'custom_hex' => '#3d7a16',
            'font_id' => 'satoshi',
            'density' => 'compact',
        ])->assertUnauthorized();
    }

    public function test_store_validates_strict_allowlist_and_persists_user_prefs_and_cookie(): void
    {
        $user = User::factory()->create(['email' => 'pegawai-tema@bps.go.id']);

        $this->actingAs($user)
            ->postJson('/a/appearance', [
                'mode' => 'invalid-mode',
                'accent_id' => 'custom',
                'custom_hex' => 'not-a-hex',
                'font_id' => 'unknown-font',
                'density' => 'tiny',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['mode', 'custom_hex', 'font_id', 'density']);

        $response = $this->actingAs($user)
            ->postJson('/a/appearance', [
                'mode' => 'dark',
                'accent_id' => 'custom',
                'custom_hex' => '#0F766E',
                'font_id' => 'atkinson-next',
                'density' => 'compact',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('appearance.mode', 'dark')
            ->assertJsonPath('appearance.accent_id', 'custom')
            ->assertJsonPath('appearance.custom_hex', '#0f766e')
            ->assertJsonPath('appearance.font_id', 'atkinson-next')
            ->assertJsonPath('appearance.density', 'compact')
            ->assertCookie(AppearanceCatalog::COOKIE_NAME);

        $palette = $response->json('palette');
        $this->assertIsArray($palette);
        $this->assertArrayHasKey('500', $palette);
        $this->assertStringStartsWith('oklch(', $palette['500']);

        $user->refresh();
        $this->assertSame('atkinson-next', $user->appearance_prefs['font_id']);
        $this->assertSame('#0f766e', $user->appearance_prefs['custom_hex']);
    }

    public function test_reset_restores_defaults_and_clears_user_prefs(): void
    {
        $user = User::factory()->create([
            'email' => 'reset-tema@bps.go.id',
            'appearance_prefs' => [
                'mode' => 'dark',
                'accent_id' => 'crimson',
                'custom_hex' => '#b91c1c',
                'font_id' => 'newsreader',
                'density' => 'spacious',
            ],
        ]);

        $this->actingAs($user)
            ->postJson('/a/appearance/reset')
            ->assertOk()
            ->assertJsonPath('appearance.accent_id', 'bps-blue')
            ->assertJsonPath('appearance.font_id', 'google-sans');

        $this->assertNull($user->fresh()->appearance_prefs);
    }

    public function test_middleware_registers_filament_primary_color_from_user_prefs(): void
    {
        $user = User::factory()->create([
            'email' => 'mw-tema@bps.go.id',
            'appearance_prefs' => [
                'mode' => 'light',
                'accent_id' => 'bps-amber',
                'custom_hex' => '#b45309',
                'font_id' => 'public-sans',
                'density' => 'compact',
            ],
        ]);

        $request = Request::create('/a', 'GET');
        $request->setUserResolver(fn () => $user);

        $middleware = new ApplyUserAppearanceMiddleware();
        $response = $middleware->handle($request, fn () => new Response('ok', 200));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('bps-amber', app('dv.appearance')['accent_id']);
        $colors = FilamentColor::getColors();
        $this->assertArrayHasKey('primary', $colors);
        $this->assertSame(AppearanceCatalog::paletteFor(['accent_id' => 'bps-amber', 'custom_hex' => '#b45309']), $colors['primary']);
    }

    public function test_login_page_and_blade_hooks_render_without_error(): void
    {
        $this->assertTrue(Route::has('filament.appearance.store'));
        config(['satker.auth.mode' => 'email_password']);

        $this->get('/a/login')
            ->assertOk()
            ->assertSee('dv-appearance-vars', false)
            ->assertSee('__dvAppearanceConfig', false);

        // Verify topbar switcher Blade view compiles & renders without unescaped JSON in x-data
        $html = view('filament.hooks.appearance-switcher')->render();
        $this->assertStringContainsString('Tampilan &amp; Personalisasi', $html);
        $this->assertStringContainsString('dv-ap-font-grid', $html);
        $this->assertStringNotContainsString('@json', $html);
    }
}
