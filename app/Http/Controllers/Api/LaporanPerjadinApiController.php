<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\ExtractsLaporanPerjadinInput;
use App\Http\Controllers\Controller;
use App\Models\LaporanPerjadin;
use App\Models\Penugasan;
use App\Services\ApiAuditService;
use App\Services\LaporanPerjadinService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

class LaporanPerjadinApiController extends Controller
{
    use ExtractsLaporanPerjadinInput;

    public function __construct(
        protected LaporanPerjadinService $service
    ) {}

    /**
     * Ambil detail laporan perjadin beserta konteks penugasan, preset rute, dan template siap pakai.
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $penugasan = Penugasan::with([
            'pegawai',
            'mitra',
            'kegiatan',
            'suratTugas',
            'suratPerjadin',
            'tujuanSuratTugas',
            'riwayatPengajuan',
            'laporanPerjadin',
        ])->find($id);

        if (! $penugasan) {
            return response()->json([
                'success' => false,
                'message' => "Penugasan dengan ID #{$id} tidak ditemukan.",
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $this->service->serialize($penugasan, true, $request->boolean('workdays_only', false)),
        ]);
    }

    /**
     * Dry-run validasi payload laporan perjadin tanpa menulis ke database atau disk.
     */
    public function check(Request $request, int $id): JsonResponse
    {
        $penugasan = Penugasan::find($id);
        if (! $penugasan) {
            return response()->json([
                'success' => false,
                'message' => "Penugasan dengan ID #{$id} tidak ditemukan.",
            ], 404);
        }

        $payload = $this->extractNormalizedLaporanInput($request);
        $result = $this->service->check($penugasan, $payload);

        return response()->json([
            'success' => $result['eligible'],
            'data' => $result,
        ], $result['eligible'] ? 200 : 422);
    }

    /**
     * Buat atau perbarui laporan perjadin (mendukung JSON, multipart foto, base64, AI polish, & Idempotency-Key).
     */
    public function upsert(Request $request, int $id): JsonResponse
    {
        $idempotencyKey = $request->header('Idempotency-Key') ?? $request->header('X-Idempotency-Key');
        if ($idempotencyKey) {
            $cacheKey = "idempotency_laporan_perjadin_{$id}_{$idempotencyKey}";
            $cached = Cache::get($cacheKey);
            if ($cached) {
                return response()->json($cached, 200);
            }
        }

        $penugasan = Penugasan::with('laporanPerjadin')->find($id);
        if (! $penugasan) {
            return response()->json([
                'success' => false,
                'message' => "Penugasan dengan ID #{$id} tidak ditemukan.",
            ], 404);
        }

        if ($request->hasFile('sptjm_file')) {
            $request->validate([
                'sptjm_file' => ['file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            ]);
        }

        $payload = $this->extractNormalizedLaporanInput($request);
        $checkResult = $this->service->check($penugasan, $payload);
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

        try {
            $result = $this->service->upsert($penugasan, $payload, $uploadedFiles, false, $sptjmFile);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi lampiran/data laporan perjadin gagal.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal menyimpan laporan perjadin: '.$e->getMessage(),
            ], 500);
        }

        /** @var LaporanPerjadin $laporan */
        $laporan = $result['laporan'];
        $statusCode = $isCreate ? 201 : 200;

        $auditLog = ApiAuditService::record(
            $request,
            $isCreate ? 'CREATE_LAPORAN_PERJADIN' : 'UPDATE_LAPORAN_PERJADIN',
            LaporanPerjadin::class,
            $laporan->id,
            $stateBefore,
            $laporan->getAttributes(),
            $statusCode,
            true
        );

        $responsePayload = [
            'success' => true,
            'message' => $isCreate
                ? "Laporan perjadin untuk penugasan #{$id} berhasil dibuat."
                : "Laporan perjadin untuk penugasan #{$id} berhasil diperbarui.",
            'audit_log_id' => $auditLog->id,
            'ai_used' => $result['ai_used'],
            'ai_error' => $result['ai_error'],
            'clarification_required' => $result['clarification_required'] ?? false,
            'clarification' => $result['clarification'] ?? null,
            'data' => $result['serialized'],
        ];

        if ($idempotencyKey) {
            Cache::put("idempotency_laporan_perjadin_{$id}_{$idempotencyKey}", $responsePayload, now()->addHours(24));
        }

        return response()->json($responsePayload, $statusCode);
    }

    /**
     * Hapus laporan perjadin dari penugasan (dapat di-rollback via Audit Log API).
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $penugasan = Penugasan::with('laporanPerjadin')->find($id);
        if (! $penugasan) {
            return response()->json([
                'success' => false,
                'message' => "Penugasan dengan ID #{$id} tidak ditemukan.",
            ], 404);
        }

        if (! $penugasan->laporanPerjadin) {
            return response()->json([
                'success' => false,
                'message' => "Penugasan #{$id} belum memiliki laporan perjadin.",
            ], 404);
        }

        $laporanId = $penugasan->laporanPerjadin->id;
        $stateBefore = $this->service->delete($penugasan);

        $auditLog = ApiAuditService::record(
            $request,
            'DELETE_LAPORAN_PERJADIN',
            LaporanPerjadin::class,
            $laporanId,
            $stateBefore,
            null,
            200,
            true
        );

        return response()->json([
            'success' => true,
            'message' => "Laporan perjadin #{$laporanId} pada penugasan #{$id} berhasil dihapus.",
            'audit_log_id' => $auditLog->id,
        ]);
    }
}
