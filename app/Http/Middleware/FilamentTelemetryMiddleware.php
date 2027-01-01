<?php

namespace App\Http\Middleware;

use App\Models\PwaTelemetryEvent;
use App\Services\PwaTelemetryService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Terminable middleware zero-TTFB untuk merekam performa server
 * pada halaman Filament (/a/*) dan round-trip Livewire (/livewire/update).
 * Dieksekusi SETELAH respons HTTP dikirim ke browser.
 */
class FilamentTelemetryMiddleware
{
    public function __construct(
        protected PwaTelemetryService $telemetryService
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        try {
            $path = ltrim($request->path(), '/');
            $isFilament = $path === 'a' || str_starts_with($path, 'a/');
            $isLivewire = str_starts_with($path, 'livewire/update') || $request->hasHeader('X-Livewire');

            if (! $isFilament && ! $isLivewire) {
                return;
            }
            if (str_starts_with($path, 'a/telemetry')) {
                return;
            }

            $user = $request->user();
            if (! $user) {
                return;
            }

            $startTime = defined('LARAVEL_START') ? (float) LARAVEL_START : (float) $request->server('REQUEST_TIME_FLOAT', microtime(true));
            $durationMs = (int) round(max(0, (microtime(true) - $startTime) * 1000));
            $memoryMb = round(memory_get_peak_usage(true) / 1024 / 1024, 1);
            $status = $response->getStatusCode();

            $refererPath = $this->extractSafePath((string) $request->headers->get('referer', ''));
            $screenName = $isLivewire && $refererPath !== '' ? $refererPath : '/'.$this->normalizeIds($path);
            $eventName = $isLivewire
                ? 'LIVEWIRE '.strtoupper($request->method()).' '.$screenName
                : strtoupper($request->method()).' '.$screenName;

            $sessionId = $request->hasSession() ? substr(hash('sha256', (string) $request->session()->getId()), 0, 32) : 'srv-session';

            $this->telemetryService->ingestBatch($user, [
                [
                    'client_event_id' => (string) Str::uuid(),
                    'session_id' => $sessionId,
                    'event_type' => PwaTelemetryEvent::TYPE_API_PERF,
                    'event_name' => Str::limit($eventName, 100, ''),
                    'screen_name' => Str::limit($screenName, 120, ''),
                    'duration_ms' => $durationMs,
                    'display_mode' => 'browser',
                    'platform' => 'web_filament',
                    'app_version' => 'filament-5',
                    'properties' => [
                        'channel' => 'filament',
                        'source' => 'server_terminate',
                        'is_livewire' => $isLivewire,
                        'status' => $status,
                        'memory_mb' => $memoryMb,
                        'slow' => $durationMs >= 800,
                    ],
                    'occurred_at' => now()->toIso8601String(),
                ],
            ]);
        } catch (\Throwable) {
            // Telemetri tidak pernah boleh mengganggu request pengguna
        }
    }

    protected function normalizeIds(string $path): string
    {
        return (string) preg_replace('/\/\d+(?=\/|$)/', '/:id', $path);
    }

    protected function extractSafePath(string $url): string
    {
        if ($url === '') {
            return '';
        }
        $parsed = parse_url($url, PHP_URL_PATH);
        if (! is_string($parsed) || $parsed === '') {
            return '';
        }

        return $this->normalizeIds($parsed);
    }
}
