<?php

namespace App\Http\Controllers;

use App\Models\Honor;
use App\Models\Kegiatan;
use App\Models\KegiatanManmit;
use App\Models\Penugasan;
use App\Services\Keuangan\KakDanAnalisisService;
use App\Services\Keuangan\KuitansiDocumentService;
use App\Services\Keuangan\NominatifExportService;
use App\Services\Keuangan\NonRandisDocumentService;
use App\Services\Keuangan\PerincianDanDprService;
use App\Services\Keuangan\SkKpaHonorService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class KeuanganDocumentController extends Controller
{
    public function nominatifHonor(Request $request, Honor $honor, NominatifExportService $service): Response
    {
        $rate = $request->filled('pph21_rate') ? (float) $request->query('pph21_rate') : null;
        $data = $service->buildFromHonor($honor, $rate);

        if (strtolower((string) $request->query('format', 'pdf')) === 'xlsx') {
            return $service->downloadExcel($data, "nominatif_honor_{$honor->id}.xlsx");
        }

        return $service->renderPdf($data, "nominatif_honor_{$honor->id}.pdf");
    }

    public function nominatifKegiatan(Request $request, Kegiatan $kegiatan, NominatifExportService $service): Response
    {
        $tarif = (float) $request->query('tarif', 170_000);
        $rate = (float) $request->query('pph21_rate', 0);
        $data = $service->buildFromKegiatan($kegiatan, $tarif, $rate);

        if (strtolower((string) $request->query('format', 'pdf')) === 'xlsx') {
            return $service->downloadExcel($data, "nominatif_kegiatan_{$kegiatan->id}.xlsx");
        }

        return $service->renderPdf($data, "nominatif_kegiatan_{$kegiatan->id}.pdf");
    }

    public function kuitansiKegiatan(Request $request, Kegiatan $kegiatan, KuitansiDocumentService $service): Response
    {
        $nominal = (float) $request->query('nominal', 0);

        return $service->renderFromKegiatan($kegiatan, $nominal, $request->query('tanggal'));
    }

    public function nonRandisPenugasan(Penugasan $penugasan, NonRandisDocumentService $service): Response
    {
        return $service->renderPdf($penugasan);
    }

    public function kakIndukRangkaian(Request $request, KegiatanManmit $manmit, KakDanAnalisisService $service): Response
    {
        if ($request->boolean('regenerate', false)) {
            $service->ensureKakInduk($manmit, true, $request->boolean('use_ai', true));
        }

        return $service->renderKakIndukPdf($manmit);
    }

    public function analisisKebutuhanKegiatan(Request $request, Kegiatan $kegiatan, KakDanAnalisisService $service): Response
    {
        return $service->renderAnalisisKebutuhanPdf(
            $kegiatan,
            (float) $request->query('nominal', 0),
            $request->query('uraian'),
        );
    }

    public function skKpaHonor(Request $request, Honor $honor, SkKpaHonorService $service): Response
    {
        return $service->renderPdf(
            $honor,
            (string) $request->query('nomor_sk', 'B-.../61040/KP.000/'.now()->year),
            (string) $request->query('diktum', 'KESATU'),
        );
    }

    public function perincianPenugasan(Request $request, Penugasan $penugasan, PerincianDanDprService $service): Response
    {
        return $service->renderPerincianPdf($penugasan, $request->only([
            'uang_harian', 'hari', 'transport_riil', 'jarak_km_pp', 'harga_bbm', 'hotel_riil', 'tarif_hotel_sbm', 'malam_lumpsum',
        ]));
    }

    public function dprPenugasan(Penugasan $penugasan, PerincianDanDprService $service): Response
    {
        return $service->renderDprPdf($penugasan);
    }
}
