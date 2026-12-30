<?php

namespace App\Http\Controllers\Api\Pwa;

use App\Http\Controllers\Controller;
use App\Models\PwaTelemetryEvent;
use App\Services\PwaTelemetryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PwaTelemetryController extends Controller
{
    public function __construct(
        protected PwaTelemetryService $telemetryService
    ) {}

    /**
     * Batch ingest event telemetri PWA secara idempoten (maks 100 event/request).
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'events' => ['required', 'array', 'min:1', 'max:100'],
            'events.*.client_event_id' => ['required', 'uuid'],
            'events.*.session_id' => ['required', 'string', 'max:64'],
            'events.*.event_type' => ['required', 'string', Rule::in(PwaTelemetryEvent::ALLOWED_TYPES)],
            'events.*.event_name' => ['required', 'string', 'max:100'],
            'events.*.screen_name' => ['nullable', 'string', 'max:120'],
            'events.*.prev_screen' => ['nullable', 'string', 'max:120'],
            'events.*.duration_ms' => ['nullable', 'integer', 'min:0', 'max:86400000'],
            'events.*.display_mode' => ['nullable', 'string', Rule::in(['standalone', 'browser', 'twa', 'other'])],
            'events.*.theme' => ['nullable', 'string', Rule::in(['dark', 'light'])],
            'events.*.platform' => ['nullable', 'string', 'max:24'],
            'events.*.app_version' => ['nullable', 'string', 'max:32'],
            'events.*.viewport_w' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'events.*.network_type' => ['nullable', 'string', 'max:24'],
            'events.*.properties' => ['nullable', 'array'],
            'events.*.occurred_at' => ['nullable', 'date'],
        ]);

        $stats = $this->telemetryService->ingestBatch($request->user(), $validated['events']);

        return response()->json([
            'success' => true,
            'data' => $stats,
        ], 202);
    }

    /**
     * Ringkasan analitik penggunaan PWA (hanya super_admin / operator_umum).
     */
    public function summary(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user || ! $user->hasRole(['super_admin', 'operator_umum'])) {
            abort(403, 'Akses ringkasan telemetri dibatasi untuk pengelola.');
        }

        $days = (int) $request->query('days', 7);

        return response()->json([
            'success' => true,
            'data' => $this->telemetryService->summarize($days),
        ]);
    }
}
