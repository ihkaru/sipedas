<?php

namespace App\Services\Rangkaian;

use App\Models\Honor;
use App\Models\Kegiatan;
use App\Models\KegiatanManmit;
use App\Models\Sipancong\AturanJenisBelanja;
use App\Models\Sipancong\Pengajuan;
use App\Supports\PembayaranConstants;
use Illuminate\Support\Facades\DB;

/**
 * Aggregator O(1) query untuk halaman Pusat Kendali Progres Survei End-to-End (Phase 015).
 */
class RangkaianProgressService
{
    /**
     * @return array{
     *     manmit: KegiatanManmit,
     *     has_kak_induk: bool,
     *     honors: list<array<string, mixed>>,
     *     sub_kegiatans: list<array<string, mixed>>,
     *     pengajuan_by_case: list<array<string, mixed>>,
     *     summary: array{
     *         total_pengajuan: int,
     *         total_nominal: float,
     *         cair_count: int,
     *         ppspm_count: int,
     *         bendahara_count: int,
     *         perlu_perbaikan_count: int,
     *         progress_percent: int
     *     },
     *     steps: list<array{no: int, label: string, status: string, detail: string}>,
     *     next_actions: list<array{label: string, description: string, url: string, color: string}>
     * }
     */
    public function for(KegiatanManmit $manmit): array
    {
        $hasKakInduk = is_array($manmit->kak_induk_json) && ! empty($manmit->kak_induk_json['latar_belakang']);

        // 1. Honor + count alokasi (1 query)
        $honorModels = Honor::query()
            ->where('kegiatan_manmit_id', $manmit->id)
            ->withCount('alokasiHonors')
            ->withSum('alokasiHonors', 'total_honor')
            ->get();

        $honors = $honorModels->map(fn (Honor $h): array => [
            'id' => $h->id,
            'jabatan' => $h->jabatan,
            'jenis_honor' => $h->jenis_honor,
            'alokasi_count' => (int) ($h->alokasi_honors_count ?? 0),
            'total_honor' => (float) ($h->alokasi_honors_sum_total_honor ?? 0),
            'nominatif_pdf_url' => route('keuangan.nominatif.honor', ['honor' => $h->id, 'format' => 'pdf']),
            'nominatif_xlsx_url' => route('keuangan.nominatif.honor', ['honor' => $h->id, 'format' => 'xlsx']),
            'sk_kpa_url' => route('keuangan.sk-kpa.honor', ['honor' => $h->id]),
        ])->all();

        // 2. Sub-kegiatan + count ST per status (2 queries, O(1))
        $kegiatanModels = Kegiatan::query()
            ->where('kegiatan_manmit_id', $manmit->id)
            ->withCount('penugasans')
            ->get();

        $kegiatanIds = $kegiatanModels->pluck('id')->all();
        $stCountsByKeg = [];
        if (! empty($kegiatanIds)) {
            $rawCounts = DB::table('penugasans')
                ->leftJoin('riwayat_pengajuans', 'riwayat_pengajuans.penugasan_id', '=', 'penugasans.id')
                ->whereIn('penugasans.kegiatan_id', $kegiatanIds)
                ->select('penugasans.kegiatan_id', 'riwayat_pengajuans.status', DB::raw('COUNT(*) as cnt'))
                ->groupBy('penugasans.kegiatan_id', 'riwayat_pengajuans.status')
                ->get();

            foreach ($rawCounts as $row) {
                $statusKey = strtoupper((string) ($row->status ?? 'DRAFT'));
                $stCountsByKeg[$row->kegiatan_id][$statusKey] = (int) $row->cnt;
            }
        }

        $totalSt = 0;
        $totalStDicairkan = 0;
        $subKegiatans = $kegiatanModels->map(function (Kegiatan $k) use ($stCountsByKeg, &$totalSt, &$totalStDicairkan): array {
            $dist = $stCountsByKeg[$k->id] ?? [];
            $count = (int) ($k->penugasans_count ?? 0);
            $cair = (int) ($dist['DICAIRKAN'] ?? 0);
            $kumpul = (int) ($dist['DIKUMPULKAN'] ?? 0);
            $totalSt += $count;
            $totalStDicairkan += $cair;

            return [
                'id' => $k->id,
                'nama' => $k->nama,
                'jenis_surat_tugas_default' => $k->jenis_surat_tugas_default ?? 'LEGACY',
                'has_translok' => (bool) $k->has_translok,
                'st_total' => $count,
                'st_dikumpulkan' => $kumpul,
                'st_dicairkan' => $cair,
                'edit_url' => url("/a/kegiatans/{$k->id}/edit"),
                'nominatif_url' => route('keuangan.nominatif.kegiatan', ['kegiatan' => $k->id, 'format' => 'pdf']),
                'ak_url' => route('keuangan.analisis-kebutuhan.kegiatan', ['kegiatan' => $k->id]),
                'kuitansi_url' => route('keuangan.kuitansi.kegiatan', ['kegiatan' => $k->id]),
                'ajukan_fp_url' => url('/a/pembayaran/pengajuans?'.http_build_query([
                    'action' => 'ajukan',
                    'kegiatan_manmit_id' => $k->kegiatan_manmit_id,
                    'kegiatan_id' => $k->id,
                    'jenis_belanja_kode' => $k->has_translok ? '2_TRANSLOK' : '3B_JLN_LUAR_KOTA',
                ])),
            ];
        })->all();

        // 3. Pengajuan Sipancong grouped by jenis_belanja_kode (1 query)
        $pengajuans = Pengajuan::query()
            ->where('kegiatan_manmit_id', $manmit->id)
            ->orderByDesc('created_at')
            ->get([
                'id',
                'nomor_pengajuan',
                'nomor_form_pembayaran',
                'nomor_detail_fa',
                'uraian_pengajuan',
                'nominal_pengajuan',
                'jenis_belanja_kode',
                'posisi_dokumen_id',
                'status_pembayaran_id',
                'link_folder_dokumen',
            ]);

        $aturanMap = AturanJenisBelanja::query()->pluck('nama', 'kode')->all();

        $totalNominal = 0.0;
        $cairCount = 0;
        $ppspmCount = 0;
        $bendaharaCount = 0;
        $revisiCount = 0;
        $grouped = [];

        foreach ($pengajuans as $p) {
            $kode = $p->jenis_belanja_kode ?: 'BELUM_DIKLASIFIKASI';
            $nominal = (float) ($p->nominal_pengajuan ?? 0);
            $totalNominal += $nominal;

            if ((int) $p->posisi_dokumen_id === PembayaranConstants::POSISI_SELESAI || PembayaranConstants::isSelesaiDibayar($p->status_pembayaran_id)) {
                $cairCount++;
                $bucket = 'cair';
            } elseif ((int) $p->posisi_dokumen_id === PembayaranConstants::POSISI_PPSPM) {
                $ppspmCount++;
                $bucket = 'ppspm';
            } elseif ((int) $p->posisi_dokumen_id === PembayaranConstants::POSISI_BENDAHARA) {
                $bendaharaCount++;
                $bucket = 'bendahara';
            } else {
                $revisiCount++;
                $bucket = 'pengaju';
            }

            if (! isset($grouped[$kode])) {
                $grouped[$kode] = [
                    'kode' => $kode,
                    'nama' => $aturanMap[$kode] ?? ($kode === 'BELUM_DIKLASIFIKASI' ? 'Belum Dipilih Jenis Belanja' : $kode),
                    'total' => 0,
                    'nominal' => 0.0,
                    'cair' => 0,
                    'ppspm' => 0,
                    'bendahara' => 0,
                    'pengaju' => 0,
                    'ajukan_url' => url('/a/pembayaran/pengajuans?'.http_build_query([
                        'action' => 'ajukan',
                        'kegiatan_manmit_id' => $manmit->id,
                        'jenis_belanja_kode' => $kode === 'BELUM_DIKLASIFIKASI' ? null : $kode,
                    ])),
                ];
            }

            $grouped[$kode]['total']++;
            $grouped[$kode]['nominal'] += $nominal;
            $grouped[$kode][$bucket]++;
        }

        $totalPengajuan = $pengajuans->count();
        $progressPercent = $totalPengajuan > 0
            ? (int) round(($cairCount / $totalPengajuan) * 100)
            : ($hasKakInduk ? 20 : 0);

        $steps = [
            [
                'no' => 1,
                'label' => 'Persiapan (KAK Induk)',
                'status' => $hasKakInduk ? 'done' : 'pending',
                'detail' => $hasKakInduk ? '1× KAK Induk tersedia' : 'Belum dibuat (1 klik)',
            ],
            [
                'no' => 2,
                'label' => 'Pelaksanaan (Honor / ST)',
                'status' => (! empty($honors) || $totalSt > 0) ? 'done' : 'pending',
                'detail' => count($honors).' honor · '.count($subKegiatans).' sub-keg · '.$totalSt.' ST',
            ],
            [
                'no' => 3,
                'label' => 'Pemberkasan (Nominatif/AK/GDrive)',
                'status' => $totalPengajuan > 0 ? 'done' : 'pending',
                'detail' => $totalPengajuan.' pengajuan bertaut',
            ],
            [
                'no' => 4,
                'label' => 'Verifikasi PPSPM',
                'status' => ($totalPengajuan > 0 && $ppspmCount === 0 && $revisiCount === 0) ? 'done' : ($ppspmCount > 0 ? 'active' : 'pending'),
                'detail' => $ppspmCount.' menunggu PPSPM',
            ],
            [
                'no' => 5,
                'label' => 'Cair Massal Bendahara',
                'status' => ($totalPengajuan > 0 && $cairCount === $totalPengajuan) ? 'done' : ($bendaharaCount > 0 ? 'active' : 'pending'),
                'detail' => "{$cairCount}/{$totalPengajuan} cair · {$bendaharaCount} siap cair",
            ],
        ];

        $nextActions = $this->buildNextActions($manmit, $hasKakInduk, $ppspmCount, $bendaharaCount, $revisiCount);

        return [
            'manmit' => $manmit,
            'has_kak_induk' => $hasKakInduk,
            'honors' => $honors,
            'sub_kegiatans' => $subKegiatans,
            'pengajuan_by_case' => array_values($grouped),
            'summary' => [
                'total_pengajuan' => $totalPengajuan,
                'total_nominal' => $totalNominal,
                'cair_count' => $cairCount,
                'ppspm_count' => $ppspmCount,
                'bendahara_count' => $bendaharaCount,
                'perlu_perbaikan_count' => $revisiCount,
                'progress_percent' => $progressPercent,
            ],
            'steps' => $steps,
            'next_actions' => $nextActions,
        ];
    }

    /**
     * @return list<array{label: string, description: string, url: string, color: string}>
     */
    private function buildNextActions(
        KegiatanManmit $manmit,
        bool $hasKakInduk,
        int $ppspmCount,
        int $bendaharaCount,
        int $revisiCount
    ): array {
        $actions = [];

        if (! $hasKakInduk) {
            $actions[] = [
                'label' => 'Generate 1× KAK Induk (AI)',
                'description' => 'Buat 1 kali dan pakai ulang untuk seluruh pengajuan di bawah survei ini.',
                'url' => route('keuangan.kak-induk.rangkaian', ['manmit' => $manmit->id]),
                'color' => 'primary',
            ];
        }

        if ($ppspmCount > 0) {
            $actions[] = [
                'label' => "Tinjau {$ppspmCount} Berkas di PPSPM",
                'description' => 'Satu-satunya gerbang pemeriksaan substantif di Sipancong.',
                'url' => url('/a/pembayaran/pengajuans?activeTab=PPSPM'),
                'color' => 'warning',
            ];
        }

        if ($bendaharaCount > 0) {
            $actions[] = [
                'label' => "Cairkan Massal ({$bendaharaCount} Berkas)",
                'description' => 'Pilih Sudah CMS / Sudah LS / Sudah Tunai + tanggal cair.',
                'url' => url('/a/pembayaran/pengajuans?activeTab=Bendahara'),
                'color' => 'success',
            ];
        }

        if ($revisiCount > 0) {
            $actions[] = [
                'label' => "Tindak Lanjuti {$revisiCount} Pengajuan Perbaikan",
                'description' => 'Lengkapi berkas di folder Google Drive lalu tanggapi di Sipancong.',
                'url' => url('/a/pembayaran/pengajuans?activeTab=Perlu+Perbaikan'),
                'color' => 'danger',
            ];
        }

        if (count($actions) < 3) {
            $actions[] = [
                'label' => '+ Ajukan via Drop PDF FP BOS',
                'description' => 'Unggah FP BOS agar No. FP, Detail FA, Uraian & Nominal terisi otomatis.',
                'url' => url('/a/pembayaran/pengajuans?'.http_build_query([
                    'action' => 'ajukan',
                    'kegiatan_manmit_id' => $manmit->id,
                ])),
                'color' => 'info',
            ];
        }

        return array_slice($actions, 0, 3);
    }
}
