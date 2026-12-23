<?php

namespace App\Services\Keuangan;

use App\Models\Kegiatan;
use App\Models\KegiatanManmit;
use App\Models\Pegawai;
use App\Services\AI\AiJsonClient;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * Generator 1x KAK Induk per Rangkaian/Survei (dipakai ulang lintas pengajuan)
 * dan Analisis Kebutuhan Anggaran ringkas 1 halaman untuk upload BOS.
 *
 * Angka anggaran POK diambil 100% deterministik dari KakPokContextService
 * (read-only snapshot Backoffice), sedangkan AI hanya menyusun narasi resmi.
 */
class KakDanAnalisisService
{
    public function __construct(
        private readonly AiJsonClient $aiClient = new AiJsonClient,
        private readonly KakPokContextService $pokContext = new KakPokContextService,
    ) {}

    /**
     * Dapatkan atau buat draf KAK Induk 1x per KegiatanManmit (dengan AI opsional + POK deterministik).
     *
     * @param  array{dasar_hukum?: string, pok_item_keys?: list<string>}  $context
     * @return array<string, mixed>
     */
    public function ensureKakInduk(
        KegiatanManmit $manmit,
        bool $forceRegenerate = false,
        bool $useAi = true,
        array $context = []
    ): array {
        if (! $forceRegenerate && $context === [] && is_array($manmit->kak_induk_json) && ! empty($manmit->kak_induk_json['latar_belakang'])) {
            return $this->normalizeKakPayload($manmit->kak_induk_json, (bool) ($manmit->kak_induk_json['sumber_ai'] ?? false));
        }

        $dasarHukum = trim((string) ($context['dasar_hukum'] ?? ($manmit->kak_induk_json['dasar_hukum'] ?? '')));
        $itemKeys = isset($context['pok_item_keys']) && is_array($context['pok_item_keys'])
            ? $context['pok_item_keys']
            : (is_array($manmit->kak_induk_json['pok_item_keys'] ?? null) ? $manmit->kak_induk_json['pok_item_keys'] : []);

        $draft = $this->generateDraft($manmit, $dasarHukum, $itemKeys, $useAi);

        $manmit->forceFill([
            'kak_induk_json' => $draft,
            'kak_induk_updated_at' => now(),
        ])->save();

        return $draft;
    }

    /**
     * Buat draf KAK Induk (belum disimpan ke DB) untuk direview/diedit Ketua Kegiatan di modal.
     *
     * @param  list<string>  $pokItemKeys
     * @return array<string, mixed>
     */
    public function generateDraft(
        KegiatanManmit $manmit,
        string $dasarHukum = '',
        array $pokItemKeys = [],
        bool $useAi = true
    ): array {
        $snapshot = $this->pokContext->latestSnapshot($this->pokContext->yearFromManmit($manmit));
        $pokSummary = $this->pokContext->resolveSelectedItems($pokItemKeys, $snapshot);

        $fallback = $this->deterministicKak($manmit, $dasarHukum, $pokSummary);
        $narrative = $fallback;
        $fromAi = false;

        if ($useAi) {
            $aiDraft = $this->requestAiKak($manmit, $dasarHukum, $pokSummary);
            if ($aiDraft !== null) {
                $narrative = $aiDraft;
                $fromAi = true;
            }
        }

        return array_merge(
            $this->normalizeKakPayload($narrative, $fromAi, $fallback),
            [
                'dasar_hukum' => trim($dasarHukum),
                'pok_snapshot' => $pokSummary['pok_snapshot'],
                'pok_item_keys' => $pokSummary['pok_item_keys'],
                'pok_hierarchy' => $pokSummary['pok_hierarchy'],
                'pok_items' => $pokSummary['pok_items'],
                'total_pagu' => $pokSummary['total_pagu'],
                'total_realisasi' => $pokSummary['total_realisasi'],
                'total_sisa' => $pokSummary['total_sisa'],
            ]
        );
    }

    /**
     * Simpan hasil edit manual Ketua Kegiatan sambil menjaga rincian angka POK tetap 100% deterministik.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function saveManualKak(KegiatanManmit $manmit, array $data): array
    {
        $dasarHukum = trim((string) ($data['dasar_hukum'] ?? ''));
        $pokItemKeys = is_array($data['pok_item_keys'] ?? null) ? $data['pok_item_keys'] : [];
        $snapshot = $this->pokContext->latestSnapshot($this->pokContext->yearFromManmit($manmit));
        $pokSummary = $this->pokContext->resolveSelectedItems($pokItemKeys, $snapshot);

        $wasAi = (bool) ($data['sumber_ai'] ?? ($manmit->kak_induk_json['sumber_ai'] ?? false));
        $fallback = $this->deterministicKak($manmit, $dasarHukum, $pokSummary);

        $payload = array_merge(
            $this->normalizeKakPayload($data, $wasAi, $fallback),
            [
                'dasar_hukum' => $dasarHukum,
                'pok_snapshot' => $pokSummary['pok_snapshot'],
                'pok_item_keys' => $pokSummary['pok_item_keys'],
                'pok_hierarchy' => $pokSummary['pok_hierarchy'],
                'pok_items' => $pokSummary['pok_items'],
                'total_pagu' => $pokSummary['total_pagu'],
                'total_realisasi' => $pokSummary['total_realisasi'],
                'total_sisa' => $pokSummary['total_sisa'],
            ]
        );

        $manmit->forceFill([
            'kak_induk_json' => $payload,
            'kak_induk_updated_at' => now(),
        ])->save();

        return $payload;
    }

    public function renderKakIndukPdf(KegiatanManmit $manmit): Response
    {
        $kak = $this->ensureKakInduk($manmit, false, false);
        $isoTanggal = TanggalIndonesiaHelper::isoDate($manmit->tgl_mulai_pelaksanaan, now()->toDateString()) ?? now()->toDateString();

        return Pdf::loadView('pdf.keuangan.kak_induk', [
            'satker' => config('satker.nama', 'BPS Kabupaten Mempawah'),
            'ibukota' => config('satker.ibukota', 'Mempawah'),
            'manmit' => $manmit,
            'kak' => $kak,
            'periode' => TanggalIndonesiaHelper::range($manmit->tgl_mulai_pelaksanaan, $manmit->tgl_akhir_pelaksanaan),
            'tanggal' => TanggalIndonesiaHelper::format($isoTanggal),
            'ppk' => Pegawai::getPpkByDate($isoTanggal),
        ])->setPaper('a4', 'portrait')->stream("kak_induk_{$manmit->id}.pdf");
    }

    /**
     * Render Analisis Kebutuhan Anggaran ringkas 1 halaman per Kegiatan / FP BOS.
     */
    public function renderAnalisisKebutuhanPdf(Kegiatan $kegiatan, float $estimasiNominal = 0, ?string $uraianSingkat = null): Response
    {
        $kegiatan->loadMissing(['kegiatanManmit', 'pj', 'penugasans']);
        $isoTanggal = TanggalIndonesiaHelper::isoDate($kegiatan->tgl_awal_perjadin, now()->toDateString()) ?? now()->toDateString();
        $jumlahSt = $kegiatan->penugasans->count();

        return Pdf::loadView('pdf.keuangan.analisis_kebutuhan', [
            'satker' => config('satker.nama', 'BPS Kabupaten Mempawah'),
            'ibukota' => config('satker.ibukota', 'Mempawah'),
            'kegiatan' => $kegiatan,
            'manmit' => $kegiatan->kegiatanManmit,
            'periode' => TanggalIndonesiaHelper::range($kegiatan->tgl_awal_perjadin, $kegiatan->tgl_akhir_perjadin),
            'estimasi_nominal' => $estimasiNominal,
            'terbilang' => TerbilangHelper::rupiah($estimasiNominal),
            'uraian_singkat' => $uraianSingkat ?? "Pelaksanaan {$kegiatan->nama} untuk mendukung pencapaian target output survei/kegiatan satker.",
            'jumlah_penugasan' => $jumlahSt,
            'tanggal' => TanggalIndonesiaHelper::format($isoTanggal),
            'ppk' => Pegawai::getPpkByDate($isoTanggal),
        ])->setPaper('a4', 'portrait')->stream("analisis_kebutuhan_{$kegiatan->id}.pdf");
    }

    /**
     * @param  array<string, mixed>  $pokSummary
     * @return array<string, mixed>
     */
    private function deterministicKak(KegiatanManmit $manmit, string $dasarHukum = '', array $pokSummary = []): array
    {
        $periode = TanggalIndonesiaHelper::range($manmit->tgl_mulai_pelaksanaan, $manmit->tgl_akhir_pelaksanaan);
        $satker = (string) config('satker.nama', 'BPS Kabupaten Mempawah');
        $items = $pokSummary['pok_items'] ?? [];
        $itemCount = is_array($items) ? count($items) : 0;

        $ruangLingkup = $itemCount > 0
            ? 'Pelaksanaan kegiatan mencakup '.$itemCount.' rincian komponen anggaran sebagaimana tercantum pada tabel Sumber Pembiayaan (POK), mulai dari persiapan, pelaksanaan/pengawasan lapangan, pemeriksaan data, hingga pelaporan dan pembayaran.'
            : 'Persiapan & pelatihan petugas, pelaksanaan lapangan/supervisi, pengolahan/validasi data, hingga pemberkasan administrasi dan pembayaran.';

        return [
            'latar_belakang' => "Dalam rangka memenuhi kebutuhan data statistik resmi yang akurat dan tepat waktu, {$satker} melaksanakan rangkaian kegiatan {$manmit->nama}.",
            'dasar_hukum' => $dasarHukum,
            'maksud_tujuan' => "Menjamin pelaksanaan pengumpulan, pemeriksaan, pengolahan, serta dukungan operasional {$manmit->nama} sesuai pedoman teknis dan standar kualitas BPS.",
            'sasaran' => "Seluruh petugas lapangan, pengawas, instruktur, serta responden/sampel terpilih dalam cakupan {$manmit->nama}.",
            'ruang_lingkup' => $ruangLingkup,
            'keluaran' => "Data dan dokumen hasil {$manmit->nama} yang lengkap, terverifikasi, dan siap dimanfaatkan.",
            'jadwal_pelaksanaan' => "Periode {$periode}.",
            'sumber_ai' => false,
        ];
    }

    /**
     * @param  array<string, mixed>  $pokSummary
     * @return array<string, mixed>|null
     */
    private function requestAiKak(KegiatanManmit $manmit, string $dasarHukum, array $pokSummary): ?array
    {
        if (trim((string) config('services.ai.api_key', '')) === '') {
            return null;
        }

        $userContext = $this->pokContext->buildPromptContext($manmit, $dasarHukum, $pokSummary);

        try {
            return $this->aiClient->requestJson(
                [
                    [
                        'role' => 'system',
                        'content' => 'Anda penyusun Kerangka Acuan Kerja (KAK) resmi Badan Pusat Statistik (BPS) berbahasa dinas baku (EYD). Gunakan HANYA fakta, kode POK, volume, tanggal Indonesia (tanpa jam 00:00:00), dan pagu yang diberikan; dilarang mengarang angka atau nomor surat. Balas HANYA SATU objek JSON valid tanpa teks pengantar dan tanpa blok markdown dengan kunci persis: {"latar_belakang":"...","maksud_tujuan":"...","sasaran":"...","ruang_lingkup":"...","keluaran":"...","jadwal_pelaksanaan":"..."}',
                    ],
                    [
                        'role' => 'user',
                        'content' => $userContext,
                    ],
                ],
                'KakDanAnalisis',
                null,
                0.2,
                null,
                $this->kakJsonSchema(),
                fn (array $raw): array => $this->validateKakDraft($raw),
            );
        } catch (\Throwable $e) {
            Log::warning('KakDanAnalisisService fallback to deterministic draft: '.$e->getMessage());

            return null;
        }
    }

    /**
     * Strict JSON Schema (OpenAI-compatible constrained decoding) untuk KAK Induk.
     *
     * @return array<string, mixed>
     */
    private function kakJsonSchema(): array
    {
        return [
            'name' => 'bps_kak_induk_draft',
            'strict' => true,
            'schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => [
                    'latar_belakang',
                    'maksud_tujuan',
                    'sasaran',
                    'ruang_lingkup',
                    'keluaran',
                    'jadwal_pelaksanaan',
                ],
                'properties' => [
                    'latar_belakang' => ['type' => 'string'],
                    'maksud_tujuan' => ['type' => 'string'],
                    'sasaran' => ['type' => 'string'],
                    'ruang_lingkup' => ['type' => 'string'],
                    'keluaran' => ['type' => 'string'],
                    'jadwal_pelaksanaan' => ['type' => 'string'],
                ],
            ],
        ];
    }

    /**
     * Validasi semantik PHP: pastikan seluruh 6 bagian KAK terisi string valid & bersihkan timestamp 00:00:00.
     *
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private function validateKakDraft(array $raw): array
    {
        $fields = [
            'latar_belakang',
            'maksud_tujuan',
            'sasaran',
            'ruang_lingkup',
            'keluaran',
            'jadwal_pelaksanaan',
        ];

        $validated = [];
        foreach ($fields as $field) {
            if (! array_key_exists($field, $raw) || ! is_string($raw[$field]) || trim($raw[$field]) === '') {
                throw new \RuntimeException("Validasi skema KAK gagal: bagian {$field} kosong atau bukan string.");
            }
            $validated[$field] = $this->stripRawMidnightTimestamps(trim($raw[$field]));
        }

        return $validated;
    }

    private function stripRawMidnightTimestamps(string $text): string
    {
        return (string) preg_replace_callback(
            '/\b(\d{4}-\d{2}-\d{2})\s+00:00:00\b/',
            static fn (array $m): string => TanggalIndonesiaHelper::format($m[1], $m[1]),
            $text
        );
    }

    /**
     * @param  array<string, mixed>  $raw
     * @param  array<string, mixed>  $fallback
     * @return array<string, mixed>
     */
    private function normalizeKakPayload(array $raw, bool $fromAi, array $fallback = []): array
    {
        return [
            'latar_belakang' => (string) ($raw['latar_belakang'] ?? $fallback['latar_belakang'] ?? ''),
            'dasar_hukum' => (string) ($raw['dasar_hukum'] ?? $fallback['dasar_hukum'] ?? ''),
            'maksud_tujuan' => (string) ($raw['maksud_tujuan'] ?? $fallback['maksud_tujuan'] ?? ''),
            'sasaran' => (string) ($raw['sasaran'] ?? $fallback['sasaran'] ?? ''),
            'ruang_lingkup' => (string) ($raw['ruang_lingkup'] ?? $fallback['ruang_lingkup'] ?? ''),
            'keluaran' => (string) ($raw['keluaran'] ?? $fallback['keluaran'] ?? ''),
            'jadwal_pelaksanaan' => (string) ($raw['jadwal_pelaksanaan'] ?? $fallback['jadwal_pelaksanaan'] ?? ''),
            'sumber_ai' => $fromAi,
            'pok_snapshot' => $raw['pok_snapshot'] ?? null,
            'pok_item_keys' => is_array($raw['pok_item_keys'] ?? null) ? array_values($raw['pok_item_keys']) : [],
            'pok_hierarchy' => is_array($raw['pok_hierarchy'] ?? null) ? array_values($raw['pok_hierarchy']) : [],
            'pok_items' => is_array($raw['pok_items'] ?? null) ? array_values($raw['pok_items']) : [],
            'total_pagu' => (float) ($raw['total_pagu'] ?? 0),
            'total_realisasi' => (float) ($raw['total_realisasi'] ?? 0),
            'total_sisa' => (float) ($raw['total_sisa'] ?? 0),
        ];
    }
}
