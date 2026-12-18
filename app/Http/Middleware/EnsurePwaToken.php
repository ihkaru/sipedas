<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePwaToken
{
    /**
     * Pastikan endpoint PWA hanya diakses ketika fitur aktif dan token memiliki ability PWA.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('pwa.enabled', false)) {
            return response()->json([
                'success' => false,
                'message' => 'Layanan API PWA sedang dinonaktifkan.',
            ], 503);
        }

        $user = $request->user();
        if (! $user instanceof User) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
            ], 401);
        }

        $ability = (string) config('pwa.token_ability', 'pwa');
        if (! $user->tokenCan($ability)) {
            return response()->json([
                'success' => false,
                'message' => 'Forbidden: Token tidak memiliki izin akses PWA.',
            ], 403);
        }

        return $next($request);
    }
}
