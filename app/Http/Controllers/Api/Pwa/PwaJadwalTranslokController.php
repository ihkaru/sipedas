<?php

namespace App\Http\Controllers\Api\Pwa;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\Pwa\PwaJadwalTranslokResource;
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

class PwaJadwalTranslokController extends Controller
{
    public function disabledDates(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->loadMissing('pegawai');
        $nip = $user->pegawai?->nip;
        $jenisSurat = (string) $request->query('jenis_surat_tugas', Constants::PERJALAN_DINAS_DALAM_KOTA);

        if ($request->filled('alokasi_translok_id')) {
            $alokasi = AlokasiTranslok::with('kegiatan')->find((int) $request->query('alokasi_translok_id'));
            if (! $alokasi) {
                return response()->json([
                    'success' => false,
                    'message' => 'Alokasi translok tidak ditemukan.',
                ], 404);
            }

            if (! TranslokScheduleService::canSubmitForAlokasi($user, $alokasi)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Forbidden: Anda tidak berhak melihat kalender alokasi ini.',
                ], 403);
            }

            $nip = $alokasi->nip;
            $jenisSurat = $alokasi->kegiatan->jenis_surat_tugas_default ?? $jenisSurat;
        }

        $occupied = ! empty($nip) ? Penugasan::getDisabledDates([$nip]) : [];
        $libur = $jenisSurat === Constants::NON_SPPD ? [] : array_values(TanggalMerah::getLiburDates());

        return response()->json([
            'success' => true,
            'data' => [
                'nip' => $nip,
                'occupied_dates' => $occupied,
                'libur_dates' => $libur,
                'disabled_dates' => array_values(array_unique(array_merge($occupied, $libur))),
            ],
        ]);
    }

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
                'message' => 'Forbidden: Anda tidak memiliki izin melihat seluruh jadwal translok.',
            ], 403);
        }

        $query = JadwalTranslok::query()->with([
            'kegiatan',
            'alokasiTranslok.pegawai',
            'penugasan' => fn ($q) => $q
                ->with(['suratTugas', 'suratPerjadin', 'riwayatPengajuan', 'laporanPerjadin'])
                ->withCount('satuGrupPengajuan'),
        ]);

        JadwalTranslok::applyActiveFilter($query);
        TranslokScheduleService::scopeVisibleForUser($query, $user);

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
                $query->whereHas('alokasiTranslok', fn (Builder $aq) => $aq->where('nip', $nip));
            }
        }

        if ($request->filled('kegiatan_id')) {
            $query->where('kegiatan_id', (string) $request->query('kegiatan_id'));
        }

        if ($request->has('sudah_dikumpulkan') && $request->query('sudah_dikumpulkan') !== null && $request->query('sudah_dikumpulkan') !== '') {
            $query->where('sudah_dikumpulkan', $request->boolean('sudah_dikumpulkan'));
        }

        if ($request->has('has_laporan') && $request->query('has_laporan') !== null && $request->query('has_laporan') !== '') {
            if ($request->boolean('has_laporan')) {
                $query->whereHas('penugasan.laporanPerjadin');
            } else {
                $query->whereDoesntHave('penugasan.laporanPerjadin');
            }
        }

        $fiscalService = app(FiscalYearScopeService::class);
        $filter = $fiscalService->resolveFilter($request);

        if ($request->filled('from')) {
            $query->whereDate('tanggal', '>=', (string) $request->query('from'));
        }

        if ($request->filled('to')) {
            $query->whereDate('tanggal', '<=', (string) $request->query('to'));
        }

        // Terapkan filter tahun default hanya bila client tidak menentukan rentang tanggal from/to eksplisit
        if ($request->filled('tahun') || (! $request->filled('from') && ! $request->filled('to'))) {
            $fiscalService->applyJadwalYearScope($query, $filter['tahun']);
        }

        if ($request->filled('since')) {
            try {
                $since = Carbon::parse((string) $request->query('since'));
                $query->where(function (Builder $dq) use ($since): void {
                    $dq->where('updated_at', '>=', $since)
                        ->orWhereHas('penugasan', fn (Builder $pq) => $pq->where('updated_at', '>=', $since))
                        ->orWhereHas('penugasan.laporanPerjadin', fn (Builder $lq) => $lq->where('updated_at', '>=', $since));
                });
            } catch (\Throwable) {
                return response()->json([
                    'success' => false,
                    'message' => 'Parameter since harus berupa tanggal/timestamp ISO-8601 yang valid.',
                ], 422);
            }
        }

        $search = trim((string) $request->query('q', ''));
        if ($search !== '') {
            $query->where(function (Builder $q) use ($search): void {
                $q->whereHas('kegiatan', fn (Builder $kq) => $kq->where('nama', 'like', "%{$search}%"))
                    ->orWhereHas('alokasiTranslok.pegawai', fn (Builder $pq) => $pq->where('nama', 'like', "%{$search}%"))
                    ->orWhereHas('alokasiTranslok', fn (Builder $aq) => $aq->where('nip', 'like', "%{$search}%"));
            });
        }

        $perPage = min(max((int) $request->query('per_page', 20), 1), 100);
        $paginator = $query->orderBy('tanggal', 'asc')->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => PwaJadwalTranslokResource::collection($paginator->items())->resolve($request),
            'meta' => $fiscalService->buildMeta($filter, $user, [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ]),
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $jadwal = $this->findScheduleWithRelations($id);

        if (! $jadwal) {
            return response()->json([
                'success' => false,
                'message' => "Jadwal translok #{$id} tidak ditemukan.",
            ], 404);
        }

        if (! TranslokScheduleService::canManageSchedule($user, $jadwal)) {
            return response()->json([
                'success' => false,
                'message' => 'Forbidden: Anda tidak berhak mengakses jadwal translok ini.',
            ], 403);
        }

        return response()->json([
            'success' => true,
            'data' => (new PwaJadwalTranslokResource($jadwal))->resolve($request),
        ]);
    }

    public function reschedule(Request $request, int $id, TranslokScheduleService $scheduleService): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $jadwal = $this->findScheduleWithRelations($id);

        if (! $jadwal) {
            return response()->json([
                'success' => false,
                'message' => "Jadwal translok #{$id} tidak ditemukan.",
            ], 404);
        }

        if (! TranslokScheduleService::canManageSchedule($user, $jadwal)) {
            return response()->json([
                'success' => false,
                'message' => 'Forbidden: Anda tidak berhak mengubah jadwal translok ini.',
            ], 403);
        }

        $validated = $request->validate([
            'tanggal' => ['required', 'date'],
        ]);

        $updated = $scheduleService->rescheduleSchedule($jadwal, (string) $validated['tanggal'], $user);
        $fresh = $this->findScheduleWithRelations($updated->id) ?? $updated;

        return response()->json([
            'success' => true,
            'message' => 'Tanggal jadwal translok berhasil diperbarui.',
            'data' => (new PwaJadwalTranslokResource($fresh))->resolve($request),
        ]);
    }

    public function destroy(Request $request, int $id, TranslokScheduleService $scheduleService): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $jadwal = $this->findScheduleWithRelations($id);

        if (! $jadwal) {
            return response()->json([
                'success' => false,
                'message' => "Jadwal translok #{$id} tidak ditemukan.",
            ], 404);
        }

        if (! TranslokScheduleService::canManageSchedule($user, $jadwal)) {
            return response()->json([
                'success' => false,
                'message' => 'Forbidden: Anda tidak berhak membatalkan jadwal translok ini.',
            ], 403);
        }

        $scheduleService->cancelSchedule($jadwal, $user);

        return response()->json([
            'success' => true,
            'message' => 'Jadwal translok berhasil dibatalkan.',
        ]);
    }

    public function collect(Request $request, int $id, TranslokScheduleService $scheduleService): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $jadwal = $this->findScheduleWithRelations($id);

        if (! $jadwal) {
            return response()->json([
                'success' => false,
                'message' => "Jadwal translok #{$id} tidak ditemukan.",
            ], 404);
        }

        if (! TranslokScheduleService::canMarkCollected($user, $jadwal)) {
            return response()->json([
                'success' => false,
                'message' => 'Forbidden: Hanya PJ kegiatan, Bendahara, atau Super Admin yang dapat menandai berkas dikumpulkan.',
            ], 403);
        }

        $validated = $request->validate([
            'catatan_pengumpulan' => ['nullable', 'string', 'max:1000'],
        ]);

        if (! $jadwal->sudah_dikumpulkan) {
            $scheduleService->markCollected($jadwal, $user, $validated['catatan_pengumpulan'] ?? null);
        }

        $fresh = $this->findScheduleWithRelations($jadwal->id) ?? $jadwal;

        return response()->json([
            'success' => true,
            'message' => 'Berkas translok ditandai sudah dikumpulkan.',
            'data' => (new PwaJadwalTranslokResource($fresh))->resolve($request),
        ]);
    }

    public function remind(Request $request, int $id, TranslokReminderService $reminderService): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $jadwal = $this->findScheduleWithRelations($id);

        if (! $jadwal) {
            return response()->json([
                'success' => false,
                'message' => "Jadwal translok #{$id} tidak ditemukan.",
            ], 404);
        }

        if (! TranslokReminderService::canNudge($user, $jadwal->kegiatan)) {
            return response()->json([
                'success' => false,
                'message' => 'Forbidden: Anda tidak memiliki izin mengirim pengingat untuk jadwal ini.',
            ], 403);
        }

        $sent = $reminderService->nudgeJadwal($jadwal, $user);

        return response()->json([
            'success' => true,
            'sent' => $sent,
            'message' => $sent
                ? 'Pengingat WhatsApp berhasil dikirim ke petugas.'
                : 'Pengingat tidak terkirim karena notifikasi WA nonaktif atau nomor opt-out.',
        ]);
    }

    public function markVisumStamped(Request $request, int $id, TranslokScheduleService $scheduleService): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $jadwal = $this->findScheduleWithRelations($id);

        if (! $jadwal) {
            return response()->json([
                'success' => false,
                'message' => "Jadwal translok #{$id} tidak ditemukan.",
            ], 404);
        }

        if (! TranslokScheduleService::canManageSchedule($user, $jadwal)) {
            return response()->json([
                'success' => false,
                'message' => 'Forbidden: Anda tidak berhak memperbarui status visum jadwal ini.',
            ], 403);
        }

        $updated = $scheduleService->markVisumStamped($jadwal, $user);
        $fresh = $this->findScheduleWithRelations($updated->id) ?? $updated;

        return response()->json([
            'success' => true,
            'message' => 'Status visum dicap berhasil disimpan.',
            'data' => (new PwaJadwalTranslokResource($fresh))->resolve($request),
        ]);
    }

    protected function findScheduleWithRelations(int $id): ?JadwalTranslok
    {
        return JadwalTranslok::with([
            'kegiatan',
            'alokasiTranslok.pegawai',
            'penugasan' => fn ($q) => $q
                ->with(['suratTugas', 'suratPerjadin', 'riwayatPengajuan', 'laporanPerjadin'])
                ->withCount('satuGrupPengajuan'),
        ])->find($id);
    }
}
