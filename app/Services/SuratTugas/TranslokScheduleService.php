<?php

namespace App\Services\SuratTugas;

use App\Models\AlokasiTranslok;
use App\Models\JadwalTranslok;
use App\Models\Kegiatan;
use App\Models\Penugasan;
use App\Models\User;
use App\Supports\Constants;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TranslokScheduleService
{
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

        $existingDates = $alokasi->jadwalTransloks()->pluck('tanggal')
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
                'foto_path' => $item['foto_path'] ?? null,
                'foto_taken_at' => $item['foto_taken_at'] ?? null,
                'foto_latitude' => $item['foto_latitude'] ?? null,
                'foto_longitude' => $item['foto_longitude'] ?? null,
                'foto_lokasi_label' => $item['foto_lokasi_label'] ?? null,
                'catatan_lapangan' => $item['catatan_lapangan'] ?? null,
            ];
        }

        $totalAfter = $existingDates->count() + count($normalizedItems);
        if ($totalAfter > $alokasi->kuota_translok) {
            $sisa = max(0, $alokasi->kuota_translok - $existingDates->count());
            throw ValidationException::withMessages([
                'items' => ["Jumlah tanggal melebihi sisa kuota translok ({$sisa} hari tersisa dari kuota {$alokasi->kuota_translok} hari)."],
            ]);
        }

        $levelLokasi = $kegiatan->level_lokasi_pegawai ?: Constants::LEVEL_PENUGASAN_DESA_KELURAHAN;
        $jenisSurat = $kegiatan->jenis_surat_tugas_default ?: Constants::PERJALAN_DINAS_DALAM_KOTA;

        return DB::transaction(function () use ($alokasi, $kegiatan, $normalizedItems, $levelLokasi, $jenisSurat, $pengajuNip): array {
            $createdJadwals = collect();

            foreach ($normalizedItems as $row) {
                $jadwal = JadwalTranslok::create([
                    'alokasi_translok_id' => $alokasi->id,
                    'kegiatan_id' => $kegiatan->id,
                    'tanggal' => $row['tanggal'],
                    'level_lokasi' => $levelLokasi,
                    'lokasi_tujuan' => $row['lokasi_tujuan'],
                    'transportasi' => $row['transportasi'],
                    'foto_path' => $row['foto_path'],
                    'foto_taken_at' => $row['foto_taken_at'],
                    'foto_latitude' => $row['foto_latitude'],
                    'foto_longitude' => $row['foto_longitude'],
                    'foto_lokasi_label' => $row['foto_lokasi_label'],
                    'catatan_lapangan' => $row['catatan_lapangan'],
                ]);
                $createdJadwals->push($jadwal);
            }

            $groups = $this->groupConsecutiveDates($createdJadwals);
            $penugasans = [];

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
                    'transportasi' => $first->transportasi ?: Constants::TRANSPORTASI_KENDARAAN_PRIBADI,
                ]);

                $createdList = $this->suratTugasService->create($payload, $pengajuNip ?? $alokasi->nip);
                /** @var Penugasan $penugasan */
                $penugasan = $createdList[0];
                $penugasans[] = $penugasan;

                JadwalTranslok::whereIn('id', $group->pluck('id')->all())
                    ->update(['penugasan_id' => $penugasan->id]);
            }

            return [
                'jadwals_saved' => $createdJadwals->count(),
                'st_created' => count($penugasans),
                'penugasans' => $penugasans,
            ];
        });
    }

    /**
     * Ajukan ST untuk seluruh Mitra di matriks translok kegiatan yang belum memiliki ST (Opsi A).
     * Tanggal ST otomatis mengikuti tgl_awal_perjadin s.d. tgl_akhir_perjadin kegiatan.
     *
     * @return array{created: int, skipped: int, errors: list<string>}
     *
     * @throws ValidationException
     */
    public function submitMitraSuratTugas(Kegiatan $kegiatan, ?string $pengajuNip = null): array
    {
        if (! $kegiatan->tgl_awal_perjadin || ! $kegiatan->tgl_akhir_perjadin) {
            throw ValidationException::withMessages([
                'tgl_awal_perjadin' => ['Tanggal awal dan tanggal akhir kegiatan wajib diisi terlebih dahulu sebelum mengajukan ST Mitra.'],
            ]);
        }

        $tglMulai = Carbon::parse($kegiatan->tgl_awal_perjadin)->toDateString();
        $tglAkhir = Carbon::parse($kegiatan->tgl_akhir_perjadin)->toDateString();
        $tglPengajuan = now()->toDateString() > $tglMulai ? $tglMulai : now()->toDateString();
        $jenisSurat = $kegiatan->jenis_surat_tugas_default ?: Constants::PERJALAN_DINAS_DALAM_KOTA;

        $mitraAlokasis = AlokasiTranslok::query()
            ->where('kegiatan_id', $kegiatan->id)
            ->where('jenis_petugas', AlokasiTranslok::JENIS_MITRA)
            ->whereNull('penugasan_mitra_id')
            ->with('mitra')
            ->get();

        $created = 0;
        $skipped = 0;
        $errors = [];

        foreach ($mitraAlokasis as $alokasi) {
            if (empty($alokasi->id_sobat)) {
                $skipped++;
                continue;
            }

            $levelLokasi = $alokasi->level_lokasi_mitra ?: Constants::LEVEL_PENUGASAN_TANPA_LOKASI;
            $locPayload = $this->buildLocationPayload(
                $levelLokasi,
                is_array($alokasi->lokasi_penugasan) ? $alokasi->lokasi_penugasan : []
            );

            try {
                DB::transaction(function () use ($alokasi, $kegiatan, $jenisSurat, $tglMulai, $tglAkhir, $tglPengajuan, $locPayload, $pengajuNip): void {
                    $payload = array_merge($locPayload, [
                        'kegiatan_id' => $kegiatan->id,
                        'jenis_surat_tugas' => $jenisSurat,
                        'jenis_peserta' => Constants::JENIS_PESERTA_SURAT_TUGAS_MITRA,
                        'mitras' => [$alokasi->id_sobat],
                        'tgl_mulai_tugas' => $tglMulai,
                        'tgl_akhir_tugas' => $tglAkhir,
                        'tgl_pengajuan_tugas' => $tglPengajuan,
                        'transportasi' => Constants::TRANSPORTASI_KENDARAAN_PRIBADI,
                    ]);

                    $createdList = $this->suratTugasService->create($payload, $pengajuNip ?? $kegiatan->pj_kegiatan_id);
                    /** @var Penugasan $penugasan */
                    $penugasan = $createdList[0];

                    $alokasi->update(['penugasan_mitra_id' => $penugasan->id]);
                });

                $created++;
            } catch (\Throwable $e) {
                $nama = $alokasi->mitra->nama_1 ?? $alokasi->id_sobat;
                $errors[] = "{$nama}: {$e->getMessage()}";
            }
        }

        return [
            'created' => $created,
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

        return $jadwal->update([
            'sudah_dikumpulkan' => true,
            'dikumpulkan_at' => now(),
            'dikumpulkan_by_nip' => $user->pegawai->nip ?? $user->email,
            'catatan_pengumpulan' => $catatan !== null && trim($catatan) !== '' ? trim($catatan) : null,
        ]);
    }
}
