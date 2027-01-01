<?php

namespace App\Services\Keuangan;

use App\Models\Pegawai;
use App\Models\Penugasan;
use App\Services\SuratTugas\TranslokDeepLinkService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

/**
 * Generator PDF Surat Pernyataan Tidak Menggunakan Kendaraan Dinas (Non-Randis).
 *
 * Otomatis mencantumkan No. ST (untuk TRANSLOK [Biasa]) atau No. SPD (untuk JLN / SPPD).
 */
class NonRandisDocumentService
{
    /**
     * @return array<string, mixed>
     */
    public function buildPayload(Penugasan $penugasan): array
    {
        $penugasan->loadMissing(['pegawai', 'mitra', 'kegiatan', 'suratTugas', 'suratPerjadin', 'tujuanSuratTugas']);
        $isSpd = TranslokDeepLinkService::requiresSpd((string) $penugasan->jenis_surat_tugas);

        $nomorReferensiLabel = $isSpd ? 'Nomor SPD' : 'Nomor Surat Tugas';
        $nomorReferensi = $isSpd
            ? ($penugasan->suratPerjadin->nomor_surat_perjadin ?? $penugasan->suratTugas->nomor_surat_tugas ?? '-')
            : ($penugasan->suratTugas->nomor_surat_tugas ?? '-');

        $isMitra = $penugasan->mitra !== null;
        $nama = $isMitra ? (string) ($penugasan->mitra->nama_1 ?? '-') : (string) ($penugasan->pegawai->nama ?? '-');
        $identitasLabel = $isMitra ? 'ID Sobat' : 'NIP';
        $identitas = $isMitra ? (string) ($penugasan->mitra->id_sobat ?? '-') : (string) ($penugasan->pegawai->nip ?? '-');
        $jabatan = $isMitra ? 'Mitra Statistik' : (string) ($penugasan->pegawai->jabatan ?? '-');

        $isoTanggal = TanggalIndonesiaHelper::isoDate($penugasan->tgl_akhir_tugas, now()->toDateString()) ?? now()->toDateString();

        $tujuanList = $penugasan->tujuanSuratTugas
            ->pluck('nama_tempat_tujuan')
            ->filter()
            ->implode(', ');
        $tujuan = $tujuanList !== '' ? $tujuanList : (string) ($penugasan->nama_tempat_tujuan ?? '-');

        $satker = (string) config('satker.nama', 'BPS Kabupaten Mempawah');

        return [
            'satker' => $satker,
            'ibukota' => config('satker.ibukota', 'Mempawah'),
            'nama' => $nama,
            'identitas_label' => $identitasLabel,
            'identitas' => $identitas,
            'pangkat_golongan' => $isMitra ? '-' : (string) ($penugasan->pegawai->pangkat_golongan ?? '-'),
            'jabatan' => $jabatan,
            'unit_kerja' => $isMitra ? $satker : (string) ($penugasan->pegawai->unit_kerja ?: $satker),
            'kegiatan' => (string) ($penugasan->kegiatan->nama ?? $penugasan->maksud_perjadin ?? '-'),
            'tujuan' => $tujuan,
            'tgl_mulai' => TanggalIndonesiaHelper::format($penugasan->tgl_mulai_tugas),
            'tgl_akhir' => TanggalIndonesiaHelper::format($penugasan->tgl_akhir_tugas),
            'nomor_referensi_label' => $nomorReferensiLabel,
            'nomor_referensi' => $nomorReferensi,
            'is_spd' => $isSpd,
            'tanggal' => TanggalIndonesiaHelper::format($isoTanggal),
            'ppk' => Pegawai::getPpkByDate($isoTanggal),
        ];
    }

    public function renderPdf(Penugasan $penugasan): Response
    {
        $payload = $this->buildPayload($penugasan);

        return Pdf::loadView('pdf.keuangan.non_randis', $payload)
            ->setPaper('a4', 'portrait')
            ->stream("non_randis_{$penugasan->id}.pdf");
    }
}
