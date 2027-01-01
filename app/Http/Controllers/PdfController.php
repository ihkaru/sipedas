<?php

namespace App\Http\Controllers;

use App\Models\AlokasiHonor;
use App\Models\KegiatanManmit;
use App\Models\Mitra;
use App\Models\Pegawai;
use App\Models\Pengaturan;
use App\Models\Penugasan;
use App\Models\Plh;
use App\Services\LampiranKontrakService;
use App\Services\LaporanPerjadinService;
use App\Services\PerjadinDeadlineService;
use App\Supports\Constants;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class PdfController extends Controller
{
    public function cetakPenugasan($id)
    {
        // if(auth()->user()) abort(403);
        $penugasans = Penugasan::with(['satuSurat', 'suratTugas', 'suratPerjadin', 'kegiatan', 'pegawai', 'plh'])->find($id);
        $ppk = Pegawai::getPpkByDate($penugasans->tgl_pengajuan_tugas);
        $plhAktifSaatPengajuan = Plh::getPlhAktif($penugasans->tgl_pengajuan_tugas, true);
        $plhAktifSaatPerjalanan = Plh::getPlhAktif($penugasans->tgl_mulai_tugas, true);

        return view('surat_tugas.sendiri.pdf', [
            'penugasans' => $penugasans,
            'ppk' => $ppk,
            'namaSatker' => Pengaturan::key('NAMA_KAKO')->nilai,
            'namaSatkerTanpaLevelAdministrasi' => Pengaturan::namaSatker(false),
            'plhAktifSaatPengajuan' => $plhAktifSaatPengajuan,
            'plhAktifSaatPerjalanan' => $plhAktifSaatPerjalanan,
        ])->toHtml();
    }

    public function cetakPenugasanBersama($id)
    {
        // if(auth()->user()) abort(403);
        $penugasan = Penugasan::find($id);
        $penugasans = $penugasan->suratTugasBersamaDisetujui(['satuSurat', 'suratTugas', 'suratPerjadin', 'kegiatan', 'pegawai', 'plh']);
        // dd($penugasans);
        $ppk = Pegawai::getPpkByDate($penugasans->first()->tgl_pengajuan_tugas);
        $plhAktifSaatPengajuan = Plh::getPlhAktif($penugasans->first()->tgl_pengajuan_tugas, true);
        $plhAktifSaatPerjalanan = Plh::getPlhAktif($penugasans->first()->tgl_mulai_tugas, true);

        // dd($plhAktifSaatPengajuan,$plhAktifSaatPerjalanan);
        return view('surat_tugas.bersama.pdf', [
            'penugasans' => $penugasans,
            'ppk' => $ppk,
            'namaSatker' => Pengaturan::key('NAMA_KAKO')->nilai,
            'namaSatkerTanpaLevelAdministrasi' => Pengaturan::namaSatker(false),
            'plhAktifSaatPengajuan' => $plhAktifSaatPengajuan,
            'plhAktifSaatPerjalanan' => $plhAktifSaatPerjalanan,
        ])->toHtml();
    }

    public function cetakKontrak(Request $request)
    {
        // Ambil parameter dari request
        $tahun = $request->input('tahun');
        $bulan = $request->input('bulan');
        $idKegiatanManmit = $request->input('id_kegiatan_manmit');
        $mitraIdRequest = $request->input('mitra_id');
        $id_honor_request = $request->input('id_honor') ?? null;
        $full = $request->has('full');

        // Validasi parameter
        if (! $idKegiatanManmit && ! $mitraIdRequest) {
            abort(400, 'Parameter id_kegiatan_manmit atau mitra_id diperlukan.');
        }

        if (! $full && (! $tahun || ! $bulan)) {
            abort(400, 'Tahun dan bulan diperlukan jika bukan cetak full.');
        }

        $bulan = $bulan ? str_pad($bulan, 2, '0', STR_PAD_LEFT) : null;

        // Cek jika kegiatan yang diminta adalah SENSUS atau SURVEI
        $kegiatanRequested = $idKegiatanManmit ? KegiatanManmit::find($idKegiatanManmit) : null;
        $isSensusOnly = ($kegiatanRequested?->jenis_kegiatan === 'SENSUS');

        // Langkah 1: Identifikasi ID Mitra yang relevan.
        // Jika idKegiatanManmit diberikan, hanya ambil mitra yang teralokasi pada kegiatan ini.
        $targetMitraIds = AlokasiHonor::whereHas('honor', function ($query) use ($idKegiatanManmit, $tahun, $bulan, $full) {
            if ($idKegiatanManmit) {
                $query->where('kegiatan_manmit_id', $idKegiatanManmit);
            }
            if (! $full) {
                $query->whereYear('tanggal_akhir_kegiatan', $tahun)
                    ->whereMonth('tanggal_akhir_kegiatan', $bulan);
            }
        })
            ->when($mitraIdRequest, fn ($q) => $q->where('mitra_id', $mitraIdRequest))
            ->distinct()
            ->pluck('mitra_id');

        // Jika tidak ada mitra yang cocok, hentikan proses.
        if ($targetMitraIds->isEmpty()) {
            return 'Tidak ada data kontrak untuk dicetak pada kegiatan dan periode yang dipilih.';
        }

        // Langkah 2: Ambil alokasi honor untuk mitra-mitra tersebut.
        $alokasiHonorQuery = AlokasiHonor::with([
            'mitra',
            'honor.kegiatanManmit',
            'kontrak' => function ($q) {
                return $q->where('jenis', Constants::JENIS_NOMOR_SURAT_PERJANJIAN_KERJA);
            },
        ])
            ->whereIn('mitra_id', $targetMitraIds)
            ->whereHas('honor', function ($query) use ($idKegiatanManmit, $isSensusOnly, $tahun, $bulan, $full) {
                if ($idKegiatanManmit && $isSensusOnly) {
                    // SENSUS: khusus kegiatan sensus ini
                    $query->where('kegiatan_manmit_id', $idKegiatanManmit);
                } elseif ($idKegiatanManmit && ! $isSensusOnly) {
                    // SURVEI: gabungkan seluruh kegiatan SURVEI mitra di bulan tersebut
                    $query->whereHas('kegiatanManmit', function ($q) {
                        $q->where('jenis_kegiatan', '!=', 'SENSUS');
                    });
                }
                if (! $full) {
                    $query->whereYear('tanggal_akhir_kegiatan', $tahun)
                        ->whereMonth('tanggal_akhir_kegiatan', $bulan);
                }
            })
            ->whereHas('kontrak'); // Pastikan sudah punya nomor kontrak

        if ($id_honor_request && ! $full) {
            $alokasiHonorQuery->where('honor_id', $id_honor_request);
        }

        $allAlokasiHonor = $alokasiHonorQuery->get();

        if ($allAlokasiHonor->isEmpty()) {
            return 'Tidak ada data alokasi honor yang memiliki nomor kontrak pada periode yang dipilih.';
        }

        $tanggalPengajuan = Carbon::parse("$tahun-$bulan-01");
        $ppk = Pegawai::getPpkByDate($tanggalPengajuan);

        // Pisahkan alokasi honor menjadi 2 kelompok: SURVEI (gabungan) dan SENSUS (mandiri per kegiatan)
        $surveiAlokasi = $allAlokasiHonor->filter(fn ($a) => $a->honor?->kegiatanManmit?->jenis_kegiatan !== 'SENSUS');
        $sensusAlokasiGroups = $allAlokasiHonor
            ->filter(fn ($a) => $a->honor?->kegiatanManmit?->jenis_kegiatan === 'SENSUS')
            ->groupBy('honor.kegiatan_manmit_id');

        $renderedHtml = '';

        // 1. Render SURVEI (Gabungan seluruh kegiatan survei)
        if ($surveiAlokasi->isNotEmpty()) {
            $renderedHtml .= view('kontrak.pdf', [
                'alokasiHonor' => $surveiAlokasi,
                'tahun' => $tanggalPengajuan->year,
                'bulan' => $tanggalPengajuan->month,
                'ppk' => $ppk,
                'id_honor' => $id_honor_request,
                'id_kegiatan_manmit' => $idKegiatanManmit,
                'kegiatan' => $kegiatanRequested && ! $isSensusOnly ? $kegiatanRequested : null,
            ])->render();
        }

        // 2. Render SENSUS (Terpisah per kegiatan sensus)
        foreach ($sensusAlokasiGroups as $kegManmitId => $sensusGroup) {
            $kegiatanSensus = KegiatanManmit::find($kegManmitId);
            $template = ($kegiatanSensus?->jenis_kegiatan === 'SENSUS' && view()->exists('kontrak.pdf_sensus'))
                ? 'kontrak.pdf_sensus'
                : 'kontrak.pdf';

            $renderedHtml .= view($template, [
                'alokasiHonor' => $sensusGroup,
                'tahun' => $tanggalPengajuan->year,
                'bulan' => $tanggalPengajuan->month,
                'ppk' => $ppk,
                'id_honor' => $id_honor_request,
                'id_kegiatan_manmit' => $kegManmitId,
                'kegiatan' => $kegiatanSensus,
            ])->render();
        }

        return response($renderedHtml);
    }

    public function cetakLampiranKontrak(Request $request)
    {
        $tahun = (int) $request->input('tahun');
        $bulan = (int) $request->input('bulan');
        $jenisKegiatan = LampiranKontrakService::normalizeJenisKegiatan($request->input('jenis_kegiatan'));

        if ($tahun < 2000 || $tahun > 2100 || $bulan < 1 || $bulan > 12) {
            abort(400, 'Parameter tahun dan bulan (1-12) yang valid diperlukan.');
        }

        $lampiranGroups = LampiranKontrakService::getGroupedLampiran($tahun, $bulan, $jenisKegiatan);

        if ($lampiranGroups->isEmpty()) {
            return response('Tidak ada data lampiran kontrak yang memiliki nomor SPK pada periode dan filter yang dipilih.');
        }

        $namaBulan = Carbon::create($tahun, $bulan, 1)
            ->locale('id')
            ->translatedFormat('F');

        $viewData = [
            'lampiranGroups' => $lampiranGroups,
            'tahun' => $tahun,
            'bulan' => $bulan,
            'namaBulan' => $namaBulan,
            'jenisKegiatan' => $jenisKegiatan,
            'labelJenisKegiatan' => LampiranKontrakService::jenisKegiatanLabel($jenisKegiatan),
            'isPdf' => $request->input('format') === 'pdf',
        ];

        if ($request->input('format') === 'pdf') {
            $filename = sprintf('Lampiran_SPK_%s_%s_%d.pdf', strtolower($jenisKegiatan), str_replace(' ', '_', $namaBulan), $tahun);
            $pdf = Pdf::loadView('kontrak.lampiran_pdf', $viewData)
                ->setPaper('a4', 'landscape');

            return $request->boolean('download')
                ? $pdf->download($filename)
                : $pdf->stream($filename);
        }

        return response(view('kontrak.lampiran_pdf', $viewData)->render());
    }

    public function cetakBast()
    {
        $tahun = request('tahun') ?? now()->year;
        $bulan = request('bulan') ?? now()->month;
        // Ambil ID Kegiatan dari request. Ini adalah kunci utamanya.
        $id_kegiatan_manmit_request = request('id_kegiatan_manmit') ?? null;
        $bulan = str_pad($bulan, 2, '0', STR_PAD_LEFT);

        // --- AWAL LOGIKA BARU YANG DIPERBAIKI ---
        $alokasiHonorQuery = AlokasiHonor::with([
            'mitra',
            'honor.kegiatanManmit',
            'bast' => function ($q) {
                // Pastikan hanya memuat BAST
                return $q->where('jenis', Constants::JENIS_NOMOR_SURAT_BAST);
            },
        ])
            ->whereHas('bast'); // Hanya yang sudah punya nomor BAST

        // **FILTER UTAMA**: filter berdasarkan ID Kegiatan Manmit + bulan dari tanggal_akhir_kegiatan
        $mitraIdRequest = request('mitra_id');

        if ($id_kegiatan_manmit_request) {
            $alokasiHonorQuery->whereHas('honor', function ($query) use ($id_kegiatan_manmit_request, $tahun, $bulan) {
                $query->where('kegiatan_manmit_id', $id_kegiatan_manmit_request)
                      // Filter bulan dari honor.tanggal_akhir_kegiatan (sumber kebenaran bulan kontrak)
                    ->whereYear('tanggal_akhir_kegiatan', $tahun)
                    ->whereMonth('tanggal_akhir_kegiatan', $bulan);
            });
        } elseif (! $mitraIdRequest) {
            // Fallback jika tidak ada id_kegiatan_manmit dan mitra_id
            $alokasiHonorQuery->whereHas('honor', function ($q) use ($tahun, $bulan) {
                $q->whereYear('tanggal_akhir_kegiatan', $tahun)
                    ->whereMonth('tanggal_akhir_kegiatan', $bulan);
            });
        }

        if ($mitraIdRequest) {
            $alokasiHonorQuery->where('mitra_id', $mitraIdRequest)
                ->whereHas('honor', function ($q) use ($tahun, $bulan) {
                    $q->whereYear('tanggal_akhir_kegiatan', $tahun)
                        ->whereMonth('tanggal_akhir_kegiatan', $bulan);
                });
        }

        // Opsi id_honor tetap dipertahankan jika diperlukan
        $id_honor_request = request('id_honor') ?? null;
        if ($id_honor_request) {
            $alokasiHonorQuery->where('honor_id', $id_honor_request);
        }

        $alokasiHonor = $alokasiHonorQuery->get();
        // --- AKHIR LOGIKA BARU YANG DIPERBAIKI ---

        // Tentukan PPK dari tanggal_nomor BAST aktual (bukan dari URL param tahun-bulan).
        // Ini memastikan PPK selalu benar sesuai tanggal dokumen, apapun URL yang dikirim.
        // Fallback ke tahun-bulan dari URL jika tidak ada record BAST yang dimuat.
        $tanggalBastAktual = $alokasiHonor->first()?->bast?->tanggal_nomor;
        $tanggalUntukPpk = $tanggalBastAktual
            ? Carbon::parse($tanggalBastAktual)
            : Carbon::parse("$tahun-$bulan-01");
        $ppk = Pegawai::getPpkByDate($tanggalUntukPpk);

        return view('bast.pdf', [
            'alokasiHonor' => $alokasiHonor,
            'tahun' => (int) $tahun,
            'bulan' => (int) $bulan,
            'id_honor' => $id_honor_request,
            'ppk' => $ppk,
            'id_kegiatan_manmit' => $id_kegiatan_manmit_request,
        ]);
    }

    public function cetakLaporanPerjadin(Request $request, int $penugasan_id, LaporanPerjadinService $laporanService)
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
        ])->find($penugasan_id);

        if (! $penugasan) {
            abort(404, "Penugasan #{$penugasan_id} tidak ditemukan.");
        }

        if (! $penugasan->laporanPerjadin && ! $request->boolean('allow_empty')) {
            abort(404, "Laporan perjalanan dinas untuk penugasan #{$penugasan_id} belum dibuat.");
        }

        $isPdf = $request->input('format') === 'pdf';
        $viewData = array_merge(
            $laporanService->preparePrintData($penugasan, $isPdf),
            ['isPdf' => $isPdf]
        );

        if ($isPdf) {
            $noStSlug = preg_replace('/[^A-Za-z0-9\-_]+/', '_', (string) ($penugasan->suratTugas->nomor_surat_tugas ?? ('ST_'.$penugasan_id)));
            $filename = 'Laporan_Perjadin_'.trim((string) $noStSlug, '_').'.pdf';

            // Ukuran resmi F4 Portrait: 215mm x 330mm (609.45pt x 935.43pt)
            $pdf = Pdf::loadView('laporan_perjadin.pdf', $viewData)
                ->setPaper([0, 0, 609.45, 935.43], 'portrait');

            return $request->boolean('download')
                ? $pdf->download($filename)
                : $pdf->stream($filename);
        }

        return view('laporan_perjadin.pdf', $viewData);
    }

    public function cetakSptjmKeterlambatan(Request $request, int $penugasan_id, PerjadinDeadlineService $deadlineService)
    {
        $penugasan = Penugasan::with([
            'pegawai',
            'mitra',
            'kegiatan',
            'suratTugas',
            'suratPerjadin',
            'tujuanSuratTugas',
            'laporanPerjadin',
        ])->find($penugasan_id);

        if (! $penugasan) {
            abort(404, "Penugasan #{$penugasan_id} tidak ditemukan.");
        }

        $eval = $deadlineService->evaluate($penugasan, $penugasan->laporanPerjadin);
        $ppk = Pegawai::getPpkByDate($penugasan->tgl_pengajuan_tugas ?? now());
        $isPdf = $request->input('format') === 'pdf';

        $viewData = [
            'penugasan' => $penugasan,
            'evaluasi' => $eval,
            'ppk' => $ppk,
            'alasan' => trim((string) ($request->query('alasan') ?: ($penugasan->laporanPerjadin->alasan_keterlambatan ?? '-'))),
            'isPdf' => $isPdf,
        ];

        if ($isPdf) {
            $pdf = Pdf::loadView('laporan_perjadin.sptjm_keterlambatan', $viewData)
                ->setPaper([0, 0, 609.45, 935.43], 'portrait');

            return $request->boolean('download')
                ? $pdf->download("SPTJM_Keterlambatan_{$penugasan_id}.pdf")
                : $pdf->stream("SPTJM_Keterlambatan_{$penugasan_id}.pdf");
        }

        return view('laporan_perjadin.sptjm_keterlambatan', $viewData);
    }
}
