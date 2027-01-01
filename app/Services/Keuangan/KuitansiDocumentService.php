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
use Illuminate\Support\Facades\Cache;

/**
 * Generator PDF Kuitansi F4/A4 dengan terbilang otomatis, PPK dinamis sesuai tanggal,
 * inferensi pintar MAK/pajak, dan dukungan rekanan/katering tanpa tabel master baru.
 */
class KuitansiDocumentService
{
    private const RECENT_PAYEES_CACHE_KEY = 'keuangan:kuitansi_recent_payees_v1';

    /** @var array<string, array{label: string, rate: float}> */
    public const TAX_PRESETS = [
        'none' => ['label' => 'Tanpa Pajak (Bruto)', 'rate' => 0.0],
        'pph23_2' => ['label' => 'PPh 23 (2%)', 'rate' => 0.02],
        'pph22_1_5' => ['label' => 'PPh 22 (1,5%)', 'rate' => 0.015],
        'pph21_5' => ['label' => 'PPh 21 (5%)', 'rate' => 0.05],
        'custom' => ['label' => 'Manual / Lainnya', 'rate' => 0.0],
    ];

    /**
     * @return array<string, string>
     */
    public static function taxPresetOptions(): array
    {
        return array_map(static fn (array $p): string => $p['label'], self::TAX_PRESETS);
    }

    /**
     * @return array{label: string, rate: float, amount: float, netto: float}
     */
    public function calculateTax(
        float $bruto,
        ?string $taxPreset,
        ?string $customLabel = null,
        ?float $customAmount = null,
    ): array {
        $key = ($taxPreset && isset(self::TAX_PRESETS[$taxPreset])) ? $taxPreset : 'none';
        if ($key === 'custom') {
            $amt = max(0.0, round((float) ($customAmount ?? 0)));
            $lbl = trim((string) $customLabel) !== '' ? trim((string) $customLabel) : 'Pajak';

            return [
                'label' => $lbl,
                'rate' => $bruto > 0 ? $amt / $bruto : 0.0,
                'amount' => $amt,
                'netto' => max(0.0, $bruto - $amt),
            ];
        }

        $meta = self::TAX_PRESETS[$key];
        $amount = $meta['rate'] > 0 ? round($bruto * $meta['rate']) : 0.0;

        return [
            'label' => $meta['label'],
            'rate' => $meta['rate'],
            'amount' => $amount,
            'netto' => max(0.0, $bruto - $amount),
        ];
    }

    /**
     * Deteksi pintar MAK, tahun anggaran, tanggal, uraian, & nomor bukti dari data pengajuan existing.
     * Catatan: `tax_preset` default `none` (aman/bruto) karena DB `sp_pengajuan` mencatat nominal bruto;
     * `suggested_tax_note` memberi petunjuk ringan agar pengguna mengonfirmasi dengan Bendahara.
     *
     * @return array{kode_akun: ?string, tax_preset: string, suggested_tax_note: ?string, tahun_anggaran: string, tanggal: string, keperluan: string, nominal: float, nomor_bukti: string, is_vendor_expense: bool}
     */
    public function inferDefaultsFromPengajuan(Pengajuan $pengajuan): array
    {
        $pengajuan->loadMissing('aturanJenisBelanja');
        $uraian = strtolower((string) ($pengajuan->uraian_pengajuan ?? ''));
        $tgl = TanggalIndonesiaHelper::isoDate($pengajuan->tanggal_pembayaran ?? $pengajuan->tanggal_pengajuan, now()->toDateString()) ?? now()->toDateString();
        $tahun = substr($tgl, 0, 4);

        $akun = $pengajuan->aturanJenisBelanja?->akun_prefix;
        $taxNote = null;
        $isVendor = false;

        if (! $akun) {
            if (preg_match('/konsumsi|makan|snack|kudapan|katering|catering/', $uraian)) {
                $akun = '521211';
                $taxNote = 'Konsumsi katering umumnya dikenakan PPh 23 (2%) — pastikan sesuai arahan Bendahara / SSP.';
                $isVendor = true;
            } elseif (preg_match('/cetak|spanduk|banner|percetakan|jilid|fotokopi/', $uraian)) {
                $akun = '521211';
                $isVendor = true;
            } elseif (preg_match('/atk|persediaan|supplies|tinta|kertas|toner/', $uraian)) {
                $akun = '521811';
                $isVendor = true;
            } elseif (preg_match('/bbm|servis|service|pemeliharaan|perbaikan/', $uraian)) {
                $akun = '523121';
                $isVendor = true;
            } elseif (preg_match('/translok|transport lokal/', $uraian)) {
                $akun = '524113';
            } elseif (preg_match('/perjadin|perjalanan dinas|luar kota|sppd/', $uraian)) {
                $akun = '524111';
            } elseif (preg_match('/honor|pengajar|inda|narasumber/', $uraian)) {
                $akun = '521213';
            }
        } elseif (in_array((string) $pengajuan->jenis_belanja_kode, ['9_KONSUMSI', '8A_PERSEDIAAN', '8B_PERCETAKAN', '10_PEMELIHARAAN_LANGGANAN'], true)) {
            $isVendor = true;
            if ($pengajuan->jenis_belanja_kode === '9_KONSUMSI') {
                $taxNote = 'Konsumsi katering umumnya dikenakan PPh 23 (2%) — pastikan sesuai arahan Bendahara / SSP.';
            }
        }

        $nominal = (float) ($pengajuan->nominal_dibayarkan ?? 0) > 0
            ? (float) $pengajuan->nominal_dibayarkan
            : (float) ($pengajuan->nominal_pengajuan ?? 0);

        $nomorBukti = (string) ($pengajuan->nomor_bukti_kuitansi ?: ($pengajuan->nomor_form_pembayaran ? "FP-{$pengajuan->nomor_form_pembayaran}" : ''));

        return [
            'kode_akun' => $akun ?: null,
            'tax_preset' => 'none',
            'suggested_tax_note' => $taxNote,
            'tahun_anggaran' => $tahun,
            'tanggal' => $tgl,
            'keperluan' => (string) ($pengajuan->uraian_pengajuan ?: "Pembayaran FP {$pengajuan->nomor_form_pembayaran}"),
            'nominal' => $nominal,
            'nomor_bukti' => $nomorBukti,
            'is_vendor_expense' => $isVendor,
        ];
    }

    /**
     * Simpan nama rekanan terakhir ke cache (maks 25 entri) untuk autocomplete 1-klik tanpa tabel baru.
     */
    public function rememberPayee(string $nama, ?string $identitas = null): void
    {
        $cleanName = trim($nama);
        if ($cleanName === '') {
            return;
        }
        $existing = Cache::get(self::RECENT_PAYEES_CACHE_KEY, []);
        if (! is_array($existing)) {
            $existing = [];
        }
        $existing[$cleanName] = trim((string) $identitas);
        if (count($existing) > 25) {
            $existing = array_slice($existing, -25, null, true);
        }
        Cache::forever(self::RECENT_PAYEES_CACHE_KEY, $existing);
    }

    /**
     * @return array<string, string> Map nama_rekanan => identitas_npwp_ktp
     */
    public function getRecentPayees(): array
    {
        $cached = Cache::get(self::RECENT_PAYEES_CACHE_KEY, []);

        return is_array($cached) ? $cached : [];
    }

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
        ?string $tahunAnggaran = null,
        ?string $kodeAkun = null,
        ?string $taxPreset = null,
        ?string $nomorFa = null,
        ?string $customTaxLabel = null,
        ?float $customTaxAmount = null,
    ): array {
        $isoTanggal = TanggalIndonesiaHelper::isoDate($tanggal, now()->toDateString()) ?? now()->toDateString();
        $ppk = Pegawai::getPpkByDate($isoTanggal);
        $bendaharaNip = config('satker.pejabat.nip_bendahara');
        $bendahara = $bendaharaNip ? Pegawai::where('nip', $bendaharaNip)->first() : null;
        $tax = $this->calculateTax($nominal, $taxPreset, $customTaxLabel, $customTaxAmount);

        return [
            'satker' => config('satker.nama', 'BPS Kabupaten Mempawah'),
            'ibukota' => config('satker.ibukota', 'Mempawah'),
            'tahun_anggaran' => $tahunAnggaran ?: substr($isoTanggal, 0, 4),
            'kode_akun' => $kodeAkun ?: null,
            'nomor_fa' => $nomorFa ?: null,
            'keperluan' => $keperluan,
            'nominal' => $nominal,
            'tax_label' => $tax['label'],
            'tax_amount' => $tax['amount'],
            'netto' => $tax['netto'],
            'need_meterai' => $nominal >= 5_000_000,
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
     * Render Kuitansi 1:1 per pengajuan FP BOS (mendukung pegawai/mitra maupun rekanan/katering via $overrides).
     *
     * @param  array{nama_penerima?: ?string, identitas_penerima?: ?string, kode_akun?: ?string, tax_preset?: ?string, tahun_anggaran?: ?string, tanggal?: ?string}  $overrides
     */
    public function renderFromPengajuan(
        Pengajuan $pengajuan,
        ?float $nominalOverride = null,
        ?string $nomorBukti = null,
        array $overrides = [],
    ): Response {
        $pengajuan->loadMissing([
            'kegiatan',
            'aturanJenisBelanja',
            'alokasiHonors.honor',
            'alokasiHonors.mitra',
            'penugasans.pegawai',
            'penugasans.mitra',
            'penugasans.suratTugas',
            'penugasans.tujuanSuratTugas',
        ]);
        $defaults = $this->inferDefaultsFromPengajuan($pengajuan);
        $tgl = TanggalIndonesiaHelper::isoDate(
            $overrides['tanggal'] ?? $pengajuan->tanggal_pembayaran ?? $pengajuan->tanggal_pengajuan,
            now()->toDateString(),
        ) ?? now()->toDateString();
        $tahunAnggaran = ! empty($overrides['tahun_anggaran']) ? (string) $overrides['tahun_anggaran'] : $defaults['tahun_anggaran'];
        $kodeAkun = ! empty($overrides['kode_akun']) ? (string) $overrides['kode_akun'] : $defaults['kode_akun'];
        $taxPreset = isset($overrides['tax_preset']) && $overrides['tax_preset'] !== ''
            ? (string) $overrides['tax_preset']
            : 'none';
        $customTaxLabel = isset($overrides['custom_tax_label']) ? (string) $overrides['custom_tax_label'] : null;
        $customTaxAmount = isset($overrides['custom_tax_amount']) && $overrides['custom_tax_amount'] !== ''
            ? (float) $overrides['custom_tax_amount']
            : null;
        $overrideKeperluan = isset($overrides['keperluan']) && trim((string) $overrides['keperluan']) !== ''
            ? trim((string) $overrides['keperluan'])
            : null;
        $hideSt = filter_var($overrides['hide_st'] ?? false, FILTER_VALIDATE_BOOL);
        $overrideNama = isset($overrides['nama_penerima']) && trim((string) $overrides['nama_penerima']) !== ''
            ? trim((string) $overrides['nama_penerima'])
            : null;
        $overrideIdentitas = isset($overrides['identitas_penerima']) && trim((string) $overrides['identitas_penerima']) !== ''
            ? trim((string) $overrides['identitas_penerima'])
            : null;
        if ($overrideNama !== null) {
            $this->rememberPayee($overrideNama, $overrideIdentitas);
        }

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
                keperluan: $overrideKeperluan ?? (string) ($pengajuan->uraian_pengajuan ?: "Pembayaran Honor FP {$pengajuan->nomor_form_pembayaran}"),
                nominal: $nominal,
                tanggal: $tgl,
                namaPenerima: $overrideNama ?? $namaPenerima,
                identitasPenerima: $overrideIdentitas ?? $identitasPenerima,
                nomorBukti: $nomorBukti ?? ($pengajuan->nomor_bukti_kuitansi ?: "FP-{$pengajuan->nomor_form_pembayaran}"),
                nomorSt: $hideSt ? '-' : $skNomor,
                tanggalSt: $hideSt ? null : $skTanggal,
                lokasiTugas: null,
                tahunAnggaran: $tahunAnggaran,
                kodeAkun: $kodeAkun,
                taxPreset: $taxPreset,
                nomorFa: $pengajuan->nomor_detail_fa,
                customTaxLabel: $customTaxLabel,
                customTaxAmount: $customTaxAmount,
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
            keperluan: $overrideKeperluan ?? (string) ($pengajuan->uraian_pengajuan ?: "Pembayaran FP {$pengajuan->nomor_form_pembayaran}"),
            nominal: $nominal,
            tanggal: $tgl,
            namaPenerima: $overrideNama ?? $namaPenerima,
            identitasPenerima: $overrideIdentitas ?? $identitasPenerima,
            nomorBukti: $nomorBukti ?? ($pengajuan->nomor_bukti_kuitansi ?: "FP-{$pengajuan->nomor_form_pembayaran}"),
            nomorSt: $hideSt ? '-' : $nomorSt,
            tanggalSt: $hideSt ? null : ($first->tgl_pengajuan_tugas ?? ($stList->isNotEmpty() ? $tgl : null)),
            lokasiTugas: $lokasi !== '' ? $lokasi : null,
            tahunAnggaran: $tahunAnggaran,
            kodeAkun: $kodeAkun,
            taxPreset: $taxPreset,
            nomorFa: $pengajuan->nomor_detail_fa,
            customTaxLabel: $customTaxLabel,
            customTaxAmount: $customTaxAmount,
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
