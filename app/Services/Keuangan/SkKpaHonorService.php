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
    public function buildPayload(
        Honor $honor,
        string $nomorSk = 'B-.../61040/KP.000/2026',
        string $diktumLampiran = 'KESATU',
        ?string $tanggalDitetapkan = null,
        ?string $tanggalBerlaku = null,
    ): array {
        $honor->loadMissing(['kegiatanManmit', 'alokasiHonors.mitra']);
        $isoTanggal = TanggalIndonesiaHelper::isoDate($tanggalDitetapkan ?? $honor->tanggal_akhir_kegiatan, now()->toDateString()) ?? now()->toDateString();
        $isoBerlaku = TanggalIndonesiaHelper::isoDate($tanggalBerlaku ?? $isoTanggal, $isoTanggal) ?? $isoTanggal;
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

        $tahun = (int) substr($isoTanggal, 0, 4);
        $satkerNama = (string) config('satker.nama', 'BPS Kabupaten Mempawah');
        $satkerLengkap = str_starts_with(strtoupper($satkerNama), 'BPS ')
            ? 'Badan Pusat Statistik '.substr($satkerNama, 4)
            : $satkerNama;

        return [
            'satker' => $satkerNama,
            'satker_lengkap' => $satkerLengkap,
            'kabkot' => config('satker.kabkot', 'Kabupaten Mempawah'),
            'provinsi' => config('satker.provinsi', 'Kalimantan Barat'),
            'ibukota' => config('satker.ibukota', 'Mempawah'),
            'tahun' => $tahun,
            'dipa_nomor' => config('satker.dipa_nomor', "SP DIPA-054.01.2.428403/{$tahun}"),
            'dipa_tanggal' => config('satker.dipa_tanggal', '1 Desember '.($tahun - 1)),
            'sk_kpa_pusat' => (string) config('satker.sk_kpa_pusat', ''),
            'nomor_sk' => $nomorSk,
            'diktum_lampiran' => strtoupper(trim($diktumLampiran)),
            'kegiatan_nama' => (string) ($honor->kegiatanManmit->nama ?? $honor->id),
            'jabatan' => (string) ($honor->jabatan ?? 'Petugas'),
            'jenis_honor' => (string) ($honor->jenis_honor ?? 'PENDATAAN'),
            'harga_per_satuan' => (float) ($honor->harga_per_satuan ?? 0),
            'satuan_honor' => (string) ($honor->satuan_honor ?? 'Dokumen'),
            'tanggal' => TanggalIndonesiaHelper::format($isoTanggal),
            'tanggal_berlaku' => TanggalIndonesiaHelper::format($isoBerlaku),
            'kpa' => $kpa,
            'lampiran' => $lampiran,
        ];
    }

    public function renderPdf(
        Honor $honor,
        string $nomorSk = 'B-.../61040/KP.000/2026',
        string $diktumLampiran = 'KESATU',
        ?string $tanggalDitetapkan = null,
        ?string $tanggalBerlaku = null,
    ): Response {
        $payload = $this->buildPayload($honor, $nomorSk, $diktumLampiran, $tanggalDitetapkan, $tanggalBerlaku);

        return Pdf::loadView('pdf.keuangan.sk_kpa', $payload)
            ->setPaper('a4', 'portrait')
            ->stream("sk_kpa_{$honor->id}.pdf");
    }
}
