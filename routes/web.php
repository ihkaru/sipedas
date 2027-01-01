<?php

use App\Http\Controllers\Api\Pwa\PwaAuthController;
use App\Http\Controllers\Api\Pwa\PwaFieldPhotoController;
use App\Http\Controllers\Api\Pwa\PwaTelemetryController;
use App\Http\Controllers\AppearanceController;
use App\Http\Controllers\ApprovalController;
use App\Http\Controllers\ArtisanController;
use App\Http\Controllers\CustomPageController;
use App\Http\Controllers\ExcelExportController;
use App\Http\Controllers\HonorTemplateController;
use App\Http\Controllers\KeuanganDocumentController;
use App\Http\Controllers\ManmitExtensionController;
use App\Http\Controllers\MitraTemplateController;
use App\Http\Controllers\PdfController;
use App\Http\Controllers\SamlController;
use App\Http\Controllers\SuratTugasQuickApprovalController;
use Illuminate\Support\Facades\Route;

// SAML 2.0 SSO Routes (rIDM)
Route::get('/saml/login', [SamlController::class, 'login'])->name('saml.login');
Route::match(['get', 'post'], '/saml/acs', [SamlController::class, 'acs'])->name('saml.acs');
Route::get('/saml/metadata', [SamlController::class, 'metadata'])->name('saml.metadata');
Route::match(['get', 'post'], '/saml/logout', [SamlController::class, 'logout'])->name('saml.logout');
Route::match(['get', 'post'], '/saml/sls', [SamlController::class, 'sls'])->name('saml.sls');

// PWA SSO One-Time Code Handshake
Route::get('/pwa/sso/start', [PwaAuthController::class, 'startSso'])->name('pwa.sso.start');
Route::get('/pwa/sso/complete', [PwaAuthController::class, 'completeSso'])->middleware('auth')->name('pwa.sso.complete');

// Signed private preview stream for Field Photos (works with private internal S3 s3-core:9000)
Route::get('/media/field-photos/{fieldPhoto}/{filename}', [PwaFieldPhotoController::class, 'serveSignedPreview'])
    ->middleware('signed')
    ->whereNumber('fieldPhoto')
    ->name('media.field-photo');

Route::get('/run', [ArtisanController::class, 'run']);
Route::get('/clear-all-cache', [ArtisanController::class, 'clearAllCache']);
Route::view('/', 'welcome');
Route::get('/login', fn () => redirect()->route('saml.login'))->name('login');
Route::get('/cetak/penugasan/{id}', [PdfController::class, 'cetakPenugasan'])->name('cetak.penugasan');
Route::get('/cetak/penugasan-bersama/{id}', [PdfController::class, 'cetakPenugasanBersama'])->name('cetak.penugasan-bersama');
Route::get('/cetak/laporan-perjadin/{penugasan_id}', [PdfController::class, 'cetakLaporanPerjadin'])->name('cetak.laporan-perjadin');
Route::get('/cetak/laporan-perjadin/{penugasan_id}/sptjm', [PdfController::class, 'cetakSptjmKeterlambatan'])->name('cetak.laporan-perjadin.sptjm');
Route::get('/cetak/kontrak', [PdfController::class, 'cetakKontrak'])->name('cetak.kontrak');
Route::get('/cetak/kontrak/lampiran', [PdfController::class, 'cetakLampiranKontrak'])->name('cetak.kontrak.lampiran');
Route::get('/cetak/bast', [PdfController::class, 'cetakBast'])->name('cetak.bast');
Route::get('/approve/{token}', [ApprovalController::class, 'handleApproval'])->name('one-click.approve');
Route::get('/surat-tugas/quick-approve/{grup_id}', [SuratTugasQuickApprovalController::class, 'handleQuickApproval'])->name('surat-tugas.quick-approve');

// Backward compatibility: redirect legacy /a/sipancong URLs to /a/pembayaran
Route::get('/a/sipancong/{path?}', function ($path = '') {
    $queryString = request()->getQueryString();
    $target = '/a/pembayaran/'.$path.($queryString ? '?'.$queryString : '');

    return redirect($target, 301);
})->where('path', '.*');

// Backward compatibility: redirect legacy /a/integrasi-manmit to /a/sinkronisasi-data-bps
Route::get('/a/integrasi-manmit', function () {
    $queryString = request()->getQueryString();

    return redirect('/a/sinkronisasi-data-bps'.($queryString ? '?'.$queryString : ''), 301);
});

Route::middleware('auth')->group(function () {
    Route::get('/download/template-kegiatan-manmit', [ExcelExportController::class, 'downloadKegiatanTemplate'])
        ->name('download.template.kegiatan-manmit');
    Route::get('/download/template/honor', [HonorTemplateController::class, 'download'])
        ->name('download.template.honor');
    Route::get('/download/template/mitra', [MitraTemplateController::class, 'download'])
        ->name('download.template.mitra');
    Route::get('/download/template/alokasi-honor', [ExcelExportController::class, 'downloadAlokasiHonorTemplate'])
        ->name('download.template.alokasi-honor');
    Route::get('/download/manmit-extension', [ManmitExtensionController::class, 'download'])
        ->name('download.manmit-extension');

    // Generator Artefak Keuangan (Phase 013 & Phase 014)
    Route::get('/keuangan/nominatif/honor/{honor}', [KeuanganDocumentController::class, 'nominatifHonor'])
        ->name('keuangan.nominatif.honor');
    Route::get('/keuangan/nominatif/kegiatan/{kegiatan}', [KeuanganDocumentController::class, 'nominatifKegiatan'])
        ->name('keuangan.nominatif.kegiatan');
    Route::get('/keuangan/kuitansi/kegiatan/{kegiatan}', [KeuanganDocumentController::class, 'kuitansiKegiatan'])
        ->name('keuangan.kuitansi.kegiatan');
    Route::get('/keuangan/non-randis/penugasan/{penugasan}', [KeuanganDocumentController::class, 'nonRandisPenugasan'])
        ->name('keuangan.non-randis.penugasan');
    Route::get('/keuangan/kak-induk/rangkaian/{manmit}', [KeuanganDocumentController::class, 'kakIndukRangkaian'])
        ->name('keuangan.kak-induk.rangkaian');
    Route::get('/keuangan/analisis-kebutuhan/kegiatan/{kegiatan}', [KeuanganDocumentController::class, 'analisisKebutuhanKegiatan'])
        ->name('keuangan.analisis-kebutuhan.kegiatan');
    Route::get('/keuangan/sk-kpa/honor/{honor}', [KeuanganDocumentController::class, 'skKpaHonor'])
        ->name('keuangan.sk-kpa.honor');
    Route::get('/keuangan/perincian-biaya/penugasan/{penugasan}', [KeuanganDocumentController::class, 'perincianPenugasan'])
        ->name('keuangan.perincian-biaya.penugasan');
    Route::get('/keuangan/dpr/penugasan/{penugasan}', [KeuanganDocumentController::class, 'dprPenugasan'])
        ->name('keuangan.dpr.penugasan');
    Route::get('/keuangan/analisis-kebutuhan/pengajuan/{pengajuan}', [KeuanganDocumentController::class, 'analisisKebutuhanPengajuan'])
        ->name('keuangan.analisis-kebutuhan.pengajuan');
    Route::get('/keuangan/nominatif/pengajuan/{pengajuan}', [KeuanganDocumentController::class, 'nominatifPengajuan'])
        ->name('keuangan.nominatif.pengajuan');
    Route::get('/keuangan/kuitansi/pengajuan/{pengajuan}', [KeuanganDocumentController::class, 'kuitansiPengajuan'])
        ->name('keuangan.kuitansi.pengajuan');
    Route::get('/keuangan/kuitansi/penugasan/{penugasan}', [KeuanganDocumentController::class, 'kuitansiPenugasan'])
        ->name('keuangan.kuitansi.penugasan');
    Route::get('/keuangan/undangan/kegiatan/{kegiatan}', [KeuanganDocumentController::class, 'undanganKegiatan'])
        ->name('keuangan.undangan.kegiatan');
});

Route::middleware('auth')->group(function () {
    Route::post('/a/telemetry/events', [PwaTelemetryController::class, 'store'])
        ->middleware('throttle:60,1')
        ->name('filament.telemetry.store');
    Route::get('/a/telemetry/summary', [PwaTelemetryController::class, 'summary'])
        ->name('filament.telemetry.summary');

    Route::post('/a/appearance', [AppearanceController::class, 'store'])
        ->middleware('throttle:60,1')
        ->name('filament.appearance.store');
    Route::post('/a/appearance/reset', [AppearanceController::class, 'reset'])
        ->middleware('throttle:30,1')
        ->name('filament.appearance.reset');
});

Route::get('/p/{slug}', [CustomPageController::class, 'show'])->name('custom-page.show');

// Fallback serving public storage for cPanel environments if symlink is broken / missing
Route::get('/storage/{path}', function (string $path) {
    $fullPath = storage_path('app/public/'.$path);
    $realFullPath = realpath($fullPath);
    $realBasePath = realpath(storage_path('app/public'));

    if (! $realFullPath || ! $realBasePath || ! str_starts_with($realFullPath, $realBasePath) || ! is_file($realFullPath)) {
        abort(404);
    }

    return response()->file($realFullPath);
})->where('path', '.*')->name('storage.fallback');
