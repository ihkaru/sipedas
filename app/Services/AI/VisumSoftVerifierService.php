<?php

namespace App\Services\AI;

use Illuminate\Support\Facades\Http;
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
        $apiKey = (string) config('services.ai.api_key', '');
        if ($apiKey === '' || $imageBytes === '') {
            return $this->uncheckedResult('Pemeriksaan otomatis Visum dilewati (layanan AI belum dikonfigurasi).');
        }

        $baseUrl = rtrim((string) config('services.ai.base_url', 'https://ai.dvlpid.my.id/v1'), '/');
        $model = (string) config('services.ai.vision_model', config('services.ai.model', 'gemini-3.8-flash'));
        $timeout = max(10, (int) config('services.ai.timeout', 30));
        $b64 = base64_encode($imageBytes);

        try {
            $response = Http::withToken($apiKey)
                ->acceptJson()
                ->timeout($timeout)
                ->post("{$baseUrl}/chat/completions", [
                    'model' => $model,
                    'temperature' => 0,
                    'response_format' => ['type' => 'json_object'],
                    'messages' => [
                        [
                            'role' => 'system',
                            'content' => 'Periksa foto lembar Visum BPS. Balas HANYA JSON: {has_signature: bool, has_stamp: bool, has_official_title: bool, has_respondent_name: bool, warnings: string[]}.',
                        ],
                        [
                            'role' => 'user',
                            'content' => [
                                ['type' => 'text', 'text' => 'Apakah foto visum ini memuat tanda tangan, cap, jabatan, dan nama responden?'],
                                ['type' => 'image_url', 'image_url' => ['url' => "data:{$mimeType};base64,{$b64}"]],
                            ],
                        ],
                    ],
                ]);

            if ($response->failed()) {
                Log::warning('VisumSoftVerifierService upstream failed', ['status' => $response->status()]);

                return $this->uncheckedResult('Pemeriksaan foto Visum sementara tidak tersedia — Anda tetap dapat melanjutkan submit.');
            }

            $raw = json_decode((string) $response->json('choices.0.message.content', ''), true);
            if (! is_array($raw)) {
                return $this->uncheckedResult('Hasil pembacaan foto Visum tidak terbaca — Anda tetap dapat melanjutkan submit.');
            }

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
