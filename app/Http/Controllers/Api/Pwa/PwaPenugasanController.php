<?php

namespace App\Http\Controllers\Api\Pwa;

use App\Http\Controllers\Api\Concerns\ExtractsLaporanPerjadinInput;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\Pwa\PwaJadwalTranslokResource;
use App\Http\Resources\Api\Pwa\PwaPenugasanResource;
use App\Models\JadwalTranslok;
use App\Models\LaporanPerjadin;
use App\Models\Penugasan;
use App\Models\User;
use App\Services\ApiAuditService;
use App\Services\FiscalYearScopeService;
use App\Services\LaporanPerjadinService;
use App\Services\SuratTugas\TranslokQuotaService;
use App\Services\SuratTugas\TranslokScheduleService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

class PwaPenugasanController extends Controller
{
    use ExtractsLaporanPerjadinInput;

    public function __construct(
        protected LaporanPerjadinService $laporanService
    ) {}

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
                'message' => 'Forbidden: Anda tidak memiliki izin melihat seluruh penugasan.',
            ], 403);
        }

        $query = Penugasan::query()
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
            ]);

        if ($scope === 'pj') {
            if (empty($nip)) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereHas('kegiatan', fn (Builder $kq) => $kq->where('pj_kegiatan_id', $nip));
            }
        } elseif ($scope !== 'all') {
            if (empty($nip)) {
                $query->whereRaw('1 = 0');
            } elseif ($request->boolean('include_submitted', false)) {
                $query->where(function (Builder $q) use ($nip): void {
                    $q->where('nip', $nip)->orWhere('nip_pengaju', $nip);
                });
            } else {
                $query->where('nip', $nip);
            }
        }

        if ($request->filled('status')) {
            $status = (string) $request->query('status');
            $query->whereHas('riwayatPengajuan', fn (Builder $rq) => $rq->where('status', $status));
        }

        if ($request->filled('jenis_surat_tugas')) {
            $query->where('jenis_surat_tugas', (string) $request->query('jenis_surat_tugas'));
        }

        if ($request->boolean('perjadin_only', false)) {
            TranslokQuotaService::applyPerjadinOrTranslokFilter($query);
        }

        if ($request->has('has_laporan') && $request->query('has_laporan') !== null && $request->query('has_laporan') !== '') {
            if ($request->boolean('has_laporan')) {
                $query->whereHas('laporanPerjadin');
            } else {
                $query->whereDoesntHave('laporanPerjadin');
            }
        }

        if ($request->filled('kegiatan_id')) {
            $query->where('kegiatan_id', (string) $request->query('kegiatan_id'));
        }

        $fiscalService = app(FiscalYearScopeService::class);
        $filter = $fiscalService->resolveFilter($request);
        if (! $request->filled('bulan')) {
            // Saat default tahun aktif tanpa `?tahun=`, ST mendatang awal tahun depan tetap tampil
            $fiscalService->applyPenugasanYearScope($query, $filter['tahun'], ! $filter['is_archived'] && ! $request->filled('tahun'));
        } elseif ($request->filled('tahun')) {
            $fiscalService->applyPenugasanYearScope($query, (int) $request->query('tahun'));
        }

        if ($request->filled('bulan')) {
            $query->whereMonth('tgl_mulai_tugas', (int) $request->query('bulan'));
        }

        if ($request->filled('updated_since')) {
            try {
                $since = Carbon::parse((string) $request->query('updated_since'));
                $query->where(function (Builder $dq) use ($since): void {
                    $dq->where('updated_at', '>=', $since)
                        ->orWhereHas('laporanPerjadin', fn (Builder $lq) => $lq->where('updated_at', '>=', $since));
                });
            } catch (\Throwable) {
                return response()->json([
                    'success' => false,
                    'message' => 'Format updated_since tidak valid. Gunakan format ISO-8601.',
                ], 422);
            }
        }

        $search = trim((string) $request->query('q', ''));
        if ($search !== '') {
            $query->where(function (Builder $q) use ($search): void {
                $q->where('nip', 'like', "%{$search}%")
                    ->orWhere('nama_tempat_tujuan', 'like', "%{$search}%")
                    ->orWhereHas('kegiatan', fn (Builder $kq) => $kq->where('nama', 'like', "%{$search}%"))
                    ->orWhereHas('pegawai', fn (Builder $pq) => $pq->where('nama', 'like', "%{$search}%"))
                    ->orWhereHas('suratTugas', fn (Builder $sq) => $sq->where('nomor_surat_tugas', 'like', "%{$search}%"));
            });
        }

        $perPage = min(max((int) $request->query('per_page', 20), 1), 100);
        $paginator = $query->orderByDesc('id')->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => PwaPenugasanResource::collection($paginator->items())->resolve($request),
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
        $penugasan = $this->findPenugasan($id);

        if (! $penugasan) {
            return response()->json([
                'success' => false,
                'message' => "Penugasan #{$id} tidak ditemukan.",
            ], 404);
        }

        if (! LaporanPerjadinService::canViewPenugasan($user, $penugasan)) {
            return response()->json([
                'success' => false,
                'message' => 'Forbidden: Anda tidak berhak mengakses penugasan ini.',
            ], 403);
        }

        $penugasan->load([
            'jadwalTransloks' => function ($q): void {
                JadwalTranslok::applyActiveFilter($q->getQuery());
                $q->with(['kegiatan', 'alokasiTranslok.pegawai', 'penugasan.suratTugas', 'penugasan.suratPerjadin', 'penugasan.riwayatPengajuan', 'penugasan.laporanPerjadin'])
                    ->orderBy('tanggal', 'asc');
            },
        ]);

        $data = (new PwaPenugasanResource($penugasan))->resolve($request);
        $data['jadwal_transloks'] = PwaJadwalTranslokResource::collection($penugasan->jadwalTransloks)->resolve($request);

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    public function showLaporan(Request $request, int $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $penugasan = $this->findPenugasan($id);

        if (! $penugasan) {
            return response()->json([
                'success' => false,
                'message' => "Penugasan #{$id} tidak ditemukan.",
            ], 404);
        }

        if (! LaporanPerjadinService::canViewPenugasan($user, $penugasan)) {
            return response()->json([
                'success' => false,
                'message' => 'Forbidden: Anda tidak berhak mengakses laporan penugasan ini.',
            ], 403);
        }

        $penugasan->loadMissing('laporanPerjadin');
        $etag = $this->computeLaporanEtag($penugasan->laporanPerjadin, $penugasan);
        $ifNoneMatch = trim((string) ($request->header('If-None-Match') ?? ''));
        if ($ifNoneMatch !== '' && trim($ifNoneMatch, '"') === trim($etag, '"')) {
            return response()->json(null, 304)->header('ETag', $etag);
        }

        $serialized = $this->laporanService->serialize($penugasan, true, $request->boolean('workdays_only', false));
        $data = $this->decorateSerializedForPwa($serialized, $user, $penugasan);
        $data['version_etag'] = $etag;

        return response()->json([
            'success' => true,
            'data' => $data,
        ])->header('ETag', $etag);
    }

    public function checkLaporan(Request $request, int $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $penugasan = $this->findPenugasan($id);

        if (! $penugasan) {
            return response()->json([
                'success' => false,
                'message' => "Penugasan #{$id} tidak ditemukan.",
            ], 404);
        }

        if (! LaporanPerjadinService::canEditTenggat($user, $penugasan)) {
            return response()->json([
                'success' => false,
                'message' => 'Forbidden: Anda tidak berhak memeriksa/mengubah laporan penugasan ini.',
            ], 403);
        }

        $payload = $this->extractNormalizedLaporanInput($request);
        $result = $this->laporanService->check($penugasan, $payload);

        return response()->json([
            'success' => $result['eligible'],
            'data' => $result,
        ], $result['eligible'] ? 200 : 422);
    }

    public function upsertLaporan(Request $request, int $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $penugasan = $this->findPenugasan($id);

        if (! $penugasan) {
            return response()->json([
                'success' => false,
                'message' => "Penugasan #{$id} tidak ditemukan.",
            ], 404);
        }

        if (! LaporanPerjadinService::canEditTenggat($user, $penugasan)) {
            return response()->json([
                'success' => false,
                'message' => 'Forbidden: Anda tidak berhak memperbarui laporan penugasan ini.',
            ], 403);
        }

        $idempotencyKey = $request->header('Idempotency-Key') ?? $request->header('X-Idempotency-Key');
        if ($idempotencyKey) {
            $cacheKey = "idempotency_pwa_laporan_{$user->id}_{$id}_{$idempotencyKey}";
            $cached = Cache::get($cacheKey);
            if ($cached) {
                $replayRes = response()->json($cached, 200)->header('X-Idempotency-Replayed', 'true');
                if (! empty($cached['data']['version_etag'])) {
                    $replayRes->header('ETag', (string) $cached['data']['version_etag']);
                }

                return $replayRes;
            }
        }

        $penugasan->loadMissing('laporanPerjadin');
        $currentEtag = $this->computeLaporanEtag($penugasan->laporanPerjadin, $penugasan);
        $ifMatch = trim((string) ($request->header('If-Match') ?? ''));
        if ($ifMatch !== '' && $ifMatch !== '*' && trim($ifMatch, '"') !== trim($currentEtag, '"')) {
            $serverSerialized = $this->decorateSerializedForPwa(
                $this->laporanService->serialize($penugasan, false),
                $user,
                $penugasan
            );
            $serverSerialized['version_etag'] = $currentEtag;

            return response()->json([
                'success' => false,
                'code' => 'PRECONDITION_FAILED',
                'message' => 'Laporan telah diperbarui dari perangkat lain. Silakan muat ulang atau gabungkan perubahan.',
                'current_etag' => $currentEtag,
                'current_updated_at' => $penugasan->laporanPerjadin?->updated_at?->toIso8601String(),
                'server_data' => $serverSerialized,
            ], 412)->header('ETag', $currentEtag);
        }

        if ($request->hasFile('sptjm_file') || $request->hasFile('foto_files') || $request->hasFile('foto')) {
            $request->validate([
                'sptjm_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
                'foto_files.*' => ['nullable', 'image', 'max:10240'],
                'foto.*' => ['nullable', 'image', 'max:10240'],
            ]);
        }

        $payload = $this->extractNormalizedLaporanInput($request);
        $checkResult = $this->laporanService->check($penugasan, $payload);
        if (! $checkResult['eligible']) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi payload laporan perjadin gagal.',
                'errors' => $checkResult['errors'],
                'remediation_hint' => $checkResult['remediation_hint'],
            ], 422);
        }

        $isCreate = $penugasan->laporanPerjadin === null;
        $stateBefore = $penugasan->laporanPerjadin?->getAttributes();
        $uploadedFiles = $this->extractUploadedLaporanPhotos($request);
        $sptjmFile = $request->file('sptjm_file') instanceof UploadedFile ? $request->file('sptjm_file') : null;

        $result = $this->laporanService->upsert($penugasan, $payload, $uploadedFiles, false, $sptjmFile);

        /** @var LaporanPerjadin $laporan */
        $laporan = $result['laporan'];
        $statusCode = $isCreate ? 201 : 200;

        $auditLog = ApiAuditService::record(
            $request,
            $isCreate ? 'PWA_CREATE_LAPORAN_PERJADIN' : 'PWA_UPDATE_LAPORAN_PERJADIN',
            LaporanPerjadin::class,
            $laporan->id,
            $stateBefore,
            $laporan->getAttributes(),
            $statusCode,
            true
        );

        $newEtag = $this->computeLaporanEtag($laporan, $penugasan);
        $decorated = $this->decorateSerializedForPwa($result['serialized'], $user, $penugasan);
        $decorated['version_etag'] = $newEtag;

        $responsePayload = [
            'success' => true,
            'message' => $isCreate
                ? "Laporan perjadin penugasan #{$id} berhasil dibuat."
                : "Laporan perjadin penugasan #{$id} berhasil diperbarui.",
            'audit_log_id' => $auditLog->id,
            'ai_used' => $result['ai_used'],
            'ai_error' => $result['ai_error'],
            'clarification_required' => $result['clarification_required'] ?? false,
            'clarification' => $result['clarification'] ?? null,
            'data' => $decorated,
        ];

        if ($idempotencyKey) {
            Cache::put("idempotency_pwa_laporan_{$user->id}_{$id}_{$idempotencyKey}", $responsePayload, now()->addHours(24));
        }

        return response()->json($responsePayload, $statusCode)->header('ETag', $newEtag);
    }

    protected function computeLaporanEtag(?LaporanPerjadin $laporan, Penugasan $penugasan): string
    {
        if ($laporan === null) {
            return "\"lp-{$penugasan->id}-none\"";
        }

        $fingerprint = substr(sha1((string) json_encode([
            $laporan->tanggal_laporan?->toDateString(),
            $laporan->isi_kegiatan,
            $laporan->hasil_kegiatan,
            $laporan->foto_dokumentasi,
            $laporan->status_dispensasi,
            $laporan->sptjm_file_path,
        ])), 0, 12);

        return "\"lp-{$penugasan->id}-{$laporan->id}-{$fingerprint}\"";
    }

    public function uploadPhoto(Request $request, int $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $penugasan = $this->findPenugasan($id);

        if (! $penugasan) {
            return response()->json([
                'success' => false,
                'message' => "Penugasan #{$id} tidak ditemukan.",
            ], 404);
        }

        if (! LaporanPerjadinService::canEditTenggat($user, $penugasan)) {
            return response()->json([
                'success' => false,
                'message' => 'Forbidden: Anda tidak berhak mengunggah foto untuk penugasan ini.',
            ], 403);
        }

        $validated = $request->validate([
            'foto' => ['required', 'image', 'max:10240'],
            'taken_at' => ['nullable', 'date'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'koordinat' => ['nullable', 'string', 'max:100'],
            'lokasi_label' => ['nullable', 'string', 'max:255'],
            'tanggal' => ['nullable', 'date'],
            'catatan' => ['nullable', 'string', 'max:2000'],
        ]);

        /** @var UploadedFile $file */
        $file = $request->file('foto');
        $res = $this->laporanService->attachFieldPhoto($penugasan, $file, $validated);

        return response()->json([
            'success' => true,
            'message' => 'Foto dokumentasi lapangan berhasil diunggah.',
            'photo' => $res['photo'],
            'data' => $this->decorateSerializedForPwa($res['serialized'], $user, $penugasan),
        ], 201);
    }

    public function deletePhoto(Request $request, int $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $penugasan = $this->findPenugasan($id);

        if (! $penugasan) {
            return response()->json([
                'success' => false,
                'message' => "Penugasan #{$id} tidak ditemukan.",
            ], 404);
        }

        if (! LaporanPerjadinService::canEditTenggat($user, $penugasan)) {
            return response()->json([
                'success' => false,
                'message' => 'Forbidden: Anda tidak berhak menghapus foto untuk penugasan ini.',
            ], 403);
        }

        $validated = $request->validate([
            'path' => ['required', 'string', 'max:500'],
        ]);

        $serialized = $this->laporanService->deleteFieldPhoto($penugasan, (string) $validated['path']);
        if ($serialized === null) {
            return response()->json([
                'success' => false,
                'message' => 'Foto dokumentasi tidak ditemukan pada laporan penugasan ini.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Foto dokumentasi berhasil dihapus.',
            'data' => $this->decorateSerializedForPwa($serialized, $user, $penugasan),
        ]);
    }

    public function saveSptjm(Request $request, int $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $penugasan = $this->findPenugasan($id);

        if (! $penugasan) {
            return response()->json([
                'success' => false,
                'message' => "Penugasan #{$id} tidak ditemukan.",
            ], 404);
        }

        if (! LaporanPerjadinService::canEditTenggat($user, $penugasan)) {
            return response()->json([
                'success' => false,
                'message' => 'Forbidden: Anda tidak berhak memperbarui SPTJM penugasan ini.',
            ], 403);
        }

        $validated = $request->validate([
            'alasan_keterlambatan' => ['nullable', 'string', 'max:2000'],
            'sptjm_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ]);

        $sptjmFile = $request->file('sptjm_file') instanceof UploadedFile ? $request->file('sptjm_file') : null;
        $this->laporanService->saveSptjm($penugasan, $validated['alasan_keterlambatan'] ?? null, $sptjmFile);

        $serialized = $this->laporanService->serialize($penugasan->fresh(['laporanPerjadin']) ?? $penugasan, false);

        return response()->json([
            'success' => true,
            'message' => 'Data SPTJM keterlambatan berhasil disimpan.',
            'data' => $this->decorateSerializedForPwa($serialized, $user, $penugasan),
        ]);
    }

    public function submitPencairan(Request $request, int $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $penugasan = $this->findPenugasan($id);

        if (! $penugasan) {
            return response()->json([
                'success' => false,
                'message' => "Penugasan #{$id} tidak ditemukan.",
            ], 404);
        }

        if (! LaporanPerjadinService::canEditTenggat($user, $penugasan)) {
            return response()->json([
                'success' => false,
                'message' => 'Forbidden: Anda tidak berhak mengajukan pencairan penugasan ini.',
            ], 403);
        }

        $validated = $request->validate([
            'alasan_keterlambatan' => ['nullable', 'string', 'max:2000'],
            'sptjm_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ]);

        $stateBefore = $penugasan->laporanPerjadin?->getAttributes();
        $sptjmFile = $request->file('sptjm_file') instanceof UploadedFile ? $request->file('sptjm_file') : null;
        $laporan = $this->laporanService->submitPencairan(
            $penugasan,
            $validated['alasan_keterlambatan'] ?? null,
            $sptjmFile
        );

        ApiAuditService::record(
            $request,
            'PWA_SUBMIT_PENCAIRAN',
            LaporanPerjadin::class,
            $laporan->id,
            $stateBefore,
            $laporan->getAttributes(),
            200,
            true
        );

        $serialized = $this->laporanService->serialize($penugasan->fresh(['laporanPerjadin']) ?? $penugasan, false);

        return response()->json([
            'success' => true,
            'message' => $laporan->is_terlambat
                ? 'Pengajuan pencairan tercatat (menunggu dispensasi PPK).'
                : 'Pengajuan pencairan berhasil dicatat.',
            'data' => $this->decorateSerializedForPwa($serialized, $user, $penugasan),
        ]);
    }

    public function decideDispensasi(Request $request, int $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $penugasan = $this->findPenugasan($id);

        if (! $penugasan) {
            return response()->json([
                'success' => false,
                'message' => "Penugasan #{$id} tidak ditemukan.",
            ], 404);
        }

        if (! LaporanPerjadinService::canApproveDispensasi($user, $penugasan)) {
            return response()->json([
                'success' => false,
                'message' => 'Forbidden: Hanya PPK atau Super Admin yang berhak memutuskan dispensasi.',
            ], 403);
        }

        if (! $penugasan->laporanPerjadin) {
            return response()->json([
                'success' => false,
                'message' => "Penugasan #{$id} belum memiliki laporan perjadin.",
            ], 404);
        }

        $validated = $request->validate([
            'decision' => ['required', 'in:'.LaporanPerjadin::DISPENSASI_DISETUJUI.','.LaporanPerjadin::DISPENSASI_DITOLAK],
        ]);

        $stateBefore = $penugasan->laporanPerjadin->getAttributes();
        $laporan = $this->laporanService->decideDispensasi($penugasan, (string) $validated['decision']);

        ApiAuditService::record(
            $request,
            'PWA_DECIDE_DISPENSASI',
            LaporanPerjadin::class,
            $laporan->id,
            $stateBefore,
            $laporan->getAttributes(),
            200,
            true
        );

        $serialized = $this->laporanService->serialize($penugasan->fresh(['laporanPerjadin']) ?? $penugasan, false);

        return response()->json([
            'success' => true,
            'message' => 'Keputusan dispensasi PPK berhasil disimpan.',
            'data' => $this->decorateSerializedForPwa($serialized, $user, $penugasan),
        ]);
    }

    public function indexDispensasi(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (! LaporanPerjadinService::canApproveDispensasi($user, null)) {
            return response()->json([
                'success' => false,
                'message' => 'Forbidden: Hanya PPK atau Super Admin yang dapat melihat antrean dispensasi.',
            ], 403);
        }

        $status = (string) $request->query('status', LaporanPerjadin::DISPENSASI_MENUNGGU_PPK);
        if (! in_array($status, [
            LaporanPerjadin::DISPENSASI_MENUNGGU_PPK,
            LaporanPerjadin::DISPENSASI_DISETUJUI,
            LaporanPerjadin::DISPENSASI_DITOLAK,
        ], true)) {
            $status = LaporanPerjadin::DISPENSASI_MENUNGGU_PPK;
        }

        $fiscalService = app(FiscalYearScopeService::class);
        $filter = $fiscalService->resolveFilter($request);

        $perPage = min(max((int) $request->query('per_page', 20), 1), 100);
        $dispQuery = Penugasan::query()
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
            ->withCount('satuGrupPengajuan')
            ->whereHas('laporanPerjadin', fn (Builder $q) => $q->where('status_dispensasi', $status));

        $fiscalService->applyPenugasanYearScope($dispQuery, $filter['tahun']);
        $paginator = $dispQuery->orderByDesc('id')->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => PwaPenugasanResource::collection($paginator->items())->resolve($request),
            'meta' => $fiscalService->buildMeta($filter, $user, [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ]),
        ]);
    }

    protected function findPenugasan(int $id): ?Penugasan
    {
        return Penugasan::with([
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
        ])->withCount('satuGrupPengajuan')->find($id);
    }

    /**
     * @param  array<string, mixed>  $serialized
     * @return array<string, mixed>
     */
    protected function decorateSerializedForPwa(array $serialized, User $user, Penugasan $penugasan): array
    {
        if (isset($serialized['dokumen']) && is_array($serialized['dokumen'])) {
            $serialized['dokumen']['url_api'] = url("/api/pwa/penugasan/{$penugasan->id}/laporan-perjadin");
            $serialized['dokumen']['url_check'] = url("/api/pwa/penugasan/{$penugasan->id}/laporan-perjadin/check");
        }

        $serialized['permissions'] = [
            'can_edit_laporan' => LaporanPerjadinService::canEditTenggat($user, $penugasan),
            'can_approve_dispensasi' => LaporanPerjadinService::canApproveDispensasi($user, $penugasan),
        ];

        return $serialized;
    }
}
