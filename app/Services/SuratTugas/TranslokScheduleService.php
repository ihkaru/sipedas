<?php

namespace App\Services\SuratTugas;

use App\Models\AlokasiTranslok;
use App\Models\JadwalTranslok;
use App\Models\Kegiatan;
use App\Models\Pegawai;
use App\Models\Penugasan;
use App\Models\User;
use App\Services\LaporanPerjadinService;
use App\Supports\Constants;
use App\Supports\TanggalMerah;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TranslokScheduleService
{
    public const MITRA_SUBMIT_PER_MITRA = 'per_mitra';

    public const MITRA_SUBMIT_BERSAMA_PER_LOKASI = 'bersama_per_lokasi';

    public function __construct(
        protected SuratTugasService $suratTugasService
    ) {}

    /**
     * Kelompokkan jadwal berurutan (1 hari = selisih 1 hari kalender) menjadi grup ST terpisah.
     *
     * @param  Collection<int, JadwalTranslok>  $jadwals
     * @return array<int, Collection<int, JadwalTranslok>>
     */
    public function groupConsecutiveDates(Collection $jadwals): array
    {
        if ($jadwals->isEmpty()) {
            return [];
        }

        $sorted = $jadwals->sortBy(fn (JadwalTranslok $j) => $j->tanggal->toDateString())->values();
        $groups = [];
        /** @var Collection<int, JadwalTranslok> $current */
        $current = collect([$sorted->first()]);

        for ($i = 1; $i < $sorted->count(); $i++) {
            /** @var JadwalTranslok $prev */
            $prev = $current->last();
            /** @var JadwalTranslok $curr */
            $curr = $sorted->get($i);

            if ($prev->tanggal->copy()->addDay()->isSameDay($curr->tanggal)) {
                $current->push($curr);
            } else {
                $groups[] = $current;
                $current = collect([$curr]);
            }
        }

        $groups[] = $current;

        return $groups;
    }

    /**
     * Konversi baris lokasi repeater menjadi payload standar SuratTugasService.
     *
     * @param  array<int, array<string, mixed>>  $locationRows
     * @return array<string, mixed>
     */
    public function buildLocationPayload(string $levelLokasi, array $locationRows): array
    {
        $payload = [
            'level_tujuan_penugasan' => $levelLokasi ?: Constants::LEVEL_PENUGASAN_TANPA_LOKASI,
        ];

        if ($levelLokasi === Constants::LEVEL_PENUGASAN_NAMA_TEMPAT) {
            $names = [];
            foreach ($locationRows as $row) {
                $val = trim((string) ($row['nama_tempat'] ?? $row['nama_tempat_tujuan'] ?? ''));
                if ($val !== '') {
                    $names[] = $val;
                }
            }
            $payload['nama_tempat_tujuan'] = implode(', ', array_unique($names));

            return $payload;
        }

        if ($levelLokasi === Constants::LEVEL_PENUGASAN_DESA_KELURAHAN) {
            $desaIds = [];
            $kecIds = [];
            $kabIds = [];
            $provIds = [];

            foreach ($locationRows as $row) {
                $ids = (array) ($row['desa_kel_ids'] ?? (isset($row['desa_kel_id']) ? [$row['desa_kel_id']] : []));
                foreach ($ids as $id) {
                    $idStr = trim((string) $id);
                    if ($idStr === '') {
                        continue;
                    }
                    $desaIds[] = $idStr;
                    if (strlen($idStr) >= 10) {
                        $provIds[] = substr($idStr, 0, 2);
                        $kabIds[] = substr($idStr, 0, 4);
                        $kecIds[] = substr($idStr, 0, 7);
                    }
                }
            }

            $payload['prov_ids'] = array_values(array_unique($provIds));
            $payload['kabkot_ids'] = array_values(array_unique($kabIds));
            $payload['kecamatan_ids'] = array_values(array_unique($kecIds));
            $payload['desa_kel_ids'] = array_values(array_unique($desaIds));

            return $payload;
        }

        if ($levelLokasi === Constants::LEVEL_PENUGASAN_KECAMATAN) {
            $kecIds = [];
            $kabIds = [];
            $provIds = [];

            foreach ($locationRows as $row) {
                $ids = (array) ($row['kecamatan_ids'] ?? (isset($row['kecamatan_id']) ? [$row['kecamatan_id']] : []));
                foreach ($ids as $id) {
                    $idStr = trim((string) $id);
                    if ($idStr === '') {
                        continue;
                    }
                    $kecIds[] = $idStr;
                    if (strlen($idStr) >= 7) {
                        $provIds[] = substr($idStr, 0, 2);
                        $kabIds[] = substr($idStr, 0, 4);
                    }
                }
            }

            $payload['prov_ids'] = array_values(array_unique($provIds));
            $payload['kabkot_ids'] = array_values(array_unique($kabIds));
            $payload['kecamatan_ids'] = array_values(array_unique($kecIds));

            return $payload;
        }

        if ($levelLokasi === Constants::LEVEL_PENUGASAN_KABUPATEN_KOTA) {
            $kabIds = [];
            $provIds = [];

            foreach ($locationRows as $row) {
                $ids = (array) ($row['kabkot_ids'] ?? (isset($row['kabkot_id']) ? [$row['kabkot_id']] : []));
                foreach ($ids as $id) {
                    $idStr = trim((string) $id);
                    if ($idStr === '') {
                        continue;
                    }
                    $kabIds[] = $idStr;
                    if (strlen($idStr) >= 4) {
                        $provIds[] = substr($idStr, 0, 2);
                    }
                }
            }

            $payload['prov_ids'] = array_values(array_unique($provIds));
            $payload['kabkot_ids'] = array_values(array_unique($kabIds));

            return $payload;
        }

        return $payload;
    }

    /**
     * Simpan jadwal perjadin pegawai dari kuota alokasi dan ajukan ST otomatis (tanggal berurutan digabung, terpisah dipecah).
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array{jadwals_saved: int, st_created: int, penugasans: array<int, Penugasan>}
     *
     * @throws ValidationException
     */
    public function submitPegawaiSchedules(AlokasiTranslok $alokasi, array $items, ?string $pengajuNip = null): array
    {
        if ($alokasi->jenis_petugas !== AlokasiTranslok::JENIS_PEGAWAI || empty($alokasi->nip)) {
            throw ValidationException::withMessages([
                'alokasi_translok_id' => ['Alokasi ini bukan untuk pegawai organik.'],
            ]);
        }

        $kegiatan = $alokasi->kegiatan;
        if (! $kegiatan) {
            throw ValidationException::withMessages([
                'alokasi_translok_id' => ['Kegiatan terkait tidak ditemukan.'],
            ]);
        }

        if (empty($items)) {
            throw ValidationException::withMessages([
                'items' => ['Tambahkan minimal 1 tanggal perjalanan dinas.'],
            ]);
        }

        $existingActiveQuery = JadwalTranslok::applyActiveFilter($alokasi->jadwalTransloks()->getQuery());
        $existingDates = $existingActiveQuery->pluck('tanggal')
            ->map(fn ($d) => Carbon::parse($d)->toDateString())
            ->flip();

        $normalizedItems = [];
        $seenDates = [];

        foreach ($items as $idx => $item) {
            $tglStr = Carbon::parse((string) $item['tanggal'])->toDateString();

            if ($existingDates->has($tglStr)) {
                throw ValidationException::withMessages([
                    "items.{$idx}.tanggal" => ["Tanggal {$tglStr} sudah pernah dijadwalkan untuk alokasi ini."],
                ]);
            }
            if (isset($seenDates[$tglStr])) {
                throw ValidationException::withMessages([
                    "items.{$idx}.tanggal" => ["Tanggal {$tglStr} duplikat pada daftar input."],
                ]);
            }
            $seenDates[$tglStr] = true;

            if ($kegiatan->tgl_awal_perjadin && $tglStr < Carbon::parse($kegiatan->tgl_awal_perjadin)->toDateString()) {
                throw ValidationException::withMessages([
                    "items.{$idx}.tanggal" => ["Tanggal {$tglStr} mendahului batas awal kegiatan."],
                ]);
            }
            if ($kegiatan->tgl_akhir_perjadin && $tglStr > Carbon::parse($kegiatan->tgl_akhir_perjadin)->toDateString()) {
                throw ValidationException::withMessages([
                    "items.{$idx}.tanggal" => ["Tanggal {$tglStr} melampaui batas akhir kegiatan."],
                ]);
            }

            $normalizedItems[] = [
                'tanggal' => $tglStr,
                'lokasi_tujuan' => (array) ($item['lokasi_tujuan'] ?? []),
                'transportasi' => (string) ($item['transportasi'] ?? Constants::TRANSPORTASI_KENDARAAN_PRIBADI),
            ];
        }

        $totalAfter = $existingDates->count() + count($normalizedItems);
        if ($totalAfter > $alokasi->kuota_translok) {
            $sisa = max(0, $alokasi->kuota_translok - $existingDates->count());
            throw ValidationException::withMessages([
                'items' => ["Jumlah tanggal melebihi sisa kuota translok ({$sisa} hari tersisa dari kuota {$alokasi->kuota_translok} hari)."],
            ]);
        }

        $levelLokasi = $kegiatan->level_lokasi_pegawai ?: Constants::LEVEL_PENUGASAN_KECAMATAN;
        $jenisSurat = $kegiatan->jenis_surat_tugas_default ?: Constants::PERJALAN_DINAS_DALAM_KOTA;

        return DB::transaction(function () use ($alokasi, $kegiatan, $normalizedItems, $levelLokasi, $jenisSurat, $pengajuNip): array {
            Pegawai::where('nip', $alokasi->nip)->lockForUpdate()->first(['nip']);

            $requestedDates = array_column($normalizedItems, 'tanggal');
            $conflict = app(TranslokQuotaService::class)->findPegawaiDateConflicts(
                [(string) $alokasi->nip],
                $requestedDates
            );

            if (! empty($conflict['overlapping_dates'])) {
                $detailsByDate = [];
                foreach ($conflict['pegawai'][0]['details'] ?? [] as $detail) {
                    $detailsByDate[$detail['tanggal']][] = $detail;
                }

                $messages = [];
                foreach ($normalizedItems as $idx => $item) {
                    $tgl = $item['tanggal'];
                    if (empty($detailsByDate[$tgl])) {
                        continue;
                    }
                    $desc = array_map(static function (array $d): string {
                        $jenisLabel = Constants::JENIS_SURAT_TUGAS_OPTIONS[$d['jenis_surat_tugas']] ?? $d['jenis_surat_tugas'];
                        $statusLabel = $d['status'] === 'TERJADWAL_BELUM_ST'
                            ? 'Terjadwal (Belum ada ST)'
                            : (Constants::STATUS_PENGAJUAN_OPTIONS[$d['status']] ?? $d['status']);

                        return "{$d['kegiatan']} — {$jenisLabel} ({$statusLabel})";
                    }, $detailsByDate[$tgl]);

                    $messages["items.{$idx}.tanggal"] = ["Tanggal {$tgl} bentrok dengan agenda perjadin/translok lain: ".implode('; ', $desc).' (tidak boleh dobel translok di tanggal yang sama).'];
                }

                if (empty($messages)) {
                    $messages['items'] = $conflict['messages'];
                }

                throw ValidationException::withMessages($messages);
            }

            // Bersihkan sisa baris jadwal non-aktif (misal data lama dari ST yang dibatalkan/ditolak) bila tanggalnya dipilih ulang
            $alokasi->jadwalTransloks()
                ->whereIn('tanggal', $requestedDates)
                ->whereNotNull('penugasan_id')
                ->whereHas('penugasan.riwayatPengajuan', fn (Builder $q) => $q->whereNotIn('status', TranslokQuotaService::ACTIVE_STATUSES))
                ->delete();

            $pendingJadwals = collect();
            foreach ($normalizedItems as $row) {
                $rowTransportasi = ($jenisSurat === Constants::NON_SPPD || $levelLokasi === Constants::LEVEL_PENUGASAN_TANPA_LOKASI)
                    ? null
                    : ($row['transportasi'] ?: self::defaultTransportasiForJenis($jenisSurat));

                $pendingJadwals->push(new JadwalTranslok([
                    'alokasi_translok_id' => $alokasi->id,
                    'kegiatan_id' => $kegiatan->id,
                    'tanggal' => $row['tanggal'],
                    'level_lokasi' => $levelLokasi,
                    'lokasi_tujuan' => $row['lokasi_tujuan'],
                    'transportasi' => $rowTransportasi,
                ]));
            }

            $groups = $this->groupConsecutiveDates($pendingJadwals);
            $penugasans = [];
            $savedCount = 0;

            foreach ($groups as $group) {
                /** @var JadwalTranslok $first */
                $first = $group->first();
                /** @var JadwalTranslok $last */
                $last = $group->last();

                $tglMulai = $first->tanggal->toDateString();
                $tglAkhir = $last->tanggal->toDateString();
                $tglPengajuan = now()->toDateString() > $tglMulai ? $tglMulai : now()->toDateString();

                $mergedLocations = [];
                foreach ($group as $itemJadwal) {
                    foreach ((array) ($itemJadwal->lokasi_tujuan ?? []) as $locRow) {
                        $mergedLocations[] = $locRow;
                    }
                }

                $locPayload = $this->buildLocationPayload($levelLokasi, $mergedLocations);

                $payload = array_merge($locPayload, [
                    'kegiatan_id' => $kegiatan->id,
                    'jenis_surat_tugas' => $jenisSurat,
                    'jenis_peserta' => Constants::JENIS_PESERTA_SURAT_TUGAS_PEGAWAI,
                    'nips' => [$alokasi->nip],
                    'tgl_mulai_tugas' => $tglMulai,
                    'tgl_akhir_tugas' => $tglAkhir,
                    'tgl_pengajuan_tugas' => $tglPengajuan,
                    'transportasi' => ($jenisSurat === Constants::NON_SPPD || $levelLokasi === Constants::LEVEL_PENUGASAN_TANPA_LOKASI)
                        ? null
                        : ($first->transportasi ?: self::defaultTransportasiForJenis($jenisSurat)),
                ]);

                $createdList = $this->suratTugasService->create($payload, $pengajuNip ?? $alokasi->nip);
                /** @var Penugasan $penugasan */
                $penugasan = $createdList[0];
                $penugasans[] = $penugasan;

                foreach ($group as $itemJadwal) {
                    $existingRow = JadwalTranslok::query()
                        ->where('alokasi_translok_id', $alokasi->id)
                        ->whereDate('tanggal', $itemJadwal->tanggal->toDateString())
                        ->first();

                    if ($existingRow) {
                        $existingRow->update([
                            'penugasan_id' => $penugasan->id,
                            'level_lokasi' => $itemJadwal->level_lokasi,
                            'lokasi_tujuan' => $itemJadwal->lokasi_tujuan,
                            'transportasi' => $itemJadwal->transportasi,
                        ]);
                    } else {
                        $itemJadwal->penugasan_id = $penugasan->id;
                        $itemJadwal->save();
                    }
                    $savedCount++;
                }
            }

            return [
                'jadwals_saved' => $savedCount,
                'st_created' => count($penugasans),
                'penugasans' => $penugasans,
            ];
        });
    }

    /**
     * Moda transportasi default yang sesuai dengan jenis surat tugas.
     */
    public static function defaultTransportasiForJenis(string $jenisSurat): ?string
    {
        if ($jenisSurat === Constants::NON_SPPD) {
            return null;
        }

        if ($jenisSurat === Constants::PERJALANAN_DINAS_PAKET_MEETING) {
            return Constants::TRANSPORTASI_KENDARAAN_UMUM;
        }

        return Constants::TRANSPORTASI_KENDARAAN_PRIBADI;
    }

    /**
     * Kunci pengelompokan lokasi kanonik untuk ST Bersama Mitra per lokasi.
     *
     * @param  array<string, mixed>  $locPayload
     */
    public static function buildMitraLocationGroupKey(string $levelLokasi, array $locPayload): string
    {
        $nama = mb_strtolower(preg_replace('/\s+/', ' ', trim((string) ($locPayload['nama_tempat_tujuan'] ?? ''))) ?? '');

        $normalizeIds = static function (mixed $raw): array {
            $items = array_values(array_unique(array_filter(array_map(
                static fn ($v): string => trim((string) $v),
                is_array($raw) ? $raw : []
            ), static fn (string $v): bool => $v !== '')));
            sort($items);

            return $items;
        };

        return sha1((string) json_encode([
            'level' => $levelLokasi,
            'nama' => $nama,
            'prov' => $normalizeIds($locPayload['prov_ids'] ?? []),
            'kabkot' => $normalizeIds($locPayload['kabkot_ids'] ?? []),
            'kec' => $normalizeIds($locPayload['kecamatan_ids'] ?? []),
            'desa' => $normalizeIds($locPayload['desa_kel_ids'] ?? []),
        ]));
    }

    /**
     * Resolusi level lokasi, payload tujuan, dan kunci pengelompokan untuk 1 alokasi Mitra.
     *
     * @return array{level: string, payload: array<string, mixed>, group_key: string}
     */
    public function resolveMitraLocationForAlokasi(AlokasiTranslok $alokasi): array
    {
        $rows = is_array($alokasi->lokasi_penugasan) ? $alokasi->lokasi_penugasan : [];
        $level = empty($rows)
            ? Constants::LEVEL_PENUGASAN_TANPA_LOKASI
            : ($alokasi->level_lokasi_mitra ?: Constants::LEVEL_PENUGASAN_TANPA_LOKASI);

        $payload = $this->buildLocationPayload($level, $rows);

        $isEmptyForLevel = match ($level) {
            Constants::LEVEL_PENUGASAN_NAMA_TEMPAT => empty($payload['nama_tempat_tujuan']),
            Constants::LEVEL_PENUGASAN_DESA_KELURAHAN => empty($payload['desa_kel_ids']),
            Constants::LEVEL_PENUGASAN_KECAMATAN => empty($payload['kecamatan_ids']),
            Constants::LEVEL_PENUGASAN_KABUPATEN_KOTA => empty($payload['kabkot_ids']),
            default => false,
        };

        if ($isEmptyForLevel) {
            $level = Constants::LEVEL_PENUGASAN_TANPA_LOKASI;
            $payload = ['level_tujuan_penugasan' => $level];
        }

        return [
            'level' => $level,
            'payload' => $payload,
            'group_key' => self::buildMitraLocationGroupKey($level, $payload),
        ];
    }

    /**
     * Ajukan ST untuk seluruh Mitra di matriks translok kegiatan yang belum memiliki ST (Opsi A).
     * Tanggal ST otomatis mengikuti tgl_awal_perjadin s.d. tgl_akhir_perjadin kegiatan.
     *
     * @return array{created: int, groups_created: int, skipped: int, errors: list<string>}
     *
     * @throws ValidationException
     */
    public function submitMitraSuratTugas(
        Kegiatan $kegiatan,
        ?string $pengajuNip = null,
        string $mode = self::MITRA_SUBMIT_PER_MITRA,
        ?string $transportasi = null
    ): array {
        if (! in_array($mode, [self::MITRA_SUBMIT_PER_MITRA, self::MITRA_SUBMIT_BERSAMA_PER_LOKASI], true)) {
            throw ValidationException::withMessages([
                'mode' => ['Mode penerbitan ST Mitra tidak valid.'],
            ]);
        }

        if (! $kegiatan->tgl_awal_perjadin || ! $kegiatan->tgl_akhir_perjadin) {
            throw ValidationException::withMessages([
                'tgl_awal_perjadin' => ['Tanggal awal dan tanggal akhir kegiatan wajib diisi terlebih dahulu sebelum mengajukan ST Mitra.'],
            ]);
        }

        $tglMulai = Carbon::parse($kegiatan->tgl_awal_perjadin)->toDateString();
        $tglAkhir = Carbon::parse($kegiatan->tgl_akhir_perjadin)->toDateString();
        $tglPengajuan = now()->toDateString() > $tglMulai ? $tglMulai : now()->toDateString();
        $jenisSurat = $kegiatan->jenis_surat_tugas_default ?: Constants::PERJALAN_DINAS_DALAM_KOTA;

        $resolvedTransportasi = static function (string $level) use ($jenisSurat, $transportasi): ?string {
            if ($jenisSurat === Constants::NON_SPPD || $level === Constants::LEVEL_PENUGASAN_TANPA_LOKASI) {
                return null;
            }

            return ($transportasi !== null && trim($transportasi) !== '')
                ? $transportasi
                : self::defaultTransportasiForJenis($jenisSurat);
        };

        $mitraAlokasis = AlokasiTranslok::query()
            ->where('kegiatan_id', $kegiatan->id)
            ->where('jenis_petugas', AlokasiTranslok::JENIS_MITRA)
            ->whereNull('penugasan_mitra_id')
            ->with('mitra')
            ->get();

        $created = 0;
        $groupsCreated = 0;
        $skipped = 0;
        $errors = [];

        /** @var array<string, array{alokasis: list<AlokasiTranslok>, loc: array{level: string, payload: array<string, mixed>, group_key: string}}> $batches */
        $batches = [];
        foreach ($mitraAlokasis as $idx => $alokasi) {
            if (empty($alokasi->id_sobat)) {
                $skipped++;

                continue;
            }

            $loc = $this->resolveMitraLocationForAlokasi($alokasi);
            $batchKey = $mode === self::MITRA_SUBMIT_BERSAMA_PER_LOKASI
                ? $loc['group_key']
                : "single_{$idx}_{$alokasi->id}";

            if (! isset($batches[$batchKey])) {
                $batches[$batchKey] = [
                    'alokasis' => [],
                    'loc' => $loc,
                ];
            }
            $batches[$batchKey]['alokasis'][] = $alokasi;
        }

        foreach ($batches as $batch) {
            $batchAlokasis = $batch['alokasis'];
            $loc = $batch['loc'];
            $mitras = array_values(array_unique(array_map(
                static fn (AlokasiTranslok $a): string => (string) $a->id_sobat,
                $batchAlokasis
            )));

            try {
                $payload = array_merge($loc['payload'], [
                    'kegiatan_id' => $kegiatan->id,
                    'jenis_surat_tugas' => $jenisSurat,
                    'jenis_peserta' => Constants::JENIS_PESERTA_SURAT_TUGAS_MITRA,
                    'mitras' => $mitras,
                    'tgl_mulai_tugas' => $tglMulai,
                    'tgl_akhir_tugas' => $tglAkhir,
                    'tgl_pengajuan_tugas' => $tglPengajuan,
                    'transportasi' => $resolvedTransportasi($loc['level']),
                ]);

                $createdList = $this->suratTugasService->create($payload, $pengajuNip ?? $kegiatan->pj_kegiatan_id);
                $bySobat = collect($createdList)->keyBy('id_sobat');

                foreach ($batchAlokasis as $alokasi) {
                    /** @var Penugasan|null $penugasan */
                    $penugasan = $bySobat->get($alokasi->id_sobat);
                    if ($penugasan && $alokasi->fresh()?->penugasan_mitra_id !== $penugasan->id) {
                        $alokasi->update(['penugasan_mitra_id' => $penugasan->id]);
                    }
                }

                $created += count($createdList);
                $groupsCreated++;
            } catch (\Throwable $e) {
                $names = array_map(
                    static fn (AlokasiTranslok $a): string => (string) ($a->mitra->nama_1 ?? $a->id_sobat),
                    array_slice($batchAlokasis, 0, 3)
                );
                $label = implode(', ', $names).(count($batchAlokasis) > 3 ? ', dst.' : '');
                $errors[] = "{$label}: {$e->getMessage()}";
            }
        }

        return [
            'created' => $created,
            'groups_created' => $groupsCreated,
            'skipped' => $skipped,
            'errors' => $errors,
        ];
    }

    public static function canMarkCollected(?User $user, JadwalTranslok $jadwal): bool
    {
        if (! $user) {
            return false;
        }

        if ($user->hasAnyRole(['super_admin', 'bendahara'])) {
            return true;
        }

        $userNip = $user->pegawai?->nip;
        $pjNip = $jadwal->kegiatan?->pj_kegiatan_id;

        return ! empty($userNip) && ! empty($pjNip) && $userNip === $pjNip;
    }

    public function markCollected(JadwalTranslok $jadwal, User $user, ?string $catatan = null): bool
    {
        if (! self::canMarkCollected($user, $jadwal)) {
            return false;
        }

        return $this->markCollectedOnSchedule($jadwal, $user, $catatan);
    }

    /**
     * Tandai lembar visum sudah dicap di lokasi lapangan (SPPD & Non-SPPD ber-translok).
     *
     * @throws ValidationException
     */
    public function markVisumStamped(JadwalTranslok $jadwal, User $user): JadwalTranslok
    {
        $jadwal->loadMissing(['alokasiTranslok', 'kegiatan', 'penugasan']);

        if (! self::canManageSchedule($user, $jadwal)) {
            throw ValidationException::withMessages([
                'jadwal' => ['Anda tidak memiliki izin memperbarui status visum jadwal ini.'],
            ]);
        }

        $jenis = $jadwal->penugasan->jenis_surat_tugas
            ?? $jadwal->kegiatan->jenis_surat_tugas_default
            ?? Constants::PERJALAN_DINAS_DALAM_KOTA;

        if (! TranslokDeepLinkService::requiresVisum($jenis, $jadwal->kegiatan?->has_translok)) {
            throw ValidationException::withMessages([
                'visum' => ['Tugas Non-SPPD tanpa translok tidak menggunakan lembar visum.'],
            ]);
        }

        if ($jadwal->visum_dicap_at === null) {
            $jadwal->update(['visum_dicap_at' => now()]);
        }

        return $jadwal->fresh() ?? $jadwal;
    }

    private function markCollectedOnSchedule(JadwalTranslok $jadwal, User $user, ?string $catatan): bool
    {
        return DB::transaction(function () use ($jadwal, $user, $catatan): bool {
            $collectedAt = now();
            $updated = $jadwal->update([
                'sudah_dikumpulkan' => true,
                'dikumpulkan_at' => $collectedAt,
                'dikumpulkan_by_nip' => $user->pegawai->nip ?? $user->email,
                'catatan_pengumpulan' => $catatan !== null && trim($catatan) !== '' ? trim($catatan) : null,
            ]);

            if (! $updated || $jadwal->penugasan_id === null) {
                return (bool) $updated;
            }

            $penugasan = $jadwal->penugasan()->with(['riwayatPengajuan', 'laporanPerjadin'])->first();
            if (! $penugasan) {
                return true;
            }

            $hasRemainingUncollected = JadwalTranslok::applyActiveFilter($penugasan->jadwalTransloks()->getQuery())
                ->where('sudah_dikumpulkan', false)
                ->exists();

            if (! $hasRemainingUncollected) {
                app(LaporanPerjadinService::class)->markSubmittedByCollection($penugasan, $collectedAt);

                if ($penugasan->riwayatPengajuan !== null && in_array($penugasan->riwayatPengajuan->status, [
                    Constants::STATUS_PENGAJUAN_DISETUJUI,
                    Constants::STATUS_PENGAJUAN_DICETAK,
                ], true)) {
                    $penugasan->kumpulkan(checkRole: false);
                }
            }

            return true;
        });
    }

    public static function isGlobalMonitor(?User $user): bool
    {
        return $user !== null && $user->hasAnyRole([
            'super_admin',
            'operator_umum',
            'bendahara',
            'kepala_satker',
            'ppspm',
            'ppk',
        ]);
    }

    /**
     * Batasi daftar Monitoring Translok sesuai peran user (Pegawai hanya lihat miliknya & kegiatan yang ia PJ-i).
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function scopeVisibleForUser(Builder $query, ?User $user): Builder
    {
        if (! $user) {
            return $query->whereRaw('1 = 0');
        }

        if (self::isGlobalMonitor($user)) {
            return $query;
        }

        $nip = $user->pegawai?->nip;
        if (empty($nip)) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $q) use ($nip): void {
            $q->whereHas('alokasiTranslok', fn (Builder $aq) => $aq->where('nip', $nip))
                ->orWhereHas('kegiatan', fn (Builder $kq) => $kq->where('pj_kegiatan_id', $nip));
        });
    }

    public static function canManageSchedule(?User $user, JadwalTranslok $jadwal): bool
    {
        if (! $user) {
            return false;
        }

        if (self::isGlobalMonitor($user)) {
            return true;
        }

        $userNip = $user->pegawai?->nip;
        if (empty($userNip)) {
            return false;
        }

        $ownerNip = $jadwal->alokasiTranslok?->nip;
        $pjNip = $jadwal->kegiatan?->pj_kegiatan_id;

        return $userNip === $ownerNip || $userNip === $pjNip;
    }

    public static function canSubmitForAlokasi(?User $user, AlokasiTranslok $alokasi): bool
    {
        if (! $user) {
            return false;
        }

        if ($user->hasAnyRole(['super_admin', 'operator_umum'])) {
            return true;
        }

        $userNip = $user->pegawai?->nip;

        return ! empty($userNip) && $userNip === $alokasi->nip;
    }

    public static function canRescheduleOrCancel(JadwalTranslok $jadwal): bool
    {
        if ($jadwal->sudah_dikumpulkan) {
            return false;
        }

        if ($jadwal->penugasan_id === null || ! $jadwal->penugasan) {
            return true;
        }

        $penugasan = $jadwal->penugasan;
        if (! $penugasan->tgl_mulai_tugas || ! $penugasan->tgl_akhir_tugas) {
            return false;
        }

        $isSingleDay = Carbon::parse($penugasan->tgl_mulai_tugas)->toDateString()
            === Carbon::parse($penugasan->tgl_akhir_tugas)->toDateString();
        $status = $penugasan->riwayatPengajuan?->status;

        return $isSingleDay && in_array($status, [
            Constants::STATUS_PENGAJUAN_DIKIRIM,
            Constants::STATUS_PENGAJUAN_PERLU_REVISI,
        ], true);
    }

    /**
     * Sinkronkan penugasan Pegawai (dari form Penugasan/API) ke JadwalTranslok agar kuota & pengingat konsisten.
     *
     * @param  array<string, mixed>  $data
     */
    public static function syncFromPenugasan(AlokasiTranslok $alokasi, Penugasan $penugasan, array $data): void
    {
        if (! $penugasan->tgl_mulai_tugas || ! $penugasan->tgl_akhir_tugas) {
            return;
        }

        $levelLokasi = (string) ($data['level_tujuan_penugasan'] ?? Constants::LEVEL_PENUGASAN_TANPA_LOKASI);
        $lokasiRows = self::convertPayloadToLocationRows($levelLokasi, $data);
        $transportasi = (string) ($data['transportasi'] ?? $penugasan->transportasi ?? Constants::TRANSPORTASI_KENDARAAN_PRIBADI);

        $dates = Penugasan::generateDateRange(
            Carbon::parse($penugasan->tgl_mulai_tugas)->startOfDay(),
            Carbon::parse($penugasan->tgl_akhir_tugas)->startOfDay()
        );

        foreach ($dates as $tgl) {
            $existing = JadwalTranslok::query()
                ->where('alokasi_translok_id', $alokasi->id)
                ->whereDate('tanggal', $tgl)
                ->first();

            if (! $existing) {
                JadwalTranslok::create([
                    'alokasi_translok_id' => $alokasi->id,
                    'kegiatan_id' => $alokasi->kegiatan_id,
                    'penugasan_id' => $penugasan->id,
                    'tanggal' => $tgl,
                    'level_lokasi' => $levelLokasi,
                    'lokasi_tujuan' => $lokasiRows,
                    'transportasi' => $transportasi,
                ]);

                continue;
            }

            if ($existing->penugasan_id === null) {
                $existing->update([
                    'penugasan_id' => $penugasan->id,
                    'level_lokasi' => $existing->level_lokasi ?: $levelLokasi,
                    'lokasi_tujuan' => ! empty($existing->lokasi_tujuan) ? $existing->lokasi_tujuan : $lokasiRows,
                    'transportasi' => $existing->transportasi ?: $transportasi,
                ]);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<array<string, mixed>>
     */
    private static function convertPayloadToLocationRows(string $levelLokasi, array $data): array
    {
        if ($levelLokasi === Constants::LEVEL_PENUGASAN_NAMA_TEMPAT) {
            $tempat = trim((string) ($data['nama_tempat_tujuan'] ?? ''));

            return $tempat !== '' ? [['nama_tempat' => $tempat]] : [];
        }

        if ($levelLokasi === Constants::LEVEL_PENUGASAN_DESA_KELURAHAN && ! empty($data['desa_kel_ids'])) {
            return [['desa_kel_ids' => array_values(array_map('strval', (array) $data['desa_kel_ids']))]];
        }

        if ($levelLokasi === Constants::LEVEL_PENUGASAN_KECAMATAN && ! empty($data['kecamatan_ids'])) {
            return [['kecamatan_ids' => array_values(array_map('strval', (array) $data['kecamatan_ids']))]];
        }

        if ($levelLokasi === Constants::LEVEL_PENUGASAN_KABUPATEN_KOTA && ! empty($data['kabkot_ids'])) {
            return [['kabkot_ids' => array_values(array_map('strval', (array) $data['kabkot_ids']))]];
        }

        return [];
    }

    /**
     * Ubah tanggal 1 jadwal translok (hanya untuk jadwal tanpa ST atau ST 1 hari berstatus DIKIRIM/PERLU_REVISI).
     *
     * @throws ValidationException
     */
    public function rescheduleSchedule(JadwalTranslok $jadwal, string $newDate, User $user): JadwalTranslok
    {
        $jadwal->loadMissing(['alokasiTranslok', 'kegiatan', 'penugasan.riwayatPengajuan']);

        if (! self::canManageSchedule($user, $jadwal)) {
            throw ValidationException::withMessages([
                'tanggal' => ['Anda tidak memiliki izin mengubah jadwal translok ini.'],
            ]);
        }

        if (! self::canRescheduleOrCancel($jadwal)) {
            throw ValidationException::withMessages([
                'tanggal' => ['Jadwal ini tidak dapat diubah tanggalnya karena sudah dikumpulkan, disetujui, atau tergabung dalam ST multi-hari.'],
            ]);
        }

        $tglStr = Carbon::parse($newDate)->toDateString();
        $oldTglStr = $jadwal->tanggal ? $jadwal->tanggal->toDateString() : null;
        if ($oldTglStr === $tglStr) {
            return $jadwal;
        }

        $kegiatan = $jadwal->kegiatan;
        if ($kegiatan?->tgl_awal_perjadin && $tglStr < Carbon::parse($kegiatan->tgl_awal_perjadin)->toDateString()) {
            throw ValidationException::withMessages([
                'tanggal' => ["Tanggal {$tglStr} mendahului batas awal kegiatan."],
            ]);
        }
        if ($kegiatan?->tgl_akhir_perjadin && $tglStr > Carbon::parse($kegiatan->tgl_akhir_perjadin)->toDateString()) {
            throw ValidationException::withMessages([
                'tanggal' => ["Tanggal {$tglStr} melampaui batas akhir kegiatan."],
            ]);
        }

        $duplicate = JadwalTranslok::applyActiveFilter(
            JadwalTranslok::query()
                ->where('alokasi_translok_id', $jadwal->alokasi_translok_id)
                ->where('id', '!=', $jadwal->id)
                ->whereDate('tanggal', $tglStr)
        )->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'tanggal' => ["Tanggal {$tglStr} sudah terjadwal pada alokasi kegiatan ini."],
            ]);
        }

        $jenisSurat = $jadwal->penugasan->jenis_surat_tugas
            ?? $kegiatan->jenis_surat_tugas_default
            ?? Constants::PERJALAN_DINAS_DALAM_KOTA;
        if ($jenisSurat !== Constants::NON_SPPD && TanggalMerah::isLibur(Carbon::parse($tglStr))) {
            throw ValidationException::withMessages([
                'tanggal' => ["Tanggal {$tglStr} jatuh pada hari libur atau akhir pekan."],
            ]);
        }

        if ($jadwal->penugasan_id !== null && $jadwal->penugasan) {
            $this->suratTugasService->update($jadwal->penugasan, [
                'tgl_mulai_tugas' => $tglStr,
                'tgl_akhir_tugas' => $tglStr,
            ]);

            return $jadwal->fresh() ?? $jadwal;
        }

        $nip = (string) ($jadwal->alokasiTranslok->nip ?? '');
        DB::transaction(function () use ($jadwal, $nip, $tglStr): void {
            if ($nip !== '') {
                Pegawai::where('nip', $nip)->lockForUpdate()->first(['nip']);
                $conflict = app(TranslokQuotaService::class)->findPegawaiDateConflicts([$nip], [$tglStr]);
                if (! empty($conflict['overlapping_dates'])) {
                    throw ValidationException::withMessages([
                        'tanggal' => $conflict['messages'],
                    ]);
                }
            }

            $jadwal->update(['tanggal' => $tglStr]);
        });

        return $jadwal->fresh() ?? $jadwal;
    }

    /**
     * Batalkan 1 jadwal translok (menghapus baris jadwal dan membatalkan ST 1 hari terkait bila ada).
     *
     * @throws ValidationException
     */
    public function cancelSchedule(JadwalTranslok $jadwal, User $user): bool
    {
        $jadwal->loadMissing(['alokasiTranslok', 'kegiatan', 'penugasan.riwayatPengajuan']);

        if (! self::canManageSchedule($user, $jadwal)) {
            throw ValidationException::withMessages([
                'jadwal' => ['Anda tidak memiliki izin membatalkan jadwal translok ini.'],
            ]);
        }

        if (! self::canRescheduleOrCancel($jadwal)) {
            throw ValidationException::withMessages([
                'jadwal' => ['Jadwal ini tidak dapat dibatalkan di sini karena sudah dikumpulkan, disetujui, atau tergabung dalam ST multi-hari.'],
            ]);
        }

        return DB::transaction(function () use ($jadwal): bool {
            if ($jadwal->penugasan) {
                return (bool) $jadwal->penugasan->batalkan(checkRole: false);
            }

            return (bool) $jadwal->delete();
        });
    }

    /**
     * Ringkasan kewajiban translok pribadi pegawai (untuk banner/badge Monitoring Translok).
     *
     * @return array{incomplete_slots: int, incomplete_kegiatan: int, uncollected_overdue: int}
     */
    public function getPersonalSummary(?string $nip, ?int $tahun = null): array
    {
        if (empty($nip)) {
            return [
                'incomplete_slots' => 0,
                'incomplete_kegiatan' => 0,
                'uncollected_overdue' => 0,
            ];
        }

        $today = now()->toDateString();
        $yearStart = $tahun !== null ? Carbon::create($tahun, 1, 1)->toDateString() : null;
        $yearEnd = $tahun !== null ? Carbon::create($tahun, 12, 31)->toDateString() : null;
        $isPastYear = $tahun !== null && $tahun < now()->year;

        $alokasis = $isPastYear ? collect() : AlokasiTranslok::query()
            ->where('jenis_petugas', AlokasiTranslok::JENIS_PEGAWAI)
            ->where('nip', $nip)
            ->whereHas('kegiatan', function (Builder $q) use ($today, $yearStart, $yearEnd): void {
                $q->where('has_translok', true)
                    ->where(function (Builder $dq) use ($today, $yearStart, $yearEnd): void {
                        $dq->where(function (Builder $activeRange) use ($today, $yearEnd): void {
                            $activeRange->whereNotNull('tgl_akhir_perjadin')
                                ->whereDate('tgl_akhir_perjadin', '>=', $today);
                            if ($yearEnd !== null) {
                                $activeRange->where(function (Builder $s) use ($yearEnd): void {
                                    $s->whereNull('tgl_awal_perjadin')
                                        ->orWhereDate('tgl_awal_perjadin', '<=', $yearEnd);
                                });
                            }
                        })->orWhere(function (Builder $nf) use ($yearStart, $yearEnd): void {
                            $nf->whereNull('tgl_akhir_perjadin');
                            if ($yearStart !== null && $yearEnd !== null) {
                                $nf->whereBetween('created_at', ["{$yearStart} 00:00:00", "{$yearEnd} 23:59:59"]);
                            }
                        });
                    });
            })
            ->withCount(['jadwalTransloks' => fn (Builder $q) => JadwalTranslok::applyActiveFilter($q)])
            ->get();

        $incompleteSlots = 0;
        $incompleteKegiatan = 0;
        foreach ($alokasis as $alokasi) {
            $terisi = (int) ($alokasi->getAttribute('jadwal_transloks_count') ?? 0);
            if ($terisi < $alokasi->kuota_translok) {
                $incompleteSlots += ($alokasi->kuota_translok - $terisi);
                $incompleteKegiatan++;
            }
        }

        $overdueDays = (int) config('dokter_v.reminders.overdue_start_days', 3);
        $overdueCutoff = now()->copy()->startOfDay()->subDays($overdueDays)->toDateString();
        $uncollectedQuery = JadwalTranslok::applyActiveFilter(
            JadwalTranslok::query()
                ->where('sudah_dikumpulkan', false)
                ->whereDate('tanggal', '<=', $overdueCutoff)
                ->whereHas('alokasiTranslok', fn (Builder $q) => $q->where('nip', $nip))
        );
        if ($yearStart !== null && $yearEnd !== null) {
            $uncollectedQuery->whereDate('tanggal', '>=', $yearStart)->whereDate('tanggal', '<=', $yearEnd);
        }
        $uncollectedOverdue = $uncollectedQuery->count();

        return [
            'incomplete_slots' => $incompleteSlots,
            'incomplete_kegiatan' => $incompleteKegiatan,
            'uncollected_overdue' => $uncollectedOverdue,
        ];
    }
}
