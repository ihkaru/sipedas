<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Api\Pwa\PwaAuthController;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use OneLogin\Saml2\Auth as SamlAuth;
use OneLogin\Saml2\Settings as SamlSettings;

class SamlController extends Controller
{
    /**
     * Inisialisasi instance OneLogin SAML Auth dengan config aplikasi.
     */
    protected function getSamlAuth(): SamlAuth
    {
        $settings = config('saml');
        return new SamlAuth($settings);
    }

    /**
     * Pastikan RelayState / return_to hanya mengarah ke path internal yang aman atau origin APP_URL.
     */
    protected function isSafeRelayState(?string $url): bool
    {
        if (! is_string($url) || trim($url) === '' || str_contains($url, "\r") || str_contains($url, "\n")) {
            return false;
        }

        $trimmed = trim($url);
        if (str_contains($trimmed, '/saml/')) {
            return false;
        }

        if (str_starts_with($trimmed, '/')) {
            return ! str_starts_with($trimmed, '//') && ! str_starts_with($trimmed, '/\\');
        }

        $parsed = parse_url($trimmed);
        $app = parse_url((string) config('app.url'));
        if (! is_array($parsed) || ! is_array($app) || empty($parsed['scheme']) || empty($parsed['host']) || empty($app['scheme']) || empty($app['host'])) {
            return false;
        }

        $scheme = strtolower($parsed['scheme']);
        if (! in_array($scheme, ['http', 'https'], true)) {
            return false;
        }

        return $scheme === strtolower($app['scheme'])
            && strtolower($parsed['host']) === strtolower($app['host'])
            && ($parsed['port'] ?? null) === ($app['port'] ?? null);
    }

    /**
     * Arahkan kegagalan SAML ACS kembali ke callback PWA yang terdaftar jika RelayState berasal dari /pwa/sso/complete.
     */
    protected function redirectSamlError(Request $request, string $code, string $message): RedirectResponse
    {
        $relayState = $request->input('RelayState');
        if (is_string($relayState) && $this->isSafeRelayState($relayState)) {
            $trimmed = trim($relayState);
            if (parse_url($trimmed, PHP_URL_PATH) === '/pwa/sso/complete') {
                parse_str((string) parse_url($trimmed, PHP_URL_QUERY), $query);
                $redirectUri = $query['redirect_uri'] ?? null;
                if (is_string($redirectUri) && PwaAuthController::isAllowedRedirectUri($redirectUri)) {
                    $target = trim($redirectUri);
                    $separator = str_contains($target, '?') ? '&' : '?';

                    return redirect()->away($target.$separator.http_build_query([
                        'error' => $code,
                        'error_description' => $message,
                    ]));
                }
            }
        }

        return redirect('/a/login')->withErrors(['saml' => $message]);
    }

    /**
     * Memulai proses login SAML SP-Initiated (Redirect ke rIDM SSO).
     */
    public function login(Request $request)
    {
        $auth = $this->getSamlAuth();
        $rawReturnTo = $request->input('return_to');
        $relayState = (is_string($rawReturnTo) && $this->isSafeRelayState($rawReturnTo))
            ? trim($rawReturnTo)
            : url('/a');

        $loginUrl = $auth->login($relayState, [], false, false, true);
        return redirect()->away($loginUrl);
    }

    /**
     * Assertion Consumer Service (ACS): Memproses respons SAML POST dari rIDM.
     */
    public function acs(Request $request)
    {
        try {
            $auth = $this->getSamlAuth();
            $auth->processResponse();

            $errors = $auth->getErrors();
            if (!empty($errors)) {
                $reason = $auth->getLastErrorReason();
                Log::error('SAML ACS Verification Error: ' . implode(', ', $errors), [
                    'reason' => $reason,
                ]);
                return $this->redirectSamlError(
                    $request,
                    'saml_verification_failed',
                    'Otentikasi SAML gagal diverifikasi: '.$reason
                );
            }

            if (!$auth->isAuthenticated()) {
                return $this->redirectSamlError(
                    $request,
                    'saml_unauthenticated',
                    'SAML Assertion tidak valid atau pengguna belum diautentikasi.'
                );
            }

            // Ekstrak NameID dan Atribut dari SAML Assertion
            $nameId = $auth->getNameId();
            $attributes = $auth->getAttributes();

            $email = $attributes['email'][0] ?? $nameId;
            $nip = $attributes['nip'][0] ?? null;

            // Cari user terdaftar di database Dokter V
            $user = User::where('email', $email)->first();
            if (!$user && $nip) {
                $user = User::whereHas('pegawai', fn($q) => $q->where('nip', $nip))->first();
            }

            if (!$user) {
                Log::warning('SAML User Not Found in Dokter V', [
                    'nameId' => $nameId,
                    'email' => $email,
                    'attributes' => $attributes,
                ]);
                return $this->redirectSamlError(
                    $request,
                    'user_not_found',
                    "Akun pegawai ({$email}) belum terdaftar di Dokter V. Silakan hubungi admin."
                );
            }

            // Login user ke sesi Laravel
            Auth::login($user, remember: true);
            $request->session()->regenerate();
            $request->session()->put('saml_name_id', $nameId);
            $request->session()->put('saml_session_index', $auth->getSessionIndex());
            $request->session()->put('saml_name_id_format', $auth->getNameIdFormat());

            // Handle RelayState jika ada
            $relayState = $request->input('RelayState');
            if (is_string($relayState) && $this->isSafeRelayState($relayState)) {
                return redirect()->to(trim($relayState));
            }

            return redirect()->intended('/a');
        } catch (\Throwable $e) {
            Log::error('SAML ACS Exception: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString(),
            ]);
            return $this->redirectSamlError(
                $request,
                'saml_error',
                'Terjadi kesalahan saat memproses login SSO SAML. Silakan coba lagi atau hubungi admin.'
            );
        }
    }

    /**
     * Endpoint Metadata SP XML untuk didaftarkan di rIDM.
     */
    public function metadata()
    {
        try {
            $settings = new SamlSettings(config('saml'), true);
            $metadata = $settings->getSPMetadata();
            $errors = $settings->validateMetadata($metadata);

            if (!empty($errors)) {
                return response(implode(', ', $errors), 500);
            }

            return response($metadata, 200, ['Content-Type' => 'text/xml']);
        } catch (\Throwable $e) {
            return response('Error generating SAML SP metadata: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Memulai proses Single Logout (SLO) ke rIDM.
     */
    public function logout(Request $request)
    {
        try {
            $nameId = $request->session()->get('saml_name_id');
            $sessionIndex = $request->session()->get('saml_session_index');
            $nameIdFormat = $request->session()->get('saml_name_id_format');

            $auth = $this->getSamlAuth();

            // Bersihkan sesi lokal Laravel
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            $returnTo = url('/a/login?logged_out=1');
            $logoutUrl = $auth->logout($returnTo, [], $nameId, $sessionIndex, true, $nameIdFormat);
            
            if (!empty($logoutUrl)) {
                return redirect()->away($logoutUrl);
            }
        } catch (\Throwable $e) {
            Log::warning('SAML Logout Exception: ' . $e->getMessage());
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/a/login?logged_out=1');
    }

    /**
     * Single Logout Service (SLS).
     */
    public function sls(Request $request)
    {
        try {
            $auth = $this->getSamlAuth();
            $auth->processSLO();
        } catch (\Throwable $e) {
            Log::warning('SAML SLS Exception: ' . $e->getMessage());
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $relayState = $request->input('RelayState');
        if (is_string($relayState) && $this->isSafeRelayState($relayState)) {
            return redirect()->to(trim($relayState));
        }

        return redirect('/a/login?logged_out=1');
    }
}
