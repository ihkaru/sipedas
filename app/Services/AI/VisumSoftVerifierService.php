<?php

namespace App\Services\AI;

use Illuminate\Support\Facades\Log;

/**
 * Verifikator Vision AI lunak (soft warning) khusus foto Visum lapangan.
 *
 * Aturan terkunci (K5):
 * - TIDAK PERNAH memblokir submit laporan bila gagal/timeout/tidak lengkap.
 * - TIDAK mem-parse struk SPBU thermal.
 */
class VisumSoftVerifierService
{
    public function __construct(
        private readonly AiJsonClient $aiClient = new AiJsonClient,
    ) {}

    /**
     * @return array{
     *     checked: bool,
     *     blocking: bool,
     *     has_signature: bool|null,
     *     has_stamp: bool|null,
     *     has_official_title: bool|null,
     *     has_respondent_name: bool|null,
     *     warnings: list<string>
     * }
     */
    public function inspectImageBytes(string $imageBytes, string $mimeType = 'image/jpeg'): array
    {
        if (trim((string) config('services.ai.api_key', '')) === '' || $imageBytes === '') {
            return $this->uncheckedResult('Pemeriksaan otomatis Visum dilewati (layanan AI belum dikonfigurasi).');
        }

        $b64 = base64_encode($imageBytes);

        try {
            $raw = $this->aiClient->requestJson(
                [
                    [
                        'role' => 'system',
                        'content' => 'Anda API validator foto lembar Visum BPS. Periksa secara objektif berdasarkan gambar yang dikirim — jangan menebak. Balas HANYA SATU objek JSON mentah tanpa penjelasan, tanpa bullet, dan tanpa markdown dengan kunci bertipe: has_signature (boolean), has_stamp (boolean), has_official_title (boolean), has_respondent_name (boolean), warnings (array of strings).',
                    ],
                    [
                        'role' => 'user',
                        'content' => [
                            ['type' => 'text', 'text' => 'Evaluasi foto visum ini dan kembalikan HANYA JSON sesuai skema.'],
                            ['type' => 'image_url', 'image_url' => ['url' => "data:{$mimeType};base64,{$b64}"]],
                        ],
                    ],
                ],
                'VisumSoftVerifier',
                'vision_model',
                0.0,
                null,
                $this->visumJsonSchema(),
                fn (array $raw): array => $this->validateVisumPayload($raw),
            );

            $hasSig = isset($raw['has_signature']) ? (bool) $raw['has_signature'] : null;
            $hasStamp = isset($raw['has_stamp']) ? (bool) $raw['has_stamp'] : null;
            $hasTitle = isset($raw['has_official_title']) ? (bool) $raw['has_official_title'] : null;
            $hasResp = isset($raw['has_respondent_name']) ? (bool) $raw['has_respondent_name'] : null;

            $warnings = [];
            if ($hasSig === false) {
                $warnings[] = 'Tanda tangan pejabat/responden belum tampak jelas pada foto Visum.';
            }
            if ($hasStamp === false) {
                $warnings[] = 'Cap/stempel belum tampak jelas pada foto Visum.';
            }
            if ($hasTitle === false) {
                $warnings[] = 'Jabatan penandatangan belum tampak jelas pada foto Visum.';
            }
            if ($hasResp === false) {
                $warnings[] = 'Nama responden belum tertulis/terbaca pada foto Visum (sering menjadi catatan PPSPM).';
            }

            if (isset($raw['warnings']) && is_array($raw['warnings'])) {
                foreach ($raw['warnings'] as $w) {
                    $s = trim((string) $w);
                    if ($s !== '') {
                        $warnings[] = $s;
                    }
                }
            }

            return [
                'checked' => true,
                'blocking' => false, // Selalu soft warning!
                'has_signature' => $hasSig,
                'has_stamp' => $hasStamp,
                'has_official_title' => $hasTitle,
                'has_respondent_name' => $hasResp,
                'warnings' => array_values(array_unique($warnings)),
            ];
        } catch (\Throwable $e) {
            Log::warning('VisumSoftVerifierService exception: '.$e->getMessage());

            return $this->uncheckedResult('Pemeriksaan foto Visum dilewati karena kendala jaringan — submit tetap diperbolehkan.');
        }
    }

    /**
     * Strict JSON Schema (OpenAI-compatible constrained decoding) untuk validasi foto Visum.
     *
     * @return array<string, mixed>
     */
    private function visumJsonSchema(): array
    {
        return [
            'name' => 'bps_visum_soft_check',
            'strict' => true,
            'schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => [
                    'has_signature',
                    'has_stamp',
                    'has_official_title',
                    'has_respondent_name',
                    'warnings',
                ],
                'properties' => [
                    'has_signature' => ['type' => ['boolean', 'null']],
                    'has_stamp' => ['type' => ['boolean', 'null']],
                    'has_official_title' => ['type' => ['boolean', 'null']],
                    'has_respondent_name' => ['type' => ['boolean', 'null']],
                    'warnings' => [
                        'type' => 'array',
                        'items' => ['type' => 'string'],
                    ],
                ],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private function validateVisumPayload(array $raw): array
    {
        $boolKeys = ['has_signature', 'has_stamp', 'has_official_title', 'has_respondent_name'];
        foreach ($boolKeys as $key) {
            if (! array_key_exists($key, $raw)) {
                throw new \RuntimeException("Validasi skema Visum gagal: kunci {$key} tidak ditemukan.");
            }
            if ($raw[$key] !== null && ! is_bool($raw[$key])) {
                throw new \RuntimeException("Validasi skema Visum gagal: kunci {$key} harus boolean atau null.");
            }
        }

        if (isset($raw['warnings']) && ! is_array($raw['warnings'])) {
            throw new \RuntimeException('Validasi skema Visum gagal: warnings harus array.');
        }

        return $raw;
    }

    /**
     * @return array{
     *     checked: bool,
     *     blocking: bool,
     *     has_signature: bool|null,
     *     has_stamp: bool|null,
     *     has_official_title: bool|null,
     *     has_respondent_name: bool|null,
     *     warnings: list<string>
     * }
     */
    private function uncheckedResult(string $reason): array
    {
        return [
            'checked' => false,
            'blocking' => false,
            'has_signature' => null,
            'has_stamp' => null,
            'has_official_title' => null,
            'has_respondent_name' => null,
            'warnings' => [$reason],
        ];
    }
}
