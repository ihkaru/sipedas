<?php

namespace App\Http\Controllers\Api\Pwa;

use App\Http\Controllers\Controller;
use App\Models\Kegiatan;
use App\Models\User;
use App\Services\LaporanPerjadinService;
use App\Services\SuratTugas\TranslokScheduleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

class PwaAuthController extends Controller
{
    public static function isAllowedRedirectUri(?string $uri): bool
    {
        if (! is_string($uri) || trim($uri) === '') {
            return false;
        }

        $parsed = parse_url(trim($uri));
        if (! is_array($parsed) || empty($parsed['scheme']) || empty($parsed['host'])) {
            return false;
        }

        $scheme = strtolower($parsed['scheme']);
        if (! in_array($scheme, ['http', 'https'], true)) {
            return false;
        }

        $host = strtolower($parsed['host']);
        $port = $parsed['port'] ?? null;
        $path = $parsed['path'] ?? '';

        /** @var array<int, string> $allowedList */
        $allowedList = config('pwa.allowed_redirect_urls', []);
        foreach ($allowedList as $allowed) {
            $allowedParsed = parse_url(trim($allowed));
            if (! is_array($allowedParsed) || empty($allowedParsed['scheme']) || empty($allowedParsed['host'])) {
                continue;
            }

            if (
                strtolower($allowedParsed['scheme']) !== $scheme
                || strtolower($allowedParsed['host']) !== $host
                || ($allowedParsed['port'] ?? null) !== $port
            ) {
                continue;
            }

            $allowedPath = rtrim((string) ($allowedParsed['path'] ?? ''), '/');
            if ($allowedPath === '' || $path === $allowedPath || str_starts_with($path, $allowedPath.'/')) {
                return true;
            }
        }

        return false;
    }

    public function config(): JsonResponse
    {
        $mode = (string) config('satker.auth.mode', 'sso_saml');

        return response()->json([
            'success' => true,
            'data' => [
                'pwa_enabled' => (bool) config('pwa.enabled', false),
                'auth_mode' => $mode,
                'password_login_enabled' => $mode !== 'sso_saml',
                'sso_enabled' => in_array($mode, ['sso_saml', 'hybrid'], true),
                'sso_label' => (string) config('satker.auth.sso_label', 'Masuk dengan SSO BPS (SAML 2.0)'),
                'sso_start_url' => url('/pwa/sso/start'),
                'satker' => $this->satkerMetadata(),
            ],
        ]);
    }

    protected function pwaDisabledResponse(): ?JsonResponse
    {
        if (config('pwa.enabled', false)) {
            return null;
        }

        return response()->json([
            'success' => false,
            'message' => 'Layanan API PWA sedang dinonaktifkan.',
        ], 503);
    }

    public function login(Request $request): JsonResponse
    {
        if ($disabled = $this->pwaDisabledResponse()) {
            return $disabled;
        }

        if (config('satker.auth.mode') === 'sso_saml') {
            return response()->json([
                'success' => false,
                'message' => 'Login password dinonaktifkan pada mode sso_saml. Gunakan SSO SAML.',
            ], 403);
        }

        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $user = User::with('pegawai')->where('email', $validated['email'])->first();
        if (! $user || ! Hash::check($validated['password'], (string) $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Email atau password tidak sesuai.',
            ], 422);
        }

        $tokenPayload = $this->issuePwaToken($user, (string) ($validated['device_name'] ?? 'pwa-mobile'));

        return response()->json([
            'success' => true,
            'data' => array_merge($tokenPayload, [
                'user' => $this->formatUser($user),
                'satker' => $this->satkerMetadata(),
            ]),
        ]);
    }

    public function startSso(Request $request): RedirectResponse
    {
        if (! config('pwa.enabled', false)) {
            abort(503, 'Layanan API PWA sedang dinonaktifkan.');
        }

        $baseUrl = rtrim((string) config('pwa.url', ''), '/');
        $defaultCallback = $baseUrl !== '' ? $baseUrl.'/auth/callback' : '';
        $redirectUri = trim((string) ($request->query('redirect_uri', $defaultCallback)));

        if (! self::isAllowedRedirectUri($redirectUri)) {
            abort(400, 'Parameter redirect_uri tidak diizinkan.');
        }

        $completeUrl = route('pwa.sso.complete', ['redirect_uri' => $redirectUri]);
        if (Auth::check()) {
            return redirect()->to($completeUrl);
        }

        return redirect()->route('saml.login', ['return_to' => $completeUrl]);
    }

    public function completeSso(Request $request): RedirectResponse
    {
        if (! config('pwa.enabled', false)) {
            abort(503, 'Layanan API PWA sedang dinonaktifkan.');
        }

        $baseUrl = rtrim((string) config('pwa.url', ''), '/');
        $defaultCallback = $baseUrl !== '' ? $baseUrl.'/auth/callback' : '';
        $redirectUri = trim((string) ($request->query('redirect_uri', $defaultCallback)));

        if (! self::isAllowedRedirectUri($redirectUri)) {
            abort(400, 'Parameter redirect_uri tidak diizinkan.');
        }

        $user = $request->user();
        if (! $user instanceof User) {
            abort(401, 'Pengguna belum terautentikasi.');
        }

        $code = Str::random(64);
        $ttl = (int) config('pwa.sso_code_ttl_seconds', 120);
        Cache::put("pwa_sso_code:{$code}", $user->id, now()->addSeconds($ttl));

        $separator = str_contains($redirectUri, '?') ? '&' : '?';

        return redirect()->away($redirectUri.$separator.'code='.urlencode($code));
    }

    public function exchange(Request $request): JsonResponse
    {
        if ($disabled = $this->pwaDisabledResponse()) {
            return $disabled;
        }

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:128'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $userId = Cache::pull("pwa_sso_code:{$validated['code']}");
        $user = $userId ? User::with('pegawai')->find($userId) : null;

        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'Kode SSO tidak valid atau sudah kedaluwarsa.',
            ], 401);
        }

        $tokenPayload = $this->issuePwaToken($user, (string) ($validated['device_name'] ?? 'pwa-sso'));

        return response()->json([
            'success' => true,
            'data' => array_merge($tokenPayload, [
                'user' => $this->formatUser($user),
                'satker' => $this->satkerMetadata(),
            ]),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->loadMissing('pegawai');

        return response()->json([
            'success' => true,
            'data' => [
                'user' => $this->formatUser($user),
                'satker' => $this->satkerMetadata(),
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $token = $user->currentAccessToken();
        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        return response()->json([
            'success' => true,
            'message' => 'Berhasil keluar dari sesi PWA ini.',
        ]);
    }

    public function logoutAll(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $ability = (string) config('pwa.token_ability', 'pwa');

        $deleted = 0;
        foreach ($user->tokens()->get() as $token) {
            $abilities = is_array($token->abilities) ? $token->abilities : [];
            if (in_array($ability, $abilities, true)) {
                $token->delete();
                $deleted++;
            }
        }

        return response()->json([
            'success' => true,
            'message' => "Berhasil mencabut {$deleted} token PWA.",
            'revoked_count' => $deleted,
        ]);
    }

    /**
     * @return array{token: string, token_type: string, expires_at: string|null}
     */
    protected function issuePwaToken(User $user, string $deviceName): array
    {
        $ability = (string) config('pwa.token_ability', 'pwa');
        $ttlMinutes = (int) config('pwa.token_ttl_minutes', 43200);
        $expiresAt = $ttlMinutes > 0 ? now()->addMinutes($ttlMinutes) : null;

        $newToken = $user->createToken($deviceName, [$ability], $expiresAt);

        return [
            'token' => $newToken->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $expiresAt?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function formatUser(User $user): array
    {
        $pegawai = $user->pegawai;
        $nip = $pegawai?->nip;

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'roles' => $user->getRoleNames()->values()->all(),
            'capabilities' => [
                'is_global_monitor' => TranslokScheduleService::isGlobalMonitor($user),
                'can_approve_dispensasi' => LaporanPerjadinService::canApproveDispensasi($user, null),
                'is_pj_kegiatan' => ! empty($nip) && Kegiatan::where('pj_kegiatan_id', $nip)->exists(),
            ],
            'pegawai' => $pegawai ? [
                'nip' => $pegawai->nip,
                'nama' => $pegawai->nama,
                'panggilan' => $pegawai->panggilan,
                'jabatan' => $pegawai->jabatan,
                'pangkat' => $pegawai->pangkat,
                'golongan' => $pegawai->golongan,
                'pangkat_golongan' => $pegawai->pangkat_golongan,
                'unit_kerja' => $pegawai->unit_kerja,
                'nomor_wa' => $pegawai->nomor_wa,
            ] : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function satkerMetadata(): array
    {
        return [
            'kode' => (string) config('satker.kode', ''),
            'nama' => (string) config('satker.nama', ''),
            'ibukota' => (string) config('satker.ibukota', ''),
            'kabkot' => (string) config('satker.kabkot', ''),
            'provinsi' => (string) config('satker.provinsi', ''),
        ];
    }
}
