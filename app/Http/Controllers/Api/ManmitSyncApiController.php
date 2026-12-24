<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use App\Models\ManmitKegiatan;
use App\Services\ApiAuditService;
use App\Services\ManmitSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ManmitSyncApiController extends Controller
{
    public function __construct(
        protected ManmitSyncService $syncService
    ) {}

    public function status(): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => $this->syncService->getStatusSummary(),
        ]);
    }

    public function preview(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'satker_kode' => ['nullable', 'string', 'max:16'],
            'extension_version' => ['nullable', 'string', 'max:32'],
            'options' => ['nullable', 'array'],
            'options.create_new_kegiatan_manmit' => ['nullable', 'boolean'],
            'options.split_by_stage' => ['nullable', 'boolean'],
            'kegiatans' => ['nullable', 'array'],
            'pesertas' => ['nullable', 'array'],
        ]);

        /** @var ApiKey|null $apiKey */
        $apiKey = $request->attributes->get('api_key');

        $result = $this->syncService->process($validated, 'preview', auth()->user(), $apiKey);

        return response()->json([
            'status' => 'success',
            'data' => $result,
        ]);
    }

    public function sync(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'satker_kode' => ['nullable', 'string', 'max:16'],
            'extension_version' => ['nullable', 'string', 'max:32'],
            'options' => ['nullable', 'array'],
            'options.create_new_kegiatan_manmit' => ['nullable', 'boolean'],
            'options.split_by_stage' => ['nullable', 'boolean'],
            'kegiatans' => ['nullable', 'array'],
            'pesertas' => ['nullable', 'array'],
        ]);

        /** @var ApiKey|null $apiKey */
        $apiKey = $request->attributes->get('api_key');

        $result = $this->syncService->process($validated, 'sync', auth()->user(), $apiKey);

        ApiAuditService::record(
            $request,
            'MANMIT_SYNC',
            'ManmitSyncRun',
            $result['sync_run_id'] ?? null,
            null,
            $result['stats'] ?? null,
            200,
            false
        );

        return response()->json([
            'status' => 'success',
            'data' => $result,
        ]);
    }

    public function pesertaStatus(int $id): JsonResponse
    {
        $mk = ManmitKegiatan::findOrFail($id);

        return response()->json([
            'status' => 'success',
            'data' => $this->syncService->getPesertaAllocationReport($mk),
        ]);
    }
}
