<?php

namespace App\Services\Rangkaian;

use App\Models\Honor;
use App\Models\Kegiatan;
use App\Models\KegiatanManmit;
use App\Models\KegiatanManmitKakRevision;
use App\Models\NomorSurat;
use App\Models\Sipancong\AturanJenisBelanja;
use App\Models\Sipancong\Pengajuan;
use App\Services\Keuangan\KakPokContextService;
use App\Services\Keuangan\TanggalIndonesiaHelper;
use App\Supports\Constants;
use App\Supports\PembayaranConstants;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Aggregator O(1) query untuk halaman Pusat Kendali Progres Survei End-to-End (Phase 015).
 *
 * Memisahkan secara jujur antara:
 * - Progres Tahapan (Pra-Kegiatan -> Saat Kegiatan -> Pasca-Kegiatan, 0..5 tahap).
 * - Progres Pencairan (hanya dihitung dari pengajuan pembayaran yang cair / total pengajuan).
 */
class RangkaianProgressService
{
    /**
     * @return array{
     *     manmit: KegiatanManmit,
     *     has_kak_induk: bool,
     *     kak_is_ai: bool,
     *     profile: array{has_mitra: bool, has_pelatihan: bool, has_translok: bool, has_jln: bool, has_belanja_lain: bool},
     *     contract_links: list<array{label: string, url: string}>,
     *     bast_links: list<array{label: string, url: string}>,
     *     kak_drift: array<string, mixed>,
     *     kak_revisions_count: int,
     *     kak_revisions: list<array<string, mixed>>,
     *     multi_year: array{
     *         is_multi_year: bool,
     *         start_year: int|null,
     *         end_year: int|null,
     *         start_date: string|null,
     *         end_date: string|null,
     *         kak_year: int|null,
     *         continuation_id: string|null,
     *         continuation_exists: bool,
     *         continuation_url: string|null
     *     },
     *     honors: list<array<string, mixed>>,
     *     sub_kegiatans: list<array<string, mixed>>,
     *     pengajuans_list: list<array<string, mixed>>,
     *     pengajuan_by_case: list<array<string, mixed>>,
     *     summary: array{
     *         total_pengajuan: int,
     *         total_nominal: float,
     *         cair_count: int,
     *         ppspm_count: int,
     *         bendahara_count: int,
     *         perlu_perbaikan_count: int,
     *         progress_percent: int,
     *         stages_done: int,
     *         stages_total: int,
     *         st_total: int,
     *         st_dikumpulkan: int,
     *         st_dicairkan: int,
     *         kak_pok_count: int,
     *         kak_total_pagu: float,
     *         kak_total_sisa: float,
     *         kak_as_of_date: string|null
     *     },
     *     links: array<string, string>,
     *     phases: list<array{
     *         key: string,
     *         label: string,
     *         subtitle: string,
     *         status: string,
     *         steps: list<array<string, mixed>>
     *     }>,
     *     steps: list<array{no: int, label: string, status: string, detail: string}>,
     *     next_actions: list<array{label: string, description: string, url: string, color: string}>
     * }
     */
    public function for(KegiatanManmit $manmit): array
    {
        $manmit->loadMissing('parent');
        $effectiveKakManmit = $manmit->resolveEffectiveKakManmit();
        $hasOwnKak = is_array($manmit->kak_induk_json) && ! empty($manmit->kak_induk_json['latar_belakang']);
        $isInheritedKak = ! $hasOwnKak && $effectiveKakManmit->id !== $manmit->id;
        $kakJson = is_array($effectiveKakManmit->kak_induk_json) ? $effectiveKakManmit->kak_induk_json : null;
        $hasKakInduk = $hasOwnKak || $isInheritedKak;
        $kakIsAi = $hasKakInduk && ! empty($kakJson['sumber_ai']);
        $kakPokItems = is_array($kakJson['pok_items'] ?? null) ? $kakJson['pok_items'] : [];
        $kakPokCount = count($kakPokItems);
        $kakTotalPagu = (float) ($kakJson['total_pagu'] ?? 0);
        $kakTotalSisa = (float) ($kakJson['total_sisa'] ?? 0);
        $kakAsOfDate = TanggalIndonesiaHelper::format($kakJson['pok_snapshot']['as_of_date'] ?? null, '');
        $parentManmitMeta = $manmit->parent !== null ? [
            'id' => $manmit->parent->id,
            'nama' => $manmit->parent->nama,
            'progress_url' => url("/a/kegiatan-manmit/{$manmit->parent->id}/progress"),
        ] : null;

        $links = [
            'kak_pdf' => route('keuangan.kak-induk.rangkaian', ['manmit' => $manmit->id]),
            'create_honor' => url('/a/honors/create?'.http_build_query(['kegiatan_manmit_id' => $manmit->id])),
            'create_kegiatan' => url('/a/kegiatans/create?'.http_build_query(['kegiatan_manmit_id' => $manmit->id])),
            'create_translok' => url('/a/kegiatans/create?'.http_build_query([
                'kegiatan_manmit_id' => $manmit->id,
                'has_translok' => 1,
            ])),
            'ajukan_fp' => url('/a/pembayaran/pengajuans?'.http_build_query([
                'action' => 'ajukan',
                'kegiatan_manmit_id' => $manmit->id,
            ])),
            'tab_perbaikan' => url('/a/pembayaran/pengajuans?activeTab=Perlu+Perbaikan'),
            'tab_ppspm' => url('/a/pembayaran/pengajuans?activeTab=PPSPM'),
            'tab_bendahara' => url('/a/pembayaran/pengajuans?activeTab=Bendahara'),
            'tab_selesai' => url('/a/pembayaran/pengajuans?activeTab=Selesai'),
            'integrasi_manmit' => url('/a/sinkronisasi-data-bps'),
        ];

        // 1. Honor + count alokasi (1 query)
        $honorModels = Honor::query()
            ->where('kegiatan_manmit_id', $manmit->id)
            ->withCount('alokasiHonors')
            ->withSum('alokasiHonors', 'total_honor')
            ->get();

        $honorIds = $honorModels->pluck('id')->all();
        $skKpaAll = $honorIds !== []
            ? NomorSurat::query()
                ->with('parent')
                ->whereIn('honor_id', $honorIds)
                ->where('jenis', Constants::JENIS_NOMOR_SK_KPA)
                ->where('status', '!=', Constants::STATUS_NOMOR_SURAT_BATAL)
                ->orderByDesc('perubahan_ke')
                ->orderByDesc('id')
                ->get()
            : collect();
        $skKpaByHonor = $skKpaAll->unique('honor_id')->keyBy('honor_id');
        $skKpaCountByHonor = $skKpaAll->groupBy('honor_id')->map->count();

        // Hitung realisasi pecah-bayar per Honor dari pivot `sp_pengajuan_alokasi_honor`
        $disbursedByHonor = [];
        if ($honorIds !== []) {
            $pivotRows = DB::table('sp_pengajuan_alokasi_honor as pah')
                ->join('alokasi_honors as ah', 'ah.id', '=', 'pah.alokasi_honor_id')
                ->whereIn('ah.honor_id', $honorIds)
                ->select(
                    'ah.honor_id',
                    'pah.alokasi_honor_id',
                    DB::raw('COALESCE(pah.nominal_batch, ah.total_honor) as effective_nominal')
                )
                ->get();
            foreach ($pivotRows as $pr) {
                $hid = (string) $pr->honor_id;
                $disbursedByHonor[$hid]['mitra_ids'][(int) $pr->alokasi_honor_id] = true;
                $disbursedByHonor[$hid]['nominal'] = ($disbursedByHonor[$hid]['nominal'] ?? 0.0) + (float) $pr->effective_nominal;
            }
        }

        $totalMitraHonor = 0;
        $honors = $honorModels->map(function (Honor $h) use (&$totalMitraHonor, $skKpaByHonor, $skKpaCountByHonor, $disbursedByHonor): array {
            $alokasiCount = (int) ($h->alokasi_honors_count ?? 0);
            $totalHonor = (float) ($h->alokasi_honors_sum_total_honor ?? 0);
            $totalMitraHonor += $alokasiCount;
            /** @var NomorSurat|null $sk */
            $sk = $skKpaByHonor->get($h->id);

            $skCacheVer = $sk ? "{$sk->id}-".($sk->updated_at->timestamp ?? 0) : '0';
            $disbMitra = isset($disbursedByHonor[$h->id]['mitra_ids']) ? count($disbursedByHonor[$h->id]['mitra_ids']) : 0;
            $disbNom = (float) ($disbursedByHonor[$h->id]['nominal'] ?? 0.0);
            $remNom = max(0.0, $totalHonor - $disbNom);
            $disbStatus = $disbMitra === 0
                ? 'none'
                : (($disbMitra >= $alokasiCount && $alokasiCount > 0 && $remNom < 1.0) ? 'full' : 'partial');

            return [
                'id' => $h->id,
                'jabatan' => $h->jabatan,
                'jenis_honor' => $h->jenis_honor,
                'alokasi_count' => $alokasiCount,
                'total_honor' => $totalHonor,
                'edit_url' => url("/a/honors/{$h->id}/edit"),
                'nominatif_pdf_url' => route('keuangan.nominatif.honor', ['honor' => $h->id, 'format' => 'pdf', 'v' => $skCacheVer]),
                'nominatif_xlsx_url' => route('keuangan.nominatif.honor', ['honor' => $h->id, 'format' => 'xlsx', 'v' => $skCacheVer]),
                'sk_kpa_url' => route('keuangan.sk-kpa.honor', ['honor' => $h->id, 'v' => $skCacheVer]),
                'sk_kpa_id' => $sk?->id,
                'sk_kpa_nomor' => $sk?->display_nomor,
                'sk_kpa_perubahan_ke' => (int) ($sk->perubahan_ke ?? 0),
                'sk_kpa_parent_nomor' => $sk?->parent?->display_nomor,
                'sk_kpa_chain_count' => (int) ($skKpaCountByHonor->get($h->id) ?? 0),
                'sk_kpa_tanggal' => $sk?->tanggal_nomor ? TanggalIndonesiaHelper::format($sk->tanggal_nomor, '') : null,
                'sk_kpa_status' => $sk?->status,
                'disbursed_mitra_count' => $disbMitra,
                'disbursed_nominal' => $disbNom,
                'remaining_nominal' => $remNom,
                'disbursement_status' => $disbStatus,
            ];
        })->all();

        $agendaSurats = NomorSurat::query()
            ->with('parent')
            ->where(function ($q) use ($manmit, $honorIds): void {
                $q->where('kegiatan_manmit_id', $manmit->id);
                if ($honorIds !== []) {
                    $q->orWhereIn('honor_id', $honorIds);
                }
            })
            ->where('status', '!=', Constants::STATUS_NOMOR_SURAT_BATAL)
            ->orderByDesc('tanggal_nomor')
            ->orderByDesc('id')
            ->limit(25)
            ->get()
            ->map(fn (NomorSurat $s): array => [
                'id' => $s->id,
                'nomor' => $s->display_nomor,
                'jenis_label' => Constants::JENIS_NOMOR_SURAT_AGENDA_OPTIONS[$s->jenis] ?? (string) $s->jenis,
                'tanggal' => $s->tanggal_nomor ? TanggalIndonesiaHelper::format($s->tanggal_nomor, '-') : '-',
                'status' => $s->status ?? Constants::STATUS_NOMOR_SURAT_TERPAKAI,
                'perihal' => (string) ($s->perihal ?? '-'),
                'alasan' => $s->alasan_tanggal_mundur,
                'perubahan_ke' => (int) ($s->perubahan_ke ?? 0),
                'parent_nomor' => $s->parent?->display_nomor,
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
        $totalStDikumpulkan = 0;
        $totalStDicairkan = 0;
        $subKegiatans = $kegiatanModels->map(function (Kegiatan $k) use ($stCountsByKeg, &$totalSt, &$totalStDikumpulkan, &$totalStDicairkan): array {
            $dist = $stCountsByKeg[$k->id] ?? [];
            $count = (int) ($k->penugasans_count ?? 0);
            $cair = (int) ($dist[Constants::STATUS_PENGAJUAN_DICAIRKAN] ?? 0);
            $kumpul = (int) ($dist[Constants::STATUS_PENGAJUAN_DIKUMPULKAN] ?? 0);
            $totalSt += $count;
            $totalStDikumpulkan += $kumpul;
            $totalStDicairkan += $cair;

            $jenisLabel = $k->jenis_surat_tugas_default
                ?: ($k->has_translok ? 'Translok (NON_SPPD)' : 'Belum diatur');

            return [
                'id' => $k->id,
                'nama' => $k->nama,
                'jenis_surat_tugas_default' => $jenisLabel,
                'has_translok' => (bool) $k->has_translok,
                'tgl_awal_perjadin' => $k->tgl_awal_perjadin ? Carbon::parse($k->tgl_awal_perjadin)->toDateString() : null,
                'tgl_akhir_perjadin' => $k->tgl_akhir_perjadin ? Carbon::parse($k->tgl_akhir_perjadin)->toDateString() : null,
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

        // 3. Pengajuan pembayaran grouped by jenis_belanja_kode + list per FP (1 query withCount)
        $pengajuans = Pengajuan::query()
            ->where('kegiatan_manmit_id', $manmit->id)
            ->withCount(['penugasans', 'alokasiHonors'])
            ->orderByDesc('created_at')
            ->get([
                'id',
                'nomor_pengajuan',
                'nomor_form_pembayaran',
                'nomor_detail_fa',
                'nomor_bukti_kuitansi',
                'uraian_pengajuan',
                'nominal_pengajuan',
                'jenis_belanja_kode',
                'posisi_dokumen_id',
                'status_pembayaran_id',
                'link_folder_dokumen',
            ]);

        $batchSumByFp = [];
        if ($pengajuans->isNotEmpty()) {
            $fpIds = $pengajuans->pluck('id')->all();
            $honorSums = DB::table('sp_pengajuan_alokasi_honor as pah')
                ->join('alokasi_honors as ah', 'ah.id', '=', 'pah.alokasi_honor_id')
                ->whereIn('pah.pengajuan_id', $fpIds)
                ->groupBy('pah.pengajuan_id')
                ->select('pah.pengajuan_id', DB::raw('SUM(COALESCE(pah.nominal_batch, ah.total_honor)) as total_sum'))
                ->pluck('total_sum', 'pengajuan_id');
            foreach ($honorSums as $fpId => $sum) {
                $batchSumByFp[(int) $fpId] = (float) $sum;
            }
        }

        $aturanMap = AturanJenisBelanja::query()->pluck('nama', 'kode')->all();

        $totalNominal = 0.0;
        $cairCount = 0;
        $ppspmCount = 0;
        $bendaharaCount = 0;
        $revisiCount = 0;
        $grouped = [];
        $pengajuansList = [];

        $konsumsiBarangKodes = [
            '9_KONSUMSI',
            '8A_PERSEDIAAN',
            '8B_PERCETAKAN',
            '7_PAKET_MEETING',
            '10_PEMELIHARAAN_LANGGANAN',
        ];
        $konsumsiBarangRegex = '/konsumsi|makan|snack|kudapan|katering|atk|cetak|spanduk|banner|bbm|servis|pemeliharaan|paket\s*meeting/i';
        $konsumsiBarangFps = [];

        foreach ($pengajuans as $p) {
            $kode = $p->jenis_belanja_kode ?: 'BELUM_DIKLASIFIKASI';
            $nominal = (float) ($p->nominal_pengajuan ?? 0);
            $totalNominal += $nominal;

            if ((int) $p->posisi_dokumen_id === PembayaranConstants::POSISI_SELESAI || PembayaranConstants::isSelesaiDibayar($p->status_pembayaran_id)) {
                $cairCount++;
                $bucket = 'cair';
                $statusLabel = 'Cair';
            } elseif ((int) $p->posisi_dokumen_id === PembayaranConstants::POSISI_PPSPM) {
                $ppspmCount++;
                $bucket = 'ppspm';
                $statusLabel = 'PPSPM';
            } elseif ((int) $p->posisi_dokumen_id === PembayaranConstants::POSISI_BENDAHARA) {
                $bendaharaCount++;
                $bucket = 'bendahara';
                $statusLabel = 'Siap Cair';
            } else {
                $revisiCount++;
                $bucket = 'pengaju';
                $statusLabel = 'Perbaikan';
            }

            $stCount = (int) ($p->penugasans_count ?? 0);
            $ahCount = (int) ($p->alokasi_honors_count ?? 0);
            $batchType = match (true) {
                $stCount > 0 && $ahCount > 0 => 'both',
                $ahCount > 0 => 'honor',
                $stCount > 0 => 'st',
                default => 'none',
            };
            $batchSum = (float) ($batchSumByFp[$p->id] ?? 0.0);
            $delta = $ahCount > 0 ? round($nominal - $batchSum, 2) : null;
            $isKonsumsiBarang = in_array((string) ($p->jenis_belanja_kode ?? ''), $konsumsiBarangKodes, true)
                || (bool) preg_match($konsumsiBarangRegex, (string) ($p->uraian_pengajuan ?? ''));

            $fpItem = [
                'id' => $p->id,
                'nomor_fp' => (string) ($p->nomor_form_pembayaran ?: '-'),
                'nomor_fa' => (string) ($p->nomor_detail_fa ?: '-'),
                'nomor_bukti' => (string) ($p->nomor_bukti_kuitansi ?: ''),
                'jenis_belanja_kode' => (string) ($p->jenis_belanja_kode ?? ''),
                'is_konsumsi_barang' => $isKonsumsiBarang,
                'uraian' => mb_strimwidth((string) ($p->uraian_pengajuan ?: '-'), 0, 80, '...'),
                'nominal' => $nominal,
                'status_label' => $statusLabel,
                'bucket' => $bucket,
                'penugasans_count' => $stCount,
                'alokasi_honors_count' => $ahCount,
                'batch_type' => $batchType,
                'batch_sum_nominal' => $batchSum,
                'reconciliation_delta' => $delta,
                'ak_url' => route('keuangan.analisis-kebutuhan.pengajuan', ['pengajuan' => $p->id]),
                'nominatif_pdf_url' => route('keuangan.nominatif.pengajuan', ['pengajuan' => $p->id, 'format' => 'pdf']),
                'nominatif_xlsx_url' => route('keuangan.nominatif.pengajuan', ['pengajuan' => $p->id, 'format' => 'xlsx']),
                'kuitansi_url' => route('keuangan.kuitansi.pengajuan', ['pengajuan' => $p->id]),
                'gdrive_url' => $p->link_folder_dokumen,
            ];
            $pengajuansList[] = $fpItem;
            if ($isKonsumsiBarang) {
                $konsumsiBarangFps[] = $fpItem;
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
        // Jujur: progres pencairan hanya dihitung dari pengajuan yang benar-benar cair
        $progressPercent = $totalPengajuan > 0
            ? (int) round(($cairCount / $totalPengajuan) * 100)
            : 0;

        $step1Done = $hasKakInduk;
        $step2Done = ! empty($honors) || $totalSt > 0;
        $step3Done = $totalPengajuan > 0;
        $step4Done = $totalPengajuan > 0 && $ppspmCount === 0 && $revisiCount === 0;
        $step5Done = $totalPengajuan > 0 && $cairCount === $totalPengajuan;

        $steps = [
            [
                'no' => 1,
                'label' => 'Persiapan (KAK Induk)',
                'status' => $step1Done ? 'done' : 'pending',
                'detail' => $hasKakInduk
                    ? ($kakPokCount > 0 ? "{$kakPokCount} baris POK · Rp ".number_format($kakTotalPagu, 0, ',', '.') : ($kakIsAi ? 'KAK siap (AI, belum ada POK)' : 'KAK siap (standar, belum ada POK)'))
                    : 'Belum dibuat — pilih POK & susun draf',
            ],
            [
                'no' => 2,
                'label' => 'Pelaksanaan (Honor / ST)',
                'status' => $step2Done ? 'done' : ((! empty($subKegiatans)) ? 'active' : 'pending'),
                'detail' => count($honors).' honor ('.$totalMitraHonor.' mitra) · '.count($subKegiatans).' sub-keg · '.$totalSt.' ST',
            ],
            [
                'no' => 3,
                'label' => 'Pemberkasan (Unggah FP BOS)',
                'status' => $step3Done ? 'done' : 'pending',
                'detail' => $totalPengajuan > 0 ? "{$totalPengajuan} pengajuan bertaut" : 'Belum ada pengajuan FP BOS',
            ],
            [
                'no' => 4,
                'label' => 'Verifikasi PPSPM',
                'status' => $step4Done ? 'done' : ($ppspmCount > 0 || $revisiCount > 0 ? 'active' : 'pending'),
                'detail' => $ppspmCount > 0
                    ? "{$ppspmCount} menunggu PPSPM"
                    : ($revisiCount > 0 ? "{$revisiCount} perlu perbaikan" : ($step4Done ? 'Semua lolos PPSPM' : 'Menunggu pengajuan')),
            ],
            [
                'no' => 5,
                'label' => 'Cair Massal Bendahara',
                'status' => $step5Done ? 'done' : ($bendaharaCount > 0 ? 'active' : 'pending'),
                'detail' => $totalPengajuan > 0
                    ? "{$cairCount}/{$totalPengajuan} cair · {$bendaharaCount} siap cair"
                    : 'Belum ada berkas siap cair',
            ],
        ];

        $stagesDone = count(array_filter($steps, static fn (array $s): bool => $s['status'] === 'done'));

        // Smart auto-detect profil alur dari data nyata + override pilihan user (progressive disclosure)
        $pelatihanKegs = array_values(array_filter(
            $subKegiatans,
            static fn (array $k): bool => (bool) preg_match('/pelatihan|briefing|bimtek|bintek|rakor|workshop|inda/i', (string) ($k['nama'] ?? ''))
        ));
        $lapanganKegs = array_values(array_filter(
            $subKegiatans,
            static fn (array $k): bool => ! preg_match('/pelatihan|briefing|bimtek|bintek|rakor|workshop|inda/i', (string) ($k['nama'] ?? ''))
        ));

        $savedProfile = is_array($manmit->profil_alur_json) ? $manmit->profil_alur_json : [];
        $profile = [
            'has_mitra' => array_key_exists('has_mitra', $savedProfile) ? (bool) $savedProfile['has_mitra'] : ! empty($honors),
            'has_pelatihan' => array_key_exists('has_pelatihan', $savedProfile) ? (bool) $savedProfile['has_pelatihan'] : ! empty($pelatihanKegs),
            'has_translok' => array_key_exists('has_translok', $savedProfile) ? (bool) $savedProfile['has_translok'] : (empty($subKegiatans) || collect($subKegiatans)->contains('has_translok', true)),
            'has_jln' => array_key_exists('has_jln', $savedProfile) ? (bool) $savedProfile['has_jln'] : false,
            'has_belanja_lain' => array_key_exists('has_belanja_lain', $savedProfile) ? (bool) $savedProfile['has_belanja_lain'] : ! empty($konsumsiBarangFps),
        ];

        // Shortcut 1 sumber kebenaran ke SPK/Kontrak (Pra-Kegiatan) & BAST (Pasca-Kegiatan) per bulan honor
        $contractLinks = [];
        $bastLinks = [];
        $uniqueMonths = $honorModels
            ->pluck('tanggal_akhir_kegiatan')
            ->filter()
            ->map(static fn ($d): string => substr((string) $d, 0, 7))
            ->unique()
            ->sort()
            ->values();

        if ($manmit->jenis_kegiatan === 'SENSUS' && ! empty($honors)) {
            $contractLinks[] = [
                'label' => 'SPK Sensus (Full)',
                'url' => route('cetak.kontrak', ['id_kegiatan_manmit' => $manmit->id, 'full' => 1]),
            ];
        }
        foreach ($uniqueMonths as $ym) {
            [$yr, $mo] = array_pad(explode('-', $ym), 2, '');
            if ($yr === '' || $mo === '') {
                continue;
            }
            $labelBulan = Carbon::create((int) $yr, (int) $mo, 1)->translatedFormat('M Y');
            $contractLinks[] = [
                'label' => "SPK {$labelBulan}",
                'url' => route('cetak.kontrak', ['tahun' => (int) $yr, 'bulan' => (int) $mo, 'id_kegiatan_manmit' => $manmit->id]),
            ];
            $bastLinks[] = [
                'label' => "BAST {$labelBulan}",
                'url' => route('cetak.bast', ['tahun' => (int) $yr, 'bulan' => (int) $mo, 'id_kegiatan_manmit' => $manmit->id]),
            ];
        }

        // Bangun Fase 1 · Pra-Kegiatan sesuai urutan hukum BPS & profil yang dipilih user
        $praSteps = [
            [
                'title' => '1. KAK Induk (1× pakai ulang)',
                'status' => $step1Done ? 'done' : 'pending',
                'hint' => $hasKakInduk
                    ? ($kakPokCount > 0
                        ? ($kakIsAi ? 'Draf AI' : 'Draf standar')." · {$kakPokCount} baris POK · Pagu Rp ".number_format($kakTotalPagu, 0, ',', '.').' · Sisa Rp '.number_format($kakTotalSisa, 0, ',', '.').($kakAsOfDate !== '' ? " (per {$kakAsOfDate})" : '')
                        : 'Sudah dibuat, namun belum ada baris POK ditautkan. Klik Edit untuk memilih rincian POK.')
                    : 'Sinkronkan POK Backoffice bila ada revisi, lalu susun draf KAK dengan bantuan AI.',
                'action_type' => 'kak_modal',
                'action_label' => $hasKakInduk ? 'Edit KAK / POK' : 'Buat KAK (POK + AI)',
                'secondary_url' => $hasKakInduk ? $links['kak_pdf'].'?v='.($manmit->kak_induk_updated_at->timestamp ?? time()) : null,
                'secondary_label' => $hasKakInduk ? 'Cetak PDF' : null,
                'extra_links' => [],
            ],
        ];

        $stepNum = 2;
        if ($profile['has_mitra']) {
            $mitraLinks = [];
            if (! empty($honors)) {
                $mitraLinks[] = ['label' => 'SK KPA', 'url' => $honors[0]['sk_kpa_url']];
            }
            foreach (array_slice($contractLinks, 0, 2) as $cl) {
                $mitraLinks[] = $cl;
            }
            $praSteps[] = [
                'title' => "{$stepNum}. SK KPA & SPK / Kontrak Mitra",
                'status' => ! empty($honors) && $totalMitraHonor > 0 ? 'done' : (! empty($honors) ? 'active' : 'pending'),
                'hint' => ! empty($honors)
                    ? count($honors).' komponen honor · '.$totalMitraHonor.' mitra teralokasi. Terbitkan SK KPA & SPK sebelum turun lapangan.'
                    : 'Tambahkan komponen Honor Mitra dan alokasi petugas untuk menerbitkan SK KPA & SPK.',
                'url' => ! empty($honors) ? $honors[0]['edit_url'] : $links['create_honor'],
                'action_label' => ! empty($honors) ? 'Kelola Alokasi' : '+ Tambah Honor Mitra',
                'extra_links' => $mitraLinks,
            ];
            $stepNum++;
        }

        if ($profile['has_pelatihan']) {
            $pelPendataanUrl = url('/a/kegiatans/create?'.http_build_query([
                'kegiatan_manmit_id' => $manmit->id,
                'has_translok' => 1,
                'nama' => 'Pelatihan Pendataan '.$manmit->nama.' (Gel. '.(count($pelatihanKegs) + 1).')',
                'jenis_surat_tugas_default' => Constants::PERJALAN_DINAS_DALAM_KOTA,
                'level_lokasi_pegawai' => Constants::LEVEL_PENUGASAN_NAMA_TEMPAT,
            ]));
            $pelPengolahanUrl = url('/a/kegiatans/create?'.http_build_query([
                'kegiatan_manmit_id' => $manmit->id,
                'has_translok' => 1,
                'nama' => 'Pelatihan Pengolahan '.$manmit->nama.' (Gel. '.(count($pelatihanKegs) + 1).')',
                'jenis_surat_tugas_default' => Constants::PERJALAN_DINAS_DALAM_KOTA,
                'level_lokasi_pegawai' => Constants::LEVEL_PENUGASAN_NAMA_TEMPAT,
            ]));
            $pelIndaUrl = url('/a/kegiatans/create?'.http_build_query([
                'kegiatan_manmit_id' => $manmit->id,
                'has_translok' => 0,
                'nama' => 'INDA / Pengajar Pelatihan '.$manmit->nama,
                'jenis_surat_tugas_default' => Constants::NON_SPPD,
            ]));
            $praSteps[] = [
                'title' => "{$stepNum}. Pelatihan / Briefing (Multi-Gelombang)",
                'status' => ! empty($pelatihanKegs) ? 'done' : 'pending',
                'hint' => ! empty($pelatihanKegs)
                    ? count($pelatihanKegs).' gelombang pelatihan terdaftar. ST hanya untuk legalitas peserta/panitia bila ada translok — pencairan konsumsi (521211) tidak wajib ST.'
                    : 'Tiap gelombang / jenis pelatihan dibuat sebagai 1 sub-kegiatan (rekomendasi: Perjadin Dalam Kota · Nama Tempat). Untuk INDA tanpa translok, gunakan shortcut Non-SPPD.',
                'url' => $pelPendataanUrl,
                'action_label' => '+ Pelatihan Pendataan',
                'extra_links' => [
                    ['label' => '+ Pelatihan Pengolahan', 'url' => $pelPengolahanUrl],
                    ['label' => '+ INDA (Non-SPPD)', 'url' => $pelIndaUrl],
                ],
            ];
            $stepNum++;
        }

        if ($profile['has_translok'] || $profile['has_jln']) {
            $praSteps[] = [
                'title' => "{$stepNum}. Sub-Kegiatan & ST Lapangan",
                'status' => ! empty($lapanganKegs) ? 'done' : 'pending',
                'hint' => ! empty($lapanganKegs)
                    ? count($lapanganKegs).' sub-kegiatan lapangan tertaut ke kegiatan utama ini.'
                    : 'Buat sub-kegiatan lapangan untuk menerbitkan ST / SPD / jadwal translok.',
                'url' => $links['create_translok'],
                'action_label' => '+ Buat Sub-Kegiatan',
                'extra_links' => [],
            ];
        }

        $pascaSteps = [];
        if ($profile['has_mitra'] && ! empty($bastLinks)) {
            $pascaSteps[] = [
                'title' => 'BAST Penyelesaian Pekerjaan Mitra',
                'status' => ! empty($honors) && $totalMitraHonor > 0 ? 'active' : 'pending',
                'hint' => 'Cetak BAST setelah mitra menyerahkan dokumen/pekerjaan, sebelum pengajuan pencairan FP honor.',
                'url' => $bastLinks[0]['url'],
                'action_label' => $bastLinks[0]['label'],
                'extra_links' => array_slice($bastLinks, 1, 2),
                'target_blank' => true,
            ];
        }
        $ajukanKonsumsiUrl = url('/a/pembayaran/pengajuans?'.http_build_query([
            'action' => 'ajukan',
            'kegiatan_manmit_id' => $manmit->id,
            'jenis_belanja_kode' => '9_KONSUMSI',
        ]));
        if ($profile['has_pelatihan'] || $profile['has_belanja_lain'] || ! empty($pelatihanKegs) || ! empty($konsumsiBarangFps)) {
            $pascaSteps[] = [
                'title' => 'Konsumsi Pelatihan / Briefing & Belanja Bahan (521211–521811)',
                'status' => ! empty($konsumsiBarangFps) ? 'done' : 'pending',
                'hint' => ! empty($konsumsiBarangFps)
                    ? count($konsumsiBarangFps).' FP konsumsi/bahan bertaut. Lengkapi Undangan, Daftar Hadir Asli, Notulensi, Foto Konsumsi, & Kuitansi Rekanan.'
                    : 'Tidak wajib ST. Siapkan Surat Undangan, Daftar Hadir Asli, Notulensi, Foto Konsumsi, Kuitansi Katering + KTP/NPWP, dan cek pajak/SSP bersama Bendahara.',
                'url' => $ajukanKonsumsiUrl,
                'action_label' => '+ Ajukan FP Konsumsi',
                'extra_links' => [],
            ];
        }
        $pascaSteps[] = [
            'title' => 'Pengajuan Pembayaran (Unggah FP BOS)',
            'status' => $step3Done ? 'done' : 'pending',
            'hint' => $totalPengajuan > 0
                ? "{$totalPengajuan} pengajuan FP bertaut senilai Rp ".number_format($totalNominal, 0, ',', '.').'. Klik Kelola ST pada tabel FP di bawah bila perlu batching per FP.'
                : 'Satu survei bisa punya banyak FP. Drop 1 PDF FP BOS agar No. FP, Detail FA, Uraian & Nominal terisi otomatis.',
            'url' => $links['ajukan_fp'],
            'action_label' => '+ Ajukan FP BOS',
            'extra_links' => [],
        ];
        $pascaSteps[] = [
            'title' => 'Verifikasi PPSPM & Cair Bendahara',
            'status' => $step5Done ? 'done' : (($ppspmCount > 0 || $bendaharaCount > 0) ? 'active' : 'pending'),
            'hint' => $totalPengajuan > 0
                ? "{$revisiCount} perbaikan · {$ppspmCount} PPSPM · {$bendaharaCount} siap cair · {$cairCount} cair."
                : 'Setelah pengajuan masuk, proses berlanjut di 1 gerbang PPSPM lalu cair massal Bendahara.',
            'url' => $bendaharaCount > 0 ? $links['tab_bendahara'] : ($ppspmCount > 0 ? $links['tab_ppspm'] : $links['tab_selesai']),
            'action_label' => $bendaharaCount > 0 ? 'Buka Tab Bendahara' : ($ppspmCount > 0 ? 'Buka Tab PPSPM' : 'Buka Daftar Pengajuan'),
            'extra_links' => [],
        ];

        $phases = [
            [
                'key' => 'pra',
                'label' => 'Fase 1 · Pra-Kegiatan',
                'subtitle' => 'Siapkan payung hukum, kontrak mitra & pelatihan sebelum turun lapangan',
                'status' => ($step1Done && (! empty($honors) || ! empty($subKegiatans))) ? 'done' : (($step1Done || ! empty($honors) || ! empty($subKegiatans)) ? 'active' : 'pending'),
                'steps' => $praSteps,
            ],
            [
                'key' => 'saat',
                'label' => 'Fase 2 · Saat Kegiatan',
                'subtitle' => 'Pantau pelaksanaan lapangan, gelombang pelatihan & pengumpulan laporan',
                'status' => ($totalSt > 0 && ($totalStDikumpulkan + $totalStDicairkan) === $totalSt)
                    ? 'done'
                    : ($totalSt > 0 ? 'active' : 'pending'),
                'steps' => [
                    [
                        'title' => 'Pelaksanaan & Laporan ST',
                        'status' => ($totalSt > 0 && ($totalStDikumpulkan + $totalStDicairkan) === $totalSt) ? 'done' : ($totalSt > 0 ? 'active' : 'pending'),
                        'hint' => $totalSt > 0
                            ? "{$totalSt} ST terbit · {$totalStDikumpulkan} dikumpulkan · {$totalStDicairkan} dicairkan."
                            : 'Menunggu penerbitan ST dari sub-kegiatan atau gelombang pelatihan pada Fase 1.',
                        'url' => ! empty($subKegiatans) ? $subKegiatans[0]['edit_url'] : $links['create_kegiatan'],
                        'action_label' => ! empty($subKegiatans) ? 'Buka Sub-Kegiatan' : null,
                        'extra_links' => [],
                    ],
                ],
            ],
            [
                'key' => 'pasca',
                'label' => 'Fase 3 · Pasca-Kegiatan & Pencairan',
                'subtitle' => 'BAST, drop PDF FP BOS, cetak berkas per FP, lolos PPSPM & cair massal',
                'status' => $step5Done ? 'done' : (($step3Done || $ppspmCount > 0 || $bendaharaCount > 0) ? 'active' : 'pending'),
                'steps' => $pascaSteps,
            ],
        ];

        $pokCtx = new KakPokContextService;
        $kakDrift = $pokCtx->detectRevisionDrift($manmit);
        $multiRange = $pokCtx->multiYearRange($manmit);
        $multiYear = [
            'is_multi_year' => false,
            'start_year' => null,
            'end_year' => null,
            'start_date' => null,
            'end_date' => null,
            'kak_year' => isset($manmit->kak_induk_json['pok_snapshot']['tahun']) ? (int) $manmit->kak_induk_json['pok_snapshot']['tahun'] : null,
            'continuation_id' => null,
            'continuation_exists' => false,
            'continuation_url' => null,
        ];
        if ($multiRange !== null) {
            $nextYear = $multiRange['end_year'];
            $baseId = preg_replace('/-TA20\d{2}$/', '', (string) $manmit->id) ?: (string) $manmit->id;
            $suffix = "-TA{$nextYear}";
            $contId = substr($baseId, 0, max(1, 60 - strlen($suffix))).$suffix;
            $contExists = KegiatanManmit::where('id', $contId)->exists();
            $multiYear = [
                'is_multi_year' => true,
                'start_year' => $multiRange['start_year'],
                'end_year' => $multiRange['end_year'],
                'start_date' => $multiRange['start_date'],
                'end_date' => $multiRange['end_date'],
                'kak_year' => $multiYear['kak_year'],
                'continuation_id' => $contId,
                'continuation_exists' => $contExists,
                'continuation_url' => $contExists ? url("/a/kegiatan-manmit/{$contId}/progress") : null,
            ];
        }
        $kakRevisions = KegiatanManmitKakRevision::query()
            ->where('kegiatan_manmit_id', $manmit->id)
            ->orderByDesc('version_number')
            ->limit(5)
            ->get(['id', 'version_number', 'pok_as_of_date', 'total_pagu', 'reason', 'created_at'])
            ->map(static fn (KegiatanManmitKakRevision $rev): array => [
                'id' => $rev->id,
                'version' => $rev->version_number,
                'as_of' => TanggalIndonesiaHelper::format($rev->pok_as_of_date, '-'),
                'total_pagu' => (float) $rev->total_pagu,
                'reason' => (string) ($rev->reason ?: 'Revisi KAK'),
                'created_at' => TanggalIndonesiaHelper::format($rev->created_at, '-'),
            ])->all();
        $kakRevisionsCount = KegiatanManmitKakRevision::query()
            ->where('kegiatan_manmit_id', $manmit->id)
            ->count();

        $nextActions = $this->buildNextActions($manmit, $hasKakInduk, ! empty($honors), ! empty($subKegiatans), $ppspmCount, $bendaharaCount, $revisiCount, $links);
        $primaryAction = $this->resolvePrimaryAction($hasKakInduk, ! empty($subKegiatans), $ppspmCount, $bendaharaCount, $revisiCount, $links);

        return [
            'manmit' => $manmit,
            'has_kak_induk' => $hasKakInduk,
            'kak_source' => $hasOwnKak ? 'own' : ($isInheritedKak ? 'inherited' : 'none'),
            'parent_manmit' => $parentManmitMeta,
            'kak_is_ai' => $kakIsAi,
            'profile' => $profile,
            'contract_links' => $contractLinks,
            'bast_links' => $bastLinks,
            'kak_drift' => $kakDrift,
            'kak_revisions_count' => $kakRevisionsCount,
            'kak_revisions' => $kakRevisions,
            'multi_year' => $multiYear,
            'honors' => $honors,
            'agenda_surats' => $agendaSurats,
            'sub_kegiatans' => $subKegiatans,
            'pengajuans_list' => $pengajuansList,
            'konsumsi_barang_fps' => $konsumsiBarangFps,
            'pengajuan_by_case' => array_values($grouped),
            'summary' => [
                'total_pengajuan' => $totalPengajuan,
                'total_nominal' => $totalNominal,
                'cair_count' => $cairCount,
                'ppspm_count' => $ppspmCount,
                'bendahara_count' => $bendaharaCount,
                'perlu_perbaikan_count' => $revisiCount,
                'progress_percent' => $progressPercent,
                'stages_done' => $stagesDone,
                'stages_total' => count($steps),
                'st_total' => $totalSt,
                'st_dikumpulkan' => $totalStDikumpulkan,
                'st_dicairkan' => $totalStDicairkan,
                'kak_pok_count' => $kakPokCount,
                'kak_total_pagu' => $kakTotalPagu,
                'kak_total_sisa' => $kakTotalSisa,
                'kak_as_of_date' => $kakAsOfDate !== '' ? $kakAsOfDate : null,
            ],
            'links' => $links,
            'phases' => $phases,
            'steps' => $steps,
            'next_actions' => $nextActions,
            'primary_action' => $primaryAction,
        ];
    }

    /**
     * Satu tombol Primary CTA tunggal di header mengikuti langkah berikutnya yang benar-benar aktif.
     *
     * @param  array<string, string>  $links
     * @return array{key: string, label: string, color: string, icon: string, url: string|null, modal_action: string|null}
     */
    private function resolvePrimaryAction(
        bool $hasKakInduk,
        bool $hasSubKegiatans,
        int $ppspmCount,
        int $bendaharaCount,
        int $revisiCount,
        array $links
    ): array {
        if (! $hasKakInduk) {
            return [
                'key' => 'kak',
                'label' => 'Buat KAK (POK + AI)',
                'color' => 'primary',
                'icon' => 'heroicon-o-document-text',
                'url' => null,
                'modal_action' => 'kelola_kak',
            ];
        }

        if ($revisiCount > 0) {
            return [
                'key' => 'perbaikan',
                'label' => "Tindak Lanjuti Perbaikan ({$revisiCount})",
                'color' => 'danger',
                'icon' => 'heroicon-o-exclamation-triangle',
                'url' => $links['tab_perbaikan'],
                'modal_action' => null,
            ];
        }

        if ($bendaharaCount > 0) {
            return [
                'key' => 'bendahara',
                'label' => "Cairkan Massal ({$bendaharaCount})",
                'color' => 'success',
                'icon' => 'heroicon-o-banknotes',
                'url' => $links['tab_bendahara'],
                'modal_action' => null,
            ];
        }

        if ($ppspmCount > 0) {
            return [
                'key' => 'ppspm',
                'label' => "Tinjau PPSPM ({$ppspmCount})",
                'color' => 'warning',
                'icon' => 'heroicon-o-clipboard-document-check',
                'url' => $links['tab_ppspm'],
                'modal_action' => null,
            ];
        }

        if (! $hasSubKegiatans) {
            return [
                'key' => 'sub_kegiatan',
                'label' => 'Buat Sub-Kegiatan / ST',
                'color' => 'primary',
                'icon' => 'heroicon-o-plus',
                'url' => $links['create_translok'],
                'modal_action' => null,
            ];
        }

        return [
            'key' => 'fp_bos',
            'label' => 'Ajukan FP BOS',
            'color' => 'primary',
            'icon' => 'heroicon-o-paper-airplane',
            'url' => $links['ajukan_fp'],
            'modal_action' => null,
        ];
    }

    /**
     * @param  array<string, string>  $links
     * @return list<array{label: string, description: string, url: string, color: string}>
     */
    private function buildNextActions(
        KegiatanManmit $manmit,
        bool $hasKakInduk,
        bool $hasHonors,
        bool $hasSubKegiatans,
        int $ppspmCount,
        int $bendaharaCount,
        int $revisiCount,
        array $links
    ): array {
        $actions = [];

        if (! $hasKakInduk) {
            $actions[] = [
                'label' => '1. Buat 1× KAK Induk (AI)',
                'description' => 'Pra-kegiatan: susun KAK induk sekali untuk dipakai ulang di seluruh pengajuan.',
                'url' => $links['kak_pdf'],
                'color' => 'primary',
            ];
        }

        if (! $hasHonors && ! $hasSubKegiatans) {
            $actions[] = [
                'label' => '2. Tambah Sub-Kegiatan / ST',
                'description' => 'Pra-kegiatan: buat sub-kegiatan (translok/perjadin) dengan tautan otomatis ke survei ini.',
                'url' => $links['create_translok'],
                'color' => 'info',
            ];
            $actions[] = [
                'label' => '2b. Tambah Honor Mitra',
                'description' => 'Opsional bila survei membayar honor pendataan/pengolahan mitra.',
                'url' => $links['create_honor'],
                'color' => 'gray',
            ];
        }

        if ($revisiCount > 0) {
            $actions[] = [
                'label' => "Tindak Lanjuti {$revisiCount} Pengajuan Perbaikan",
                'description' => 'Lengkapi berkas di folder Google Drive lalu tanggapi di menu Verifikasi Pembayaran.',
                'url' => $links['tab_perbaikan'],
                'color' => 'danger',
            ];
        }

        if ($ppspmCount > 0) {
            $actions[] = [
                'label' => "Tinjau {$ppspmCount} Berkas di PPSPM",
                'description' => 'Satu-satunya gerbang pengujian & verifikasi tagihan.',
                'url' => $links['tab_ppspm'],
                'color' => 'warning',
            ];
        }

        if ($bendaharaCount > 0) {
            $actions[] = [
                'label' => "Cairkan Massal ({$bendaharaCount} Berkas)",
                'description' => 'Pilih Sudah CMS / Sudah LS / Sudah Tunai + tanggal cair.',
                'url' => $links['tab_bendahara'],
                'color' => 'success',
            ];
        }

        if (count($actions) < 3) {
            $actions[] = [
                'label' => '+ Ajukan dengan PDF FP BOS',
                'description' => 'Unggah FP BOS agar No. FP, Detail FA, Uraian & Nominal terisi otomatis.',
                'url' => $links['ajukan_fp'],
                'color' => 'info',
            ];
        }

        return array_slice($actions, 0, 3);
    }
}
