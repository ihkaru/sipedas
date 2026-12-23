<?php

namespace App\Services\Keuangan;

use App\Models\Pegawai;
use App\Models\Penugasan;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

/**
 * Generator PDF Perincian Biaya Perjadin (UH + Transport/BBM 1:10 + 30% Lumpsum Hotel PMK 119/2023)
 * serta Daftar Pengeluaran Riil (DPR) untuk Supervisi Dalam Kota (3A).
 */
class PerincianDanDprService
{
    /**
     * Hitung biaya BBM Pertamax dengan rasio standar 1:10 (km / 10 * harga per liter).
     */
    public static function hitungBbmRasio10(float $jarakKmPp, float $hargaPerLiter = 12_950.0): float
    {
        if ($jarakKmPp <= 0 || $hargaPerLiter <= 0) {
            return 0.0;
        }

        return round(($jarakKmPp / 10.0) * $hargaPerLiter);
    }

    /**
     * Hitung 30% lumpsum penginapan sesuai PMK 119/2023 Ps. 8(5).
     */
    public static function hitungPenginapanLumpsum30(float $tarifHotelSbm, int $malam): float
    {
        if ($tarifHotelSbm <= 0 || $malam <= 0) {
            return 0.0;
        }

        return round($tarifHotelSbm * 0.30 * $malam);
    }

    /**
     * @param  array{uang_harian?: float, hari?: int, transport_riil?: float, jarak_km_pp?: float, harga_bbm?: float, hotel_riil?: float, tarif_hotel_sbm?: float, malam_lumpsum?: int}  $komponen
     * @return array<string, mixed>
     */
    public function buildPerincianPayload(Penugasan $penugasan, array $komponen = []): array
    {
        $penugasan->loadMissing(['pegawai', 'mitra', 'kegiatan', 'suratTugas', 'suratPerjadin', 'tujuanSuratTugas']);
        $durasi = ($penugasan->tgl_mulai_tugas && $penugasan->tgl_akhir_tugas)
            ? (Carbon::parse($penugasan->tgl_mulai_tugas)->diffInDays(Carbon::parse($penugasan->tgl_akhir_tugas)) + 1)
            : 1;
        $hari = max(1, (int) ($komponen['hari'] ?? $durasi));
        $uhSatuan = (float) ($komponen['uang_harian'] ?? 150_000.0);
        $uhTotal = $uhSatuan * $hari;

        $transportRiil = (float) ($komponen['transport_riil'] ?? 0.0);
        $bbmTotal = isset($komponen['jarak_km_pp'])
            ? self::hitungBbmRasio10((float) $komponen['jarak_km_pp'], (float) ($komponen['harga_bbm'] ?? 12_950.0))
            : 0.0;

        $hotelRiil = (float) ($komponen['hotel_riil'] ?? 0.0);
        $hotelLumpsum = isset($komponen['tarif_hotel_sbm'], $komponen['malam_lumpsum'])
            ? self::hitungPenginapanLumpsum30((float) $komponen['tarif_hotel_sbm'], (int) $komponen['malam_lumpsum'])
            : 0.0;

        $items = [
            ['uraian' => "Uang Harian ({$hari} hari × Rp ".number_format($uhSatuan, 0, ',', '.').')', 'jumlah' => $uhTotal, 'keterangan' => 'Lumpsum'],
        ];
        if ($transportRiil > 0) {
            $items[] = ['uraian' => 'Biaya Transport (At-Cost / DPR)', 'jumlah' => $transportRiil, 'keterangan' => 'Riil'];
        }
        if ($bbmTotal > 0) {
            $items[] = ['uraian' => "BBM Rasio 1:10 ({$komponen['jarak_km_pp']} km PP)", 'jumlah' => $bbmTotal, 'keterangan' => 'At-Cost'];
        }
        if ($hotelRiil > 0) {
            $items[] = ['uraian' => 'Biaya Penginapan (At-Cost)', 'jumlah' => $hotelRiil, 'keterangan' => 'Bill Hotel'];
        }
        if ($hotelLumpsum > 0) {
            $items[] = ['uraian' => "Penginapan 30% Lumpsum ({$komponen['malam_lumpsum']} malam)", 'jumlah' => $hotelLumpsum, 'keterangan' => 'PMK 119/2023 Ps. 8(5)'];
        }

        $total = array_sum(array_column($items, 'jumlah'));
        $isoTanggal = TanggalIndonesiaHelper::isoDate($penugasan->tgl_akhir_tugas, now()->toDateString()) ?? now()->toDateString();
        $bendaharaNip = config('satker.pejabat.nip_bendahara');
        $bendahara = $bendaharaNip ? Pegawai::where('nip', $bendaharaNip)->first() : null;
        $tujuanList = $penugasan->tujuanSuratTugas
            ->pluck('nama_tempat_tujuan')
            ->filter()
            ->implode(', ');
        $tempatTugas = $tujuanList !== '' ? $tujuanList : (string) ($penugasan->nama_tempat_tujuan ?? '-');
        $isMitra = $penugasan->mitra !== null;
        $dibayarSemula = (float) ($komponen['dibayar_semula'] ?? 0.0);

        return [
            'satker' => config('satker.nama', 'BPS Kabupaten Mempawah'),
            'ibukota' => config('satker.ibukota', 'Mempawah'),
            'penugasan' => $penugasan,
            'nama' => (string) ($isMitra ? ($penugasan->mitra->nama_1 ?? '-') : ($penugasan->pegawai->nama ?? '-')),
            'identitas_label' => $isMitra ? 'ID Sobat' : 'NIP',
            'identitas' => (string) ($isMitra ? ($penugasan->mitra->id_sobat ?? '-') : ($penugasan->pegawai->nip ?? '-')),
            'golongan' => $isMitra ? '-' : (string) ($penugasan->pegawai->pangkat_golongan ?? '-'),
            'tempat_tugas' => $tempatTugas,
            'lamanya_tugas' => $hari.' ('.trim(str_replace(' rupiah', '', ucfirst(TerbilangHelper::rupiah((float) $hari)))).') Hari',
            'nomor_spd' => (string) ($penugasan->suratPerjadin->nomor_surat_perjadin ?? $penugasan->suratTugas->nomor_surat_tugas ?? '-'),
            'lampiran_label' => $penugasan->suratPerjadin?->nomor_surat_perjadin ? 'Lampiran SPD Nomor' : 'Lampiran ST Nomor',
            'tanggal_st' => TanggalIndonesiaHelper::format($penugasan->tgl_pengajuan_tugas ?? $penugasan->tgl_mulai_tugas ?? $isoTanggal),
            'items' => $items,
            'total' => $total,
            'dibayar_semula' => $dibayarSemula,
            'sisa_kurang_lebih' => $total - $dibayarSemula,
            'terbilang' => TerbilangHelper::rupiah($total),
            'tanggal' => TanggalIndonesiaHelper::format($isoTanggal),
            'ppk' => Pegawai::getPpkByDate($isoTanggal),
            'bendahara' => $bendahara,
        ];
    }

    /**
     * @param  array{uang_harian?: float, hari?: int, transport_riil?: float, jarak_km_pp?: float, harga_bbm?: float, hotel_riil?: float, tarif_hotel_sbm?: float, malam_lumpsum?: int}  $komponen
     */
    public function renderPerincianPdf(Penugasan $penugasan, array $komponen = []): Response
    {
        return Pdf::loadView('pdf.keuangan.perincian_biaya', $this->buildPerincianPayload($penugasan, $komponen))
            ->setPaper('a4', 'portrait')
            ->stream("perincian_biaya_{$penugasan->id}.pdf");
    }

    /**
     * @param  list<array{uraian: string, jumlah: float, keterangan?: string}>  $pengeluaran
     */
    public function renderDprPdf(Penugasan $penugasan, array $pengeluaran = []): Response
    {
        $penugasan->loadMissing(['pegawai', 'mitra', 'kegiatan', 'suratTugas', 'suratPerjadin', 'tujuanSuratTugas']);
        if (empty($pengeluaran)) {
            $tujuanList = $penugasan->tujuanSuratTugas
                ->pluck('nama_tempat_tujuan')
                ->filter()
                ->implode(', ');
            $tujuan = $tujuanList !== '' ? $tujuanList : (string) ($penugasan->nama_tempat_tujuan ?? 'lokasi tugas');
            $pengeluaran = [
                ['uraian' => "Transportasi Lokal ke {$tujuan}", 'jumlah' => 150_000.0, 'keterangan' => ''],
            ];
        }

        $total = (float) array_sum(array_column($pengeluaran, 'jumlah'));
        $isoTanggal = TanggalIndonesiaHelper::isoDate($penugasan->tgl_akhir_tugas, now()->toDateString()) ?? now()->toDateString();
        $isMitra = $penugasan->mitra !== null;

        return Pdf::loadView('pdf.keuangan.dpr', [
            'satker' => config('satker.nama', 'BPS Kabupaten Mempawah'),
            'ibukota' => config('satker.ibukota', 'Mempawah'),
            'penugasan' => $penugasan,
            'is_mitra' => $isMitra,
            'nama' => (string) ($isMitra ? ($penugasan->mitra->nama_1 ?? '-') : ($penugasan->pegawai->nama ?? '-')),
            'identitas_label' => $isMitra ? 'ID Sobat' : 'NIP',
            'identitas' => (string) ($isMitra ? ($penugasan->mitra->id_sobat ?? '-') : ($penugasan->pegawai->nip ?? '-')),
            'jabatan' => (string) ($isMitra ? 'Mitra Statistik' : ($penugasan->pegawai->jabatan ?? '-')),
            'nomor_spd' => (string) ($penugasan->suratPerjadin->nomor_surat_perjadin ?? $penugasan->suratTugas->nomor_surat_tugas ?? '-'),
            'dasar_label' => $penugasan->suratPerjadin?->nomor_surat_perjadin ? 'Berdasarkan Surat Perjalanan Dinas (SPD)' : 'Berdasarkan Surat Tugas (ST)',
            'tanggal_st' => TanggalIndonesiaHelper::format($penugasan->tgl_pengajuan_tugas ?? $penugasan->tgl_mulai_tugas ?? $isoTanggal),
            'pengeluaran' => $pengeluaran,
            'total' => $total,
            'terbilang' => TerbilangHelper::rupiah($total),
            'tanggal' => TanggalIndonesiaHelper::format($isoTanggal),
            'ppk' => Pegawai::getPpkByDate($isoTanggal),
        ])->setPaper('a4', 'portrait')->stream("dpr_{$penugasan->id}.pdf");
    }
}
