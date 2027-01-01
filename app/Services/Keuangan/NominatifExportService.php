<?php

namespace App\Services\Keuangan;

use App\Models\AlokasiHonor;
use App\Models\Honor;
use App\Models\Kegiatan;
use App\Models\NomorSurat;
use App\Models\Pegawai;
use App\Models\Sipancong\Pengajuan;
use App\Supports\Constants;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Generator Daftar Nominatif / Daftar Penerimaan sesuai format BPS Mempawah.
 * Kolom Nomor Rekening disertakan pada akhir tabel (mengikuti contoh SPJ riil)
 * dan otomatis terisi apabila data rekening tersedia pada model mitra/pegawai.
 */
class NominatifExportService
{
    /**
     * @return array{
     *     judul: string,
     *     subjudul: string,
     *     satker: string,
     *     ibukota: string,
     *     pok_meta: array<string, string>,
     *     satuan_label: string,
     *     tanggal: string,
     *     ppk: Pegawai|null,
     *     rows: list<array{
     *         no: int,
     *         nama: string,
     *         identitas: string,
     *         peran: string,
     *         volume: float,
     *         tarif: float,
     *         bruto: float,
     *         pph21_rate: float,
     *         pph21: float,
     *         netto: float,
     *         nomor_rekening: string
     *     }>,
     *     total_volume: float,
     *     total_bruto: float,
     *     total_pph21: float,
     *     total_netto: float,
     *     terbilang_netto: string
     * }
     */
    public function buildFromHonor(Honor $honor, ?float $pph21Rate = null): array
    {
        $honor->loadMissing(['kegiatanManmit', 'alokasiHonors.mitra']);
        $rate = $pph21Rate ?? (float) config('dokter_v.pph21_default_rate', 0.0);

        $rows = [];
        $no = 1;
        $totalBruto = 0.0;
        $totalPph = 0.0;
        $totalNetto = 0.0;

        foreach ($honor->alokasiHonors as $alokasi) {
            $volume = (float) ($alokasi->target_per_satuan_honor ?? 0);
            $tarif = (float) ($honor->harga_per_satuan ?? 0);
            $bruto = (float) ($alokasi->total_honor ?? ($volume * $tarif));
            $pph = round($bruto * $rate);
            $netto = $bruto - $pph;

            $rows[] = [
                'no' => $no++,
                'nama' => (string) ($alokasi->mitra->nama_1 ?? '-'),
                'identitas' => (string) ($alokasi->mitra->id_sobat ?? '-'),
                'peran' => (string) ($honor->jabatan ?? 'Petugas'),
                'volume' => $volume,
                'tarif' => $tarif,
                'bruto' => $bruto,
                'pph21_rate' => $rate,
                'pph21' => $pph,
                'netto' => $netto,
                'nomor_rekening' => $this->resolveRekening($alokasi->mitra),
            ];

            $totalBruto += $bruto;
            $totalPph += $pph;
            $totalNetto += $netto;
        }

        $isoTanggal = TanggalIndonesiaHelper::isoDate($honor->tanggal_akhir_kegiatan, now()->toDateString()) ?? now()->toDateString();
        $periode = TanggalIndonesiaHelper::range($honor->tanggal_mulai_kegiatan ?? $honor->tanggal_akhir_kegiatan, $honor->tanggal_akhir_kegiatan);
        $pokMeta = $this->extractPokMeta($honor->kegiatanManmit?->kak_induk_json, '521213', 'Belanja Honor Output Kegiatan', $periode, (int) substr($isoTanggal, 0, 4));
        $registeredSk = NomorSurat::query()
            ->where('honor_id', $honor->id)
            ->where('jenis', Constants::JENIS_NOMOR_SK_KPA)
            ->where('status', '!=', Constants::STATUS_NOMOR_SURAT_BATAL)
            ->orderByDesc('perubahan_ke')
            ->orderByDesc('id')
            ->first();
        if ($registeredSk) {
            $pokMeta['dasar_label'] = 'Dasar SK KPA';
            $pokMeta['dasar_nomor'] = $registeredSk->display_nomor
                .($registeredSk->tanggal_nomor ? ' tanggal '.TanggalIndonesiaHelper::format($registeredSk->tanggal_nomor) : '');
        }

        return [
            'judul' => 'DAFTAR PENERIMAAN',
            'subjudul' => trim('Honor '.($honor->jabatan ?? 'Petugas').' '.($honor->kegiatanManmit->nama ?? '')),
            'satker' => config('satker.nama', 'BPS Kabupaten Mempawah'),
            'ibukota' => config('satker.ibukota', 'Mempawah'),
            'pok_meta' => $pokMeta,
            'satuan_label' => (string) ($honor->satuan_honor ?? 'Dokumen'),
            'tanggal' => TanggalIndonesiaHelper::format($isoTanggal),
            'ppk' => Pegawai::getPpkByDate($isoTanggal),
            'rows' => $rows,
            'total_volume' => array_sum(array_column($rows, 'volume')),
            'total_bruto' => $totalBruto,
            'total_pph21' => $totalPph,
            'total_netto' => $totalNetto,
            'terbilang_netto' => strtoupper(TerbilangHelper::rupiah($totalNetto)),
        ];
    }

    /**
     * @return array{
     *     judul: string,
     *     subjudul: string,
     *     satker: string,
     *     ibukota: string,
     *     pok_meta: array<string, string>,
     *     satuan_label: string,
     *     tanggal: string,
     *     ppk: Pegawai|null,
     *     rows: list<array{
     *         no: int,
     *         nama: string,
     *         identitas: string,
     *         peran: string,
     *         volume: float,
     *         tarif: float,
     *         bruto: float,
     *         pph21_rate: float,
     *         pph21: float,
     *         netto: float,
     *         nomor_rekening: string
     *     }>,
     *     total_volume: float,
     *     total_bruto: float,
     *     total_pph21: float,
     *     total_netto: float,
     *     terbilang_netto: string
     * }
     */
    public function buildFromKegiatan(Kegiatan $kegiatan, float $tarifPerUnit = 170_000.0, float $pph21Rate = 0.0): array
    {
        $kegiatan->loadMissing(['penugasans.pegawai', 'penugasans.mitra', 'penugasans.riwayatPengajuan']);

        $rows = [];
        $no = 1;
        $totalBruto = 0.0;
        $totalPph = 0.0;
        $totalNetto = 0.0;

        foreach ($kegiatan->penugasans as $p) {
            $status = $p->riwayatPengajuan->status ?? '';
            if (in_array($status, ['DITOLAK', 'DIBATALKAN'], true)) {
                continue;
            }

            $volume = max(1, (int) (($p->tgl_mulai_tugas && $p->tgl_akhir_tugas)
                ? (Carbon::parse($p->tgl_mulai_tugas)->diffInDays(Carbon::parse($p->tgl_akhir_tugas)) + 1)
                : 1));
            $bruto = $volume * $tarifPerUnit;
            $pph = round($bruto * $pph21Rate);
            $netto = $bruto - $pph;

            $isMitra = $p->mitra !== null;
            $nama = $isMitra ? (string) ($p->mitra->nama_1 ?? '-') : (string) ($p->pegawai->nama ?? '-');
            $identitas = $isMitra ? (string) ($p->mitra->id_sobat ?? '-') : (string) ($p->pegawai->nip ?? '-');

            $rows[] = [
                'no' => $no++,
                'nama' => $nama,
                'identitas' => $identitas,
                'peran' => $isMitra ? 'Mitra' : (string) ($p->pegawai->jabatan ?? 'Pegawai'),
                'volume' => (float) $volume,
                'tarif' => $tarifPerUnit,
                'bruto' => $bruto,
                'pph21_rate' => $pph21Rate,
                'pph21' => $pph,
                'netto' => $netto,
                'nomor_rekening' => $this->resolveRekening($isMitra ? $p->mitra : $p->pegawai),
            ];

            $totalBruto += $bruto;
            $totalPph += $pph;
            $totalNetto += $netto;
        }

        $isoTanggal = TanggalIndonesiaHelper::isoDate($kegiatan->tgl_akhir_perjadin, now()->toDateString()) ?? now()->toDateString();
        $periode = TanggalIndonesiaHelper::range($kegiatan->tgl_awal_perjadin, $kegiatan->tgl_akhir_perjadin);
        $kegiatan->loadMissing(['kegiatanManmit', 'penugasans.suratTugas']);
        $pokMeta = $this->extractPokMeta($kegiatan->kegiatanManmit?->kak_induk_json, '524113', 'Belanja Perjalanan Dinas Dalam Kota', $periode, (int) substr($isoTanggal, 0, 4));
        $stList = $kegiatan->penugasans
            ->map(static fn ($p): ?string => $p->suratTugas?->nomor_surat_tugas)
            ->filter()
            ->unique()
            ->values()
            ->implode(', ');
        if ($stList !== '') {
            $pokMeta['dasar_label'] = 'Dasar Surat Tugas';
            $pokMeta['dasar_nomor'] = $stList;
        } elseif (filled($kegiatan->nomor_surat_referensi)) {
            $pokMeta['dasar_label'] = 'Dasar Surat';
            $pokMeta['dasar_nomor'] = (string) $kegiatan->nomor_surat_referensi;
        }

        return [
            'judul' => 'DAFTAR NOMINATIF',
            'subjudul' => "Transport Lokal / Perjalanan Dinas — {$kegiatan->nama}",
            'satker' => config('satker.nama', 'BPS Kabupaten Mempawah'),
            'ibukota' => config('satker.ibukota', 'Mempawah'),
            'pok_meta' => $pokMeta,
            'satuan_label' => 'Hari',
            'tanggal' => TanggalIndonesiaHelper::format($isoTanggal),
            'ppk' => Pegawai::getPpkByDate($isoTanggal),
            'rows' => $rows,
            'total_volume' => array_sum(array_column($rows, 'volume')),
            'total_bruto' => $totalBruto,
            'total_pph21' => $totalPph,
            'total_netto' => $totalNetto,
            'terbilang_netto' => strtoupper(TerbilangHelper::rupiah($totalNetto)),
        ];
    }

    /**
     * Daftar Nominatif spesifik untuk 1 pengajuan FP BOS:
     * - Bila ada batch `alokasiHonors` (pecah bayar Honor Mitra), gunakan daftar mitra tersebut 1:1.
     * - Bila tidak, gunakan batch `penugasans` (ST/SPD/Translok) seperti sebelumnya.
     *
     * @return array<string, mixed>
     */
    public function buildFromPengajuan(Pengajuan $pengajuan, float $tarifPerUnit = 0.0, float $pph21Rate = 0.0): array
    {
        $pengajuan->loadMissing(['kegiatanManmit', 'alokasiHonors.honor', 'alokasiHonors.mitra', 'penugasans.pegawai', 'penugasans.mitra']);
        $alokasiList = $pengajuan->alokasiHonors;
        if ($alokasiList->isNotEmpty()) {
            return $this->buildFromPengajuanAlokasiHonors($pengajuan, $pph21Rate);
        }

        $penugasans = $pengajuan->penugasans;

        $totalVol = 0;
        $volById = [];
        foreach ($penugasans as $p) {
            $vol = max(1, (int) (($p->tgl_mulai_tugas && $p->tgl_akhir_tugas)
                ? (Carbon::parse($p->tgl_mulai_tugas)->diffInDays(Carbon::parse($p->tgl_akhir_tugas)) + 1)
                : 1));
            $volById[$p->id] = $vol;
            $totalVol += $vol;
        }

        // Bila tarif tidak diisi, hitung otomatis dari nominal FP / total hari agar selalu sinkron dengan BOS
        $effectiveTarif = $tarifPerUnit > 0
            ? $tarifPerUnit
            : ($totalVol > 0 ? round(((float) ($pengajuan->nominal_pengajuan ?? 0)) / $totalVol) : 0.0);

        $rows = [];
        $no = 1;
        $totalBruto = 0.0;
        $totalPph = 0.0;
        $totalNetto = 0.0;

        foreach ($penugasans as $p) {
            $volume = (float) ($volById[$p->id] ?? 1);
            $bruto = $volume * $effectiveTarif;
            $pph = round($bruto * $pph21Rate);
            $netto = $bruto - $pph;

            $isMitra = $p->mitra !== null;
            $rows[] = [
                'no' => $no++,
                'nama' => $isMitra ? (string) ($p->mitra->nama_1 ?? '-') : (string) ($p->pegawai->nama ?? '-'),
                'identitas' => $isMitra ? (string) ($p->mitra->id_sobat ?? '-') : (string) ($p->pegawai->nip ?? '-'),
                'peran' => $isMitra ? 'Mitra Statistik' : (string) ($p->pegawai->jabatan ?? 'Pegawai'),
                'volume' => $volume,
                'tarif' => $effectiveTarif,
                'bruto' => $bruto,
                'pph21_rate' => $pph21Rate,
                'pph21' => $pph,
                'netto' => $netto,
                'nomor_rekening' => $this->resolveRekening($isMitra ? $p->mitra : $p->pegawai),
            ];

            $totalBruto += $bruto;
            $totalPph += $pph;
            $totalNetto += $netto;
        }

        $isoTanggal = TanggalIndonesiaHelper::isoDate($pengajuan->tanggal_pengajuan, now()->toDateString()) ?? now()->toDateString();
        $minTgl = $penugasans->pluck('tgl_mulai_tugas')->filter()->sort()->first() ?? $isoTanggal;
        $maxTgl = $penugasans->pluck('tgl_akhir_tugas')->filter()->sort()->last() ?? $minTgl;
        $periode = TanggalIndonesiaHelper::range($minTgl, $maxTgl);
        $jenisKode = strtoupper((string) ($pengajuan->jenis_belanja_kode ?? ''));
        $isHonor = str_contains($jenisKode, 'HONOR');
        $pokMeta = $this->extractPokMeta(
            $pengajuan->kegiatanManmit?->kak_induk_json,
            $isHonor ? '521213' : '524113',
            $isHonor ? 'Belanja Honor Output Kegiatan' : 'Belanja Perjalanan Dinas Dalam Kota',
            $periode,
            (int) substr($isoTanggal, 0, 4)
        );
        $pengajuan->loadMissing('penugasans.suratTugas');
        $batchSt = $penugasans
            ->map(static fn ($p): ?string => $p->suratTugas?->nomor_surat_tugas)
            ->filter()
            ->unique()
            ->values()
            ->implode(', ');
        if ($batchSt !== '') {
            $pokMeta['dasar_label'] = 'Dasar Surat Tugas';
            $pokMeta['dasar_nomor'] = $batchSt;
        }

        return [
            'judul' => 'DAFTAR PENERIMAAN',
            'subjudul' => trim(($pengajuan->uraian_pengajuan ?: "FP-{$pengajuan->nomor_form_pembayaran}")." (FP {$pengajuan->nomor_form_pembayaran})"),
            'satker' => config('satker.nama', 'BPS Kabupaten Mempawah'),
            'ibukota' => config('satker.ibukota', 'Mempawah'),
            'pok_meta' => $pokMeta,
            'satuan_label' => 'Hari',
            'tanggal' => TanggalIndonesiaHelper::format($isoTanggal),
            'ppk' => Pegawai::getPpkByDate($isoTanggal),
            'rows' => $rows,
            'total_volume' => (float) $totalVol,
            'total_bruto' => $totalBruto,
            'total_pph21' => $totalPph,
            'total_netto' => $totalNetto,
            'terbilang_netto' => strtoupper(TerbilangHelper::rupiah($totalNetto)),
        ];
    }

    /**
     * Daftar Penerimaan Honor spesifik untuk batch `sp_pengajuan_alokasi_honor` (pecah bayar/termin).
     *
     * @return array<string, mixed>
     */
    private function buildFromPengajuanAlokasiHonors(Pengajuan $pengajuan, float $pph21Rate = 0.0): array
    {
        $alokasiList = $pengajuan->alokasiHonors;
        $rate = $pph21Rate > 0 ? $pph21Rate : (float) config('dokter_v.pph21_default_rate', 0.0);

        $rows = [];
        $no = 1;
        $totalVol = 0.0;
        $totalBruto = 0.0;
        $totalPph = 0.0;
        $totalNetto = 0.0;
        $satuanLabel = 'Dokumen';

        foreach ($alokasiList as $alokasi) {
            $honor = $alokasi->honor;
            if ($honor !== null && filled($honor->satuan_honor)) {
                $satuanLabel = (string) $honor->satuan_honor;
            }
            $volume = (float) ($alokasi->target_per_satuan_honor ?? 0);
            $tarif = (float) ($honor->harga_per_satuan ?? 0);
            $pivotBatch = $alokasi->pivot->nominal_batch ?? null;
            $bruto = ($pivotBatch !== null && (float) $pivotBatch > 0)
                ? (float) $pivotBatch
                : (float) ($alokasi->total_honor ?? ($volume * $tarif));
            $pph = round($bruto * $rate);
            $netto = $bruto - $pph;

            $rows[] = [
                'no' => $no++,
                'nama' => (string) ($alokasi->mitra->nama_1 ?? '-'),
                'identitas' => (string) ($alokasi->mitra->id_sobat ?? '-'),
                'peran' => (string) ($honor->jabatan ?? 'Petugas'),
                'volume' => $volume,
                'tarif' => $tarif,
                'bruto' => $bruto,
                'pph21_rate' => $rate,
                'pph21' => $pph,
                'netto' => $netto,
                'nomor_rekening' => $this->resolveRekening($alokasi->mitra),
            ];

            $totalVol += $volume;
            $totalBruto += $bruto;
            $totalPph += $pph;
            $totalNetto += $netto;
        }

        $isoTanggal = TanggalIndonesiaHelper::isoDate($pengajuan->tanggal_pengajuan, now()->toDateString()) ?? now()->toDateString();
        /** @var AlokasiHonor|null $firstAlokasi */
        $firstAlokasi = $alokasiList->first();
        $firstHonor = $firstAlokasi !== null ? $firstAlokasi->honor : null;
        $periode = TanggalIndonesiaHelper::range(
            $firstHonor !== null ? ($firstHonor->tanggal_mulai_kegiatan ?? $firstHonor->tanggal_akhir_kegiatan ?? $isoTanggal) : $isoTanggal,
            $firstHonor !== null ? ($firstHonor->tanggal_akhir_kegiatan ?? $isoTanggal) : $isoTanggal
        );
        $effectiveManmit = $pengajuan->kegiatanManmit?->resolveEffectiveKakManmit();
        $pokMeta = $this->extractPokMeta(
            $effectiveManmit?->kak_induk_json,
            '521213',
            'Belanja Honor Output Kegiatan',
            $periode,
            (int) substr($isoTanggal, 0, 4)
        );
        $honorIds = $alokasiList->pluck('honor_id')->filter()->unique()->values()->all();
        if ($honorIds !== []) {
            $sks = NomorSurat::query()
                ->whereIn('honor_id', $honorIds)
                ->where('jenis', Constants::JENIS_NOMOR_SK_KPA)
                ->where('status', '!=', Constants::STATUS_NOMOR_SURAT_BATAL)
                ->orderByDesc('perubahan_ke')
                ->orderByDesc('id')
                ->get()
                ->unique('honor_id');
            if ($sks->isNotEmpty()) {
                $pokMeta['dasar_label'] = 'Dasar SK KPA';
                $pokMeta['dasar_nomor'] = $sks->map(
                    static fn (NomorSurat $s): string => $s->display_nomor.($s->tanggal_nomor ? ' tanggal '.TanggalIndonesiaHelper::format($s->tanggal_nomor) : '')
                )->implode(', ');
            }
        }

        return [
            'judul' => 'DAFTAR PENERIMAAN',
            'subjudul' => trim(($pengajuan->uraian_pengajuan ?: "FP-{$pengajuan->nomor_form_pembayaran}")." (FP {$pengajuan->nomor_form_pembayaran})"),
            'satker' => config('satker.nama', 'BPS Kabupaten Mempawah'),
            'ibukota' => config('satker.ibukota', 'Mempawah'),
            'pok_meta' => $pokMeta,
            'satuan_label' => $satuanLabel,
            'tanggal' => TanggalIndonesiaHelper::format($isoTanggal),
            'ppk' => Pegawai::getPpkByDate($isoTanggal),
            'rows' => $rows,
            'total_volume' => $totalVol,
            'total_bruto' => $totalBruto,
            'total_pph21' => $totalPph,
            'total_netto' => $totalNetto,
            'terbilang_netto' => strtoupper(TerbilangHelper::rupiah($totalNetto)),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function renderPdf(array $data, string $filename = 'daftar_nominatif.pdf'): Response
    {
        return Pdf::loadView('pdf.keuangan.nominatif', $data)
            ->setPaper('a4', 'portrait')
            ->stream($filename);
    }

    /**
     * Ekstrak header hierarki POK untuk bagian atas Daftar Nominatif BPS.
     *
     * @param  array<string, mixed>|null  $kakJson
     * @return array<string, string>
     */
    private function extractPokMeta(?array $kakJson, string $defaultAkun, string $defaultAkunLabel, string $periode, int $tahun): array
    {
        $items = is_array($kakJson['pok_items'] ?? null) ? $kakJson['pok_items'] : [];
        $matched = (new KakPokContextService)->findBestItemForAkun($items, [$defaultAkun]);
        $first = is_array($matched) ? $matched : [];

        $prog = trim((string) ($first['uraian_program'] ?? ''));
        $keg = trim(implode(' ', array_filter([$first['uraian_kegiatan'] ?? '', ! empty($first['kode_kegiatan']) ? "({$first['kode_kegiatan']})" : ''])));
        $kro = trim(implode(' ', array_filter([$first['uraian_kro'] ?? '', ! empty($first['kode_kro']) ? "({$first['kode_kegiatan']}.{$first['kode_kro']})" : ''])));
        $ro = trim(implode(' ', array_filter([$first['uraian_ro'] ?? '', ! empty($first['kode_ro']) ? "({$first['kode_kegiatan']}.{$first['kode_kro']}.{$first['kode_ro']})" : ''])));
        $komp = trim(implode(' ', array_filter([$first['uraian_komponen'] ?? '', ! empty($first['kode_komponen']) ? "({$first['kode_komponen']}.{$first['kode_subkomponen']})" : ''])));

        return [
            'program' => $prog !== '' ? $prog.' (054.01.'.($first['kode_program'] ?? 'GG').')' : (string) config('satker.program_default', 'Program Penyediaan dan Pelayanan Informasi Statistik (054.01.GG)'),
            'kegiatan' => $keg !== '' ? $keg : '-',
            'kro' => $kro !== '' ? $kro : '-',
            'output' => $ro !== '' ? $ro : '-',
            'komponen' => $komp !== '' ? $komp : '-',
            'akun' => "{$defaultAkunLabel} ({$defaultAkun})",
            'periode' => $periode,
            'tahun_anggaran' => (string) ($kakJson['pok_snapshot']['tahun'] ?? $tahun),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function downloadExcel(array $data, string $filename = 'daftar_nominatif.xlsx'): BinaryFileResponse
    {
        $exportRows = array_map(
            static fn (array $r): array => [
                $r['no'],
                $r['nama'],
                $r['identitas'],
                $r['peran'],
                $r['volume'],
                $r['tarif'],
                $r['bruto'],
                $r['pph21'],
                $r['netto'],
                (string) ($r['nomor_rekening'] ?? ''),
            ],
            $data['rows'] ?? []
        );

        $totalVolume = (float) ($data['total_volume'] ?? array_sum(array_column($data['rows'] ?? [], 'volume')));
        $totalBruto = (float) ($data['total_bruto'] ?? array_sum(array_column($data['rows'] ?? [], 'bruto')));
        $totalPph = (float) ($data['total_pph21'] ?? array_sum(array_column($data['rows'] ?? [], 'pph21')));
        $totalNetto = (float) ($data['total_netto'] ?? array_sum(array_column($data['rows'] ?? [], 'netto')));
        $terbilangText = (string) ($data['terbilang_netto'] ?? strtoupper(TerbilangHelper::rupiah($totalNetto)));

        $exportRows[] = ['', 'JUMLAH', '', '', $totalVolume, '', $totalBruto, $totalPph, $totalNetto, ''];
        $exportRows[] = ['', 'TERBILANG: '.$terbilangText, '', '', '', '', '', '', '', ''];

        $export = new class($exportRows) implements FromArray, WithHeadings
        {
            /** @param list<list<int|float|string>> $rows */
            public function __construct(private readonly array $rows) {}

            /** @return list<list<int|float|string>> */
            public function array(): array
            {
                return $this->rows;
            }

            /** @return list<string> */
            public function headings(): array
            {
                return ['No', 'Nama', 'NIP / ID Sobat', 'Jabatan / Peran', 'Volume', 'Tarif (Rp)', 'Bruto (Rp)', 'PPh 21 (Rp)', 'Netto (Rp)', 'Nomor Rekening'];
            }
        };

        return Excel::download($export, $filename);
    }

    /**
     * Ambil nomor rekening secara defensif apabila kolom tersedia pada model mitra/pegawai.
     */
    private function resolveRekening(?object $model): string
    {
        if ($model === null) {
            return '';
        }

        foreach (['nomor_rekening', 'no_rekening', 'rekening_bank', 'rekening'] as $attr) {
            $val = $model->{$attr} ?? null;
            if (is_string($val) && trim($val) !== '') {
                return trim($val);
            }
        }

        return '';
    }
}
