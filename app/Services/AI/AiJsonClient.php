<?php

namespace App\Services\AI;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Shared OpenAI-compatible JSON completion client with ordered multi-model
 * and fallback-gateway failover, markdown fence stripping, and SSE [DONE] tolerance.
 */
class AiJsonClient
{
    /**
     * Send a chat completion request expecting a JSON object response.
     *
     * @param  array<int, array<string, mixed>>  $messages
     * @return array<string, mixed>
     */
    public function requestJson(
        array $messages,
        string $contextLabel,
        ?string $preferredModelKey = null,
        float $temperature = 0.0,
        ?int $maxTimeoutOverride = null,
    ): array {
        $targets = $this->resolveTargets($preferredModelKey);
        if ($targets === []) {
            throw new RuntimeException('AI_API_KEY belum dikonfigurasi.');
        }

        $timeout = $this->prepareTimeout($maxTimeoutOverride);
        $total = count($targets);
        $lastError = null;

        foreach ($targets as $idx => $target) {
            $hasNext = ($idx + 1) < $total;

            try {
                $response = Http::withToken($target['api_key'])
                    ->acceptJson()
                    ->timeout($timeout)
                    ->post("{$target['base_url']}/chat/completions", [
                        'model' => $target['model'],
                        'stream' => false,
                        'temperature' => $temperature,
                        'response_format' => ['type' => 'json_object'],
                        'messages' => $messages,
                    ]);

                if ($response->failed()) {
                    $status = $response->status();
                    $body = $response->body();
                    $message = "AI request failed (HTTP {$status}) on {$target['model']}";
                    Log::warning("AiJsonClient ({$contextLabel}): {$message}", [
                        'target' => $target['name'],
                        'body_preview' => substr($body, 0, 240),
                    ]);

                    if ($hasNext && $this->isFailoverEligible($status, $body)) {
                        $lastError = new RuntimeException($message);

                        continue;
                    }

                    throw new RuntimeException($message);
                }

                $decodedBody = $this->decodeEnvelope($response->body());
                $content = (string) ($decodedBody['choices'][0]['message']['content'] ?? '');
                if (trim($content) === '') {
                    throw new RuntimeException("Respons AI kosong dari {$target['model']}.");
                }

                return $this->decodeJsonObject($content);
            } catch (\Throwable $e) {
                $lastError = $e;
                $isTransient = $e instanceof ConnectionException
                    || str_contains($e->getMessage(), 'timed out')
                    || str_contains($e->getMessage(), 'cURL error 28')
                    || str_contains($e->getMessage(), 'kosong')
                    || str_contains($e->getMessage(), 'JSON valid');

                Log::warning("AiJsonClient ({$contextLabel}) error on {$target['model']}: {$e->getMessage()}", [
                    'target' => $target['name'],
                    'will_failover' => $hasNext && $isTransient,
                ]);

                if ($hasNext && $isTransient) {
                    continue;
                }

                break;
            }
        }

        throw $lastError instanceof RuntimeException
            ? $lastError
            : new RuntimeException($lastError?->getMessage() ?? 'Gagal menghubungi layanan AI.', 0, $lastError);
    }

    /**
     * Resolve deduplicated ordered provider targets:
     * preferred model (if configured) -> default model -> fallback_models -> fallback_gateway.
     *
     * @return array<int, array{name: string, base_url: string, api_key: string, model: string}>
     */
    public function resolveTargets(?string $preferredModelKey = null): array
    {
        $baseUrl = rtrim((string) config('services.ai.base_url', 'https://ai.dvlpid.my.id/v1'), '/');
        $apiKey = trim((string) config('services.ai.api_key', ''));
        $defaultModel = trim((string) config('services.ai.model', 'gemini-3.5-flash-lite'));

        $candidateModels = [];
        if ($preferredModelKey !== null && $preferredModelKey !== '') {
            $preferred = trim((string) config("services.ai.{$preferredModelKey}", ''));
            if ($preferred !== '') {
                $candidateModels[] = ['name' => "preferred:{$preferredModelKey}", 'model' => $preferred];
            }
        }
        if ($defaultModel !== '') {
            $candidateModels[] = ['name' => 'primary', 'model' => $defaultModel];
        }

        foreach ($this->parseModelList(config('services.ai.fallback_models', '')) as $fallbackModel) {
            $candidateModels[] = ['name' => 'fallback-model', 'model' => $fallbackModel];
        }

        $targets = [];
        $seen = [];

        if ($apiKey !== '') {
            foreach ($candidateModels as $entry) {
                $key = "{$baseUrl}|{$entry['model']}";
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $targets[] = [
                    'name' => $entry['name'],
                    'base_url' => $baseUrl,
                    'api_key' => $apiKey,
                    'model' => $entry['model'],
                ];
            }
        }

        $fbBase = trim((string) config('services.ai.fallback_base_url', ''));
        $fbModel = trim((string) config('services.ai.fallback_model', ''));
        $fbKey = trim((string) config('services.ai.fallback_api_key', ''));
        if ($fbBase !== '' && $fbModel !== '' && ($fbKey !== '' || $apiKey !== '')) {
            $fbBase = rtrim($fbBase, '/');
            $key = "{$fbBase}|{$fbModel}";
            if (! isset($seen[$key])) {
                $targets[] = [
                    'name' => 'fallback-gateway',
                    'base_url' => $fbBase,
                    'api_key' => $fbKey !== '' ? $fbKey : $apiKey,
                    'model' => $fbModel,
                ];
            }
        }

        return $targets;
    }

    /**
     * Check whether an HTTP error warrants trying the next target.
     */
    public function isFailoverEligible(int $status, string $body): bool
    {
        if (in_array($status, [429, 500, 502, 503, 504, 520, 522, 524], true)) {
            return true;
        }

        $lower = strtolower($body);

        return str_contains($lower, 'unknown model')
            || str_contains($lower, 'model not found')
            || str_contains($lower, 'pool_cooldown')
            || str_contains($lower, 'rate_limit')
            || str_contains($lower, 'quota reached')
            || str_contains($lower, 'overload');
    }

    /**
     * @return array<string, mixed>
     */
    public function decodeEnvelope(string $rawBody): array
    {
        $trimmed = trim($rawBody);
        $decoded = json_decode($trimmed, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            return $decoded;
        }

        $cleaned = trim((string) preg_replace('/\s*data:\s*\[DONE\]\s*$/i', '', $trimmed));
        $decoded = json_decode($cleaned, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            return $decoded;
        }

        throw new RuntimeException('Respons AI envelope tidak berformat JSON valid.');
    }

    /**
     * Extract and decode a JSON object even when wrapped in markdown fences or prose.
     *
     * @return array<string, mixed>
     */
    public function decodeJsonObject(string $raw): array
    {
        $clean = trim($raw);
        $clean = (string) preg_replace('/\s*data:\s*\[DONE\]\s*$/i', '', $clean);
        $clean = trim((string) preg_replace('/^```(?:json)?\s*|\s*```$/is', '', $clean));

        $decoded = json_decode($clean, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            return $decoded;
        }

        $first = strpos($clean, '{');
        $last = strrpos($clean, '}');
        if ($first !== false && $last !== false && $last > $first) {
            $candidate = substr($clean, $first, $last - $first + 1);
            $decoded = json_decode($candidate, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                return $decoded;
            }
        }

        throw new RuntimeException('Respons AI tidak berformat JSON valid.');
    }

    /**
     * @return list<string>
     */
    private function parseModelList(mixed $raw): array
    {
        if (is_array($raw)) {
            $items = $raw;
        } elseif (is_string($raw) && trim($raw) !== '') {
            $items = explode(',', $raw);
        } else {
            return [];
        }

        return array_values(array_filter(
            array_map(static fn ($m): string => trim((string) $m), $items),
            static fn (string $m): bool => $m !== '',
        ));
    }

    private function prepareTimeout(?int $override): int
    {
        $configured = $override ?? (int) config('services.ai.timeout', 45);
        $timeout = max(10, $configured);
        $execLimit = max($timeout + 15, (int) config('services.ai.execution_time_limit', 120));

        @set_time_limit($execLimit);
        @ini_set('max_execution_time', (string) $execLimit);

        $currentMax = (int) ini_get('max_execution_time');
        if ($currentMax > 0 && $timeout >= $currentMax) {
            return max(5, $currentMax - 3);
        }

        return $timeout;
    }
}
