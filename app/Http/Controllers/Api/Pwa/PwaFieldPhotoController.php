<?php

namespace App\Http\Controllers\Api\Pwa;

use App\Http\Controllers\Controller;
use App\Models\FieldPhoto;
use App\Models\Penugasan;
use App\Models\User;
use App\Services\FieldPhotoService;
use App\Services\FiscalYearScopeService;
use App\Services\LaporanPerjadinService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PwaFieldPhotoController extends Controller
{
    public function __construct(
        protected FieldPhotoService $service
    ) {}

    /**
     * Daftar foto lapangan milik user (inbox S3 bucket dokterv).
     */
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $fiscalService = app(FiscalYearScopeService::class);
        $filter = $fiscalService->resolveFilter($request);
        $activeYear = $filter['active_year'];
        $startOfActiveYear = Carbon::create($activeYear, 1, 1, 0, 0, 0)->toDateTimeString();

        $query = FieldPhoto::query()->ownedBy($user);

        $status = $request->filled('status') ? strtoupper(trim((string) $request->input('status'))) : null;
        if ($status === FieldPhoto::STATUS_ARCHIVED) {
            // Arsip dinamis: foto berstatus ARCHIVED atau foto tahun sebelumnya (non-destruktif)
            $query->where(function ($aq) use ($startOfActiveYear): void {
                $aq->where('status', FieldPhoto::STATUS_ARCHIVED)
                    ->orWhere('effective_taken_at', '<', $startOfActiveYear);
            });
            if ($request->filled('tahun')) {
                $fiscalService->applyFieldPhotoYearScope($query, (int) $request->query('tahun'));
            }
        } else {
            if ($status !== null && in_array($status, [FieldPhoto::STATUS_UNLINKED, FieldPhoto::STATUS_LINKED], true)) {
                $query->where('status', $status);
            }
            if (! $filter['include_archived']) {
                $fiscalService->applyFieldPhotoYearScope($query, $filter['tahun']);
            }
        }

        if ($request->filled('updated_since')) {
            try {
                $since = Carbon::parse((string) $request->input('updated_since'));
                $query->where('updated_at', '>=', $since);
            } catch (\Throwable) {
                return response()->json([
                    'success' => false,
                    'message' => 'Format updated_since tidak valid. Gunakan format ISO-8601.',
                ], 422);
            }
        }

        if ($request->filled('suggested_for_penugasan_id')) {
            $targetPenugasan = Penugasan::find((int) $request->input('suggested_for_penugasan_id'));
            if ($targetPenugasan && $targetPenugasan->tgl_mulai_tugas) {
                $start = Carbon::parse($targetPenugasan->tgl_mulai_tugas)->startOfDay();
                $end = Carbon::parse($targetPenugasan->tgl_akhir_tugas ?: $targetPenugasan->tgl_mulai_tugas)->endOfDay();
                $query->orderByRaw(
                    'CASE WHEN effective_taken_at BETWEEN ? AND ? THEN 0 ELSE 1 END ASC',
                    [$start->toDateTimeString(), $end->toDateTimeString()]
                );
            }
        }

        if ($request->filled('q')) {
            $term = trim((string) $request->input('q'));
            if ($term !== '') {
                $like = '%'.strtolower($term).'%';
                $query->where(function ($sq) use ($like): void {
                    $sq->whereRaw('LOWER(COALESCE(alamat_terdeteksi, \'\')) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(COALESCE(catatan, \'\')) LIKE ?', [$like]);
                });
            }
        }

        $query->orderByDesc('effective_taken_at')->orderByDesc('id');

        $perPage = min(max((int) $request->input('per_page', 30), 1), 100);
        $paginated = $query->paginate($perPage);
        $candidateYear = $status === FieldPhoto::STATUS_ARCHIVED
            ? ($request->filled('tahun') ? (int) $request->query('tahun') : null)
            : $filter['tahun'];
        $candidates = $this->service->loadCandidatePenugasansForUser($user, $candidateYear);

        $items = collect($paginated->items())
            ->map(fn (FieldPhoto $photo): array => $this->service->serialize($photo, $candidates))
            ->values();

        return response()->json([
            'success' => true,
            'data' => $items,
            'meta' => $fiscalService->buildMeta($filter, $user, [
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'per_page' => $paginated->perPage(),
                'total' => $paginated->total(),
            ]),
        ]);
    }

    /**
     * Unggah foto lapangan bebas-ST ke S3/disk terkonfigurasi (idempoten via client_uuid).
     */
    public function store(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'foto' => ['required', 'image', 'max:10240'],
            'client_uuid' => ['required', 'uuid'],
            'captured_at' => ['nullable', 'date'],
            'device_latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'device_longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'accuracy_m' => ['nullable', 'numeric', 'min:0'],
            'effective_taken_at' => ['required', 'date'],
            'effective_latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'effective_longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'coord_source' => ['required', Rule::in([
                FieldPhoto::SOURCE_GPS_DEVICE,
                FieldPhoto::SOURCE_EXIF,
                FieldPhoto::SOURCE_MANUAL_ADJUSTED,
            ])],
            'time_source' => ['required', Rule::in([
                FieldPhoto::SOURCE_DEVICE_CLOCK,
                FieldPhoto::SOURCE_EXIF,
                FieldPhoto::SOURCE_MANUAL_ADJUSTED,
            ])],
            'is_manual_override' => ['nullable', 'boolean'],
            'alamat_terdeteksi' => ['nullable', 'string', 'max:255'],
            'catatan' => ['nullable', 'string', 'max:2000'],
        ]);

        /** @var UploadedFile $file */
        $file = $request->file('foto');

        try {
            $result = $this->service->store($user, $file, $validated);
        } catch (\DomainException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 409);
        }

        $candidates = $this->service->loadCandidatePenugasansForUser($user);

        return response()->json([
            'success' => true,
            'message' => $result['created']
                ? 'Foto lapangan berhasil disimpan.'
                : 'Foto dengan client_uuid tersebut sudah tersimpan (idempoten).',
            'data' => $this->service->serialize($result['photo'], $candidates),
        ], $result['created'] ? 201 : 200);
    }

    /**
     * Perbarui koordinat/waktu efektif atau catatan foto (provenance asal tetap immutable).
     */
    public function update(Request $request, int $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $photo = FieldPhoto::find($id);

        if (! $photo) {
            return response()->json(['success' => false, 'message' => "Foto lapangan #{$id} tidak ditemukan."], 404);
        }
        if (! $this->service->isOwnedBy($photo, $user)) {
            return response()->json(['success' => false, 'message' => 'Forbidden: Anda tidak berhak mengubah foto ini.'], 403);
        }

        $validated = $request->validate([
            'effective_taken_at' => ['nullable', 'date'],
            'effective_latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'effective_longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'coord_source' => ['nullable', Rule::in([
                FieldPhoto::SOURCE_GPS_DEVICE,
                FieldPhoto::SOURCE_EXIF,
                FieldPhoto::SOURCE_MANUAL_ADJUSTED,
            ])],
            'time_source' => ['nullable', Rule::in([
                FieldPhoto::SOURCE_DEVICE_CLOCK,
                FieldPhoto::SOURCE_EXIF,
                FieldPhoto::SOURCE_MANUAL_ADJUSTED,
            ])],
            'is_manual_override' => ['nullable', 'boolean'],
            'alamat_terdeteksi' => ['nullable', 'string', 'max:255'],
            'catatan' => ['nullable', 'string', 'max:2000'],
        ]);

        $updated = $this->service->updateMetadata($photo, $validated);
        $candidates = $this->service->loadCandidatePenugasansForUser($user);

        return response()->json([
            'success' => true,
            'message' => 'Metadata foto berhasil diperbarui.',
            'data' => $this->service->serialize($updated, $candidates),
        ]);
    }

    /**
     * Hubungkan satu foto lapangan ke Penugasan / laporan perjadin.
     */
    public function link(Request $request, int $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $photo = FieldPhoto::find($id);

        if (! $photo) {
            return response()->json(['success' => false, 'message' => "Foto lapangan #{$id} tidak ditemukan."], 404);
        }
        if (! $this->service->isOwnedBy($photo, $user)) {
            return response()->json(['success' => false, 'message' => 'Forbidden: Anda tidak berhak menautkan foto ini.'], 403);
        }

        $validated = $request->validate([
            'penugasan_id' => ['required', 'integer', 'exists:penugasans,id'],
            'tanggal' => ['nullable', 'date'],
        ]);

        $penugasan = Penugasan::find((int) $validated['penugasan_id']);
        if (! $penugasan || ! LaporanPerjadinService::canEditTenggat($user, $penugasan)) {
            return response()->json([
                'success' => false,
                'message' => 'Forbidden: Anda tidak berhak melampirkan foto pada penugasan ini.',
            ], 403);
        }

        $linked = $this->service->link($photo, $penugasan, $validated['tanggal'] ?? null);

        return response()->json([
            'success' => true,
            'message' => "Foto lapangan #{$photo->id} berhasil dihubungkan ke penugasan #{$penugasan->id}.",
            'data' => $this->service->serialize($linked),
        ]);
    }

    /**
     * Hubungkan banyak foto sekaligus ke satu Penugasan dalam 1 transaksi atomik.
     */
    public function linkBatch(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'penugasan_id' => ['required', 'integer', 'exists:penugasans,id'],
            'photo_ids' => ['required', 'array', 'min:1', 'max:50'],
            'photo_ids.*' => ['integer', 'distinct'],
            'tanggal' => ['nullable', 'date'],
        ]);

        $penugasan = Penugasan::find((int) $validated['penugasan_id']);
        if (! $penugasan || ! LaporanPerjadinService::canEditTenggat($user, $penugasan)) {
            return response()->json([
                'success' => false,
                'message' => 'Forbidden: Anda tidak berhak melampirkan foto pada penugasan ini.',
            ], 403);
        }

        $photos = FieldPhoto::whereIn('id', $validated['photo_ids'])->get();
        if ($photos->count() !== count($validated['photo_ids'])) {
            return response()->json([
                'success' => false,
                'message' => 'Sebagian foto lapangan tidak ditemukan.',
            ], 404);
        }

        foreach ($photos as $photo) {
            if (! $this->service->isOwnedBy($photo, $user)) {
                return response()->json([
                    'success' => false,
                    'message' => "Forbidden: Foto #{$photo->id} bukan milik Anda.",
                ], 403);
            }
        }

        $linked = $this->service->linkBatch($photos, $penugasan, $validated['tanggal'] ?? null);

        return response()->json([
            'success' => true,
            'message' => "{$linked->count()} foto berhasil dihubungkan ke penugasan #{$penugasan->id}.",
            'data' => $linked->map(fn (FieldPhoto $p): array => $this->service->serialize($p))->values(),
        ]);
    }

    /**
     * Lepas foto dari Surat Tugas kembali ke inbox UNLINKED.
     */
    public function unlink(Request $request, int $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $photo = FieldPhoto::find($id);

        if (! $photo) {
            return response()->json(['success' => false, 'message' => "Foto lapangan #{$id} tidak ditemukan."], 404);
        }
        if (! $this->service->isOwnedBy($photo, $user)) {
            return response()->json(['success' => false, 'message' => 'Forbidden: Anda tidak berhak melepas foto ini.'], 403);
        }

        $unlinked = $this->service->unlink($photo);

        return response()->json([
            'success' => true,
            'message' => "Foto lapangan #{$photo->id} dikembalikan ke inbox belum terkait.",
            'data' => $this->service->serialize($unlinked),
        ]);
    }

    /**
     * Hapus beberapa foto sekaligus milik user aktif (maks 100 foto per request).
     */
    public function deleteBatch(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'photo_ids' => ['required', 'array', 'min:1', 'max:100'],
            'photo_ids.*' => ['integer', 'distinct'],
        ]);

        $photos = FieldPhoto::whereIn('id', $validated['photo_ids'])->get();
        if ($photos->isEmpty()) {
            return response()->json(['success' => false, 'message' => 'Tidak ada foto ditemukan.'], 404);
        }

        foreach ($photos as $photo) {
            if (! $this->service->isOwnedBy($photo, $user)) {
                return response()->json([
                    'success' => false,
                    'message' => "Forbidden: Foto #{$photo->id} bukan milik Anda.",
                ], 403);
            }
        }

        $deletedCount = 0;
        foreach ($photos as $photo) {
            $this->service->delete($photo);
            $deletedCount++;
        }

        return response()->json([
            'success' => true,
            'message' => "{$deletedCount} foto lapangan berhasil dihapus.",
            'data' => ['deleted' => $deletedCount],
        ]);
    }

    /**
     * Hapus foto dari database, laporan (jika terkait), dan disk S3/publik.
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $photo = FieldPhoto::find($id);

        if (! $photo) {
            return response()->json(['success' => false, 'message' => "Foto lapangan #{$id} tidak ditemukan."], 404);
        }
        if (! $this->service->isOwnedBy($photo, $user)) {
            return response()->json(['success' => false, 'message' => 'Forbidden: Anda tidak berhak menghapus foto ini.'], 403);
        }

        $this->service->delete($photo);

        return response()->json([
            'success' => true,
            'message' => "Foto lapangan #{$id} berhasil dihapus.",
        ]);
    }

    /**
     * Proxy stream aman dengan signed URL untuk preview foto privat (mis. S3 internal s3-core:9000).
     */
    public function serveSignedPreview(Request $request, FieldPhoto $fieldPhoto): StreamedResponse
    {
        $disk = Storage::disk($fieldPhoto->storage_disk);
        if (! $disk->exists($fieldPhoto->storage_key)) {
            abort(404, 'Berkas foto tidak ditemukan.');
        }

        $mime = $fieldPhoto->mime_type ?: 'image/jpeg';

        return $disk->response($fieldPhoto->storage_key, basename($fieldPhoto->storage_key), [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}
