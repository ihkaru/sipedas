<?php

namespace App\Services\Sipancong;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Ekstraktor AI khusus 1 PDF: Form Permintaan (FP) BOS.
 *
 * Sesuai keputusan audit DB produksi TA 2025-2026:
 * - Hanya mengekstrak FP BOS (termasuk multi-FP, mis. "1021, 1022" & "282, 286").
 * - Tidak menyimpan file PDF secara permanen di server maupun s3-core.
 * - Tidak mem-parse SPBy / SP2D / 6 varian PDF SAKTI.
 */
class FpBosParserService
{
    /**
     * Parse PDF FP BOS dari path sementara dan kembalikan array terstruktur.
     *
     * @return array{
     *     nomor_form_pembayaran: string|null,
     *     nomor_detail_fa: string|null,
     *     uraian_pengajuan: string|null,
     *     nominal_pengajuan: int|null,
     *     tanggal_surat: string|null,
     *     confidence: float,
     *     warnings: list<string>
     * }
     */
    public function parsePdfPath(string $absolutePath): array
    {
        if (! is_file($absolutePath) || ! is_readable($absolutePath)) {
            throw new RuntimeException('File PDF FP BOS tidak ditemukan atau tidak dapat dibaca.');
        }

        $bytes = file_get_contents($absolutePath);
        if ($bytes === false || $bytes === '') {
            throw new RuntimeException('File PDF FP BOS kosong.');
        }

        return $this->parsePdfBytes($bytes, basename($absolutePath));
    }

    /**
     * Parse bytes PDF FP BOS (base64 multimodal ke gateway OpenAI-compatible ai.dvlpid.my.id).
     *
     * @return array{
     *     nomor_form_pembayaran: string|null,
     *     nomor_detail_fa: string|null,
     *     uraian_pengajuan: string|null,
     *     nominal_pengajuan: int|null,
     *     tanggal_surat: string|null,
     *     confidence: float,
     *     warnings: list<string>
     * }
     */
    public function parsePdfBytes(string $pdfBytes, string $filename = 'fp_bos.pdf'): array
    {
        if (! str_starts_with($pdfBytes, '%PDF')) {
            throw new RuntimeException('Format berkas tidak valid: unggah file PDF Form Permintaan (FP) BOS.');
        }

        $baseUrl = rtrim((string) config('services.ai.base_url', 'https://ai.dvlpid.my.id/v1'), '/');
        $apiKey = (string) config('services.ai.api_key', '');
        $model = (string) config('services.ai.fp_parser_model', config('services.ai.model', 'gemini-3.8-flash'));
        $timeout = max(15, (int) config('services.ai.timeout', 60));

        if ($apiKey === '') {
            throw new RuntimeException('AI_API_KEY belum dikonfigurasi. Anda tetap dapat mengisi form secara manual.');
        }

        $base64 = base64_encode($pdfBytes);
        $systemPrompt = 'Anda adalah ekstraktor dokumen Form Permintaan (FP) Backoffice Selindo (BOS) BPS. '
            .'Balas HANYA JSON valid dengan kunci: nomor_form_pembayaran (hanya angka belakang tanpa awalan nol berlebih, '
            .'gabung dengan ", " bila multi-FP), nomor_detail_fa (hanya angka, gabung dengan ", " bila multi-FA), '
            .'uraian_pengajuan (string ringkas), nominal_pengajuan (integer Rupiah penuh), '
            .'tanggal_surat (YYYY-MM-DD atau null), confidence (float 0..1), warnings (array string).';

        $payload = [
            'model' => $model,
            'temperature' => 0,
            'response_format' => ['type' => 'json_object'],
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                [
                    'role' => 'user',
                    'content' => [
                        [
                            'type' => 'text',
                            'text' => "Ekstrak field Form Permintaan (FP) BOS dari dokumen {$filename}.",
                        ],
                        [
                            'type' => 'image_url',
                            'image_url' => [
                                'url' => "data:application/pdf;base64,{$base64}",
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $response = Http::withToken($apiKey)
            ->acceptJson()
            ->timeout($timeout)
            ->post("{$baseUrl}/chat/completions", $payload);

        if ($response->failed()) {
            Log::warning('FpBosParserService failed', [
                'status' => $response->status(),
                'body_preview' => substr($response->body(), 0, 300),
            ]);

            throw new RuntimeException("Gagal membaca PDF FP BOS via AI (HTTP {$response->status()}). Silakan isi manual.");
        }

        $content = (string) ($response->json('choices.0.message.content') ?? '');
        $decoded = $this->decodeJsonObject($content);

        return $this->normalizeResult($decoded);
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeJsonObject(string $raw): array
    {
        $clean = trim($raw);
        $clean = (string) preg_replace('/^```(?:json)?\s*|\s*```$/is', '', $clean);
        $clean = (string) preg_replace('/\s*data:\s*\[DONE\]\s*$/i', '', $clean);

        $decoded = json_decode(trim($clean), true);
        if (! is_array($decoded)) {
            throw new RuntimeException('Respons AI untuk FP BOS tidak berformat JSON valid. Silakan isi manual.');
        }

        return $decoded;
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array{
     *     nomor_form_pembayaran: string|null,
     *     nomor_detail_fa: string|null,
     *     uraian_pengajuan: string|null,
     *     nominal_pengajuan: int|null,
     *     tanggal_surat: string|null,
     *     confidence: float,
     *     warnings: list<string>
     * }
     */
    private function normalizeResult(array $raw): array
    {
        $warnings = [];
        if (isset($raw['warnings']) && is_array($raw['warnings'])) {
            foreach ($raw['warnings'] as $w) {
                $str = trim((string) $w);
                if ($str !== '') {
                    $warnings[] = $str;
                }
            }
        }

        $noFp = $this->normalizeNumberList($raw['nomor_form_pembayaran'] ?? null);
        $noFa = $this->normalizeNumberList($raw['nomor_detail_fa'] ?? null);
        $uraian = isset($raw['uraian_pengajuan']) && trim((string) $raw['uraian_pengajuan']) !== ''
            ? trim((string) $raw['uraian_pengajuan'])
            : null;
        $nominal = $this->normalizeRupiahInt($raw['nominal_pengajuan'] ?? null);
        $tanggal = $this->normalizeDate($raw['tanggal_surat'] ?? null);
        $confidence = max(0.0, min(1.0, (float) ($raw['confidence'] ?? 0.0)));

        if ($noFp === null) {
            $warnings[] = 'Nomor Form Permintaan (FP) tidak terbaca — mohon periksa manual.';
        }
        if ($noFa === null) {
            $warnings[] = 'Nomor Detail FA tidak terbaca — mohon periksa manual.';
        }
        if ($nominal === null || $nominal <= 0) {
            $warnings[] = 'Nominal pengajuan tidak terbaca atau bernilai 0.';
        }
        if ($confidence < 0.8) {
            $warnings[] = sprintf('Tingkat keyakinan ekstraksi rendah (%.0f%%) — mohon verifikasi ulang.', $confidence * 100);
        }

        return [
            'nomor_form_pembayaran' => $noFp,
            'nomor_detail_fa' => $noFa,
            'uraian_pengajuan' => $uraian,
            'nominal_pengajuan' => $nominal,
            'tanggal_surat' => $tanggal,
            'confidence' => $confidence,
            'warnings' => array_values(array_unique($warnings)),
        ];
    }

    private function normalizeNumberList(mixed $value): ?string
    {
        if (is_array($value)) {
            $value = implode(', ', $value);
        }
        $str = trim((string) ($value ?? ''));
        if ($str === '') {
            return null;
        }

        $parts = preg_split('/\s*[,;]\s*/', $str) ?: [];
        $cleaned = [];
        foreach ($parts as $part) {
            $digits = preg_replace('/\D+/', '', $part);
            if (is_string($digits) && $digits !== '') {
                $cleaned[] = ltrim($digits, '0') ?: '0';
            }
        }

        return empty($cleaned) ? null : implode(', ', array_unique($cleaned));
    }

    private function normalizeRupiahInt(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }
        if (is_float($value)) {
            $int = (int) round($value);

            return $int > 0 ? $int : null;
        }

        $str = trim((string) ($value ?? ''));
        if ($str === '') {
            return null;
        }

        // Tangani format Indonesia "1.500.000,00" maupun "1500000"
        $str = preg_replace('/^Rp\.?\s*/i', '', $str) ?? $str;
        $str = preg_replace('/,\d{1,2}$/', '', $str) ?? $str;
        $digits = preg_replace('/\D+/', '', $str);

        if (! is_string($digits) || $digits === '') {
            return null;
        }

        $num = (int) $digits;

        return $num > 0 ? $num : null;
    }

    private function normalizeDate(mixed $value): ?string
    {
        $str = trim((string) ($value ?? ''));
        if ($str === '') {
            return null;
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $str)) {
            return $str;
        }

        $ts = strtotime($str);

        return $ts !== false ? date('Y-m-d', $ts) : null;
    }
}
