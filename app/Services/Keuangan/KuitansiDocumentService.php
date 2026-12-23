<?php

namespace App\Services\Keuangan;

use App\Models\Kegiatan;
use App\Models\Pegawai;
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
            'nama_penerima' => $namaPenerima ?? 'Terlampir (Daftar Nominatif)',
            'identitas_penerima' => $identitasPenerima ?? '-',
            'ppk' => $ppk,
            'bendahara' => $bendahara,
        ];
    }

    public function renderFromKegiatan(Kegiatan $kegiatan, float $nominal, ?string $tanggal = null): Response
    {
        $tgl = TanggalIndonesiaHelper::isoDate($tanggal ?? $kegiatan->tgl_akhir_perjadin, now()->toDateString()) ?? now()->toDateString();
        $payload = $this->buildPayload(
            keperluan: "Pembayaran {$kegiatan->nama}",
            nominal: $nominal,
            tanggal: $tgl,
            nomorBukti: $kegiatan->nomor_surat_referensi ?? '-',
        );

        return Pdf::loadView('pdf.keuangan.kuitansi', $payload)
            ->setPaper('legal', 'portrait')
            ->stream("kuitansi_{$kegiatan->id}.pdf");
    }
}
