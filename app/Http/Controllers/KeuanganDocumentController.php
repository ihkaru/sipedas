<?php

namespace App\Http\Controllers;

use App\Models\Honor;
use App\Models\Kegiatan;
use App\Models\KegiatanManmit;
use App\Models\NomorSurat;
use App\Models\Penugasan;
use App\Models\Sipancong\Pengajuan;
use App\Services\Keuangan\KakDanAnalisisService;
use App\Services\Keuangan\KuitansiDocumentService;
use App\Services\Keuangan\NominatifExportService;
use App\Services\Keuangan\NonRandisDocumentService;
use App\Services\Keuangan\PerincianDanDprService;
use App\Services\Keuangan\SkKpaHonorService;
use App\Services\Surat\UndanganDocumentService;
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

        return $service->renderFromKegiatan(
            $kegiatan,
            $nominal,
            $request->query('tanggal'),
            $request->query('nomor_bukti'),
        );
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
        $response = $service->renderPdf(
            $honor,
            $request->filled('nomor_sk') ? (string) $request->query('nomor_sk') : null,
            (string) $request->query('diktum', 'KESATU'),
            $request->filled('tanggal') ? (string) $request->query('tanggal') : null,
            $request->filled('tanggal_berlaku') ? (string) $request->query('tanggal_berlaku') : null,
        );

        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
        $response->headers->set('Pragma', 'no-cache');

        return $response;
    }

    public function perincianPenugasan(Request $request, Penugasan $penugasan, PerincianDanDprService $service): Response
    {
        return $service->renderPerincianPdf($penugasan, $request->only([
            'uang_harian', 'hari', 'transport_riil', 'jarak_km_pp', 'harga_bbm', 'hotel_riil', 'tarif_hotel_sbm', 'malam_lumpsum', 'dibayar_semula',
        ]));
    }

    public function dprPenugasan(Request $request, Penugasan $penugasan, PerincianDanDprService $service): Response
    {
        $pengeluaran = [];
        if ($request->filled('uraian') || $request->filled('jumlah')) {
            $pengeluaran[] = [
                'uraian' => (string) $request->query('uraian', 'Transportasi Lokal'),
                'jumlah' => (float) $request->query('jumlah', 0),
                'keterangan' => (string) $request->query('keterangan', ''),
            ];
        }

        return $service->renderDprPdf($penugasan, $pengeluaran);
    }

    public function analisisKebutuhanPengajuan(Pengajuan $pengajuan, KakDanAnalisisService $service): Response
    {
        return $service->renderAnalisisKebutuhanFromPengajuan($pengajuan);
    }

    public function nominatifPengajuan(Request $request, Pengajuan $pengajuan, NominatifExportService $service): Response
    {
        $tarif = (float) $request->query('tarif', 0);
        $rate = (float) $request->query('pph21_rate', 0);
        $data = $service->buildFromPengajuan($pengajuan, $tarif, $rate);

        if (strtolower((string) $request->query('format', 'pdf')) === 'xlsx') {
            return $service->downloadExcel($data, "nominatif_fp_{$pengajuan->id}.xlsx");
        }

        return $service->renderPdf($data, "nominatif_fp_{$pengajuan->id}.pdf");
    }

    public function kuitansiPengajuan(Request $request, Pengajuan $pengajuan, KuitansiDocumentService $service): Response
    {
        $nominal = $request->filled('nominal') ? (float) $request->query('nominal') : null;

        return $service->renderFromPengajuan(
            $pengajuan,
            $nominal,
            $request->filled('nomor_bukti') ? (string) $request->query('nomor_bukti') : null,
            $request->only([
                'nama_penerima',
                'identitas_penerima',
                'kode_akun',
                'tax_preset',
                'custom_tax_label',
                'custom_tax_amount',
                'tahun_anggaran',
                'tanggal',
                'keperluan',
                'hide_st',
            ]),
        );
    }

    public function kuitansiPenugasan(Request $request, Penugasan $penugasan, KuitansiDocumentService $service): Response
    {
        return $service->renderFromPenugasan(
            $penugasan,
            (float) $request->query('nominal', 0),
            $request->query('nomor_bukti'),
        );
    }

    public function undanganKegiatan(Request $request, Kegiatan $kegiatan, UndanganDocumentService $service): Response
    {
        $surat = null;
        if ($request->filled('nomor_surat_id')) {
            $surat = NomorSurat::query()
                ->where('id', (int) $request->query('nomor_surat_id'))
                ->where('meta_json->doc_type', 'undangan')
                ->where('meta_json->kegiatan_id', $kegiatan->id)
                ->first();
        }

        return $service->renderPdf($kegiatan, $surat);
    }
}
