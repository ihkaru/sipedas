<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Exception;

class AIService
{
    protected string $baseUrl;
    protected string $apiKey;
    protected string $model;
    /** @var array<int, string> */
    protected array $fallbackModels = [];
    protected ?string $fallbackBaseUrl = null;
    protected ?string $fallbackApiKey = null;
    protected ?string $fallbackModel = null;
    protected int $timeout;
    protected int $executionTimeLimit;

    public function __construct()
    {
        $this->baseUrl = rtrim((string) config('services.ai.base_url', 'https://ai.dvlpid.my.id/v1'), '/');
        $this->apiKey = (string) config('services.ai.api_key', 'sk-af6376fcf20b4a148672456a6cae1902');
        $this->model = (string) config('services.ai.model', 'default-low');

        $rawFallbackModels = config('services.ai.fallback_models', '');
        if (is_array($rawFallbackModels)) {
            $models = $rawFallbackModels;
        } elseif (is_string($rawFallbackModels) && trim($rawFallbackModels) !== '') {
            $models = explode(',', $rawFallbackModels);
        } else {
            $models = [];
        }

        $this->fallbackModels = array_values(array_filter(
            array_map(static fn ($m): string => trim((string) $m), $models),
            static fn (string $m): bool => $m !== ''
        ));

        $fallbackBaseUrl = config('services.ai.fallback_base_url');
        $this->fallbackBaseUrl = is_string($fallbackBaseUrl) && trim($fallbackBaseUrl) !== ''
            ? rtrim(trim($fallbackBaseUrl), '/')
            : null;

        $fallbackApiKey = config('services.ai.fallback_api_key');
        $this->fallbackApiKey = is_string($fallbackApiKey) && trim($fallbackApiKey) !== ''
            ? trim($fallbackApiKey)
            : null;

        $fallbackModel = config('services.ai.fallback_model');
        $this->fallbackModel = is_string($fallbackModel) && trim($fallbackModel) !== ''
            ? trim($fallbackModel)
            : null;

        $this->timeout = (int) config('services.ai.timeout', 60);
        $this->executionTimeLimit = (int) config('services.ai.execution_time_limit', 120);
    }

    /**
     * Resolve ordered list of AI provider targets (primary model, fallback models, fallback gateway).
     *
     * @return array<int, array{name: string, base_url: string, api_key: string, model: string}>
     */
    protected function resolveProviderTargets(): array
    {
        $targets = [
            [
                'name' => 'primary',
                'base_url' => $this->baseUrl,
                'api_key' => $this->apiKey,
                'model' => $this->model,
            ],
        ];

        $seen = [$this->baseUrl . '|' . $this->model => true];

        foreach ($this->fallbackModels as $fallbackModel) {
            $key = $this->baseUrl . '|' . $fallbackModel;
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $targets[] = [
                'name' => 'primary-fallback-model',
                'base_url' => $this->baseUrl,
                'api_key' => $this->apiKey,
                'model' => $fallbackModel,
            ];
        }

        if ($this->fallbackBaseUrl !== null && $this->fallbackModel !== null) {
            $key = $this->fallbackBaseUrl . '|' . $this->fallbackModel;
            if (!isset($seen[$key])) {
                $targets[] = [
                    'name' => 'fallback-gateway',
                    'base_url' => $this->fallbackBaseUrl,
                    'api_key' => $this->fallbackApiKey ?? $this->apiKey,
                    'model' => $this->fallbackModel,
                ];
            }
        }

        return $targets;
    }

    /**
     * Determine whether an upstream HTTP failure is transient/rate-limited and eligible for failover.
     */
    protected function isFailoverEligibleFailure(int $status, string $body): bool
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
     * Determine whether an error represents quota/rate-limit exhaustion.
     */
    protected function isRateLimitFailure(int $status, string $body): bool
    {
        if ($status === 429) {
            return true;
        }

        $lower = strtolower($body);

        return str_contains($lower, 'pool_cooldown')
            || str_contains($lower, 'rate_limit_error')
            || str_contains($lower, 'individual quota reached');
    }

    /**
     * Decode OpenAI-compatible HTTP response body, tolerating leading whitespace or trailing SSE [DONE] markers.
     *
     * @return array<string, mixed>|null
     */
    protected function decodeApiResponseBody(string $rawBody): ?array
    {
        $trimmed = trim($rawBody);
        if ($trimmed === '') {
            return null;
        }

        $decoded = json_decode($trimmed, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            return $decoded;
        }

        // Some OpenAI-compatible routers append "data: [DONE]" even on non-streaming completions.
        $cleaned = preg_replace('/\s*data:\s*\[DONE\]\s*$/i', '', $trimmed);
        if (is_string($cleaned)) {
            $cleaned = trim($cleaned);
            $decoded = json_decode($cleaned, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                return $decoded;
            }
        }

        return null;
    }

    /**
     * Clean and decode structured JSON content returned by an LLM.
     *
     * @return array<string, mixed>
     * @throws Exception
     */
    protected function parseStructuredJsonContent(string $content): array
    {
        $contentCleaned = trim($content);
        if (str_starts_with($contentCleaned, '```json')) {
            $contentCleaned = substr($contentCleaned, 7);
        } elseif (str_starts_with($contentCleaned, '```')) {
            $contentCleaned = substr($contentCleaned, 3);
        }
        if (str_ends_with($contentCleaned, '```')) {
            $contentCleaned = substr($contentCleaned, 0, -3);
        }
        $contentCleaned = trim($contentCleaned);

        $parsedJson = json_decode($contentCleaned, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($parsedJson)) {
            return $parsedJson;
        }

        // Fallback: extract outermost JSON object if the model wrapped it with commentary
        $firstBrace = strpos($contentCleaned, '{');
        $lastBrace = strrpos($contentCleaned, '}');
        if ($firstBrace !== false && $lastBrace !== false && $lastBrace > $firstBrace) {
            $candidate = substr($contentCleaned, $firstBrace, $lastBrace - $firstBrace + 1);
            $parsedCandidate = json_decode($candidate, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($parsedCandidate)) {
                return $parsedCandidate;
            }
        }

        throw new Exception("Failed to parse JSON from LLM: " . json_last_error_msg() . "\nRaw response: " . $content);
    }

    /**
     * Send a chat completion request expecting a structured JSON response, with automatic failover.
     *
     * @param  array<string, mixed>|null  $jsonSchema
     * @return array<string, mixed>
     * @throws Exception
     */
    protected function requestJsonCompletion(string $systemPrompt, string $userPrompt, string $contextLabel, ?array $jsonSchema = null): array
    {
        $timeout = $this->prepareExecutionEnvironment();
        $targets = $this->resolveProviderTargets();
        $totalTargets = count($targets);

        $lastException = null;
        $sawRateLimit = false;
        $sawTimeout = false;

        foreach ($targets as $index => $target) {
            $hasNextTarget = ($index + 1) < $totalTargets;

            try {
                Log::info("AIService ({$contextLabel}): Sending request to {$target['name']} ({$target['base_url']}) using model {$target['model']} (timeout: {$timeout}s)...");

                $responseFormat = $jsonSchema !== null
                    ? ['type' => 'json_schema', 'json_schema' => $jsonSchema]
                    : ['type' => 'json_object'];

                $response = $this->dispatchChatCompletion($target, $systemPrompt, $userPrompt, $responseFormat, $timeout);

                // Fallback to loose json_object if upstream provider rejects strict json_schema (HTTP 400/422)
                if ($response->failed() && $jsonSchema !== null && $this->shouldFallbackFromStrictJsonSchema($response->status(), $response->body())) {
                    Log::info("AIService ({$contextLabel}): {$target['name']} rejected strict json_schema (HTTP {$response->status()}), retrying with json_object.");
                    $response = $this->dispatchChatCompletion($target, $systemPrompt, $userPrompt, ['type' => 'json_object'], $timeout);
                }

                if ($response->failed()) {
                    $status = $response->status();
                    $body = $response->body();
                    $isRateLimit = $this->isRateLimitFailure($status, $body);
                    if ($isRateLimit) {
                        $sawRateLimit = true;
                    }

                    $errorMsg = "LLM request failed with status: {$status} - {$body}";
                    if ($hasNextTarget && $this->isFailoverEligibleFailure($status, $body)) {
                        Log::warning("AIService ({$contextLabel}): {$target['name']} ({$target['model']}) returned HTTP {$status}, failing over to next target.", [
                            'status' => $status,
                            'body_preview' => substr($body, 0, 300),
                        ]);
                        $lastException = new Exception($errorMsg);
                        continue;
                    }

                    throw new Exception($errorMsg);
                }

                $result = $this->decodeApiResponseBody($response->body());
                $message = is_array($result) ? ($result['choices'][0]['message'] ?? null) : null;

                if (is_array($message) && !empty($message['refusal'])) {
                    throw new Exception('LLM refused request: ' . (string) $message['refusal']);
                }

                $content = is_array($message) ? (string) ($message['content'] ?? '') : '';

                Log::info("AIService ({$contextLabel}): Received response from {$target['name']}.", [
                    'model' => $target['model'],
                    'content_length' => strlen($content),
                ]);

                if (trim($content) === '') {
                    throw new Exception("LLM returned empty content from {$target['name']} ({$target['model']}).");
                }

                return $this->parseStructuredJsonContent($content);
            } catch (\Throwable $e) {
                $isTimeout = $e instanceof \Illuminate\Http\Client\ConnectionException
                    || str_contains($e->getMessage(), 'timed out')
                    || str_contains($e->getMessage(), 'cURL error 28');

                if ($isTimeout) {
                    $sawTimeout = true;
                }

                Log::error("AIService ({$contextLabel}) Error on {$target['name']} ({$target['model']}): " . $e->getMessage(), [
                    'exception' => get_class($e),
                ]);

                $lastException = $e;

                if ($hasNextTarget && ($isTimeout || str_contains($e->getMessage(), 'empty content') || str_contains($e->getMessage(), 'Failed to parse JSON'))) {
                    Log::warning("AIService ({$contextLabel}): Failing over to next AI provider target after transient/parse error.");
                    continue;
                }

                break;
            }
        }

        if ($sawRateLimit) {
            throw new Exception(
                "Layanan AI sedang mencapai batas kuota atau sibuk. Silakan coba beberapa saat lagi atau hubungi tim IPDS.",
                0,
                $lastException
            );
        }

        if ($sawTimeout) {
            throw new Exception(
                "Permintaan ke AI Service melebihi batas waktu (timeout). Silakan periksa jaringan atau coba beberapa saat lagi.",
                0,
                $lastException
            );
        }

        if ($lastException instanceof Exception) {
            throw $lastException;
        }

        throw new Exception($lastException?->getMessage() ?? 'Terjadi kesalahan pada AI Service.', 0, $lastException);
    }

    /**
     * Prepare environment execution time limit before making heavy external AI requests.
     * Ensures script execution time is extended, or bounds HTTP timeout to prevent uncatchable FatalError.
     */
    public function prepareExecutionEnvironment(): int
    {
        @set_time_limit($this->executionTimeLimit);
        @ini_set('max_execution_time', (string) $this->executionTimeLimit);

        $currentMaxExec = (int) ini_get('max_execution_time');
        if ($currentMaxExec > 0 && $this->timeout >= $currentMaxExec) {
            return max(5, $currentMaxExec - 3);
        }

        return $this->timeout;
    }

    /**
     * Dispatch a single non-streaming chat completion HTTP request.
     *
     * @param  array{name: string, base_url: string, api_key: string, model: string}  $target
     * @param  array<string, mixed>  $responseFormat
     */
    protected function dispatchChatCompletion(
        array $target,
        string $systemPrompt,
        string $userPrompt,
        array $responseFormat,
        int $timeout
    ): \Illuminate\Http\Client\Response {
        return Http::withHeaders([
            'Authorization' => "Bearer {$target['api_key']}",
            'Content-Type' => 'application/json',
        ])
        ->timeout($timeout)
        ->post("{$target['base_url']}/chat/completions", [
            'model' => $target['model'],
            'stream' => false,
            'messages' => [
                [
                    'role' => 'system',
                    'content' => $systemPrompt,
                ],
                [
                    'role' => 'user',
                    'content' => $userPrompt,
                ],
            ],
            'response_format' => $responseFormat,
        ]);
    }

    protected function shouldFallbackFromStrictJsonSchema(int $status, string $body): bool
    {
        if (!in_array($status, [400, 422], true)) {
            return false;
        }

        $lower = strtolower($body);

        return str_contains($lower, 'json_schema')
            || str_contains($lower, 'response_format')
            || str_contains($lower, 'schema')
            || str_contains($lower, 'unsupported');
    }

    /**
     * Strict JSON Schema definition for official 5-column BPS daily travel report.
     *
     * @return array<string, mixed>
     */
    protected function harianReportJsonSchema(): array
    {
        return [
            'name' => 'bps_laporan_perjadin_harian',
            'strict' => true,
            'schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => [
                    'dasar_pelaksanaan',
                    'moda_transportasi',
                    'daerah_dikunjungi',
                    'tabel_kegiatan',
                    'ringkasan',
                    'kesimpulan',
                    'tindak_lanjut',
                ],
                'properties' => [
                    'dasar_pelaksanaan' => ['type' => 'string'],
                    'moda_transportasi' => ['type' => 'string'],
                    'daerah_dikunjungi' => ['type' => 'string'],
                    'tabel_kegiatan' => [
                        'type' => 'array',
                        'items' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => [
                                'tanggal',
                                'waktu',
                                'uraian_kegiatan',
                                'permasalahan_pemecahan',
                                'keterangan',
                            ],
                            'properties' => [
                                'tanggal' => ['type' => 'string'],
                                'waktu' => ['type' => 'string'],
                                'uraian_kegiatan' => ['type' => 'string'],
                                'permasalahan_pemecahan' => ['type' => 'string'],
                                'keterangan' => ['type' => 'string'],
                            ],
                        ],
                    ],
                    'ringkasan' => ['type' => 'string'],
                    'kesimpulan' => ['type' => 'string'],
                    'tindak_lanjut' => ['type' => 'string'],
                ],
            ],
        ];
    }

    /**
     * Strict JSON Schema definition for periodic BPS travel report.
     *
     * @return array<string, mixed>
     */
    protected function periodicReportJsonSchema(): array
    {
        return [
            'name' => 'bps_laporan_perjadin_periodik',
            'strict' => true,
            'schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => [
                    'dasar_pelaksanaan',
                    'moda_transportasi',
                    'daerah_dikunjungi',
                    'ringkasan',
                    'cakupan_wilayah',
                    'uraian_kegiatan_polished',
                    'kendala_polished',
                    'solusi_polished',
                    'kesimpulan',
                    'tindak_lanjut',
                ],
                'properties' => [
                    'dasar_pelaksanaan' => ['type' => 'string'],
                    'moda_transportasi' => ['type' => 'string'],
                    'daerah_dikunjungi' => ['type' => 'string'],
                    'ringkasan' => ['type' => 'string'],
                    'cakupan_wilayah' => ['type' => 'string'],
                    'uraian_kegiatan_polished' => ['type' => 'string'],
                    'kendala_polished' => ['type' => 'string'],
                    'solusi_polished' => ['type' => 'string'],
                    'kesimpulan' => ['type' => 'string'],
                    'tindak_lanjut' => ['type' => 'string'],
                ],
            ],
        ];
    }

    /**
     * Coerce a scalar/mixed LLM value strictly to string.
     */
    protected function coerceString(mixed $value, string $fallback = ''): string
    {
        if (is_string($value)) {
            return trim($value) !== '' ? $value : $fallback;
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }
        if (is_array($value)) {
            $flat = array_values(array_filter(array_map(
                static fn ($v): string => is_scalar($v) ? trim((string) $v) : '',
                $value
            ), static fn (string $s): bool => $s !== ''));
            return $flat !== [] ? implode("\n", $flat) : $fallback;
        }

        return $fallback;
    }

    /**
     * Enforce strict types and structure on a daily/revised travel report payload.
     *
     * @param  array<string, mixed>  $raw
     * @param  array<string, mixed>  $metaContext
     * @return array<string, mixed>
     * @throws Exception
     */
    protected function enforceHarianReportTypes(array $raw, array $metaContext = []): array
    {
        if (!array_key_exists('tabel_kegiatan', $raw) || !is_array($raw['tabel_kegiatan'])) {
            throw new Exception('Output AI tidak memiliki struktur array tabel_kegiatan yang valid.');
        }

        $rows = [];
        foreach ($raw['tabel_kegiatan'] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $uraian = $this->coerceString($row['uraian_kegiatan'] ?? $row['uraian'] ?? null);
            if ($uraian === '') {
                continue;
            }
            $rows[] = [
                'tanggal' => $this->coerceString($row['tanggal'] ?? null),
                'waktu' => $this->coerceString($row['waktu'] ?? null, '08.00 - 15.00'),
                'uraian_kegiatan' => $uraian,
                'permasalahan_pemecahan' => $this->coerceString($row['permasalahan_pemecahan'] ?? $row['kendala'] ?? null, '-'),
                'keterangan' => $this->coerceString($row['keterangan'] ?? null, '-'),
            ];
        }

        return [
            'dasar_pelaksanaan' => $this->coerceString($raw['dasar_pelaksanaan'] ?? null, (string) ($metaContext['nomor_surat_tugas'] ?? '')),
            'moda_transportasi' => $this->coerceString($raw['moda_transportasi'] ?? null, (string) ($metaContext['moda_transportasi'] ?? 'Kendaraan Pribadi')),
            'daerah_dikunjungi' => $this->coerceString($raw['daerah_dikunjungi'] ?? null, (string) ($metaContext['daerah_dikunjungi'] ?? '')),
            'tabel_kegiatan' => $rows,
            'ringkasan' => $this->coerceString($raw['ringkasan'] ?? null),
            'kesimpulan' => $this->coerceString($raw['kesimpulan'] ?? null),
            'tindak_lanjut' => $this->coerceString($raw['tindak_lanjut'] ?? null),
        ];
    }

    /**
     * Enforce strict types and structure on a periodic travel report payload.
     *
     * @param  array<string, mixed>  $raw
     * @param  array<string, mixed>  $metaContext
     * @return array<string, mixed>
     * @throws Exception
     */
    protected function enforcePeriodicReportTypes(array $raw, array $metaContext = []): array
    {
        $uraianPolished = $this->coerceString($raw['uraian_kegiatan_polished'] ?? null);
        $ringkasan = $this->coerceString($raw['ringkasan'] ?? null);
        if ($uraianPolished === '' && $ringkasan === '') {
            throw new Exception('Output AI laporan periodik tidak memiliki uraian atau ringkasan yang valid.');
        }

        return [
            'dasar_pelaksanaan' => $this->coerceString($raw['dasar_pelaksanaan'] ?? null, (string) ($metaContext['nomor_surat_tugas'] ?? '')),
            'moda_transportasi' => $this->coerceString($raw['moda_transportasi'] ?? null, (string) ($metaContext['moda_transportasi'] ?? 'Kendaraan Pribadi')),
            'daerah_dikunjungi' => $this->coerceString($raw['daerah_dikunjungi'] ?? null, (string) ($metaContext['daerah_dikunjungi'] ?? '')),
            'ringkasan' => $ringkasan,
            'cakupan_wilayah' => $this->coerceString($raw['cakupan_wilayah'] ?? null, (string) ($metaContext['daerah_dikunjungi'] ?? '')),
            'uraian_kegiatan_polished' => $uraianPolished,
            'kendala_polished' => $this->coerceString($raw['kendala_polished'] ?? null, 'Tidak ada kendala berarti dalam pelaksanaan kegiatan.'),
            'solusi_polished' => $this->coerceString($raw['solusi_polished'] ?? null, '-'),
            'kesimpulan' => $this->coerceString($raw['kesimpulan'] ?? null),
            'tindak_lanjut' => $this->coerceString($raw['tindak_lanjut'] ?? null),
        ];
    }

    /**
     * Generate structured travel report (5-column official BPS timeline format) from raw user inputs.
     *
     * @param array $rawInput Daily logs from user input with preset steps
     * @param array $metaContext Context including kegiatan, kecamatan, moda transportasi, surat tugas
     * @return array Polished report details structured as JSON matching official BPS format
     * @throws Exception
     */
    public function generateStructuredReport(array $rawInput, array $metaContext): array
    {
        $prompt = $this->buildPrompt($rawInput, $metaContext);

        $raw = $this->requestJsonCompletion(
            'Anda adalah asisten AI profesional untuk penulisan Laporan Perjalanan Dinas resmi Badan Pusat Statistik (BPS). Anda selalu membalas dengan struktur JSON yang valid sesuai petunjuk tanpa penjelasan tambahan di luar JSON.',
            $prompt,
            'Harian',
            $this->harianReportJsonSchema()
        );

        return $this->enforceHarianReportTypes($raw, $metaContext);
    }

    /**
     * Build the prompt text for the LLM request.
     */
    protected function buildPrompt(array $rawInput, array $metaContext): string
    {
        $kegiatan = $metaContext['kegiatan_nama'] ?? '';
        $suratTugas = $metaContext['nomor_surat_tugas'] ?? '';
        $transportasi = $metaContext['moda_transportasi'] ?? 'Kendaraan Pribadi';
        $ibukota = config('satker.ibukota', 'Mempawah');
        $kabLabel = (config('satker.tingkat', 'kako') === 'kota' ? 'Kota ' : 'Kab. ') . config('satker.kabupaten', 'Mempawah');
        $daerah = $metaContext['daerah_dikunjungi'] ?? "Kecamatan di {$kabLabel}";
        $pelaksana = $metaContext['pelaksana_nama'] ?? '';
        $inputStr = json_encode($rawInput, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        
        return <<<PROMPT
Tugas Anda: Ubah draf catatan perjalanan dinas pegawai di bawah ini menjadi format resmi TABEL MATRIKS LAPORAN PERJALANAN DINAS BADAN PUSAT STATISTIK (BPS) persis seperti standar baku kedinasan.

Informasi Konteks Penugasan:
- Nama Kegiatan: "{$kegiatan}"
- Dasar Pelaksanaan: "{$suratTugas}"
- Moda Transportasi: "{$transportasi}"
- Daerah yang dikunjungi: "{$daerah}"
- Pelaksana: "{$pelaksana}"

Input Data Pegawai & Preset Rute Waktu:
{$inputStr}

Ketentuan Khusus Pembagian Slot Waktu & Auto-Timing (Kronologis Standar BPS):
Untuk setiap tanggal kegiatan, baca daftar `titik_kegiatan` (atau jika `tabel_kegiatan_draft` tersedia dari isian manual pegawai, rapikan dan sempurnakan baris-baris pada `tabel_kegiatan_draft` tersebut agar sesuai format baku BPS) secara berurutan dan susun tabel kronologis jam-per-jam yang saling berkesinambungan:

1. Slot Keberangkatan & Koordinasi (Kantor Camat / Desa):
   - Waktu: Sesuai preset keberangkatan kecamatan (contoh: 08.00 - 08.30).
   - Uraian: Perjalanan dari {$ibukota} menuju {$daerah} dan berkoordinasi dengan pihak kecamatan/desa terkait pelaksanaan {$kegiatan} serta penandatanganan/cap visum SPPD.
   - Permasalahan/Pemecahan: "-" (atau kendala administrasi jika ada di draf).
   - Keterangan: "-".

2. Distribusi Titik Lapangan (Sesi Pagi & Sesi Siang):
   - Perhatikan daftar `titik_kegiatan` yang diinput pegawai:
     * JIKA HARI JUMAT: Sesi pagi berlangsung pukul 08.30 - 11.30. Sesi siang pukul 13.00 - 15.00.
     * JIKA SELAIN JUMAT: Sesi pagi berlangsung pukul 08.30 - 12.00. Sesi siang pukul 13.00 - 15.00.
   - Jika ada lebih dari 1 titik lapangan, bagi slot waktunya secara logis dan proporsional (contoh jika ada 2 titik lapangan: Titik 1 ditempatkan di sesi pagi 08.30 - 12.00, Titik 2 ditempatkan di sesi siang 13.00 - 15.00. Jika ada 3 titik: bagi 2 di pagi dan 1 di siang, dst).
   - Uraian: Tuliskan narasi formal pelaksanaan kegiatan di lokasi tersebut (sebutkan nama tempat/desa/sampel).
   - Permasalahan/Pemecahan: Ambil kendala & solusi spesifik yang terjadi di titik tersebut. Jika lancar, isi "-".
   - Keterangan: Tuliskan capaian/output di titik tersebut berdasarkan draf pegawai (format bernomor singkat bila lebih dari 1 poin, tanpa mengarang angka responden).

3. Slot Istirahat & Sholat (Wajib Diselipkan):
   - JIKA HARI JUMAT: Waktu "11.30 - 13.00" (1.5 jam), Uraian: "Istirahat, Ibadah Sholat Jumat, dan Makan Siang".
   - JIKA SELAIN JUMAT: Waktu "12.00 - 13.00" (1 jam), Uraian: "Istirahat, Sholat Zhuhur, dan Makan Siang".
   - Permasalahan/Pemecahan: "-".
   - Keterangan: "-".

4. Slot Sholat Ashar (15 Menit):
   - Waktu: "15.00 - 15.15".
   - Uraian: "Istirahat dan Sholat Ashar".
   - Permasalahan/Pemecahan: "-".
   - Keterangan: "-".

5. Slot Perjalanan Pulang:
   - Waktu: Sesuai estimasi waktu kembali (contoh: 15.15 - 15.45).
   - Uraian: Perjalanan kembali ke {$ibukota}.
   - Permasalahan/Pemecahan: "-".
   - Keterangan: "-".

6. Pemecahan Rentang Waktu Lebar (Khusus Luar Daerah / Tanpa Preset):
   - Jika input pengguna hanya berupa 1 baris rentang lebar (mis. "07.00 - 18.00" atau durasi >= 5 jam), WAJIB pecah menjadi beberapa baris kronologis yang wajar (keberangkatan, registrasi/koordinasi, sesi pagi, ishoma, sesi siang, penutupan/tindak lanjut, dan perjalanan pulang) dengan tetap menjaga batas jam awal dan jam akhir dari draf asli pengguna.
   - Jika objek `klarifikasi_pengguna` tersedia pada input JSON, ikuti rangkaian sesi, preferensi ishoma, hasil utama, dan kendala tersebut sebagai acuan utama. Jangan mengarang angka responden atau nama pejabat yang tidak ada di input.

Anda HARUS merespons dalam format JSON persis seperti struktur berikut:
{
  "dasar_pelaksanaan": "{$suratTugas}",
  "moda_transportasi": "{$transportasi}",
  "daerah_dikunjungi": "{$daerah}",
  "tabel_kegiatan": [
    {
      "tanggal": "YYYY-MM-DD",
      "waktu": "08.00 - 08.30",
      "uraian_kegiatan": "Perjalanan dari {$ibukota} menuju ... dan berkoordinasi ...",
      "permasalahan_pemecahan": "-",
      "keterangan": "-"
    },
    {
      "tanggal": "YYYY-MM-DD",
      "waktu": "08.30 - 12.00",
      "uraian_kegiatan": "Narasi formal kegiatan di lokasi titik 1 sesuai draf pegawai...",
      "permasalahan_pemecahan": "<kendala dan solusi sesuai draf pegawai, atau \"-\" bila lancar>",
      "keterangan": "<capaian sesuai draf pegawai, atau \"-\">"
    },
    {
      "tanggal": "YYYY-MM-DD",
      "waktu": "12.00 - 13.00",
      "uraian_kegiatan": "Istirahat, Sholat Zhuhur, dan Makan Siang",
      "permasalahan_pemecahan": "-",
      "keterangan": "-"
    },
    {
      "tanggal": "YYYY-MM-DD",
      "waktu": "13.00 - 15.00",
      "uraian_kegiatan": "Melanjutkan pelaksanaan kegiatan di lokasi titik 2 sesuai draf pegawai...",
      "permasalahan_pemecahan": "-",
      "keterangan": "<capaian sesuai draf pegawai, atau \"-\">"
    },
    {
      "tanggal": "YYYY-MM-DD",
      "waktu": "15.00 - 15.15",
      "uraian_kegiatan": "Istirahat dan Sholat Ashar",
      "permasalahan_pemecahan": "-",
      "keterangan": "-"
    },
    {
      "tanggal": "YYYY-MM-DD",
      "waktu": "15.15 - 15.45",
      "uraian_kegiatan": "Perjalanan kembali ke {$ibukota}",
      "permasalahan_pemecahan": "-",
      "keterangan": "-"
    }
  ],
  "ringkasan": "Ringkasan formal perjalanan dinas keseluruhan (1 paragraf padat).",
  "kesimpulan": "Kesimpulan hasil pelaksanaan tugas.",
  "tindak_lanjut": "Tindak lanjut yang diperlukan."
}

PENTING:
1. Pastikan output HANYA berupa JSON valid, tanpa kata pengantar atau penutup.
2. Gunakan bahasa Indonesia formal (EYD) baku kedinasan BPS.
PROMPT;
    }

    /**
     * Generate structured periodic travel report from raw user inputs.
     *
     * @param array $periodikData Summary data from user input
     * @param array $metaContext Context metadata
     * @return array Polished report details structured as JSON
     * @throws Exception
     */
    public function generatePeriodicStructuredReport(array $periodikData, array $metaContext): array
    {
        $prompt = $this->buildPeriodicPrompt($periodikData, $metaContext);

        $raw = $this->requestJsonCompletion(
            'Anda adalah asisten AI profesional untuk penulisan Laporan Perjalanan Dinas resmi Badan Pusat Statistik (BPS). Anda selalu membalas dengan struktur JSON yang valid sesuai petunjuk tanpa penjelasan tambahan di luar JSON.',
            $prompt,
            'Periodik',
            $this->periodicReportJsonSchema()
        );

        return $this->enforcePeriodicReportTypes($raw, $metaContext);
    }

    /**
     * Build the prompt text for periodic report.
     */
    protected function buildPeriodicPrompt(array $periodikData, array $metaContext): string
    {
        $kegiatan = $metaContext['kegiatan_nama'] ?? '';
        $suratTugas = $metaContext['nomor_surat_tugas'] ?? '';
        $transportasi = $metaContext['moda_transportasi'] ?? 'Kendaraan Pribadi';
        $kabLabel = (config('satker.tingkat', 'kako') === 'kota' ? 'Kota ' : 'Kab. ') . config('satker.kabupaten', 'Mempawah');
        $daerah = $metaContext['daerah_dikunjungi'] ?? ($periodikData['cakupan_wilayah'] ?? "Kecamatan di {$kabLabel}");
        $periodeStr = $metaContext['periode_str'] ?? '';
        $cakupan = $periodikData['cakupan_wilayah'] ?: $daerah;
        $uraianDraft = $periodikData['uraian_draft'] ?? '';
        $kendalaDraft = $periodikData['kendala'] ?: 'Tidak ada kendala yang berarti dalam pelaksanaan kegiatan.';
        $koordinat = $periodikData['koordinat'] ?: '-';

        return <<<PROMPT
Rapikan dan transformasikan draf catatan pelaksanaan tugas perjalanan dinas/survei periodik di bawah ini menjadi format Laporan Resmi Hasil Pelaksanaan Tugas BPS yang komprehensif, terstruktur, padat, dan profesional.

Informasi Konteks Penugasan:
- Nama Kegiatan: "{$kegiatan}"
- Dasar Pelaksanaan: "{$suratTugas}"
- Moda Transportasi: "{$transportasi}"
- Periode Penugasan: "{$periodeStr}"
- Daerah/Cakupan Wilayah: "{$cakupan}"
- Titik Koordinat: "{$koordinat}"

Draf Catatan Pelaksanaan & Capaian:
"{$uraianDraft}"

Draf Kendala Lapangan:
"{$kendalaDraft}"

Anda harus merespons dalam format JSON dengan struktur yang persis seperti berikut:
{
  "dasar_pelaksanaan": "{$suratTugas}",
  "moda_transportasi": "{$transportasi}",
  "daerah_dikunjungi": "{$cakupan}",
  "ringkasan": "Isi dengan Ringkasan Eksekutif pelaksanaan tugas selama periode tersebut (1-2 paragraf formal dan padat).",
  "cakupan_wilayah": "Tuliskan ringkasan cakupan wilayah dan sasaran pelaksanaan tugas secara formal.",
  "uraian_kegiatan_polished": "Tuliskan uraian narasi komprehensif mengenai metodologi, tahapan pelaksanaan, capaian target kegiatan, serta progres pengumpulan/supervisi data selama periode tugas dengan bahasa Indonesia baku (EYD).",
  "kendala_polished": "Tuliskan analisis kendala lapangan dalam bahasa dinas yang formal dan objektif.",
  "solusi_polished": "Tuliskan langkah pemecahan masalah atau mitigasi yang rasional dan efektif.",
  "kesimpulan": "Isi dengan kesimpulan umum terhadap efektivitas dan capaian kegiatan dinas tersebut.",
  "tindak_lanjut": "Isi dengan rekomendasi tindak lanjut bagi instansi atau kegiatan survei tahap berikutnya."
}

PENTING:
1. Pastikan output hanya berupa JSON valid tanpa penjelasan tambahan di luar JSON.
2. Gunakan peristilahan statistik dan kedinasan yang baku.
PROMPT;
    }

    /**
     * Revise an existing structured report based on user feedback/instructions.
     *
     * @param array $currentReport The current generated report
     * @param string $instruction User's revision instruction
     * @param array $metaContext Context metadata
     * @return array Revised structured report
     * @throws Exception
     */
    public function reviseStructuredReport(array $currentReport, string $instruction, array $metaContext): array
    {
        $currentJson = json_encode($currentReport, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        $kegiatan = $metaContext['kegiatan_nama'] ?? '';
        $kabLabel = (config('satker.tingkat', 'kako') === 'kota' ? 'Kota ' : 'Kab. ') . config('satker.kabupaten', 'Mempawah');
        $daerah = $metaContext['daerah_dikunjungi'] ?? "Kecamatan di {$kabLabel}";

        $prompt = <<<PROMPT
Tugas Anda: Lakukan REVISI & PENYEMPURNAAN terhadap tabel laporan perjalanan dinas BPS berikut sesuai instruksi spesifik dari pegawai.

Konteks Kegiatan:
- Kegiatan: "{$kegiatan}"
- Wilayah: "{$daerah}"

Tabel Laporan Saat Ini:
{$currentJson}

Instruksi Revisi dari Pegawai:
"{$instruction}"

Ketentuan:
1. Pertahankan struktur data JSON 5-kolom yang sudah ada.
2. Terapkan perubahan/revisi persis sesuai instruksi pegawai (misalnya: penyesuaian jam, penyingkatan narasi, penambahan detail kendala, atau perbaikan istilah).
3. Pastikan urutan waktu tetap kronologis, logis, dan slot istirahat/sholat tetap terjaga.

Keluarkan HANYA JSON valid dengan struktur yang sama seperti tabel saat ini:
{
  "dasar_pelaksanaan": "...",
  "moda_transportasi": "...",
  "daerah_dikunjungi": "...",
  "tabel_kegiatan": [ ... ],
  "ringkasan": "...",
  "kesimpulan": "...",
  "tindak_lanjut": "..."
}
PROMPT;

        $raw = $this->requestJsonCompletion(
            'Anda adalah asisten AI profesional untuk penulisan Laporan Perjalanan Dinas resmi BPS. Anda selalu membalas dengan struktur JSON yang valid sesuai petunjuk revisi.',
            $prompt,
            'Revisi',
            $this->harianReportJsonSchema()
        );

        return $this->enforceHarianReportTypes($raw, $metaContext);
    }
}
