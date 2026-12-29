<?php

namespace App\Http\Controllers\Api\Pwa;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\Pwa\PwaAlokasiTranslokResource;
use App\Http\Resources\Api\Pwa\PwaJadwalTranslokResource;
use App\Http\Resources\Api\Pwa\PwaPenugasanResource;
use App\Models\AlokasiTranslok;
use App\Models\JadwalTranslok;
use App\Models\Penugasan;
use App\Models\User;
use App\Services\FiscalYearScopeService;
use App\Services\SuratTugas\TranslokScheduleService;
use App\Services\TranslokReminderService;
use App\Supports\Constants;
use App\Supports\TanggalMerah;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class PwaAlokasiTranslokController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->loadMissing('pegawai');
        $nip = $user->pegawai?->nip;

        $scope = strtolower((string) $request->query('scope', 'mine'));
        if ($scope === 'all' && ! TranslokScheduleService::isGlobalMonitor($user)) {
            return response()->json([
                'success' => false,
                'message' => 'Forbidden: Anda tidak memiliki izin melihat seluruh alokasi translok.',
            ], 403);
        }

        $fiscalService = app(FiscalYearScopeService::class);
        $filter = $fiscalService->resolveFilter($request);
        $tahun = $filter['tahun'];
        $yearStart = $tahun !== null ? Carbon::create($tahun, 1, 1)->toDateString() : null;
        $yearEnd = $tahun !== null ? Carbon::create($tahun, 12, 31)->toDateString() : null;

        $activeOnly = $request->boolean('active_only', true);
        $onlyIncomplete = $request->boolean('only_incomplete', false);
        $search = trim((string) $request->query('q', ''));
        $today = now()->toDateString();

        $query = AlokasiTranslok::query()
            ->with(['kegiatan.kegiatanManmit', 'pegawai'])
            ->withCount(['jadwalTransloks' => fn (Builder $q) => JadwalTranslok::applyActiveFilter($q)])
            ->where('jenis_petugas', AlokasiTranslok::JENIS_PEGAWAI)
            ->whereHas('kegiatan', function (Builder $q) use ($activeOnly, $today, $yearStart, $yearEnd): void {
                $q->where('has_translok', true);
                if ($activeOnly) {
                    $q->where(function (Builder $dq) use ($today, $yearStart, $yearEnd): void {
                        $dq->where(function (Builder $activeRange) use ($today, $yearEnd): void {
                            $activeRange->whereNotNull('tgl_akhir_perjadin')
                                ->whereDate('tgl_akhir_perjadin', '>=', $today);
                            if ($yearEnd !== null) {
                                $activeRange->where(function (Builder $s) use ($yearEnd): void {
                                    $s->whereNull('tgl_awal_perjadin')
                                        ->orWhereDate('tgl_awal_perjadin', '<=', $yearEnd);
                                });
                            }
                        })->orWhere(function (Builder $nf) use ($yearStart, $yearEnd): void {
                            $nf->whereNull('tgl_akhir_perjadin');
                            if ($yearStart !== null && $yearEnd !== null) {
                                $nf->whereBetween('created_at', ["{$yearStart} 00:00:00", "{$yearEnd} 23:59:59"]);
                            }
                        });
                    });
                } elseif ($yearStart !== null && $yearEnd !== null) {
                    $q->where(function (Builder $dq) use ($yearStart, $yearEnd): void {
                        $dq->where(function (Builder $range) use ($yearStart, $yearEnd): void {
                            $range->whereNotNull('tgl_akhir_perjadin')
                                ->whereDate('tgl_akhir_perjadin', '>=', $yearStart)
                                ->where(function (Builder $s) use ($yearEnd): void {
                                    $s->whereNull('tgl_awal_perjadin')
                                        ->orWhereDate('tgl_awal_perjadin', '<=', $yearEnd);
                                });
                        })->orWhere(function (Builder $nf) use ($yearStart, $yearEnd): void {
                            $nf->whereNull('tgl_akhir_perjadin')
                                ->whereBetween('created_at', ["{$yearStart} 00:00:00", "{$yearEnd} 23:59:59"]);
                        });
                    });
                }
            });

        if ($scope === 'pj') {
            if (empty($nip)) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereHas('kegiatan', fn (Builder $kq) => $kq->where('pj_kegiatan_id', $nip));
            }
        } elseif ($scope !== 'all') {
            if (empty($nip)) {
                $query->whereRaw('1 = 0');
            } else {
                $query->where('nip', $nip);
            }
        }

        if ($search !== '') {
            $query->where(function (Builder $q) use ($search): void {
                $q->where('nip', 'like', "%{$search}%")
                    ->orWhereHas('pegawai', fn (Builder $pq) => $pq->where('nama', 'like', "%{$search}%"))
                    ->orWhereHas('kegiatan', fn (Builder $kq) => $kq->where('nama', 'like', "%{$search}%"));
            });
        }

        $rows = $query->orderByDesc('id')->get();
        if ($onlyIncomplete) {
            $rows = $rows->filter(
                fn (AlokasiTranslok $a): bool => (int) ($a->getAttribute('jadwal_transloks_count') ?? 0) < $a->kuota_translok
            )->values();
        }

        return response()->json([
            'success' => true,
            'data' => PwaAlokasiTranslokResource::collection($rows)->resolve($request),
            'meta' => $fiscalService->buildMeta($filter, $user),
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->loadMissing('pegawai');
        $nip = $user->pegawai?->nip;

        $alokasi = AlokasiTranslok::with(['kegiatan.kegiatanManmit', 'pegawai'])
            ->withCount(['jadwalTransloks' => fn (Builder $q) => JadwalTranslok::applyActiveFilter($q)])
            ->find($id);

        if (! $alokasi) {
            return response()->json([
                'success' => false,
                'message' => "Alokasi translok #{$id} tidak ditemukan.",
            ], 404);
        }

        $isAuthorized = TranslokScheduleService::canSubmitForAlokasi($user, $alokasi)
            || TranslokScheduleService::isGlobalMonitor($user)
            || (! empty($nip) && $alokasi->kegiatan?->pj_kegiatan_id === $nip);

        if (! $isAuthorized) {
            return response()->json([
                'success' => false,
                'message' => 'Forbidden: Anda tidak berhak mengakses alokasi translok ini.',
            ], 403);
        }

        $jadwals = JadwalTranslok::applyActiveFilter(
            $alokasi->jadwalTransloks()->getQuery()
                ->with([
                    'kegiatan',
                    'alokasiTranslok.pegawai',
                    'penugasan' => fn ($q) => $q
                        ->with(['suratTugas', 'suratPerjadin', 'riwayatPengajuan', 'laporanPerjadin'])
                        ->withCount('satuGrupPengajuan'),
                ])
                ->orderBy('tanggal', 'asc')
        )->get();

        $occupiedDates = ! empty($alokasi->nip) ? Penugasan::getDisabledDates([$alokasi->nip]) : [];
        $jenisDefault = $alokasi->kegiatan->jenis_surat_tugas_default ?? Constants::PERJALAN_DINAS_DALAM_KOTA;
        $liburDates = $jenisDefault === Constants::NON_SPPD ? [] : array_values(TanggalMerah::getLiburDates());
        $disabledDates = array_values(array_unique(array_merge($occupiedDates, $liburDates)));

        return response()->json([
            'success' => true,
            'data' => [
                'alokasi' => (new PwaAlokasiTranslokResource($alokasi))->resolve($request),
                'jadwals' => PwaJadwalTranslokResource::collection($jadwals)->resolve($request),
                'occupied_dates' => $occupiedDates,
                'libur_dates' => $liburDates,
                'disabled_dates' => $disabledDates,
                'transportasi_options' => Constants::JENIS_TRANSPORTASI_OPTIONS,
            ],
        ]);
    }

    public function submitSchedules(Request $request, int $id, TranslokScheduleService $scheduleService): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->loadMissing('pegawai');

        $alokasi = AlokasiTranslok::with(['kegiatan.kegiatanManmit', 'pegawai'])->find($id);
        if (! $alokasi) {
            return response()->json([
                'success' => false,
                'message' => "Alokasi translok #{$id} tidak ditemukan.",
            ], 404);
        }

        if (! TranslokScheduleService::canSubmitForAlokasi($user, $alokasi)) {
            return response()->json([
                'success' => false,
                'message' => 'Forbidden: Anda hanya dapat mengajukan jadwal untuk alokasi milik Anda sendiri.',
            ], 403);
        }

        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.tanggal' => ['required', 'date'],
            'items.*.transportasi' => ['nullable', 'string', 'max:50'],
            'items.*.lokasi_tujuan' => ['nullable', 'array'],
        ]);

        $res = $scheduleService->submitPegawaiSchedules($alokasi, $validated['items'], $user->pegawai?->nip);

        $penugasans = collect($res['penugasans'])->each(function (Penugasan $p): void {
            $p->loadMissing([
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
            ]);
        });

        $refreshed = AlokasiTranslok::with(['kegiatan.kegiatanManmit', 'pegawai'])
            ->withCount(['jadwalTransloks' => fn (Builder $q) => JadwalTranslok::applyActiveFilter($q)])
            ->find($alokasi->id) ?? $alokasi;

        return response()->json([
            'success' => true,
            'message' => "{$res['jadwals_saved']} tanggal tersimpan dan {$res['st_created']} Surat Tugas otomatis diajukan.",
            'data' => [
                'jadwals_saved' => $res['jadwals_saved'],
                'st_created' => $res['st_created'],
                'penugasans' => PwaPenugasanResource::collection($penugasans)->resolve($request),
                'alokasi' => (new PwaAlokasiTranslokResource($refreshed))->resolve($request),
            ],
        ], 201);
    }

    public function remind(Request $request, int $id, TranslokReminderService $reminderService): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $alokasi = AlokasiTranslok::with(['kegiatan.kegiatanManmit', 'pegawai'])->find($id);

        if (! $alokasi) {
            return response()->json([
                'success' => false,
                'message' => "Alokasi translok #{$id} tidak ditemukan.",
            ], 404);
        }

        if (! TranslokReminderService::canNudge($user, $alokasi->kegiatan)) {
            return response()->json([
                'success' => false,
                'message' => 'Forbidden: Anda tidak memiliki izin mengirim pengingat untuk alokasi ini.',
            ], 403);
        }

        $sent = $reminderService->nudgeAlokasi($alokasi, $user);

        return response()->json([
            'success' => true,
            'sent' => $sent,
            'message' => $sent
                ? 'Pengingat WhatsApp berhasil dikirim ke petugas.'
                : 'Pengingat tidak terkirim karena notifikasi WA nonaktif atau nomor opt-out.',
        ]);
    }
}
