<?php

namespace App\Services\Keuangan;

use App\Models\Honor;
use App\Models\Pegawai;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

/**
 * Generator SK KPA + Lampiran 1 KHUSUS Honor Mitra massal dinamis (keputusan K4).
 *
 * Menjamin konsistensi nomor diktum antara batang tubuh SK dan Lampiran 1
 * (mencegah temuan PPSPM "DIKTUM ketiga di SK, di lampiran DIKTUM KEDUA").
 * SK KPA rutin/tahunan (Pengelola Anggaran, BMN, SAI, PPBJ) cukup upload PDF 1x/thn.
 */
class SkKpaHonorService
{
    /**
     * @return array<string, mixed>
     */
    public function buildPayload(Honor $honor, string $nomorSk = 'B-.../61040/KP.000/2026', string $diktumLampiran = 'KESATU'): array
    {
        $honor->loadMissing(['kegiatanManmit', 'alokasiHonors.mitra']);
        $isoTanggal = TanggalIndonesiaHelper::isoDate($honor->tanggal_akhir_kegiatan, now()->toDateString()) ?? now()->toDateString();
        $kepalaNip = config('satker.pejabat.nip_kepala');
        $kpa = $kepalaNip ? Pegawai::where('nip', $kepalaNip)->first() : null;

        $lampiran = [];
        $no = 1;
        foreach ($honor->alokasiHonors as $alokasi) {
            $lampiran[] = [
                'no' => $no++,
                'nama' => (string) ($alokasi->mitra->nama_1 ?? '-'),
                'id_sobat' => (string) ($alokasi->mitra->id_sobat ?? '-'),
                'jabatan' => (string) ($honor->jabatan ?? 'Petugas'),
                'volume' => (float) ($alokasi->target_per_satuan_honor ?? 0),
                'satuan' => (string) ($honor->satuan_honor ?? 'Dokumen'),
            ];
        }

        return [
            'satker' => config('satker.nama', 'BPS Kabupaten Mempawah'),
            'ibukota' => config('satker.ibukota', 'Mempawah'),
            'nomor_sk' => $nomorSk,
            'diktum_lampiran' => strtoupper(trim($diktumLampiran)),
            'kegiatan_nama' => (string) ($honor->kegiatanManmit->nama ?? $honor->id),
            'jabatan' => (string) ($honor->jabatan ?? 'Petugas'),
            'jenis_honor' => (string) ($honor->jenis_honor ?? 'PENDATAAN'),
            'harga_per_satuan' => (float) ($honor->harga_per_satuan ?? 0),
            'satuan_honor' => (string) ($honor->satuan_honor ?? 'Dokumen'),
            'tanggal' => TanggalIndonesiaHelper::format($isoTanggal),
            'kpa' => $kpa,
            'lampiran' => $lampiran,
        ];
    }

    public function renderPdf(Honor $honor, string $nomorSk = 'B-.../61040/KP.000/2026', string $diktumLampiran = 'KESATU'): Response
    {
        $payload = $this->buildPayload($honor, $nomorSk, $diktumLampiran);

        return Pdf::loadView('pdf.keuangan.sk_kpa', $payload)
            ->setPaper('legal', 'portrait')
            ->stream("sk_kpa_{$honor->id}.pdf");
    }
}
