<?php

namespace App\Http\Middleware;

use App\Support\AppearanceCatalog;
use Closure;
use Filament\Support\Facades\FilamentColor;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Registers per-user dynamic Filament v5 primary color palette (OKLCH 50..950)
 * and shares sanitized font/mode/density preferences with panel render hooks.
 */
class ApplyUserAppearanceMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $prefs = AppearanceCatalog::resolveForRequest($request);

        // Official Filament v5 runtime color registration (semantic colors stay intact)
        FilamentColor::register([
            'primary' => AppearanceCatalog::paletteFor($prefs),
        ]);

        app()->instance('dv.appearance', $prefs);
        view()->share('dvAppearance', $prefs);

        return $next($request);
    }
}
