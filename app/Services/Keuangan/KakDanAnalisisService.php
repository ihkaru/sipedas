<?php

namespace App\Services\Keuangan;

use App\Models\Kegiatan;
use App\Models\KegiatanManmit;
use App\Models\Pegawai;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Generator 1x KAK Induk per Rangkaian/Survei (dipakai ulang lintas pengajuan)
 * dan Analisis Kebutuhan Anggaran ringkas 1 halaman untuk upload BOS.
 */
class KakDanAnalisisService
{
    /**
     * Dapatkan atau buat draf KAK Induk 1x per KegiatanManmit (dengan AI opsional + fallback deterministik).
     *
     * @return array{
     *     latar_belakang: string,
     *     maksud_tujuan: string,
     *     sasaran: string,
     *     ruang_lingkup: string,
     *     keluaran: string,
     *     jadwal_pelaksanaan: string,
     *     sumber_ai: bool
     * }
     */
    public function ensureKakInduk(KegiatanManmit $manmit, bool $forceRegenerate = false, bool $useAi = true): array
    {
        if (! $forceRegenerate && is_array($manmit->kak_induk_json) && ! empty($manmit->kak_induk_json['latar_belakang'])) {
            return $this->normalizeKakPayload($manmit->kak_induk_json, false);
        }

        $fallback = $this->deterministicKak($manmit);
        $payload = $fallback;

        if ($useAi) {
            $aiDraft = $this->requestAiKak($manmit);
            if ($aiDraft !== null) {
                $payload = $this->normalizeKakPayload($aiDraft, true, $fallback);
            }
        }

        $manmit->forceFill([
            'kak_induk_json' => $payload,
            'kak_induk_updated_at' => now(),
        ])->save();

        return $payload;
    }

    public function renderKakIndukPdf(KegiatanManmit $manmit): Response
    {
        $kak = $this->ensureKakInduk($manmit, false, false);
        $tanggal = $manmit->tgl_mulai_pelaksanaan ?? now()->toDateString();

        return Pdf::loadView('pdf.keuangan.kak_induk', [
            'satker' => config('satker.nama', 'BPS Kabupaten Mempawah'),
            'ibukota' => config('satker.ibukota', 'Mempawah'),
            'manmit' => $manmit,
            'kak' => $kak,
            'tanggal' => (string) $tanggal,
            'ppk' => Pegawai::getPpkByDate($tanggal),
        ])->setPaper('a4', 'portrait')->stream("kak_induk_{$manmit->id}.pdf");
    }

    /**
     * Render Analisis Kebutuhan Anggaran ringkas 1 halaman per Kegiatan / FP BOS.
     */
    public function renderAnalisisKebutuhanPdf(Kegiatan $kegiatan, float $estimasiNominal = 0, ?string $uraianSingkat = null): Response
    {
        $kegiatan->loadMissing(['kegiatanManmit', 'pj', 'penugasans']);
        $tanggal = $kegiatan->tgl_awal_perjadin ?? now()->toDateString();
        $jumlahSt = $kegiatan->penugasans->count();

        return Pdf::loadView('pdf.keuangan.analisis_kebutuhan', [
            'satker' => config('satker.nama', 'BPS Kabupaten Mempawah'),
            'ibukota' => config('satker.ibukota', 'Mempawah'),
            'kegiatan' => $kegiatan,
            'manmit' => $kegiatan->kegiatanManmit,
            'estimasi_nominal' => $estimasiNominal,
            'terbilang' => TerbilangHelper::rupiah($estimasiNominal),
            'uraian_singkat' => $uraianSingkat ?? "Pelaksanaan {$kegiatan->nama} untuk mendukung pencapaian target output survei/kegiatan satker.",
            'jumlah_penugasan' => $jumlahSt,
            'tanggal' => (string) $tanggal,
            'ppk' => Pegawai::getPpkByDate($tanggal),
        ])->setPaper('a4', 'portrait')->stream("analisis_kebutuhan_{$kegiatan->id}.pdf");
    }

    /**
     * @return array<string, mixed>
     */
    private function deterministicKak(KegiatanManmit $manmit): array
    {
        $mulai = $manmit->tgl_mulai_pelaksanaan ?? '-';
        $akhir = $manmit->tgl_akhir_pelaksanaan ?? '-';
        $satker = (string) config('satker.nama', 'BPS Kabupaten Mempawah');

        return [
            'latar_belakang' => "Dalam rangka memenuhi kebutuhan data statistik resmi yang akurat dan tepat waktu, {$satker} melaksanakan rangkaian kegiatan {$manmit->nama}.",
            'maksud_tujuan' => "Menjamin pelaksanaan pengumpulan, pemeriksaan, pengolahan, serta dukungan operasional {$manmit->nama} sesuai pedoman teknis dan standar kualitas BPS.",
            'sasaran' => "Seluruh petugas lapangan, pengawas, instruktur, serta responden/sampel terpilih dalam cakupan {$manmit->nama}.",
            'ruang_lingkup' => 'Persiapan & pelatihan petugas, pelaksanaan lapangan/supervisi, pengolahan/validasi data, hingga pemberkasan administrasi dan pembayaran.',
            'keluaran' => "Data dan dokumen hasil {$manmit->nama} yang lengkap, terverifikasi, dan siap dimanfaatkan.",
            'jadwal_pelaksanaan' => "Periode {$mulai} s.d. {$akhir}.",
            'sumber_ai' => false,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function requestAiKak(KegiatanManmit $manmit): ?array
    {
        $apiKey = (string) config('services.ai.api_key', '');
        if ($apiKey === '') {
            return null;
        }

        $baseUrl = rtrim((string) config('services.ai.base_url', 'https://ai.dvlpid.my.id/v1'), '/');
        $model = (string) config('services.ai.model', 'default-low');
        $timeout = max(10, (int) config('services.ai.timeout', 30));

        try {
            $response = Http::withToken($apiKey)->acceptJson()->timeout($timeout)->post("{$baseUrl}/chat/completions", [
                'model' => $model,
                'temperature' => 0.2,
                'response_format' => ['type' => 'json_object'],
                'messages' => [
                    [
                        'role' => 'system',
                        'content' => 'Susun draf KAK Induk ringkas bahasa dinas BPS dalam JSON dengan kunci: latar_belakang, maksud_tujuan, sasaran, ruang_lingkup, keluaran, jadwal_pelaksanaan.',
                    ],
                    [
                        'role' => 'user',
                        'content' => "Rangkaian: {$manmit->nama}; Jenis: ".($manmit->jenis_kegiatan ?? 'SURVEI')."; Periode: {$manmit->tgl_mulai_pelaksanaan} s.d. {$manmit->tgl_akhir_pelaksanaan}.",
                    ],
                ],
            ]);

            if ($response->failed()) {
                return null;
            }

            $decoded = json_decode((string) $response->json('choices.0.message.content', ''), true);

            return is_array($decoded) ? $decoded : null;
        } catch (\Throwable $e) {
            Log::warning('KakDanAnalisisService fallback to deterministic draft: '.$e->getMessage());

            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $raw
     * @param  array<string, mixed>  $fallback
     * @return array{
     *     latar_belakang: string,
     *     maksud_tujuan: string,
     *     sasaran: string,
     *     ruang_lingkup: string,
     *     keluaran: string,
     *     jadwal_pelaksanaan: string,
     *     sumber_ai: bool
     * }
     */
    private function normalizeKakPayload(array $raw, bool $fromAi, array $fallback = []): array
    {
        return [
            'latar_belakang' => (string) ($raw['latar_belakang'] ?? $fallback['latar_belakang'] ?? ''),
            'maksud_tujuan' => (string) ($raw['maksud_tujuan'] ?? $fallback['maksud_tujuan'] ?? ''),
            'sasaran' => (string) ($raw['sasaran'] ?? $fallback['sasaran'] ?? ''),
            'ruang_lingkup' => (string) ($raw['ruang_lingkup'] ?? $fallback['ruang_lingkup'] ?? ''),
            'keluaran' => (string) ($raw['keluaran'] ?? $fallback['keluaran'] ?? ''),
            'jadwal_pelaksanaan' => (string) ($raw['jadwal_pelaksanaan'] ?? $fallback['jadwal_pelaksanaan'] ?? ''),
            'sumber_ai' => (bool) ($raw['sumber_ai'] ?? $fromAi),
        ];
    }
}
