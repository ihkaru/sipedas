<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use App\Services\ApiAuditService;
use App\Services\BackofficePokSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BackofficePokSyncApiController extends Controller
{
    public function __construct(
        protected BackofficePokSyncService $syncService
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
            'extension_version' => ['nullable', 'string', 'max:32'],
            'meta' => ['required', 'array'],
            'meta.tahun' => ['required', 'integer', 'min:2020', 'max:2100'],
            'meta.satker_kode' => ['nullable', 'string', 'max:32'],
            'meta.satker_id' => ['nullable', 'string', 'max:32'],
            'meta.satker_nama' => ['nullable', 'string', 'max:255'],
            'meta.organisasi_kode' => ['nullable', 'string', 'max:32'],
            'meta.organisasi_nama' => ['nullable', 'string', 'max:255'],
            'meta.mode' => ['nullable', 'string', 'max:32'],
            'meta.judul' => ['nullable', 'string', 'max:255'],
            'meta.as_of_date' => ['nullable', 'string', 'max:32'],
            'meta.server_generated_at' => ['nullable', 'string', 'max:40'],
            'meta.nodes_count' => ['nullable', 'integer', 'min:0'],
            'items' => ['required', 'array'],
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
            'extension_version' => ['nullable', 'string', 'max:32'],
            'meta' => ['required', 'array'],
            'meta.tahun' => ['required', 'integer', 'min:2020', 'max:2100'],
            'meta.satker_kode' => ['nullable', 'string', 'max:32'],
            'meta.satker_id' => ['nullable', 'string', 'max:32'],
            'meta.satker_nama' => ['nullable', 'string', 'max:255'],
            'meta.organisasi_kode' => ['nullable', 'string', 'max:32'],
            'meta.organisasi_nama' => ['nullable', 'string', 'max:255'],
            'meta.mode' => ['nullable', 'string', 'max:32'],
            'meta.judul' => ['nullable', 'string', 'max:255'],
            'meta.as_of_date' => ['nullable', 'string', 'max:32'],
            'meta.server_generated_at' => ['nullable', 'string', 'max:40'],
            'meta.nodes_count' => ['nullable', 'integer', 'min:0'],
            'items' => ['required', 'array'],
        ]);

        /** @var ApiKey|null $apiKey */
        $apiKey = $request->attributes->get('api_key');
        $result = $this->syncService->process($validated, 'sync', auth()->user(), $apiKey);

        ApiAuditService::record(
            $request,
            'BACKOFFICE_POK_SYNC',
            'BackofficePokSnapshot',
            $result['snapshot_id'] ?? null,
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

    public function items(Request $request): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => $this->syncService->searchItems($request->all()),
        ]);
    }
}
