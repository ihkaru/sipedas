<?php

namespace App\Services\Keuangan;

use App\Models\AlokasiHonor;
use App\Models\Kegiatan;
use App\Models\NomorSurat;
use App\Models\Pegawai;
use App\Models\Penugasan;
use App\Models\Sipancong\Pengajuan;
use App\Supports\Constants;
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

    /**
     * Render Kuitansi 1:1 per pengajuan FP BOS (hanya penerima di dalam batch FP tersebut).
     */
    public function renderFromPengajuan(Pengajuan $pengajuan, ?float $nominalOverride = null, ?string $nomorBukti = null): Response
    {
        $pengajuan->loadMissing([
            'kegiatan',
            'alokasiHonors.honor',
            'alokasiHonors.mitra',
            'penugasans.pegawai',
            'penugasans.mitra',
            'penugasans.suratTugas',
            'penugasans.tujuanSuratTugas',
        ]);
        $tgl = TanggalIndonesiaHelper::isoDate($pengajuan->tanggal_pengajuan, now()->toDateString()) ?? now()->toDateString();

        // Kasus Honor Mitra batch (`sp_pengajuan_alokasi_honor`)
        if ($pengajuan->alokasiHonors->isNotEmpty() && $pengajuan->penugasans->isEmpty()) {
            $alokasiList = $pengajuan->alokasiHonors;
            /** @var AlokasiHonor|null $firstAh */
            $firstAh = $alokasiList->first();
            $firstMitra = $firstAh !== null ? $firstAh->mitra : null;
            $sumBatch = $alokasiList->sum(static fn ($ah): float => ($ah->pivot->nominal_batch !== null && (float) $ah->pivot->nominal_batch > 0)
                ? (float) $ah->pivot->nominal_batch
                : (float) ($ah->total_honor ?? 0));
            $nominal = ($nominalOverride !== null && $nominalOverride > 0)
                ? $nominalOverride
                : ((float) ($pengajuan->nominal_pengajuan ?? 0) > 0 ? (float) $pengajuan->nominal_pengajuan : (float) $sumBatch);

            $honorIds = $alokasiList->pluck('honor_id')->filter()->unique()->values()->all();
            $skNomor = '-';
            $skTanggal = null;
            if ($honorIds !== []) {
                $sk = NomorSurat::query()
                    ->whereIn('honor_id', $honorIds)
                    ->where('jenis', Constants::JENIS_NOMOR_SK_KPA)
                    ->where('status', '!=', Constants::STATUS_NOMOR_SURAT_BATAL)
                    ->orderByDesc('perubahan_ke')
                    ->orderByDesc('id')
                    ->first();
                if ($sk !== null) {
                    $skNomor = $sk->display_nomor;
                    $skTanggal = $sk->tanggal_nomor;
                }
            }

            $namaPenerima = $alokasiList->count() === 1 && $firstMitra !== null
                ? (string) $firstMitra->nama_1
                : null;
            $identitasPenerima = $alokasiList->count() === 1 && $firstMitra !== null
                ? ('ID Sobat. '.$firstMitra->id_sobat)
                : '-';

            $payload = $this->buildPayload(
                keperluan: (string) ($pengajuan->uraian_pengajuan ?: "Pembayaran Honor FP {$pengajuan->nomor_form_pembayaran}"),
                nominal: $nominal,
                tanggal: $tgl,
                namaPenerima: $namaPenerima,
                identitasPenerima: $identitasPenerima,
                nomorBukti: $nomorBukti ?? ($pengajuan->nomor_bukti_kuitansi ?: "FP-{$pengajuan->nomor_form_pembayaran}"),
                nomorSt: $skNomor,
                tanggalSt: $skTanggal,
                lokasiTugas: null,
            );

            return Pdf::loadView('pdf.keuangan.kuitansi', $payload)
                ->setPaper('a4', 'portrait')
                ->stream("kuitansi_fp_{$pengajuan->id}.pdf");
        }

        $stList = $pengajuan->penugasans;
        $first = $stList->first();

        $nomorStList = $stList
            ->map(static fn ($p): ?string => $p->suratTugas?->nomor_surat_tugas)
            ->filter()
            ->unique()
            ->values()
            ->implode(', ');
        $nomorSt = $nomorStList !== ''
            ? $nomorStList
            : ($pengajuan->kegiatan?->nomor_surat_referensi ?: '-');

        $nominal = ($nominalOverride !== null && $nominalOverride > 0)
            ? $nominalOverride
            : (float) ($pengajuan->nominal_pengajuan ?? 0);

        $namaPenerima = null;
        $identitasPenerima = null;
        if ($stList->count() === 1 && $first !== null) {
            $namaPenerima = $first->mitra->nama_1 ?? $first->pegawai->nama ?? null;
            $identitasPenerima = $first->mitra !== null
                ? ('ID Sobat. '.$first->mitra->id_sobat)
                : ($first->pegawai?->nip ? ('NIP. '.$first->pegawai->nip) : '-');
        }

        $lokasi = $stList
            ->flatMap(static fn ($p) => $p->tujuanSuratTugas->pluck('nama_tempat_tujuan'))
            ->filter()
            ->unique()
            ->implode(', ');

        $payload = $this->buildPayload(
            keperluan: (string) ($pengajuan->uraian_pengajuan ?: "Pembayaran FP {$pengajuan->nomor_form_pembayaran}"),
            nominal: $nominal,
            tanggal: $tgl,
            namaPenerima: $namaPenerima,
            identitasPenerima: $identitasPenerima,
            nomorBukti: $nomorBukti ?? ($pengajuan->nomor_bukti_kuitansi ?: "FP-{$pengajuan->nomor_form_pembayaran}"),
            nomorSt: $nomorSt,
            tanggalSt: $first->tgl_pengajuan_tugas ?? $tgl,
            lokasiTugas: $lokasi !== '' ? $lokasi : null,
        );

        return Pdf::loadView('pdf.keuangan.kuitansi', $payload)
            ->setPaper('a4', 'portrait')
            ->stream("kuitansi_fp_{$pengajuan->id}.pdf");
    }

    /**
     * Render Kuitansi perorangan untuk 1 Surat Tugas / Penugasan (ideal untuk Translok / JLN).
     */
    public function renderFromPenugasan(Penugasan $penugasan, float $nominal = 0, ?string $nomorBukti = null): Response
    {
        $penugasan->loadMissing(['pegawai', 'mitra', 'kegiatan', 'suratTugas', 'tujuanSuratTugas']);
        $tgl = TanggalIndonesiaHelper::isoDate($penugasan->tgl_akhir_tugas, now()->toDateString()) ?? now()->toDateString();
        $isMitra = $penugasan->mitra !== null;
        $lokasi = $penugasan->tujuanSuratTugas->pluck('nama_tempat_tujuan')->filter()->implode(', ');

        $payload = $this->buildPayload(
            keperluan: 'Biaya '.($penugasan->kegiatan->nama ?? $penugasan->maksud_perjadin ?? 'Perjalanan Dinas'),
            nominal: $nominal,
            tanggal: $tgl,
            namaPenerima: $isMitra ? ($penugasan->mitra->nama_1 ?? '-') : ($penugasan->pegawai->nama ?? '-'),
            identitasPenerima: $isMitra ? ('ID Sobat. '.($penugasan->mitra->id_sobat ?? '-')) : ('NIP. '.($penugasan->pegawai->nip ?? '-')),
            nomorBukti: $nomorBukti ?? '-',
            nomorSt: $penugasan->suratTugas->nomor_surat_tugas ?? '-',
            tanggalSt: $penugasan->tgl_pengajuan_tugas ?? $penugasan->tgl_mulai_tugas ?? $tgl,
            lokasiTugas: $lokasi !== '' ? $lokasi : null,
        );

        return Pdf::loadView('pdf.keuangan.kuitansi', $payload)
            ->setPaper('a4', 'portrait')
            ->stream("kuitansi_st_{$penugasan->id}.pdf");
    }
}
