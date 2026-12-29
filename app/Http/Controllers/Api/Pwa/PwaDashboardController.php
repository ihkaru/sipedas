<?php

namespace App\Http\Controllers\Api\Pwa;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\Pwa\PwaJadwalTranslokResource;
use App\Http\Resources\Api\Pwa\PwaPenugasanResource;
use App\Models\FieldPhoto;
use App\Models\JadwalTranslok;
use App\Models\LaporanPerjadin;
use App\Models\Penugasan;
use App\Models\User;
use App\Services\FiscalYearScopeService;
use App\Services\LaporanPerjadinService;
use App\Services\PerjadinDeadlineService;
use App\Services\SuratTugas\TranslokQuotaService;
use App\Services\SuratTugas\TranslokScheduleService;
use App\Supports\Constants;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class PwaDashboardController extends Controller
{
    public function index(
        Request $request,
        TranslokScheduleService $scheduleService,
        PerjadinDeadlineService $deadlineService,
        FiscalYearScopeService $fiscalService
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        $user->loadMissing('pegawai');
        $nip = $user->pegawai?->nip;

        $filter = $fiscalService->resolveFilter($request);
        $tahun = $filter['tahun'];
        $activeYear = $filter['active_year'];

        $translokSummary = $scheduleService->getPersonalSummary($nip, $tahun);

        $laporanSummary = [
            'belum_dibuat' => 0,
            'draft' => 0,
            'mendekati_batas' => 0,
            'terlambat' => 0,
            'menunggu_dispensasi_ppk' => 0,
        ];

        $upcomingJadwals = collect();
        $upcomingPenugasans = collect();
        $pendingCollectAsPj = 0;

        if (! empty($nip)) {
            $myPenugasans = Penugasan::query()
                ->with(['kegiatan', 'laporanPerjadin', 'riwayatPengajuan'])
                ->where('nip', $nip)
                ->whereHas('riwayatPengajuan', function (Builder $q): void {
                    $q->whereIn('status', [
                        Constants::STATUS_PENGAJUAN_DISETUJUI,
                        Constants::STATUS_PENGAJUAN_DICETAK,
                        Constants::STATUS_PENGAJUAN_DIKUMPULKAN,
                    ]);
                });

            $fiscalService->applyPenugasanYearScope($myPenugasans, $tahun, ! $filter['is_archived'] && ! $request->filled('tahun'));
            TranslokQuotaService::applyPerjadinOrTranslokFilter($myPenugasans);

            foreach ($myPenugasans->get() as $penugasan) {
                $laporan = $penugasan->laporanPerjadin;
                if ($laporan === null) {
                    $laporanSummary['belum_dibuat']++;
                } else {
                    $hasil = is_array($laporan->hasil_kegiatan) ? $laporan->hasil_kegiatan : [];
                    if (empty($hasil['tabel_kegiatan']) && empty($hasil['uraian_kegiatan_polished'])) {
                        $laporanSummary['draft']++;
                    }
                }

                $eval = $deadlineService->evaluate($penugasan, $laporan);
                if (($eval['status_tenggat'] ?? null) === 'MENDEKATI_BATAS') {
                    $laporanSummary['mendekati_batas']++;
                } elseif (($eval['status_tenggat'] ?? null) === 'TERLAMBAT') {
                    $laporanSummary['terlambat']++;
                }

                if (($eval['status_dispensasi'] ?? null) === LaporanPerjadin::DISPENSASI_MENUNGGU_PPK) {
                    $laporanSummary['menunggu_dispensasi_ppk']++;
                }
            }

            $today = now()->toDateString();
            $upcomingJadwalsQuery = JadwalTranslok::applyActiveFilter(
                JadwalTranslok::query()
                    ->with([
                        'kegiatan',
                        'alokasiTranslok.pegawai',
                        'penugasan' => fn ($q) => $q
                            ->with(['suratTugas', 'suratPerjadin', 'riwayatPengajuan', 'laporanPerjadin'])
                            ->withCount('satuGrupPengajuan'),
                    ])
                    ->whereDate('tanggal', '>=', $today)
                    ->whereHas('alokasiTranslok', fn (Builder $q) => $q->where('nip', $nip))
                    ->orderBy('tanggal', 'asc')
                    ->limit(5)
            );
            // Saat default tahun aktif, jangan sembunyikan jadwal mendatang awal tahun depan (mis. 4 Jan)
            if ($filter['is_archived'] || $request->filled('tahun')) {
                $fiscalService->applyJadwalYearScope($upcomingJadwalsQuery, $tahun);
            }
            $upcomingJadwals = $upcomingJadwalsQuery->get();

            $upcomingPenugasansQuery = Penugasan::query()
                ->with([
                    'riwayatPengajuan',
                    'tujuanSuratTugas',
                    'suratTugas',
                    'suratPerjadin',
                    'pegawai',
                    'mitra',
                    'kegiatan.kegiatanManmit',
                    'pengaju',
                    'plh',
                    'laporanPerjadin',
                ])
                ->withCount([
                    'satuGrupPengajuan',
                    'jadwalTransloks' => fn (Builder $q) => JadwalTranslok::applyActiveFilter($q),
                ])
                ->where('nip', $nip)
                ->whereDate('tgl_akhir_tugas', '>=', $today)
                ->whereHas('riwayatPengajuan', function (Builder $q): void {
                    $q->whereIn('status', [
                        Constants::STATUS_PENGAJUAN_DIKIRIM,
                        Constants::STATUS_PENGAJUAN_DISETUJUI,
                        Constants::STATUS_PENGAJUAN_DICETAK,
                    ]);
                })
                ->whereDoesntHave('jadwalTransloks', fn (Builder $q) => JadwalTranslok::applyActiveFilter($q));

            if ($filter['is_archived'] || $request->filled('tahun')) {
                $fiscalService->applyPenugasanYearScope($upcomingPenugasansQuery, $tahun);
            }
            TranslokQuotaService::applyPerjadinOrTranslokFilter($upcomingPenugasansQuery);
            $upcomingPenugasans = $upcomingPenugasansQuery->orderBy('tgl_mulai_tugas', 'asc')->limit(5)->get();

            $pendingCollectQuery = JadwalTranslok::applyActiveFilter(
                JadwalTranslok::query()
                    ->where('sudah_dikumpulkan', false)
                    ->whereDate('tanggal', '<=', $today)
                    ->whereHas('kegiatan', fn (Builder $q) => $q->where('pj_kegiatan_id', $nip))
            );
            $fiscalService->applyJadwalYearScope($pendingCollectQuery, $tahun);
            $pendingCollectAsPj = $pendingCollectQuery->count();
        }

        $pendingDispensasiPpk = 0;
        if (LaporanPerjadinService::canApproveDispensasi($user, null)) {
            $dispQuery = Penugasan::query()
                ->whereHas('laporanPerjadin', fn (Builder $q) => $q->where('status_dispensasi', LaporanPerjadin::DISPENSASI_MENUNGGU_PPK));
            $fiscalService->applyPenugasanYearScope($dispQuery, $tahun);
            $pendingDispensasiPpk = $dispQuery->count();
        }

        $photoQuery = FieldPhoto::query()
            ->ownedBy($user)
            ->where('status', FieldPhoto::STATUS_UNLINKED);
        $fiscalService->applyFieldPhotoYearScope($photoQuery, $tahun);
        $unlinkedFieldPhotosCount = $photoQuery->count();

        // Ringkasan arsip tahun sebelumnya (non-destruktif; tidak mencemari KPI tahun aktif)
        $previousYear = $activeYear - 1;
        $prevPhotosCount = FieldPhoto::query()
            ->ownedBy($user)
            ->where(function (Builder $pq) use ($activeYear): void {
                $pq->where('status', FieldPhoto::STATUS_ARCHIVED)
                    ->orWhere('effective_taken_at', '<', Carbon::create($activeYear, 1, 1, 0, 0, 0)->toDateTimeString());
            })
            ->count();

        $prevPenugasanCount = 0;
        if (! empty($nip)) {
            $prevQuery = Penugasan::query()
                ->where('nip', $nip)
                ->whereDate('tgl_akhir_tugas', '<', Carbon::create($activeYear, 1, 1)->toDateString());
            TranslokQuotaService::applyPerjadinOrTranslokFilter($prevQuery);
            $prevPenugasanCount = $prevQuery->count();
        }

        return response()->json([
            'success' => true,
            'data' => [
                'fiscal_context' => [
                    'tahun_aktif' => $activeYear,
                    'tahun' => $tahun,
                    'is_archived' => $filter['is_archived'],
                    'grace_days' => $fiscalService->graceDays(),
                    'available_years' => $fiscalService->availableYearsForUser($user),
                ],
                'archive_summary' => [
                    'previous_year' => $previousYear,
                    'archived_penugasan_count' => $prevPenugasanCount,
                    'archived_photos_count' => $prevPhotosCount,
                    'has_archived_data' => ($prevPenugasanCount + $prevPhotosCount) > 0,
                ],
                'translok_summary' => $translokSummary,
                'laporan_summary' => $laporanSummary,
                'field_photos_summary' => [
                    'unlinked_count' => $unlinkedFieldPhotosCount,
                ],
                'approval_summary' => [
                    'pending_dispensasi_ppk' => $pendingDispensasiPpk,
                    'pending_collect_as_pj' => $pendingCollectAsPj,
                ],
                'upcoming_jadwals' => PwaJadwalTranslokResource::collection($upcomingJadwals)->resolve($request),
                'upcoming_penugasans' => PwaPenugasanResource::collection($upcomingPenugasans)->resolve($request),
            ],
        ]);
    }
}
