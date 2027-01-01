<?php

namespace App\Services\Sipancong;

use App\Services\AI\AiJsonClient;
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
    public function __construct(
        private readonly AiJsonClient $aiClient = new AiJsonClient,
    ) {}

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

        if (trim((string) config('services.ai.api_key', '')) === '') {
            throw new RuntimeException('AI_API_KEY belum dikonfigurasi. Anda tetap dapat mengisi form secara manual.');
        }

        $base64 = base64_encode($pdfBytes);
        $systemPrompt = 'Anda adalah ekstraktor dokumen Form Permintaan (FP) Backoffice Selindo (BOS) BPS. '
            .'Balas HANYA objek JSON valid tanpa teks pengantar dan tanpa blok markdown dengan kunci: '
            .'nomor_form_pembayaran (hanya angka belakang tanpa awalan nol berlebih, gabung dengan ", " bila multi-FP), '
            .'nomor_detail_fa (hanya angka, gabung dengan ", " bila multi-FA), '
            .'uraian_pengajuan (string ringkas), nominal_pengajuan (integer Rupiah penuh), '
            .'tanggal_surat (YYYY-MM-DD atau null), confidence (float 0..1), warnings (array string).';

        $messages = [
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
        ];

        try {
            $decoded = $this->aiClient->requestJson(
                $messages,
                'FpBosParser',
                'fp_parser_model',
                0.0,
                null,
                $this->fpBosJsonSchema(),
                fn (array $raw): array => $this->validateRawExtraction($raw),
            );
        } catch (\Throwable $e) {
            Log::warning('FpBosParserService failed after failover: '.$e->getMessage());

            throw new RuntimeException('Gagal membaca PDF FP BOS via AI. Silakan isi manual.', 0, $e);
        }

        return $this->normalizeResult($decoded);
    }

    /**
     * Strict JSON Schema (OpenAI-compatible constrained decoding) for FP BOS extraction.
     *
     * @return array<string, mixed>
     */
    private function fpBosJsonSchema(): array
    {
        return [
            'name' => 'bps_fp_bos_extraction',
            'strict' => true,
            'schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => [
                    'nomor_form_pembayaran',
                    'nomor_detail_fa',
                    'uraian_pengajuan',
                    'nominal_pengajuan',
                    'tanggal_surat',
                    'confidence',
                    'warnings',
                ],
                'properties' => [
                    'nomor_form_pembayaran' => ['type' => ['string', 'null']],
                    'nomor_detail_fa' => ['type' => ['string', 'null']],
                    'uraian_pengajuan' => ['type' => ['string', 'null']],
                    'nominal_pengajuan' => ['type' => ['integer', 'string', 'null']],
                    'tanggal_surat' => ['type' => ['string', 'null']],
                    'confidence' => ['type' => 'number'],
                    'warnings' => [
                        'type' => 'array',
                        'items' => ['type' => 'string'],
                    ],
                ],
            ],
        ];
    }

    /**
     * Validasi semantik PHP untuk memastikan output ekstraksi FP BOS tidak cacat struktur.
     *
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private function validateRawExtraction(array $raw): array
    {
        $required = ['nomor_form_pembayaran', 'nomor_detail_fa', 'nominal_pengajuan'];
        foreach ($required as $key) {
            if (! array_key_exists($key, $raw)) {
                throw new RuntimeException("Validasi skema FP BOS gagal: kunci {$key} tidak ditemukan.");
            }
        }

        if (isset($raw['warnings']) && ! is_array($raw['warnings'])) {
            throw new RuntimeException('Validasi skema FP BOS gagal: warnings harus berupa array.');
        }

        return $raw;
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
