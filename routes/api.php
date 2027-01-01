<?php

use App\Http\Controllers\Api\AlokasiHonorApiController;
use App\Http\Controllers\Api\AuditLogApiController;
use App\Http\Controllers\Api\BackofficePokSyncApiController;
use App\Http\Controllers\Api\DokumenApiController;
use App\Http\Controllers\Api\HonorApiController;
use App\Http\Controllers\Api\KegiatanManmitApiController;
use App\Http\Controllers\Api\LaporanPerjadinApiController;
use App\Http\Controllers\Api\ManmitSyncApiController;
use App\Http\Controllers\Api\MicrositeController;
use App\Http\Controllers\Api\MitraApiController;
use App\Http\Controllers\Api\PegawaiApiController;
use App\Http\Controllers\Api\PenugasanApiController;
use App\Http\Controllers\Api\Pwa\PwaAlokasiTranslokController;
use App\Http\Controllers\Api\Pwa\PwaAuthController;
use App\Http\Controllers\Api\Pwa\PwaDashboardController;
use App\Http\Controllers\Api\Pwa\PwaFieldPhotoController;
use App\Http\Controllers\Api\Pwa\PwaJadwalTranslokController;
use App\Http\Controllers\Api\Pwa\PwaMasterController;
use App\Http\Controllers\Api\Pwa\PwaPenugasanController;
use App\Http\Controllers\Api\Pwa\PwaTelemetryController;
use App\Http\Controllers\Api\SkillApiController;
use Illuminate\Support\Facades\Route;

// Public routes
Route::get('/microsites/{slug}', [MicrositeController::class, 'show']);

// Agent Skill Specification endpoint (Bisa diakses publik atau dengan key)
Route::get('/v1/skill', [SkillApiController::class, 'show']);
Route::get('/v1/skill.md', [SkillApiController::class, 'show']);

// Protected REST API routes for Coding Agents & Integrations (Requires API Key)
Route::prefix('v1')->middleware('api.key')->group(function () {
    // 1. Discovery & Management Endpoints (Lookup Kegiatan, Honor, Mitra, Pegawai, Migration)
    Route::get('/kegiatan-manmit', [KegiatanManmitApiController::class, 'index']);
    Route::post('/kegiatan-manmit', [KegiatanManmitApiController::class, 'store']);
    Route::get('/kegiatan-manmit/{id}', [KegiatanManmitApiController::class, 'show']);
    Route::match(['put', 'patch', 'post'], '/kegiatan-manmit/{id}', [KegiatanManmitApiController::class, 'update']);
    Route::delete('/kegiatan-manmit/{id}', [KegiatanManmitApiController::class, 'destroy']);
    Route::post('/kegiatan-manmit/{id}/rename-id', [KegiatanManmitApiController::class, 'renameId']);

    Route::get('/honors', [HonorApiController::class, 'index']);
    Route::post('/honors', [HonorApiController::class, 'store']);
    Route::get('/honors/{id}', [HonorApiController::class, 'show']);
    Route::match(['put', 'patch', 'post'], '/honors/{id}', [HonorApiController::class, 'update']);
    Route::delete('/honors/{id}', [HonorApiController::class, 'destroy']);

    Route::get('/mitras', [MitraApiController::class, 'index']);
    Route::post('/mitras', [MitraApiController::class, 'store']);
    Route::get('/mitras/{id}', [MitraApiController::class, 'show']);
    Route::match(['put', 'patch', 'post'], '/mitras/{id}', [MitraApiController::class, 'update']);
    Route::delete('/mitras/{id}', [MitraApiController::class, 'destroy']);

    Route::get('/pegawais', [PegawaiApiController::class, 'index']);
    Route::post('/pegawais', [PegawaiApiController::class, 'store']);
    Route::get('/pegawais/{nip}', [PegawaiApiController::class, 'show']);
    Route::match(['put', 'patch', 'post'], '/pegawais/{nip}', [PegawaiApiController::class, 'update']);
    Route::delete('/pegawais/{nip}', [PegawaiApiController::class, 'destroy']);

    // 2. Alokasi Honor & Automatic SPK/BAST Trigger
    Route::post('/alokasi/check', [AlokasiHonorApiController::class, 'check']);
    Route::get('/alokasi', [AlokasiHonorApiController::class, 'index']);
    Route::post('/alokasi', [AlokasiHonorApiController::class, 'store']);
    Route::get('/alokasi/{id}', [AlokasiHonorApiController::class, 'show']);
    Route::match(['put', 'patch', 'post'], '/alokasi/{id}', [AlokasiHonorApiController::class, 'update']);
    Route::delete('/alokasi/{id}', [AlokasiHonorApiController::class, 'destroy']);

    // 3. Dokumen Kontrak & BAST Endpoints
    Route::get('/kontrak', [DokumenApiController::class, 'kontrak']);
    Route::match(['put', 'patch', 'post'], '/kontrak/{id}', [DokumenApiController::class, 'updateKontrak']);
    Route::get('/bast', [DokumenApiController::class, 'bast']);
    Route::match(['put', 'patch', 'post'], '/bast/{id}', [DokumenApiController::class, 'updateBast']);

    // 4. Audit Log & Rollback Endpoints
    Route::get('/audit-logs', [AuditLogApiController::class, 'index']);
    Route::get('/audit-logs/{id}', [AuditLogApiController::class, 'show']);
    Route::post('/audit-logs/{id}/rollback', [AuditLogApiController::class, 'rollback']);

    // 5. Surat Tugas & SPD Endpoints (Agent-Native REST Suite)
    Route::post('/penugasan/check', [PenugasanApiController::class, 'check']);
    Route::get('/penugasan', [PenugasanApiController::class, 'index']);
    Route::post('/penugasan', [PenugasanApiController::class, 'store']);
    Route::get('/penugasan/{id}', [PenugasanApiController::class, 'show']);
    Route::match(['put', 'patch', 'post'], '/penugasan/{id}', [PenugasanApiController::class, 'update']);
    Route::delete('/penugasan/{id}', [PenugasanApiController::class, 'destroy']);
    Route::post('/penugasan/{id}/action', [PenugasanApiController::class, 'action']);

    // 6. Laporan Perjalanan Dinas Endpoints (Agent-Native)
    Route::get('/penugasan/{id}/laporan-perjadin', [LaporanPerjadinApiController::class, 'show']);
    Route::post('/penugasan/{id}/laporan-perjadin/check', [LaporanPerjadinApiController::class, 'check']);
    Route::match(['post', 'put', 'patch'], '/penugasan/{id}/laporan-perjadin', [LaporanPerjadinApiController::class, 'upsert']);
    Route::delete('/penugasan/{id}/laporan-perjadin', [LaporanPerjadinApiController::class, 'destroy']);

    // 7. Integrasi Data BPS (Browser Extension Relay: Manmit + Backoffice POK)
    Route::get('/integrations/manmit/status', [ManmitSyncApiController::class, 'status']);
    Route::post('/integrations/manmit/preview', [ManmitSyncApiController::class, 'preview']);
    Route::post('/integrations/manmit/sync', [ManmitSyncApiController::class, 'sync']);
    Route::get('/integrations/manmit/kegiatan/{id}/peserta-status', [ManmitSyncApiController::class, 'pesertaStatus']);

    Route::get('/integrations/backoffice/pok/status', [BackofficePokSyncApiController::class, 'status']);
    Route::post('/integrations/backoffice/pok/preview', [BackofficePokSyncApiController::class, 'preview']);
    Route::post('/integrations/backoffice/pok/sync', [BackofficePokSyncApiController::class, 'sync']);
    Route::get('/integrations/backoffice/pok/items', [BackofficePokSyncApiController::class, 'items']);
});

// Mobile Companion PWA REST API (Sanctum user-scoped, isolated from /api/v1)
Route::prefix('pwa')->middleware('pwa.headers')->group(function () {
    Route::get('/auth/config', [PwaAuthController::class, 'config']);
    Route::post('/auth/login', [PwaAuthController::class, 'login'])->middleware('throttle:10,1');
    Route::post('/auth/exchange', [PwaAuthController::class, 'exchange'])->middleware('throttle:20,1');

    Route::middleware(['auth:sanctum', 'pwa.token', 'throttle:120,1'])->group(function () {
        Route::get('/auth/me', [PwaAuthController::class, 'me']);
        Route::post('/auth/logout', [PwaAuthController::class, 'logout']);
        Route::post('/auth/logout-all', [PwaAuthController::class, 'logoutAll']);

        Route::get('/dashboard', [PwaDashboardController::class, 'index']);

        Route::get('/alokasi-translok', [PwaAlokasiTranslokController::class, 'index']);
        Route::get('/alokasi-translok/{id}', [PwaAlokasiTranslokController::class, 'show'])->whereNumber('id');
        Route::post('/alokasi-translok/{id}/jadwal', [PwaAlokasiTranslokController::class, 'submitSchedules'])->whereNumber('id');
        Route::post('/alokasi-translok/{id}/remind', [PwaAlokasiTranslokController::class, 'remind'])->whereNumber('id');

        Route::get('/jadwal-translok', [PwaJadwalTranslokController::class, 'index']);
        Route::get('/jadwal-translok/disabled-dates', [PwaJadwalTranslokController::class, 'disabledDates']);
        Route::get('/jadwal-translok/{id}', [PwaJadwalTranslokController::class, 'show'])->whereNumber('id');
        Route::match(['patch', 'put'], '/jadwal-translok/{id}/reschedule', [PwaJadwalTranslokController::class, 'reschedule'])->whereNumber('id');
        Route::delete('/jadwal-translok/{id}', [PwaJadwalTranslokController::class, 'destroy'])->whereNumber('id');
        Route::post('/jadwal-translok/{id}/collect', [PwaJadwalTranslokController::class, 'collect'])->whereNumber('id');
        Route::post('/jadwal-translok/{id}/remind', [PwaJadwalTranslokController::class, 'remind'])->whereNumber('id');
        Route::post('/jadwal-translok/{id}/visum-stamped', [PwaJadwalTranslokController::class, 'markVisumStamped'])->whereNumber('id');

        Route::get('/penugasan', [PwaPenugasanController::class, 'index']);
        Route::get('/penugasan/{id}', [PwaPenugasanController::class, 'show'])->whereNumber('id');
        Route::get('/penugasan/{id}/laporan-perjadin', [PwaPenugasanController::class, 'showLaporan'])->whereNumber('id');
        Route::post('/penugasan/{id}/laporan-perjadin/check', [PwaPenugasanController::class, 'checkLaporan'])->whereNumber('id');
        Route::match(['post', 'put', 'patch'], '/penugasan/{id}/laporan-perjadin', [PwaPenugasanController::class, 'upsertLaporan'])->whereNumber('id');
        Route::post('/penugasan/{id}/laporan-perjadin/photos', [PwaPenugasanController::class, 'uploadPhoto'])->whereNumber('id');
        Route::delete('/penugasan/{id}/laporan-perjadin/photos', [PwaPenugasanController::class, 'deletePhoto'])->whereNumber('id');
        Route::post('/penugasan/{id}/laporan-perjadin/sptjm', [PwaPenugasanController::class, 'saveSptjm'])->whereNumber('id');
        Route::post('/penugasan/{id}/laporan-perjadin/submit', [PwaPenugasanController::class, 'submitPencairan'])->whereNumber('id');
        Route::post('/penugasan/{id}/laporan-perjadin/dispensasi', [PwaPenugasanController::class, 'decideDispensasi'])->whereNumber('id');

        Route::get('/dispensasi', [PwaPenugasanController::class, 'indexDispensasi']);

        Route::get('/field-photos', [PwaFieldPhotoController::class, 'index']);
        Route::post('/field-photos', [PwaFieldPhotoController::class, 'store']);
        Route::post('/field-photos/link-batch', [PwaFieldPhotoController::class, 'linkBatch']);
        Route::post('/field-photos/delete-batch', [PwaFieldPhotoController::class, 'deleteBatch']);
        Route::patch('/field-photos/{id}', [PwaFieldPhotoController::class, 'update'])->whereNumber('id');
        Route::delete('/field-photos/{id}', [PwaFieldPhotoController::class, 'destroy'])->whereNumber('id');
        Route::post('/field-photos/{id}/link', [PwaFieldPhotoController::class, 'link'])->whereNumber('id');
        Route::post('/field-photos/{id}/unlink', [PwaFieldPhotoController::class, 'unlink'])->whereNumber('id');

        Route::get('/master/options', [PwaMasterController::class, 'options']);
        Route::get('/master/wilayah', [PwaMasterController::class, 'wilayah']);
        Route::get('/master/preset-rute', [PwaMasterController::class, 'presetRute']);
        Route::get('/master/kegiatan', [PwaMasterController::class, 'kegiatan']);

        Route::post('/telemetry/events', [PwaTelemetryController::class, 'store'])->middleware('throttle:60,1');
        Route::get('/telemetry/summary', [PwaTelemetryController::class, 'summary']);
    });
});
