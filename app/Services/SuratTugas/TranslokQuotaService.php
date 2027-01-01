<?php

namespace App\Services\SuratTugas;

use App\Models\AlokasiHonor;
use App\Models\AlokasiTranslok;
use App\Models\JadwalTranslok;
use App\Models\Kegiatan;
use App\Models\KegiatanManmit;
use App\Models\Mitra;
use App\Models\Pegawai;
use App\Models\Penugasan;
use App\Supports\Constants;
use Illuminate\Database\Eloquent\Builder;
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
     * Tentukan apakah kegiatan menggunakan Non-SPPD dengan alokasi uang translok.
     */
    public static function isNonSppdTranslok(?Kegiatan $kegiatan): bool
    {
        return $kegiatan !== null
            && $kegiatan->has_translok === true
            && $kegiatan->jenis_surat_tugas_default === Constants::NON_SPPD;
    }

    /**
     * Tentukan apakah jenis surat tugas & kegiatan termasuk perjadin/translok yang tidak boleh dobel per tanggal.
     */
    public static function isPerjadinOrTranslok(string $jenisSuratTugas, ?Kegiatan $kegiatan): bool
    {
        return $jenisSuratTugas !== Constants::NON_SPPD || self::isNonSppdTranslok($kegiatan);
    }

    /**
     * Filter query Penugasan yang mengonsumsi hak perjadin/translok harian.
     *
     * @param  Builder<Penugasan>  $query
     * @return Builder<Penugasan>
     */
    public static function applyPerjadinOrTranslokFilter(Builder $query): Builder
    {
        return $query->where(function (Builder $q): void {
            $q->where('jenis_surat_tugas', '!=', Constants::NON_SPPD)
                ->orWhereHas('kegiatan', function (Builder $kq): void {
                    $kq->where('has_translok', true)
                        ->where('jenis_surat_tugas_default', Constants::NON_SPPD);
                });
        });
    }

    /**
     * Deteksi bentrok tanggal perjadin/translok untuk daftar NIP pegawai dari Penugasan aktif & JadwalTranslok.
     *
     * @param  array<int, string>  $nips
     * @param  array<int, string>  $requestedDates
     * @return array{
     *     overlapping_dates: list<string>,
     *     pegawai: list<array{
     *         nip: string,
     *         nama: string,
     *         bentrok_dates: list<string>,
     *         details: list<array{tanggal: string, kegiatan: string, jenis_surat_tugas: string, status: string, penugasan_id: int|null}>
     *     }>,
     *     messages: list<string>
     * }
     */
    public function findPegawaiDateConflicts(
        array $nips,
        array $requestedDates,
        ?int $excludePenugasanId = null,
        ?int $excludeAlokasiId = null
    ): array {
        $normalizedNips = array_values(array_unique(array_filter(array_map(
            static fn (mixed $nip): string => trim((string) $nip),
            $nips
        ))));

        $normalizedDates = array_values(array_unique(array_filter(array_map(
            static fn (mixed $d): string => trim((string) $d) !== '' ? Carbon::parse((string) $d)->toDateString() : '',
            $requestedDates
        ))));
        sort($normalizedDates);

        if (empty($normalizedNips) || empty($normalizedDates)) {
            return [
                'overlapping_dates' => [],
                'pegawai' => [],
                'messages' => [],
            ];
        }

        $dateSet = array_flip($normalizedDates);
        $minDate = $normalizedDates[0];
        $maxDate = $normalizedDates[count($normalizedDates) - 1];

        /** @var array<string, array<string, array{tanggal: string, kegiatan: string, jenis_surat_tugas: string, status: string, penugasan_id: int|null}>> $conflictsByNip */
        $conflictsByNip = [];

        // Sumber 1: Penugasan aktif (SPPD apapun atau Non-SPPD ber-translok), termasuk yang masih DIKIRIM
        $penugasanQuery = Penugasan::query()
            ->with(['kegiatan', 'riwayatPengajuan'])
            ->whereIn('nip', $normalizedNips)
            ->when($excludePenugasanId !== null, fn (Builder $q) => $q->where('id', '!=', $excludePenugasanId));

        self::applyPerjadinOrTranslokFilter($penugasanQuery)
            ->whereDate('tgl_mulai_tugas', '<=', $maxDate)
            ->whereDate('tgl_akhir_tugas', '>=', $minDate)
            ->whereHas('riwayatPengajuan', fn (Builder $q) => $q->whereIn('status', self::ACTIVE_STATUSES));

        foreach ($penugasanQuery->get() as $op) {
            if (empty($op->nip) || ! $op->tgl_mulai_tugas || ! $op->tgl_akhir_tugas) {
                continue;
            }

            $nip = (string) $op->nip;
            $opDates = Penugasan::generateDateRange(
                Carbon::parse($op->tgl_mulai_tugas)->startOfDay(),
                Carbon::parse($op->tgl_akhir_tugas)->startOfDay()
            );

            $kegiatanNama = (string) ($op->kegiatan->nama ?? $op->kegiatan_id ?? '-');
            $jenis = (string) ($op->jenis_surat_tugas ?? Constants::PERJALAN_DINAS_DALAM_KOTA);
            $status = (string) ($op->riwayatPengajuan->status ?? Constants::STATUS_PENGAJUAN_DIKIRIM);

            foreach ($opDates as $tgl) {
                if (! isset($dateSet[$tgl])) {
                    continue;
                }

                $dedupKey = "{$nip}|{$tgl}|p:{$op->id}";
                $conflictsByNip[$nip][$dedupKey] = [
                    'tanggal' => $tgl,
                    'kegiatan' => $kegiatanNama,
                    'jenis_surat_tugas' => $jenis,
                    'status' => $status,
                    'penugasan_id' => (int) $op->id,
                ];
            }
        }

        // Sumber 2: JadwalTranslok lintas kegiatan (baik yang sudah ada penugasan aktif maupun penugasan_id = null)
        $jadwalQuery = JadwalTranslok::query()
            ->with(['alokasiTranslok', 'kegiatan', 'penugasan.riwayatPengajuan'])
            ->whereDate('tanggal', '>=', $minDate)
            ->whereDate('tanggal', '<=', $maxDate)
            ->whereHas('alokasiTranslok', function (Builder $q) use ($normalizedNips, $excludeAlokasiId): void {
                $q->where('jenis_petugas', AlokasiTranslok::JENIS_PEGAWAI)
                    ->whereIn('nip', $normalizedNips)
                    ->when($excludeAlokasiId !== null, fn (Builder $aq) => $aq->where('id', '!=', $excludeAlokasiId));
            });

        foreach ($jadwalQuery->get() as $jadwal) {
            if (! $jadwal->tanggal) {
                continue;
            }

            $tgl = $jadwal->tanggal->toDateString();
            if (! isset($dateSet[$tgl])) {
                continue;
            }

            $nip = (string) ($jadwal->alokasiTranslok->nip ?? '');
            if ($nip === '') {
                continue;
            }

            if ($jadwal->penugasan_id !== null) {
                if ($excludePenugasanId !== null && (int) $jadwal->penugasan_id === $excludePenugasanId) {
                    continue;
                }

                $penStatus = $jadwal->penugasan?->riwayatPengajuan?->status;
                if ($jadwal->penugasan !== null && ! in_array($penStatus, self::ACTIVE_STATUSES, true)) {
                    continue;
                }

                $dedupKey = "{$nip}|{$tgl}|p:{$jadwal->penugasan_id}";
                if (isset($conflictsByNip[$nip][$dedupKey])) {
                    continue;
                }

                $conflictsByNip[$nip][$dedupKey] = [
                    'tanggal' => $tgl,
                    'kegiatan' => (string) ($jadwal->kegiatan->nama ?? $jadwal->kegiatan_id ?? '-'),
                    'jenis_surat_tugas' => (string) ($jadwal->penugasan->jenis_surat_tugas ?? $jadwal->kegiatan->jenis_surat_tugas_default ?? Constants::PERJALAN_DINAS_DALAM_KOTA),
                    'status' => (string) ($penStatus ?? Constants::STATUS_PENGAJUAN_DIKIRIM),
                    'penugasan_id' => (int) $jadwal->penugasan_id,
                ];

                continue;
            }

            $dedupKey = "{$nip}|{$tgl}|j:{$jadwal->id}";
            $conflictsByNip[$nip][$dedupKey] = [
                'tanggal' => $tgl,
                'kegiatan' => (string) ($jadwal->kegiatan->nama ?? $jadwal->kegiatan_id ?? '-'),
                'jenis_surat_tugas' => (string) ($jadwal->kegiatan?->jenis_surat_tugas_default ?: Constants::PERJALAN_DINAS_DALAM_KOTA),
                'status' => 'TERJADWAL_BELUM_ST',
                'penugasan_id' => null,
            ];
        }

        if (empty($conflictsByNip)) {
            return [
                'overlapping_dates' => [],
                'pegawai' => [],
                'messages' => [],
            ];
        }

        $pegawaiNames = Pegawai::query()
            ->whereIn('nip', array_keys($conflictsByNip))
            ->pluck('nama', 'nip');

        $allOverlapDates = [];
        $pegawaiList = [];
        $messages = [];

        foreach ($conflictsByNip as $nip => $itemsMap) {
            $details = array_values($itemsMap);
            usort($details, static fn (array $a, array $b): int => strcmp($a['tanggal'], $b['tanggal']));

            $pegDates = array_values(array_unique(array_column($details, 'tanggal')));
            sort($pegDates);
            $allOverlapDates = array_merge($allOverlapDates, $pegDates);

            $nama = (string) ($pegawaiNames[$nip] ?? $nip);
            $pegawaiList[] = [
                'nip' => $nip,
                'nama' => $nama,
                'bentrok_dates' => $pegDates,
                'details' => $details,
            ];

            $summaryParts = array_map(static function (array $d): string {
                $jenisLabel = Constants::JENIS_SURAT_TUGAS_OPTIONS[$d['jenis_surat_tugas']] ?? $d['jenis_surat_tugas'];
                $statusLabel = $d['status'] === 'TERJADWAL_BELUM_ST'
                    ? 'Terjadwal (Belum ada ST)'
                    : (Constants::STATUS_PENGAJUAN_OPTIONS[$d['status']] ?? $d['status']);

                return "{$d['tanggal']} ({$d['kegiatan']} — {$jenisLabel}, status: {$statusLabel})";
            }, $details);

            $messages[] = "{$nama} ({$nip}) sudah memiliki agenda perjadin/translok pada " . implode('; ', $summaryParts) . ' (tidak boleh dobel translok/perjadin di tanggal yang sama).';
        }

        $allOverlapDates = array_values(array_unique($allOverlapDates));
        sort($allOverlapDates);

        return [
            'overlapping_dates' => $allOverlapDates,
            'pegawai' => $pegawaiList,
            'messages' => $messages,
        ];
    }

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
        if (! empty($kegiatan->jenis_surat_tugas_default) && $jenisSuratTugas !== $kegiatan->jenis_surat_tugas_default) {
            $expected = (string) $kegiatan->jenis_surat_tugas_default;
            $expectedLabel = SuratTugasValidationService::formatJenisSuratLabel($expected);

            return [
                'eligible' => false,
                'errors' => [
                    'translok_quota' => [
                        "Kegiatan '{$kegiatan->nama}' ditetapkan menggunakan jenis surat tugas {$expectedLabel}. Gunakan jenis surat tugas {$expectedLabel}.",
                    ],
                ],
                'remediations' => [
                    'translok_quota' => "Pilih jenis surat tugas {$expected}, atau buat/duplikat kegiatan terpisah pada Rangkaian yang sama untuk jenis surat tugas lain.",
                ],
            ];
        }

        $isNonSppdTranslok = self::isNonSppdTranslok($kegiatan);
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
