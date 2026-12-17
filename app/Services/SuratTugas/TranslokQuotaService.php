<?php

namespace App\Services\SuratTugas;

use App\Models\AlokasiHonor;
use App\Models\AlokasiTranslok;
use App\Models\Kegiatan;
use App\Models\KegiatanManmit;
use App\Models\Mitra;
use App\Models\Pegawai;
use App\Models\Penugasan;
use App\Supports\Constants;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class TranslokQuotaService
{
    /**
     * Status penugasan yang dihitung mengonsumsi kuota translok (selain Dibatalkan & Ditolak).
     *
     * @var list<string>
     */
    public const ACTIVE_STATUSES = [
        Constants::STATUS_PENGAJUAN_DIKIRIM,
        Constants::STATUS_PENGAJUAN_PERLU_REVISI,
        Constants::STATUS_PENGAJUAN_DISETUJUI,
        Constants::STATUS_PENGAJUAN_DICETAK,
        Constants::STATUS_PENGAJUAN_DIKUMPULKAN,
        Constants::STATUS_PENGAJUAN_DICAIRKAN,
    ];

    /**
     * Hitung jumlah hari inklusif antara tanggal mulai dan selesai.
     */
    public function calculateDays(Carbon $start, Carbon $end): int
    {
        return max(1, (int) $start->copy()->startOfDay()->diffInDays($end->copy()->startOfDay()) + 1);
    }

    /**
     * Ringkasan pemakaian hari translok per NIP dan ID Sobat dalam satu kegiatan (O(N) 1 query).
     *
     * @return array{by_nip: array<string, int>, by_sobat: array<string, int>}
     */
    public function getUsageSummaryForKegiatan(string $kegiatanId, ?int $excludePenugasanId = null, bool $includeNonSppd = false): array
    {
        $query = Penugasan::query()
            ->where('kegiatan_id', $kegiatanId)
            ->when(! $includeNonSppd, fn ($q) => $q->where('jenis_surat_tugas', '!=', Constants::NON_SPPD))
            ->whereHas('riwayatPengajuan', fn ($q) => $q->whereIn('status', self::ACTIVE_STATUSES));

        if ($excludePenugasanId !== null) {
            $query->where('id', '!=', $excludePenugasanId);
        }

        $penugasans = $query->get(['id', 'nip', 'id_sobat', 'tgl_mulai_tugas', 'tgl_akhir_tugas']);

        $byNip = [];
        $bySobat = [];

        foreach ($penugasans as $penugasan) {
            if (! $penugasan->tgl_mulai_tugas || ! $penugasan->tgl_akhir_tugas) {
                continue;
            }

            $days = $this->calculateDays(
                Carbon::parse($penugasan->tgl_mulai_tugas),
                Carbon::parse($penugasan->tgl_akhir_tugas)
            );

            if (! empty($penugasan->nip)) {
                $nip = (string) $penugasan->nip;
                $byNip[$nip] = ($byNip[$nip] ?? 0) + $days;
            }

            if (! empty($penugasan->id_sobat)) {
                $sobat = (string) $penugasan->id_sobat;
                $bySobat[$sobat] = ($bySobat[$sobat] ?? 0) + $days;
            }
        }

        return [
            'by_nip' => $byNip,
            'by_sobat' => $bySobat,
        ];
    }

    /**
     * Validasi kelayakan alokasi kuota translok untuk pengajuan SPPD.
     *
     * @param  array<int, string>  $nips
     * @param  array<int, string>  $mitras
     * @return array{eligible: bool, errors: array<string, list<string>>, remediations: array<string, string>}
     */
    public function validateAllocation(
        Kegiatan $kegiatan,
        string $jenisSuratTugas,
        array $nips,
        array $mitras,
        int $requestedDays,
        ?int $excludePenugasanId = null
    ): array {
        if ($kegiatan->jenis_surat_tugas_default === Constants::NON_SPPD && $jenisSuratTugas !== Constants::NON_SPPD) {
            return [
                'eligible' => false,
                'errors' => [
                    'translok_quota' => [
                        "Kegiatan '{$kegiatan->nama}' ditetapkan menggunakan jenis surat tugas Non-SPPD. Gunakan jenis surat tugas Non-SPPD.",
                    ],
                ],
                'remediations' => [
                    'translok_quota' => 'Pilih jenis surat tugas NON_SPPD, atau ubah jenis surat tugas kegiatan menjadi SPPD.',
                ],
            ];
        }

        $isNonSppdTranslok = ($kegiatan->jenis_surat_tugas_default === Constants::NON_SPPD);
        $skipQuota = $kegiatan->has_translok !== true
            || ! $kegiatan->enforce_kuota_translok
            || ($jenisSuratTugas === Constants::NON_SPPD && ! $isNonSppdTranslok);

        if ($skipQuota) {
            return [
                'eligible' => true,
                'errors' => [],
                'remediations' => [],
            ];
        }

        $alokasis = AlokasiTranslok::query()
            ->where('kegiatan_id', $kegiatan->id)
            ->with(['pegawai', 'mitra'])
            ->get();

        /** @var array<string, AlokasiTranslok> $byNipAlokasi */
        $byNipAlokasi = [];
        /** @var array<string, AlokasiTranslok> $bySobatAlokasi */
        $bySobatAlokasi = [];

        foreach ($alokasis as $alokasi) {
            if (! empty($alokasi->nip)) {
                $byNipAlokasi[(string) $alokasi->nip] = $alokasi;
            }
            if (! empty($alokasi->id_sobat)) {
                $bySobatAlokasi[(string) $alokasi->id_sobat] = $alokasi;
            }
        }

        $usage = $this->getUsageSummaryForKegiatan($kegiatan->id, $excludePenugasanId, $isNonSppdTranslok);
        $quotaErrors = [];

        if (! empty($nips)) {
            $pegawaiNames = Pegawai::whereIn('nip', $nips)->pluck('nama', 'nip');
            foreach ($nips as $nip) {
                $nama = (string) ($pegawaiNames[$nip] ?? $nip);
                $alokasi = $byNipAlokasi[$nip] ?? null;

                if (! $alokasi) {
                    $quotaErrors[] = "Pegawai {$nama} ({$nip}) belum terdaftar pada Matriks Alokasi Translok kegiatan '{$kegiatan->nama}'.";
                    continue;
                }

                $used = $usage['by_nip'][$nip] ?? 0;
                $sisa = max(0, $alokasi->kuota_translok - $used);
                if ($used + $requestedDays > $alokasi->kuota_translok) {
                    $quotaErrors[] = "Kuota translok {$nama} tidak mencukupi (kuota: {$alokasi->kuota_translok} hari, terpakai: {$used} hari, sisa: {$sisa} hari, diajukan: {$requestedDays} hari).";
                }
            }
        }

        if (! empty($mitras)) {
            $mitraNames = Mitra::whereIn('id_sobat', $mitras)->pluck('nama_1', 'id_sobat');
            foreach ($mitras as $sobat) {
                $nama = (string) ($mitraNames[$sobat] ?? $sobat);
                $alokasi = $bySobatAlokasi[$sobat] ?? null;

                if (! $alokasi) {
                    $quotaErrors[] = "Mitra {$nama} ({$sobat}) belum terdaftar pada Matriks Alokasi Translok kegiatan '{$kegiatan->nama}'.";
                    continue;
                }
            }
        }

        if (! empty($quotaErrors)) {
            return [
                'eligible' => false,
                'errors' => ['translok_quota' => $quotaErrors],
                'remediations' => [
                    'translok_quota' => 'Tambahkan petugas atau naikkan kuota di tab Matriks Alokasi Translok pada Master Kegiatan, atau gunakan jenis surat Non-SPPD.',
                ],
            ];
        }

        return [
            'eligible' => true,
            'errors' => [],
            'remediations' => [],
        ];
    }

    /**
     * Tarik daftar petugas mitra (PPL/PML) dari Alokasi Honor KegiatanManmit ke Matriks Translok secara idempoten.
     *
     * @return array{created: int, skipped: int}
     */
    public function importFromKegiatanManmit(Kegiatan $kegiatan, int $defaultKuota = 1): array
    {
        if (empty($kegiatan->kegiatan_manmit_id)) {
            return ['created' => 0, 'skipped' => 0];
        }

        $manmit = KegiatanManmit::with(['alokasiHonors.mitra', 'alokasiHonors.honor'])
            ->find($kegiatan->kegiatan_manmit_id);

        if (! $manmit) {
            return ['created' => 0, 'skipped' => 0];
        }

        return DB::transaction(function () use ($kegiatan, $manmit, $defaultKuota): array {
            $existingSobats = AlokasiTranslok::query()
                ->where('kegiatan_id', $kegiatan->id)
                ->whereNotNull('id_sobat')
                ->pluck('id_sobat')
                ->flip();

            $created = 0;
            $skipped = 0;
            $seenInBatch = [];

            foreach ($manmit->alokasiHonors as $alokasiHonor) {
                /** @var AlokasiHonor $alokasiHonor */
                /** @var Mitra|null $mitra */
                $mitra = $alokasiHonor->mitra;
                $sobat = $mitra?->id_sobat;
                if (empty($sobat) || isset($seenInBatch[$sobat])) {
                    continue;
                }
                $seenInBatch[$sobat] = true;

                if ($existingSobats->has($sobat)) {
                    $skipped++;
                    continue;
                }

                /** @var \App\Models\Honor|null $honor */
                $honor = $alokasiHonor->honor;
                $jabatanRaw = $honor->jabatan ?? 'Mitra';
                $jabatan = strtolower((string) $jabatanRaw);
                $peran = (str_contains($jabatan, 'pml') || str_contains($jabatan, 'pengawas') || str_contains($jabatan, 'kortim'))
                    ? 'PML'
                    : 'PPL';

                AlokasiTranslok::create([
                    'kegiatan_id' => $kegiatan->id,
                    'jenis_petugas' => AlokasiTranslok::JENIS_MITRA,
                    'id_sobat' => $sobat,
                    'peran' => $peran,
                    'kuota_translok' => max(1, $defaultKuota),
                    'catatan' => 'Diimpor dari Alokasi Honor Manmit (' . $jabatanRaw . ')',
                ]);

                $created++;
            }

            return [
                'created' => $created,
                'skipped' => $skipped,
            ];
        });
    }
}
