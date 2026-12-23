<?php

namespace App\Services\Keuangan;

use App\Models\Kegiatan;
use App\Models\Pegawai;
use App\Models\Sipancong\Pengajuan;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

/**
 * Generator PDF Kuitansi F4 dengan terbilang otomatis & PPK dinamis sesuai tanggal.
 */
class KuitansiDocumentService
{
    /**
     * @return array<string, mixed>
     */
    public function buildPayload(
        string $keperluan,
        float $nominal,
        string $tanggal,
        ?string $namaPenerima = null,
        ?string $identitasPenerima = null,
        ?string $nomorBukti = null,
        ?string $nomorSt = null,
        ?string $tanggalSt = null,
        ?string $lokasiTugas = null,
    ): array {
        $isoTanggal = TanggalIndonesiaHelper::isoDate($tanggal, now()->toDateString()) ?? now()->toDateString();
        $ppk = Pegawai::getPpkByDate($isoTanggal);
        $bendaharaNip = config('satker.pejabat.nip_bendahara');
        $bendahara = $bendaharaNip ? Pegawai::where('nip', $bendaharaNip)->first() : null;

        return [
            'satker' => config('satker.nama', 'BPS Kabupaten Mempawah'),
            'ibukota' => config('satker.ibukota', 'Mempawah'),
            'keperluan' => $keperluan,
            'nominal' => $nominal,
            'terbilang' => TerbilangHelper::rupiah($nominal),
            'tanggal' => TanggalIndonesiaHelper::format($isoTanggal),
            'nomor_bukti' => $nomorBukti ?? '-',
            'nomor_st' => $nomorSt ?? ($nomorBukti ?? '-'),
            'tanggal_st' => $tanggalSt !== null ? TanggalIndonesiaHelper::format($tanggalSt) : null,
            'lokasi_tugas' => $lokasiTugas,
            'nama_penerima' => $namaPenerima ?? 'Terlampir (Daftar Nominatif)',
            'identitas_penerima' => $identitasPenerima ?? '-',
            'ppk' => $ppk,
            'bendahara' => $bendahara,
        ];
    }

    public function renderFromKegiatan(Kegiatan $kegiatan, float $nominal, ?string $tanggal = null, ?string $nomorBukti = null): Response
    {
        $kegiatan->loadMissing(['penugasans.pegawai', 'penugasans.mitra', 'penugasans.suratTugas', 'penugasans.tujuanSuratTugas']);
        $tgl = TanggalIndonesiaHelper::isoDate($tanggal ?? $kegiatan->tgl_akhir_perjadin, now()->toDateString()) ?? now()->toDateString();
        $first = $kegiatan->penugasans->first();

        if ($nominal <= 0) {
            $linkedSum = (float) Pengajuan::query()
                ->where('kegiatan_id', $kegiatan->id)
                ->sum('nominal_pengajuan');
            if ($linkedSum > 0) {
                $nominal = $linkedSum;
            }
        }

        $namaPenerima = null;
        $identitasPenerima = null;
        if ($kegiatan->penugasans->count() === 1 && $first !== null) {
            $namaPenerima = $first->mitra->nama_1 ?? $first->pegawai->nama ?? null;
            $identitasPenerima = $first->mitra !== null
                ? ('ID Sobat. '.$first->mitra->id_sobat)
                : ($first->pegawai?->nip ? ('NIP. '.$first->pegawai->nip) : '-');
        }

        $lokasi = $kegiatan->penugasans
            ->flatMap(static fn ($p) => $p->tujuanSuratTugas->pluck('nama_tempat_tujuan'))
            ->filter()
            ->unique()
            ->implode(', ');

        $payload = $this->buildPayload(
            keperluan: "Pembayaran {$kegiatan->nama}",
            nominal: $nominal,
            tanggal: $tgl,
            namaPenerima: $namaPenerima,
            identitasPenerima: $identitasPenerima,
            nomorBukti: $nomorBukti ?? '-',
            nomorSt: $first->suratTugas->nomor_surat_tugas ?? $kegiatan->nomor_surat_referensi ?? '-',
            tanggalSt: $first->tgl_pengajuan_tugas ?? $kegiatan->tgl_awal_perjadin,
            lokasiTugas: $lokasi !== '' ? $lokasi : null,
        );

        return Pdf::loadView('pdf.keuangan.kuitansi', $payload)
            ->setPaper('a4', 'portrait')
            ->stream("kuitansi_{$kegiatan->id}.pdf");
    }
}
