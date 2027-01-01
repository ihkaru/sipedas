<?php

namespace App\Http\Controllers;

use App\Support\AppearanceCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

/**
 * Persists authenticated user appearance preferences (mode, primary accent,
 * custom hex, font family, and density) with strict allowlist validation.
 */
class AppearanceController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'mode' => ['required', Rule::in(AppearanceCatalog::MODES)],
            'accent_id' => ['required', Rule::in(['custom', ...array_keys(AppearanceCatalog::ACCENT_PRESETS)])],
            'custom_hex' => ['required', 'string', 'regex:/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/'],
            'font_id' => ['required', Rule::in(array_keys(AppearanceCatalog::FONT_PRESETS))],
            'density' => ['required', Rule::in(AppearanceCatalog::DENSITIES)],
        ]);

        $prefs = AppearanceCatalog::sanitize($validated);

        $user = $request->user();
        if ($user && Schema::hasColumn('users', 'appearance_prefs')) {
            $user->forceFill(['appearance_prefs' => $prefs])->save();
        }

        $cookie = cookie(
            AppearanceCatalog::COOKIE_NAME,
            json_encode($prefs, JSON_UNESCAPED_SLASHES),
            60 * 24 * 365,
            '/',
            null,
            $request->isSecure(),
            true,
            false,
            'lax'
        );

        return response()
            ->json([
                'ok' => true,
                'appearance' => $prefs,
                'primary_hex' => AppearanceCatalog::primaryHexFor($prefs),
                'palette' => AppearanceCatalog::paletteFor($prefs),
                'font' => AppearanceCatalog::fontFor($prefs),
            ])
            ->withCookie($cookie);
    }

    public function reset(Request $request): JsonResponse
    {
        $defaults = AppearanceCatalog::defaults();

        $user = $request->user();
        if ($user && Schema::hasColumn('users', 'appearance_prefs')) {
            $user->forceFill(['appearance_prefs' => null])->save();
        }

        return response()
            ->json([
                'ok' => true,
                'appearance' => $defaults,
                'primary_hex' => AppearanceCatalog::primaryHexFor($defaults),
                'palette' => AppearanceCatalog::paletteFor($defaults),
                'font' => AppearanceCatalog::fontFor($defaults),
            ])
            ->withoutCookie(AppearanceCatalog::COOKIE_NAME);
    }
}
