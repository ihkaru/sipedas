<?php

namespace App\Services\Manmit;

use App\Models\KegiatanManmit;
use App\Models\ManmitKegiatan;
use App\Services\ManmitSyncService;
use Illuminate\Support\Facades\DB;

class ManmitKegiatanGrouper
{
    /**
     * Kunci grup kanonik per survei + periode (+ tahun mulai bila tersedia agar
     * tahap lintas tahun seperti Des 2025 vs Jan 2026 tidak tergabung ke 1 induk).
     */
    public static function buildGroupKey(string $kdSurvei, string $namaKegiatan, ?string $tglMulai = null): string
    {
        $kd = strtoupper(trim($kdSurvei));
        $period = ManmitSyncService::parseManmitPeriod($namaKegiatan);
        $num = $period['number'] ?? 0;
        $year = self::extractYear($tglMulai);

        $base = "{$kd}|{$period['type']}:{$num}";

        return $year !== null ? "{$base}|{$year}" : $base;
    }

    /**
     * ID KegiatanManmit yang ringkas dan mudah dibaca untuk 1 survei + periode.
     * Bila berbenturan dengan record lain di luar grup ini, tambahkan akhiran hash pendek.
     */
    public static function generateGroupedId(string $kdSurvei, string $namaKegiatan, ?string $tglMulai = null): string
    {
        $cleanKd = preg_replace('/[^A-Z0-9\-]/', '', strtoupper(trim($kdSurvei))) ?: 'MANMIT';
        $period = ManmitSyncService::parseManmitPeriod($namaKegiatan);
        $year = self::extractYear($tglMulai);

        $yearSuffix = '';
        if ($year !== null) {
            $yy = substr((string) $year, -2);
            $hasYearInCode = str_contains($cleanKd, (string) $year)
                || preg_match('/(?:^|[^0-9])'.$yy.'(?:[^0-9]|$)/', $cleanKd) === 1
                || preg_match('/[A-Z]'.$yy.'(?:[^0-9]|$)/', $cleanKd) === 1;
            if (! $hasYearInCode) {
                $yearSuffix = "-{$year}";
            }
        }

        $suffix = $yearSuffix.match ($period['type']) {
            'bulanan' => $period['month_name'] ? '-'.strtoupper($period['month_name']) : '',
            'triwulanan' => $period['number'] ? "-TW{$period['number']}" : '',
            'subround' => $period['number'] ? "-SR{$period['number']}" : '',
            'semesteran' => $period['number'] ? "-SEM{$period['number']}" : '',
            default => '',
        };

        $baseId = substr($cleanKd, 0, max(1, 60 - strlen($suffix))).$suffix;
        $groupKey = self::buildGroupKey($kdSurvei, $namaKegiatan, $tglMulai);

        $existing = KegiatanManmit::find($baseId);
        if (! $existing) {
            return $baseId;
        }

        // Aman digunakan ulang bila sudah dimiliki grup yang sama.
        $sameGroupExists = ManmitKegiatan::where('kegiatan_manmit_id', $baseId)
            ->where('match_status', ManmitKegiatan::STATUS_CREATED_NEW)
            ->get(['kd_survei', 'nama_kegiatan', 'tgl_mulai'])
            ->contains(fn (ManmitKegiatan $mk) => self::buildGroupKey($mk->kd_survei, $mk->nama_kegiatan, $mk->tgl_mulai?->format('Y-m-d')) === $groupKey);

        if ($sameGroupExists) {
            return $baseId;
        }

        $shortHash = '-M'.strtoupper(substr(hash('sha256', $groupKey), 0, 5));

        return substr($baseId, 0, max(1, 60 - strlen($shortHash))).$shortHash;
    }

    /**
     * Cari KegiatanManmit induk yang sudah dibuat dari Manmit pada survei + periode (+ tahun) yang sama.
     * Tidak pernah mengembalikan record legacy atau link manual (ditangani oleh findLegacyCandidate).
     */
    public function findExistingCreatedParent(string $kdSurvei, string $namaKegiatan, ?string $tglMulai = null): ?KegiatanManmit
    {
        $groupKey = self::buildGroupKey($kdSurvei, $namaKegiatan, $tglMulai);

        $candidates = ManmitKegiatan::query()
            ->whereRaw('UPPER(kd_survei) = ?', [strtoupper(trim($kdSurvei))])
            ->where('match_status', ManmitKegiatan::STATUS_CREATED_NEW)
            ->whereNotNull('kegiatan_manmit_id')
            ->get(['kd_survei', 'nama_kegiatan', 'tgl_mulai', 'kegiatan_manmit_id'])
            ->filter(fn (ManmitKegiatan $mk) => self::buildGroupKey($mk->kd_survei, $mk->nama_kegiatan, $mk->tgl_mulai?->format('Y-m-d')) === $groupKey);

        if ($candidates->isEmpty()) {
            return null;
        }

        // Prioritaskan ID induk gabungan (bukan ID lama yang mengandung -K<angka>-<hash>).
        $sorted = $candidates->sortBy(function (ManmitKegiatan $mk) {
            $id = (string) $mk->kegiatan_manmit_id;

            return preg_match('/-K\d+-[A-F0-9]{6}$/', $id) === 1 ? 1 : 0;
        });

        $parentId = $sorted->first()?->kegiatan_manmit_id;

        return $parentId ? KegiatanManmit::find($parentId) : null;
    }

    private static function extractYear(?string $tglMulai): ?int
    {
        if ($tglMulai === null || trim($tglMulai) === '') {
            return null;
        }

        if (preg_match('/^(20\d{2})-\d{2}-\d{2}/', trim($tglMulai), $m) === 1) {
            return (int) $m[1];
        }

        return null;
    }

    /**
     * Gabungkan rentang tanggal (min mulai, max selesai) dari seluruh tahap mirror
     * yang terhubung ke satu KegiatanManmit.
     *
     * @param  iterable<int, ManmitKegiatan>|null  $siblings
     * @return array{
     *     tgl_mulai_pelaksanaan: ?string,
     *     tgl_akhir_pelaksanaan: ?string,
     *     tgl_mulai_penawaran: ?string,
     *     tgl_akhir_penawaran: ?string
     * }
     */
    public static function aggregateSiblingDates(string $kegiatanManmitId, ?iterable $siblings = null): array
    {
        $rows = $siblings ?? ManmitKegiatan::where('kegiatan_manmit_id', $kegiatanManmitId)
            ->get(['tgl_mulai', 'tgl_selesai', 'tgl_rek_mulai', 'tgl_rek_selesai']);

        $mulai = null;
        $selesai = null;
        $rekMulai = null;
        $rekSelesai = null;

        foreach ($rows as $row) {
            $m = $row->tgl_mulai?->format('Y-m-d');
            $s = $row->tgl_selesai?->format('Y-m-d');
            $rm = $row->tgl_rek_mulai?->format('Y-m-d');
            $rs = $row->tgl_rek_selesai?->format('Y-m-d');

            if ($m !== null && ($mulai === null || $m < $mulai)) {
                $mulai = $m;
            }
            if ($s !== null && ($selesai === null || $s > $selesai)) {
                $selesai = $s;
            }
            if ($rm !== null && ($rekMulai === null || $rm < $rekMulai)) {
                $rekMulai = $rm;
            }
            if ($rs !== null && ($rekSelesai === null || $rs > $rekSelesai)) {
                $rekSelesai = $rs;
            }
        }

        return [
            'tgl_mulai_pelaksanaan' => $mulai ? "{$mulai} 00:00:00" : null,
            'tgl_akhir_pelaksanaan' => $selesai ? "{$selesai} 00:00:00" : null,
            'tgl_mulai_penawaran' => $rekMulai ? "{$rekMulai} 00:00:00" : null,
            'tgl_akhir_penawaran' => $rekSelesai ? "{$rekSelesai} 00:00:00" : null,
        ];
    }

    /**
     * Pastikan KegiatanManmit tidak pernah dihapus/digabung bila sudah dipakai pengguna.
     */
    public static function hasUserData(KegiatanManmit $km): bool
    {
        return $km->honors()->exists()
            || $km->kegiatans()->exists()
            || $km->pengajuans()->exists()
            || $km->kakRevisions()->exists()
            || ! empty($km->kak_induk_json)
            || ! empty($km->profil_alur_json);
    }

    /**
     * Deteksi grup survei + periode yang terlanjur terpecah menjadi >= 2 KegiatanManmit
     * berstatus created_new (tanpa menyentuh record legacy atau link manual).
     *
     * @return array<int, array{
     *     group_key: string,
     *     kd_survei: string,
     *     target_id: string,
     *     target_nama: string,
     *     mirror_ids: array<int, int>,
     *     old_km_ids: array<int, string>,
     *     stages: array<int, string>,
     *     can_consolidate: bool,
     *     skip_reason: ?string
     * }>
     */
    public function findSplitCreatedGroups(): array
    {
        $rows = ManmitKegiatan::query()
            ->where('match_status', ManmitKegiatan::STATUS_CREATED_NEW)
            ->whereNotNull('kegiatan_manmit_id')
            ->orderBy('kd_survei')
            ->orderBy('id_kegiatan')
            ->get();

        $grouped = $rows->groupBy(fn (ManmitKegiatan $mk) => self::buildGroupKey($mk->kd_survei, $mk->nama_kegiatan, $mk->tgl_mulai?->format('Y-m-d')));
        $result = [];

        foreach ($grouped as $groupKey => $members) {
            $oldKmIds = $members->pluck('kegiatan_manmit_id')->filter()->unique()->values()->all();
            if (count($oldKmIds) < 2) {
                continue;
            }

            /** @var ManmitKegiatan $first */
            $first = $members->first();
            $blockedBy = [];
            foreach ($oldKmIds as $oldId) {
                $km = KegiatanManmit::find($oldId);
                if ($km && self::hasUserData($km)) {
                    $blockedBy[] = $oldId;
                }
            }

            $result[] = [
                'group_key' => $groupKey,
                'kd_survei' => $first->kd_survei,
                'target_id' => self::generateGroupedId($first->kd_survei, $first->nama_kegiatan, $first->tgl_mulai?->format('Y-m-d')),
                'target_nama' => ManmitSyncService::formatKegiatanManmitNama($first, false),
                'mirror_ids' => $members->pluck('id')->all(),
                'old_km_ids' => $oldKmIds,
                'stages' => $members->pluck('nama_kegiatan')->values()->all(),
                'can_consolidate' => empty($blockedBy),
                'skip_reason' => empty($blockedBy) ? null : 'Sudah memiliki data user di: '.implode(', ', $blockedBy),
            ];
        }

        return $result;
    }

    /**
     * Gabungkan pasangan created_new yang terpecah menjadi 1 KegiatanManmit per survei + periode.
     * Hanya menyentuh KegiatanManmit kosong tanpa honor, ST, pengajuan, KAK, atau profil alur.
     *
     * @return array{
     *     dry_run: bool,
     *     groups_found: int,
     *     groups_consolidated: int,
     *     groups_skipped_has_data: int,
     *     orphans_removed: int,
     *     items: array<int, array<string, mixed>>
     * }
     */
    public function consolidateSplitCreatedGroups(bool $dryRun = true): array
    {
        $groups = $this->findSplitCreatedGroups();
        $summary = [
            'dry_run' => $dryRun,
            'groups_found' => count($groups),
            'groups_consolidated' => 0,
            'groups_skipped_has_data' => 0,
            'orphans_removed' => 0,
            'items' => [],
        ];

        $execute = function () use ($groups, $dryRun, &$summary): void {
            foreach ($groups as $group) {
                if (! $group['can_consolidate']) {
                    $summary['groups_skipped_has_data']++;
                    $summary['items'][] = [
                        'group_key' => $group['group_key'],
                        'status' => 'skipped_has_data',
                        'reason' => $group['skip_reason'],
                        'old_km_ids' => $group['old_km_ids'],
                    ];

                    continue;
                }

                $members = ManmitKegiatan::whereIn('id', $group['mirror_ids'])->get();
                /** @var ManmitKegiatan $first */
                $first = $members->first();
                $targetId = $group['target_id'];
                $targetNama = $group['target_nama'];
                $dates = self::aggregateSiblingDates($targetId, $members);
                $oldIdsToDelete = array_values(array_filter(
                    $group['old_km_ids'],
                    fn (string $id) => $id !== $targetId
                ));

                if (! $dryRun) {
                    $targetKm = KegiatanManmit::find($targetId);
                    if (! $targetKm) {
                        $targetKm = KegiatanManmit::create(array_merge([
                            'id' => $targetId,
                            'nama' => $targetNama,
                            'jenis_kegiatan' => ManmitSyncService::inferJenisKegiatan($first->kd_survei, $first->nama_survei),
                            'frekuensi_kegiatan' => ManmitSyncService::inferFrekuensi($first->nama_kegiatan),
                        ], $dates));
                    } else {
                        $targetKm->update(array_merge([
                            'nama' => $targetNama,
                        ], $dates));
                    }

                    ManmitKegiatan::whereIn('id', $group['mirror_ids'])->update([
                        'kegiatan_manmit_id' => $targetKm->id,
                        'match_status' => ManmitKegiatan::STATUS_CREATED_NEW,
                        'is_legacy_protected' => false,
                    ]);

                    foreach ($oldIdsToDelete as $oldId) {
                        $oldKm = KegiatanManmit::find($oldId);
                        if ($oldKm && ! self::hasUserData($oldKm) && ! ManmitKegiatan::where('kegiatan_manmit_id', $oldId)->exists()) {
                            $oldKm->delete();
                            $summary['orphans_removed']++;
                        }
                    }
                } else {
                    $summary['orphans_removed'] += count($oldIdsToDelete);
                }

                $summary['groups_consolidated']++;
                $summary['items'][] = [
                    'group_key' => $group['group_key'],
                    'status' => $dryRun ? 'will_consolidate' : 'consolidated',
                    'target_id' => $targetId,
                    'target_nama' => $targetNama,
                    'old_km_ids' => $group['old_km_ids'],
                    'stages' => $group['stages'],
                ];
            }
        };

        if ($dryRun) {
            $execute();
        } else {
            DB::transaction($execute);
        }

        return $summary;
    }
}
