<?php

namespace App\Services;

use App\Models\PwaTelemetryEvent;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PwaTelemetryService
{
    /**
     * Kunci sensitif yang wajib dibersihkan sebelum masuk database.
     */
    private const BLOCKED_PROP_KEYS = [
        'password',
        'token',
        'access_token',
        'authorization',
        'cookie',
        'secret',
        'api_key',
        'nip',
        'email',
        'phone',
        'nomor_wa',
        'signature',
    ];

    /**
     * Simpan batch event secara idempoten (client_event_id unik via insertOrIgnore).
     *
     * @param  array<int, array<string, mixed>>  $events
     * @return array{received: int, accepted: int, deduplicated: int}
     */
    public function ingestBatch(?User $user, array $events): array
    {
        $now = now();
        $rows = [];

        foreach ($events as $event) {
            $occurredRaw = $event['occurred_at'] ?? null;
            try {
                $occurred = $occurredRaw ? Carbon::parse((string) $occurredRaw)->utc() : $now;
                // Cegah drift jam perangkat ekstrem (>7 hari masa depan / >90 hari lalu)
                if ($occurred->greaterThan($now->copy()->addDays(7)) || $occurred->lessThan($now->copy()->subDays(90))) {
                    $occurred = $now;
                }
            } catch (\Throwable) {
                $occurred = $now;
            }

            $sanitizedProps = $this->sanitizeProperties(is_array($event['properties'] ?? null) ? $event['properties'] : []);

            $rows[] = [
                'client_event_id' => (string) $event['client_event_id'],
                'user_id' => $user?->id,
                'session_id' => Str::limit((string) $event['session_id'], 64, ''),
                'event_type' => (string) $event['event_type'],
                'event_name' => Str::limit((string) $event['event_name'], 100, ''),
                'screen_name' => isset($event['screen_name']) ? Str::limit($this->sanitizePath((string) $event['screen_name']), 120, '') : null,
                'prev_screen' => isset($event['prev_screen']) ? Str::limit($this->sanitizePath((string) $event['prev_screen']), 120, '') : null,
                'duration_ms' => isset($event['duration_ms']) ? max(0, min(86_400_000, (int) $event['duration_ms'])) : null,
                'display_mode' => isset($event['display_mode']) ? Str::limit((string) $event['display_mode'], 24, '') : null,
                'theme' => isset($event['theme']) ? Str::limit((string) $event['theme'], 16, '') : null,
                'platform' => isset($event['platform']) ? Str::limit((string) $event['platform'], 24, '') : null,
                'app_version' => isset($event['app_version']) ? Str::limit((string) $event['app_version'], 32, '') : null,
                'viewport_w' => isset($event['viewport_w']) ? max(0, min(10_000, (int) $event['viewport_w'])) : null,
                'network_type' => isset($event['network_type']) ? Str::limit((string) $event['network_type'], 24, '') : null,
                'properties' => $sanitizedProps === [] ? null : json_encode($sanitizedProps, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'occurred_at' => $occurred,
                'received_at' => $now,
            ];
        }

        $received = count($rows);
        if ($received === 0) {
            return ['received' => 0, 'accepted' => 0, 'deduplicated' => 0];
        }

        $accepted = DB::table('pwa_telemetry_events')->insertOrIgnore($rows);

        return [
            'received' => $received,
            'accepted' => $accepted,
            'deduplicated' => max(0, $received - $accepted),
        ];
    }

    /**
     * Ringkasan analitik produk & performa untuk admin/operator.
     *
     * @return array<string, mixed>
     */
    public function summarize(int $days = 7): array
    {
        $days = max(1, min(90, $days));
        $since = now()->subDays($days);
        $base = DB::table('pwa_telemetry_events')->where('occurred_at', '>=', $since);

        $totalEvents = (clone $base)->count();
        $activeUsers = (clone $base)->whereNotNull('user_id')->distinct()->count('user_id');
        $totalSessions = (clone $base)->distinct()->count('session_id');

        $displayModes = (clone $base)
            ->whereNotNull('display_mode')
            ->select('display_mode', DB::raw('COUNT(DISTINCT session_id) as sessions'))
            ->groupBy('display_mode')
            ->pluck('sessions', 'display_mode')
            ->all();

        $themes = (clone $base)
            ->whereNotNull('theme')
            ->select('theme', DB::raw('COUNT(DISTINCT session_id) as sessions'))
            ->groupBy('theme')
            ->pluck('sessions', 'theme')
            ->all();

        $topScreens = (clone $base)
            ->where('event_type', PwaTelemetryEvent::TYPE_SCREEN_VIEW)
            ->whereNotNull('screen_name')
            ->select(
                'screen_name',
                DB::raw('COUNT(*) as views'),
                DB::raw('COUNT(DISTINCT user_id) as unique_users'),
                DB::raw('ROUND(AVG(CASE WHEN duration_ms IS NOT NULL THEN duration_ms END)) as avg_dwell_ms')
            )
            ->groupBy('screen_name')
            ->orderByDesc('views')
            ->limit(15)
            ->get();

        $topTransitions = (clone $base)
            ->where('event_type', PwaTelemetryEvent::TYPE_NAVIGATION)
            ->whereNotNull('prev_screen')
            ->whereNotNull('screen_name')
            ->select('prev_screen', 'screen_name', DB::raw('COUNT(*) as count'))
            ->groupBy('prev_screen', 'screen_name')
            ->orderByDesc('count')
            ->limit(15)
            ->get();

        $topActions = (clone $base)
            ->where('event_type', PwaTelemetryEvent::TYPE_ACTION)
            ->select('event_name', DB::raw('COUNT(*) as count'))
            ->groupBy('event_name')
            ->orderByDesc('count')
            ->limit(20)
            ->get();

        $topErrors = (clone $base)
            ->where('event_type', PwaTelemetryEvent::TYPE_ERROR)
            ->select('event_name', 'screen_name', DB::raw('COUNT(*) as count'))
            ->groupBy('event_name', 'screen_name')
            ->orderByDesc('count')
            ->limit(10)
            ->get();

        $apiPerfRows = (clone $base)
            ->where('event_type', PwaTelemetryEvent::TYPE_API_PERF)
            ->whereNotNull('duration_ms')
            ->select(
                'event_name',
                DB::raw('COUNT(*) as requests'),
                DB::raw('ROUND(AVG(duration_ms)) as avg_ms'),
                DB::raw('MAX(duration_ms) as max_ms')
            )
            ->groupBy('event_name')
            ->orderByDesc('avg_ms')
            ->limit(15)
            ->get();

        $webVitals = $this->computeWebVitalPercentiles($since);

        return [
            'period_days' => $days,
            'since' => $since->toIso8601String(),
            'overview' => [
                'total_events' => $totalEvents,
                'active_users' => $activeUsers,
                'total_sessions' => $totalSessions,
                'display_modes' => $displayModes,
                'themes' => $themes,
            ],
            'top_screens' => $topScreens,
            'top_transitions' => $topTransitions,
            'top_actions' => $topActions,
            'web_vitals_p75' => $webVitals,
            'api_latency' => $apiPerfRows,
            'top_errors' => $topErrors,
        ];
    }

    /**
     * @return array<string, int|float|null>
     */
    protected function computeWebVitalPercentiles(Carbon $since): array
    {
        $metrics = ['LCP', 'INP', 'CLS', 'TTFB'];
        $out = [];

        foreach ($metrics as $metric) {
            $values = DB::table('pwa_telemetry_events')
                ->where('occurred_at', '>=', $since)
                ->where('event_type', PwaTelemetryEvent::TYPE_WEB_VITAL)
                ->where('event_name', $metric)
                ->pluck('properties')
                ->map(static function ($raw): ?float {
                    $decoded = is_string($raw) ? json_decode($raw, true) : $raw;
                    $val = is_array($decoded) ? ($decoded['value'] ?? null) : null;

                    return is_numeric($val) ? (float) $val : null;
                })
                ->filter(static fn (?float $v): bool => $v !== null)
                ->sort()
                ->values();

            if ($values->isEmpty()) {
                $out[$metric] = null;

                continue;
            }

            $idx = (int) floor(($values->count() - 1) * 0.75);
            $val = $values->get($idx);
            $out[$metric] = $metric === 'CLS' ? round((float) $val, 4) : (int) round((float) $val);
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $properties
     * @return array<string, mixed>
     */
    protected function sanitizeProperties(array $properties, int $depth = 0): array
    {
        if ($depth > 2) {
            return [];
        }

        $clean = [];
        $count = 0;

        foreach ($properties as $key => $value) {
            if ($count >= 25) {
                break;
            }

            $keyStr = Str::limit(trim((string) $key), 64, '');
            if ($keyStr === '' || $this->isBlockedKey($keyStr)) {
                continue;
            }

            if (is_array($value)) {
                $clean[$keyStr] = $this->sanitizeProperties($value, $depth + 1);
            } elseif (is_string($value)) {
                $clean[$keyStr] = Str::limit($this->sanitizeStringValue($value), 256, '');
            } elseif (is_int($value) || is_float($value) || is_bool($value) || $value === null) {
                $clean[$keyStr] = $value;
            }
            $count++;
        }

        return $clean;
    }

    protected function isBlockedKey(string $key): bool
    {
        $lower = strtolower($key);
        foreach (self::BLOCKED_PROP_KEYS as $blocked) {
            if (str_contains($lower, $blocked)) {
                return true;
            }
        }

        return false;
    }

    protected function sanitizePath(string $path): string
    {
        $noQuery = explode('?', $path, 2)[0];
        $noHash = explode('#', $noQuery, 2)[0];

        return trim($noHash) === '' ? '/' : trim($noHash);
    }

    protected function sanitizeStringValue(string $value): string
    {
        // Potong query string sensitif (?signature=, ?code=, ?token=) dari URL jika terbawa
        if (str_contains($value, 'signature=') || str_contains($value, 'token=') || str_contains($value, 'code=')) {
            return explode('?', $value, 2)[0];
        }

        return $value;
    }
}
