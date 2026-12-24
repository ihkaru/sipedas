<?php

namespace App\Services;

use App\Models\AlokasiHonor;
use App\Models\ApiKey;
use App\Models\Honor;
use App\Models\KegiatanManmit;
use App\Models\ManmitKegiatan;
use App\Models\ManmitPeserta;
use App\Models\ManmitSyncRun;
use App\Models\Mitra;
use App\Models\User;
use App\Services\Manmit\ManmitKegiatanGrouper;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ManmitSyncService
{
    /**
     * Jalankan preview (dry-run) atau sync idempotent dari payload Chrome Extension.
     *
     * Aturan integritas utama:
     * 1. Record kegiatan_manmits lama TIDAK PERNAH diubah, di-rename, atau dihapus.
     * 2. Tabel kegiatans (Surat Tugas) 100% independen — TIDAK disentuh.
     * 3. Status "Diterima" di Manmit TIDAK PERNAH otomatis membuat alokasi_honors, honors, mitras, atau kemitraans.
     * 4. Pembuatan kegiatan_manmits baru hanya terjadi jika opt-in (create_new_kegiatan_manmit = true)
     *    dan item benar-benar baru (tanpa kandidat legacy).
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function process(
        array $payload,
        string $mode = 'preview',
        ?User $user = null,
        ?ApiKey $apiKey = null
    ): array {
        $isSync = $mode === 'sync';
        $startedAt = now();
        $options = $payload['options'] ?? [];
        $createNewKm = (bool) ($options['create_new_kegiatan_manmit'] ?? false);
        $splitByStage = (bool) ($options['split_by_stage'] ?? false);
        $grouper = app(ManmitKegiatanGrouper::class);
        $satkerKode = (string) ($payload['satker_kode'] ?? config('satker.kode', '6104'));
        $extensionVersion = isset($payload['extension_version']) ? substr((string) $payload['extension_version'], 0, 32) : null;

        $kegiatanItems = is_array($payload['kegiatans'] ?? null) ? $payload['kegiatans'] : [];
        $pesertaGroups = is_array($payload['pesertas'] ?? null) ? $payload['pesertas'] : [];

        $stats = [
            'kegiatan_total_received' => count($kegiatanItems),
            'kegiatan_new' => 0,
            'kegiatan_updated' => 0,
            'kegiatan_unchanged' => 0,
            'kegiatan_legacy_protected' => 0,
            'kegiatan_created_in_dokterv' => 0,
            'kegiatan_grouped_in_dokterv' => 0,
            'kegiatan_updated_in_dokterv' => 0,
            'kegiatan_skipped_invalid' => 0,
            'peserta_total_received' => 0,
            'peserta_new' => 0,
            'peserta_updated' => 0,
            'peserta_unchanged' => 0,
            'peserta_diterima' => 0,
            'peserta_matched_mitra' => 0,
            'peserta_unmatched_mitra' => 0,
            'peserta_skipped_invalid' => 0,
            'peserta_skipped_kegiatan_not_found' => 0,
        ];

        $itemsPreview = [];
        $plannedGroupIds = [];
        $autoCreatedKmIds = ManmitKegiatan::where('match_status', ManmitKegiatan::STATUS_CREATED_NEW)
            ->whereNotNull('kegiatan_manmit_id')
            ->pluck('kegiatan_manmit_id')
            ->unique()
            ->all();
        $legacyKmCache = KegiatanManmit::query()
            ->when(! empty($autoCreatedKmIds), fn ($q) => $q->whereNotIn('id', $autoCreatedKmIds))
            ->select(['id', 'nama', 'tgl_mulai_pelaksanaan', 'tgl_akhir_pelaksanaan', 'jenis_kegiatan', 'frekuensi_kegiatan'])
            ->get();

        $runAction = function () use (
            $isSync,
            $createNewKm,
            $splitByStage,
            $grouper,
            $kegiatanItems,
            $pesertaGroups,
            $legacyKmCache,
            &$plannedGroupIds,
            &$stats,
            &$itemsPreview
        ): void {
            $now = now();

            foreach ($kegiatanItems as $item) {
                if (! is_array($item)) {
                    $stats['kegiatan_skipped_invalid']++;

                    continue;
                }

                $kdSurvei = trim((string) ($item['kd_survei'] ?? ''));
                $idKegiatan = trim((string) ($item['id_kegiatan'] ?? ''));
                $namaKegiatan = trim((string) ($item['nama_kegiatan'] ?? ''));
                $namaSurvei = trim((string) ($item['nama_survei'] ?? $kdSurvei));

                if ($kdSurvei === '' || $idKegiatan === '' || $namaKegiatan === '') {
                    $stats['kegiatan_skipped_invalid']++;

                    continue;
                }

                $syncKey = ManmitKegiatan::buildSyncKey($kdSurvei, $idKegiatan, $namaKegiatan);
                $tglMulai = self::parseDateOnly($item['tgl_mulai'] ?? null);
                $tglSelesai = self::parseDateOnly($item['tgl_selesai'] ?? null);
                $tglRekMulai = self::parseDateOnly($item['tgl_rek_mulai'] ?? null);
                $tglRekSelesai = self::parseDateOnly($item['tgl_rek_selesai'] ?? null);
                $isCocard = self::toBool($item['is_cocard_published'] ?? false);
                $viewMitra = self::toBool($item['view_mitra'] ?? false);
                $sourceEndpoint = substr(trim((string) ($item['source_endpoint'] ?? 'kegiatan-aktif')), 0, 100) ?: 'kegiatan-aktif';
                $sanitizedRaw = self::sanitizeKegiatanPayload($item);

                $existing = ManmitKegiatan::where('sync_key', $syncKey)->first();
                $legacyCandidate = $this->findLegacyCandidate($legacyKmCache, $kdSurvei, $namaKegiatan, $tglMulai);

                if (! $existing) {
                    $isLegacyProtected = $legacyCandidate !== null;
                    $matchStatus = $isLegacyProtected
                        ? ManmitKegiatan::STATUS_LEGACY_PROTECTED
                        : ManmitKegiatan::STATUS_NEW;

                    $stats['kegiatan_new']++;
                    if ($isLegacyProtected) {
                        $stats['kegiatan_legacy_protected']++;
                    }

                    $actionLabel = $isLegacyProtected ? 'new_legacy_protected' : 'new';
                    $createdKmId = null;

                    if ($isSync) {
                        $mk = ManmitKegiatan::create([
                            'kd_survei' => $kdSurvei,
                            'id_kegiatan' => $idKegiatan,
                            'nama_kegiatan' => $namaKegiatan,
                            'sync_key' => $syncKey,
                            'nama_survei' => $namaSurvei,
                            'tgl_mulai' => $tglMulai,
                            'tgl_selesai' => $tglSelesai,
                            'tgl_rek_mulai' => $tglRekMulai,
                            'tgl_rek_selesai' => $tglRekSelesai,
                            'is_cocard_published' => $isCocard,
                            'view_mitra' => $viewMitra,
                            'source_endpoint' => $sourceEndpoint,
                            'kegiatan_manmit_id' => null,
                            'match_status' => $matchStatus,
                            'legacy_candidate_id' => $legacyCandidate?->id,
                            'is_legacy_protected' => $isLegacyProtected,
                            'raw_payload' => $sanitizedRaw,
                            'first_seen_at' => $now,
                            'last_synced_at' => $now,
                        ]);

                        if ($createNewKm && ! $isLegacyProtected) {
                            $result = $this->createOrAttachKegiatanManmit($mk, $splitByStage);
                            $createdKm = $result['km'];
                            $createdKmId = $createdKm->id;
                            if ($result['created']) {
                                $stats['kegiatan_created_in_dokterv']++;
                                $actionLabel = 'created_in_dokterv';
                            } else {
                                $stats['kegiatan_grouped_in_dokterv']++;
                                $actionLabel = 'grouped_in_dokterv';
                            }
                        }
                    } elseif ($createNewKm && ! $isLegacyProtected) {
                        if ($splitByStage) {
                            $actionLabel = 'will_create_in_dokterv';
                            $createdKmId = $this->generateNewKegiatanManmitId($kdSurvei, $idKegiatan, $syncKey);
                        } else {
                            $groupKey = ManmitKegiatanGrouper::buildGroupKey($kdSurvei, $namaKegiatan, $tglMulai);
                            $existingParent = $grouper->findExistingCreatedParent($kdSurvei, $namaKegiatan, $tglMulai);
                            if ($existingParent) {
                                $actionLabel = 'will_group_in_dokterv';
                                $createdKmId = $existingParent->id;
                            } elseif (isset($plannedGroupIds[$groupKey])) {
                                $actionLabel = 'will_group_in_dokterv';
                                $createdKmId = $plannedGroupIds[$groupKey];
                            } else {
                                $actionLabel = 'will_create_in_dokterv';
                                $createdKmId = ManmitKegiatanGrouper::generateGroupedId($kdSurvei, $namaKegiatan, $tglMulai);
                                $plannedGroupIds[$groupKey] = $createdKmId;
                            }
                        }
                    }

                    if (count($itemsPreview) < 100) {
                        $itemsPreview[] = [
                            'kd_survei' => $kdSurvei,
                            'id_kegiatan' => $idKegiatan,
                            'nama_kegiatan' => $namaKegiatan,
                            'nama_survei' => $namaSurvei,
                            'tgl_mulai' => $tglMulai,
                            'tgl_selesai' => $tglSelesai,
                            'action' => $actionLabel,
                            'legacy_candidate_id' => $legacyCandidate?->id,
                            'target_kegiatan_manmit_id' => $createdKmId,
                        ];
                    }

                    continue;
                }

                // Cek apakah record mirror sudah punya perubahan data dari Manmit
                $changedFields = [];
                $compare = [
                    'nama_survei' => $namaSurvei,
                    'tgl_mulai' => $tglMulai,
                    'tgl_selesai' => $tglSelesai,
                    'tgl_rek_mulai' => $tglRekMulai,
                    'tgl_rek_selesai' => $tglRekSelesai,
                    'is_cocard_published' => $isCocard,
                    'view_mitra' => $viewMitra,
                ];

                foreach ($compare as $field => $newVal) {
                    $curVal = $existing->getAttribute($field);
                    if ($curVal instanceof Carbon) {
                        $curVal = $curVal->format('Y-m-d');
                    }
                    if ($curVal !== $newVal) {
                        $changedFields[] = $field;
                    }
                }

                $isProtected = $existing->is_legacy_protected
                    || in_array($existing->match_status, [
                        ManmitKegiatan::STATUS_LEGACY_PROTECTED,
                        ManmitKegiatan::STATUS_LINKED_MANUAL,
                        ManmitKegiatan::STATUS_IGNORED,
                    ], true);

                // Jika pernah dibuat otomatis dari Manmit namun sekarang sudah memiliki honor,
                // otomatis promosikan menjadi protected agar tidak pernah tertimpa.
                if (
                    $existing->kegiatan_manmit_id
                    && $existing->match_status === ManmitKegiatan::STATUS_CREATED_NEW
                    && Honor::where('kegiatan_manmit_id', $existing->kegiatan_manmit_id)->exists()
                ) {
                    $isProtected = true;
                }

                $actionLabel = 'unchanged';
                if (! empty($changedFields)) {
                    $stats['kegiatan_updated']++;
                    $actionLabel = 'update_mirror';
                } else {
                    $stats['kegiatan_unchanged']++;
                }

                if ($isProtected) {
                    $stats['kegiatan_legacy_protected']++;
                }

                $targetKmId = $existing->kegiatan_manmit_id;

                if ($isSync) {
                    $updateData = [
                        'nama_survei' => $namaSurvei,
                        'tgl_mulai' => $tglMulai,
                        'tgl_selesai' => $tglSelesai,
                        'tgl_rek_mulai' => $tglRekMulai,
                        'tgl_rek_selesai' => $tglRekSelesai,
                        'is_cocard_published' => $isCocard,
                        'view_mitra' => $viewMitra,
                        'source_endpoint' => $sourceEndpoint,
                        'raw_payload' => $sanitizedRaw,
                        'last_synced_at' => $now,
                        'is_legacy_protected' => $isProtected,
                    ];

                    if ($existing->kegiatan_manmit_id === null && in_array($existing->match_status, [
                        ManmitKegiatan::STATUS_NEW,
                        ManmitKegiatan::STATUS_LEGACY_PROTECTED,
                    ], true)) {
                        $newLegacyId = $legacyCandidate?->id;
                        if ($existing->legacy_candidate_id !== $newLegacyId) {
                            $updateData['legacy_candidate_id'] = $newLegacyId;
                            if ($newLegacyId !== null) {
                                $updateData['match_status'] = ManmitKegiatan::STATUS_LEGACY_PROTECTED;
                                $updateData['is_legacy_protected'] = true;
                                $isProtected = true;
                            } else {
                                $updateData['match_status'] = ManmitKegiatan::STATUS_NEW;
                                $updateData['is_legacy_protected'] = false;
                                $isProtected = false;
                            }
                        }
                    }

                    $existing->update($updateData);

                    // Hanya update kegiatan_manmits jika dibuat dari Manmit dan belum diproteksi/punya honor/KAK
                    if (
                        ! $isProtected
                        && $existing->match_status === ManmitKegiatan::STATUS_CREATED_NEW
                        && $existing->kegiatan_manmit_id
                    ) {
                        $km = KegiatanManmit::find($existing->kegiatan_manmit_id);
                        if ($km && ! Honor::where('kegiatan_manmit_id', $km->id)->exists() && empty($km->kak_induk_json)) {
                            $siblingCount = ManmitKegiatan::where('kegiatan_manmit_id', $km->id)->count();
                            $isSplitLegacyId = preg_match('/-K\d+-[A-F0-9]{6}$/', (string) $km->id) === 1;
                            $includeTahap = $siblingCount === 1 && ($splitByStage || $isSplitLegacyId);
                            $desiredNama = self::formatKegiatanManmitNama($existing, $includeTahap);
                            $desiredJenis = self::inferJenisKegiatan($existing->kd_survei, $existing->nama_survei);
                            $desiredFrekuensi = self::inferFrekuensi($existing->nama_kegiatan);

                            if ($siblingCount > 1) {
                                $dates = ManmitKegiatanGrouper::aggregateSiblingDates($km->id);
                                $desiredMulai = $dates['tgl_mulai_pelaksanaan'];
                                $desiredSelesai = $dates['tgl_akhir_pelaksanaan'];
                                $desiredRekMulai = $dates['tgl_mulai_penawaran'];
                                $desiredRekSelesai = $dates['tgl_akhir_penawaran'];
                            } else {
                                $desiredMulai = $tglMulai ? "{$tglMulai} 00:00:00" : null;
                                $desiredSelesai = $tglSelesai ? "{$tglSelesai} 00:00:00" : null;
                                $desiredRekMulai = $tglRekMulai ? "{$tglRekMulai} 00:00:00" : null;
                                $desiredRekSelesai = $tglRekSelesai ? "{$tglRekSelesai} 00:00:00" : null;
                            }

                            $kmNeedsUpdate = $km->nama !== $desiredNama
                                || $km->jenis_kegiatan !== $desiredJenis
                                || $km->frekuensi_kegiatan !== $desiredFrekuensi
                                || $km->tgl_mulai_pelaksanaan !== $desiredMulai
                                || $km->tgl_akhir_pelaksanaan !== $desiredSelesai
                                || $km->tgl_mulai_penawaran !== $desiredRekMulai
                                || $km->tgl_akhir_penawaran !== $desiredRekSelesai;

                            if (! empty($changedFields) || $kmNeedsUpdate) {
                                $km->update([
                                    'nama' => $desiredNama,
                                    'jenis_kegiatan' => $desiredJenis,
                                    'frekuensi_kegiatan' => $desiredFrekuensi,
                                    'tgl_mulai_pelaksanaan' => $desiredMulai,
                                    'tgl_akhir_pelaksanaan' => $desiredSelesai,
                                    'tgl_mulai_penawaran' => $desiredRekMulai,
                                    'tgl_akhir_penawaran' => $desiredRekSelesai,
                                ]);
                                $stats['kegiatan_updated_in_dokterv']++;
                                $actionLabel = 'updated_in_dokterv';
                            }
                        }
                    } elseif (
                        $createNewKm
                        && ! $isProtected
                        && ! $existing->kegiatan_manmit_id
                        && ! ($updateData['legacy_candidate_id'] ?? $existing->legacy_candidate_id)
                        && ($updateData['match_status'] ?? $existing->match_status) === ManmitKegiatan::STATUS_NEW
                    ) {
                        $result = $this->createOrAttachKegiatanManmit($existing, $splitByStage);
                        $targetKmId = $result['km']->id;
                        if ($result['created']) {
                            $stats['kegiatan_created_in_dokterv']++;
                            $actionLabel = 'created_in_dokterv';
                        } else {
                            $stats['kegiatan_grouped_in_dokterv']++;
                            $actionLabel = 'grouped_in_dokterv';
                        }
                    }
                } elseif (
                    $createNewKm
                    && ! $isProtected
                    && ! $existing->kegiatan_manmit_id
                    && ! $legacyCandidate
                    && $existing->match_status === ManmitKegiatan::STATUS_NEW
                ) {
                    if ($splitByStage) {
                        $actionLabel = 'will_create_in_dokterv';
                        $targetKmId = $this->generateNewKegiatanManmitId($kdSurvei, $idKegiatan, $syncKey);
                    } else {
                        $groupKey = ManmitKegiatanGrouper::buildGroupKey($kdSurvei, $namaKegiatan, $tglMulai);
                        $existingParent = $grouper->findExistingCreatedParent($kdSurvei, $namaKegiatan, $tglMulai);
                        if ($existingParent) {
                            $actionLabel = 'will_group_in_dokterv';
                            $targetKmId = $existingParent->id;
                        } elseif (isset($plannedGroupIds[$groupKey])) {
                            $actionLabel = 'will_group_in_dokterv';
                            $targetKmId = $plannedGroupIds[$groupKey];
                        } else {
                            $actionLabel = 'will_create_in_dokterv';
                            $targetKmId = ManmitKegiatanGrouper::generateGroupedId($kdSurvei, $namaKegiatan, $tglMulai);
                            $plannedGroupIds[$groupKey] = $targetKmId;
                        }
                    }
                }

                if (count($itemsPreview) < 100 && ($actionLabel !== 'unchanged' || $isProtected)) {
                    $itemsPreview[] = [
                        'kd_survei' => $kdSurvei,
                        'id_kegiatan' => $idKegiatan,
                        'nama_kegiatan' => $namaKegiatan,
                        'nama_survei' => $namaSurvei,
                        'tgl_mulai' => $tglMulai,
                        'tgl_selesai' => $tglSelesai,
                        'action' => $actionLabel,
                        'changed_fields' => $changedFields,
                        'legacy_candidate_id' => $existing->legacy_candidate_id ?? $legacyCandidate?->id,
                        'target_kegiatan_manmit_id' => $targetKmId,
                    ];
                }
            }

            // Sinkronisasi roster peserta (TERPISAH TOTAL dari alokasi_honors!)
            if (! empty($pesertaGroups)) {
                $mitraBySobat = $this->buildMitraSobatLookup($pesertaGroups);

                foreach ($pesertaGroups as $group) {
                    if (! is_array($group)) {
                        continue;
                    }

                    $kdSurvei = trim((string) ($group['kd_survei'] ?? ''));
                    $idKegiatan = trim((string) ($group['id_kegiatan'] ?? ''));
                    $namaKegiatan = trim((string) ($group['nama_kegiatan'] ?? ''));
                    $rows = is_array($group['items'] ?? null) ? $group['items'] : [];

                    if ($kdSurvei === '' || $idKegiatan === '') {
                        $stats['peserta_skipped_invalid'] += count($rows);

                        continue;
                    }

                    $mkQuery = ManmitKegiatan::query()
                        ->where('kd_survei', $kdSurvei)
                        ->where('id_kegiatan', $idKegiatan);
                    if ($namaKegiatan !== '') {
                        $mkQuery->where('nama_kegiatan', $namaKegiatan);
                    }
                    $mk = $mkQuery->first();

                    if (! $mk) {
                        $stats['peserta_skipped_kegiatan_not_found'] += count($rows);

                        continue;
                    }

                    foreach ($rows as $row) {
                        if (! is_array($row)) {
                            $stats['peserta_skipped_invalid']++;

                            continue;
                        }

                        $stats['peserta_total_received']++;
                        $detail = is_array($row['mitra_detail'] ?? null) ? $row['mitra_detail'] : [];

                        // Hanya ambil field non-sensitif (strip foto_ktp, ijazah, nik, rekening, npwp, email, no_telp).
                        $idMitraManmit = trim((string) ($row['id_mitra'] ?? ($detail['id_mitra'] ?? '')));
                        if ($idMitraManmit === '') {
                            $stats['peserta_skipped_invalid']++;

                            continue;
                        }

                        $sobatId = trim((string) ($row['sobat_id'] ?? ($detail['sobat_id'] ?? '')));
                        $sobatId = $sobatId !== '' ? $sobatId : null;
                        $mitraId = $sobatId ? ($mitraBySobat[$sobatId] ?? null) : null;

                        if ($mitraId) {
                            $stats['peserta_matched_mitra']++;
                        } else {
                            $stats['peserta_unmatched_mitra']++;
                        }

                        $ketStatus = trim((string) ($row['ket_status'] ?? ''));
                        $statusManmit = trim((string) ($row['status'] ?? ''));
                        $isDiterima = strcasecmp($ketStatus, 'Diterima') === 0 || $statusManmit === '1';
                        if ($isDiterima) {
                            $stats['peserta_diterima']++;
                        }

                        $attrs = [
                            'sobat_id' => $sobatId,
                            'mitra_id' => $mitraId,
                            'nama_lengkap' => self::nullableTrim($row['nama_lengkap'] ?? ($detail['nama_lengkap'] ?? null), 255),
                            'id_posisi' => self::nullableTrim($row['id_posisi'] ?? null, 50),
                            'nama_pos' => self::nullableTrim($row['nama_pos'] ?? null, 255),
                            'status_manmit' => $statusManmit !== '' ? substr($statusManmit, 0, 20) : null,
                            'ket_status' => $ketStatus !== '' ? substr($ketStatus, 0, 100) : null,
                            'is_nik_verified' => self::toBool($row['is_nik_verified'] ?? ($detail['is_nik_verified'] ?? false)),
                            'kd_prov' => self::nullableTrim($row['kd_prov'] ?? null, 10),
                            'kd_kab' => self::nullableTrim($row['kd_kab'] ?? null, 10),
                            'manmit_created_at' => self::parseNullableTimestamp($row['CreatedAt'] ?? null),
                            'manmit_updated_at' => self::parseNullableTimestamp($row['UpdatedAt'] ?? null),
                        ];

                        $existingPeserta = ManmitPeserta::where('manmit_kegiatan_id', $mk->id)
                            ->where('id_mitra_manmit', $idMitraManmit)
                            ->first();

                        if (! $existingPeserta) {
                            $stats['peserta_new']++;
                            if ($isSync) {
                                ManmitPeserta::create(array_merge($attrs, [
                                    'manmit_kegiatan_id' => $mk->id,
                                    'id_mitra_manmit' => $idMitraManmit,
                                    'last_synced_at' => $now,
                                ]));
                            }

                            continue;
                        }

                        $dirty = false;
                        foreach (['sobat_id', 'mitra_id', 'nama_lengkap', 'id_posisi', 'nama_pos', 'status_manmit', 'ket_status', 'is_nik_verified'] as $field) {
                            if ($existingPeserta->getAttribute($field) != $attrs[$field]) {
                                $dirty = true;
                                break;
                            }
                        }

                        if ($dirty) {
                            $stats['peserta_updated']++;
                        } else {
                            $stats['peserta_unchanged']++;
                        }

                        if ($isSync) {
                            $existingPeserta->update(array_merge($attrs, [
                                'last_synced_at' => $now,
                            ]));
                        }
                    }
                }
            }
        };

        if ($isSync) {
            // Serialisasi sync serentak per satker agar dua operator yang klik bersamaan
            // tidak saling menabrak UNIQUE(sync_key) / UNIQUE(manmit_kegiatan_id, id_mitra_manmit).
            Cache::lock("manmit-sync:{$satkerKode}", 45)->block(20, fn () => DB::transaction($runAction));
        } else {
            $runAction();
        }

        $scope = [
            'kegiatan_aktif' => count($kegiatanItems) > 0,
            'peserta' => count($pesertaGroups) > 0,
            'create_new_kegiatan_manmit' => $createNewKm,
            'split_by_stage' => $splitByStage,
        ];

        $syncRun = ManmitSyncRun::create([
            'user_id' => $user?->id,
            'api_key_id' => $apiKey?->id,
            'mode' => $isSync ? 'sync' : 'preview',
            'satker_kode' => $satkerKode,
            'extension_version' => $extensionVersion,
            'scope' => $scope,
            'stats' => $stats,
            'status' => 'completed',
            'started_at' => $startedAt,
            'finished_at' => now(),
        ]);

        return [
            'mode' => $isSync ? 'sync' : 'preview',
            'sync_run_id' => $syncRun->id,
            'stats' => $stats,
            'items' => $itemsPreview,
            'integrity_notes' => [
                'legacy_kegiatan_manmits_untouched' => true,
                'kegiatans_surat_tugas_untouched' => true,
                'alokasi_honors_auto_created' => false,
                'pii_stripped' => ['foto', 'foto_ktp', 'ijazah', 'nik', 'rekening', 'kd_bank', 'npwp', 'email', 'no_telp'],
            ],
        ];
    }

    /**
     * Hubungkan secara manual satu baris manmit_kegiatans ke record kegiatan_manmits (legacy atau baru).
     */
    public function linkToKegiatanManmit(ManmitKegiatan $mk, ?string $kegiatanManmitId): ManmitKegiatan
    {
        if ($kegiatanManmitId === null || trim($kegiatanManmitId) === '') {
            $mk->update([
                'kegiatan_manmit_id' => null,
                'match_status' => $mk->legacy_candidate_id
                    ? ManmitKegiatan::STATUS_LEGACY_PROTECTED
                    : ManmitKegiatan::STATUS_NEW,
            ]);

            return $mk->fresh();
        }

        $km = KegiatanManmit::findOrFail($kegiatanManmitId);

        $mk->update([
            'kegiatan_manmit_id' => $km->id,
            'match_status' => ManmitKegiatan::STATUS_LINKED_MANUAL,
            'is_legacy_protected' => true,
        ]);

        return $mk->fresh();
    }

    /**
     * Buat record kegiatan_manmits baru atau gabungkan ke induk survei + periode yang sama.
     * Default ($splitByStage = false): 1 KegiatanManmit per survei + periode agar Pendataan,
     * Pengolahan, dan Updating/Listing berbagi 1 KAK, SK KPA, dan SPK/BAST seperti pola legacy.
     */
    public function createNewKegiatanManmit(ManmitKegiatan $mk, bool $splitByStage = false): KegiatanManmit
    {
        return $this->createOrAttachKegiatanManmit($mk, $splitByStage)['km'];
    }

    /**
     * @return array{km: KegiatanManmit, created: bool}
     */
    public function createOrAttachKegiatanManmit(ManmitKegiatan $mk, bool $splitByStage = false): array
    {
        if (! $splitByStage) {
            $grouper = app(ManmitKegiatanGrouper::class);
            $tglMulaiStr = $mk->tgl_mulai?->format('Y-m-d');
            $existingParent = $grouper->findExistingCreatedParent($mk->kd_survei, $mk->nama_kegiatan, $tglMulaiStr);

            if ($existingParent) {
                $mk->update([
                    'kegiatan_manmit_id' => $existingParent->id,
                    'match_status' => ManmitKegiatan::STATUS_CREATED_NEW,
                    'is_legacy_protected' => false,
                ]);

                if (! Honor::where('kegiatan_manmit_id', $existingParent->id)->exists() && empty($existingParent->kak_induk_json)) {
                    $dates = ManmitKegiatanGrouper::aggregateSiblingDates($existingParent->id);
                    $existingParent->update(array_merge([
                        'nama' => self::formatKegiatanManmitNama($mk, false),
                    ], $dates));
                }

                return ['km' => $existingParent->fresh(), 'created' => false];
            }

            $newId = ManmitKegiatanGrouper::generateGroupedId($mk->kd_survei, $mk->nama_kegiatan, $tglMulaiStr);
            $nama = self::formatKegiatanManmitNama($mk, false);
        } else {
            $newId = $this->generateNewKegiatanManmitId($mk->kd_survei, $mk->id_kegiatan, $mk->sync_key);
            $nama = self::formatKegiatanManmitNama($mk, true);
        }

        $jenis = self::inferJenisKegiatan($mk->kd_survei, $mk->nama_survei);

        $km = KegiatanManmit::create([
            'id' => $newId,
            'nama' => $nama,
            'tgl_mulai_pelaksanaan' => $mk->tgl_mulai ? $mk->tgl_mulai->format('Y-m-d').' 00:00:00' : null,
            'tgl_akhir_pelaksanaan' => $mk->tgl_selesai ? $mk->tgl_selesai->format('Y-m-d').' 00:00:00' : null,
            'tgl_mulai_penawaran' => $mk->tgl_rek_mulai ? $mk->tgl_rek_mulai->format('Y-m-d').' 00:00:00' : null,
            'tgl_akhir_penawaran' => $mk->tgl_rek_selesai ? $mk->tgl_rek_selesai->format('Y-m-d').' 00:00:00' : null,
            'jenis_kegiatan' => $jenis,
            'frekuensi_kegiatan' => self::inferFrekuensi($mk->nama_kegiatan),
        ]);

        $mk->update([
            'kegiatan_manmit_id' => $km->id,
            'match_status' => ManmitKegiatan::STATUS_CREATED_NEW,
            'is_legacy_protected' => false,
        ]);

        return ['km' => $km, 'created' => true];
    }

    /**
     * Laporan 3-lapis untuk membedakan peserta "Diterima di Manmit" vs "Sudah Dialokasikan Honor".
     *
     * @return array<string, mixed>
     */
    public function getPesertaAllocationReport(ManmitKegiatan $mk): array
    {
        $pesertas = $mk->pesertas()->with('mitra:id,id_sobat,nama_1')->orderBy('nama_lengkap')->get();
        $allocatedByMitra = [];

        if ($mk->kegiatan_manmit_id) {
            $honorIds = Honor::where('kegiatan_manmit_id', $mk->kegiatan_manmit_id)->pluck('id');
            if ($honorIds->isNotEmpty()) {
                $allocations = AlokasiHonor::whereIn('honor_id', $honorIds)
                    ->get(['mitra_id', 'honor_id', 'total_honor', 'status']);

                foreach ($allocations as $alloc) {
                    $allocatedByMitra[$alloc->mitra_id][] = [
                        'honor_id' => $alloc->honor_id,
                        'total_honor' => (float) $alloc->total_honor,
                        'status' => $alloc->status,
                    ];
                }
            }
        }

        $summary = [
            'total_peserta' => $pesertas->count(),
            'diterima_count' => 0,
            'dialokasikan_count' => 0,
            'diterima_belum_dialokasikan_count' => 0,
            'belum_terdaftar_mitra_count' => 0,
            'belum_terhubung_kegiatan_count' => 0,
            'lainnya_count' => 0,
        ];

        $rows = [];
        foreach ($pesertas as $peserta) {
            $isDiterima = $peserta->isDiterima();
            $allocs = $peserta->mitra_id ? ($allocatedByMitra[$peserta->mitra_id] ?? []) : [];

            if ($isDiterima) {
                $summary['diterima_count']++;
            }

            if (! empty($allocs)) {
                $honorStatus = 'dialokasikan';
                $summary['dialokasikan_count']++;
            } elseif (! $isDiterima) {
                $honorStatus = 'lainnya';
                $summary['lainnya_count']++;
            } elseif (! $peserta->mitra_id) {
                $honorStatus = 'belum_terdaftar_mitra';
                $summary['belum_terdaftar_mitra_count']++;
            } elseif (! $mk->kegiatan_manmit_id) {
                $honorStatus = 'belum_terhubung_kegiatan';
                $summary['belum_terhubung_kegiatan_count']++;
            } else {
                $honorStatus = 'diterima_belum_dialokasikan';
                $summary['diterima_belum_dialokasikan_count']++;
            }

            $rows[] = [
                'id' => $peserta->id,
                'id_mitra_manmit' => $peserta->id_mitra_manmit,
                'sobat_id' => $peserta->sobat_id,
                'mitra_id' => $peserta->mitra_id,
                'nama_lengkap' => $peserta->nama_lengkap,
                'nama_pos' => $peserta->nama_pos,
                'ket_status' => $peserta->ket_status,
                'status_honor' => $honorStatus,
                'alokasi_count' => count($allocs),
                'total_honor' => array_sum(array_column($allocs, 'total_honor')),
            ];
        }

        return [
            'manmit_kegiatan' => [
                'id' => $mk->id,
                'kd_survei' => $mk->kd_survei,
                'id_kegiatan' => $mk->id_kegiatan,
                'nama_kegiatan' => $mk->nama_kegiatan,
                'kegiatan_manmit_id' => $mk->kegiatan_manmit_id,
                'match_status' => $mk->match_status,
            ],
            'summary' => $summary,
            'pesertas' => $rows,
        ];
    }

    /**
     * Ringkasan status integrasi untuk API dan halaman Filament.
     *
     * @return array<string, mixed>
     */
    public function getStatusSummary(): array
    {
        $latestRun = ManmitSyncRun::where('mode', 'sync')->latest()->first()
            ?? ManmitSyncRun::latest()->first();

        $diterimaPesertas = ManmitPeserta::query()
            ->with('manmitKegiatan:id,kegiatan_manmit_id')
            ->where(function ($q) {
                $q->where('ket_status', 'Diterima')
                    ->orWhere('status_manmit', '1');
            })
            ->get(['id', 'manmit_kegiatan_id', 'mitra_id', 'ket_status', 'status_manmit']);

        $linkedKmIds = $diterimaPesertas
            ->map(fn ($p) => $p->manmitKegiatan?->kegiatan_manmit_id)
            ->filter()
            ->unique()
            ->values();

        $allocatedKeys = [];
        if ($linkedKmIds->isNotEmpty()) {
            $honors = Honor::whereIn('kegiatan_manmit_id', $linkedKmIds)->get(['id', 'kegiatan_manmit_id']);
            $honorToKm = $honors->pluck('kegiatan_manmit_id', 'id');
            if ($honorToKm->isNotEmpty()) {
                $allocs = AlokasiHonor::whereIn('honor_id', $honorToKm->keys())->get(['honor_id', 'mitra_id']);
                foreach ($allocs as $a) {
                    $kmId = $honorToKm[$a->honor_id] ?? null;
                    if ($kmId) {
                        $allocatedKeys["{$kmId}|{$a->mitra_id}"] = true;
                    }
                }
            }
        }

        $diterimaDialokasikan = 0;
        $diterimaBelumDialokasikan = 0;
        foreach ($diterimaPesertas as $p) {
            $kmId = $p->manmitKegiatan?->kegiatan_manmit_id;
            if ($kmId && $p->mitra_id && isset($allocatedKeys["{$kmId}|{$p->mitra_id}"])) {
                $diterimaDialokasikan++;
            } else {
                $diterimaBelumDialokasikan++;
            }
        }

        $satkerKode = (string) config('satker.kode', '6104');

        return [
            'satker' => [
                'kode' => $satkerKode,
                'kd_prov' => substr($satkerKode, 0, 2),
                'kd_kab' => substr($satkerKode, 2, 2),
                'nama' => config('satker.nama', 'BPS Kabupaten Mempawah'),
            ],
            'counts' => [
                'total_manmit_kegiatans' => ManmitKegiatan::count(),
                'new_unlinked' => ManmitKegiatan::where('match_status', ManmitKegiatan::STATUS_NEW)->count(),
                'legacy_protected' => ManmitKegiatan::where('match_status', ManmitKegiatan::STATUS_LEGACY_PROTECTED)->count(),
                'linked_manual' => ManmitKegiatan::where('match_status', ManmitKegiatan::STATUS_LINKED_MANUAL)->count(),
                'created_new' => ManmitKegiatan::where('match_status', ManmitKegiatan::STATUS_CREATED_NEW)->count(),
                'total_pesertas' => ManmitPeserta::count(),
                'pesertas_diterima' => $diterimaPesertas->count(),
                'pesertas_diterima_dialokasikan' => $diterimaDialokasikan,
                'pesertas_diterima_belum_dialokasikan' => $diterimaBelumDialokasikan,
            ],
            'latest_run' => $latestRun ? [
                'id' => $latestRun->id,
                'mode' => $latestRun->mode,
                'status' => $latestRun->status,
                'stats' => $latestRun->stats,
                'extension_version' => $latestRun->extension_version,
                'finished_at' => $latestRun->finished_at?->toIso8601String(),
            ] : null,
            'integrity_policy' => [
                'legacy_records_frozen' => true,
                'kegiatans_surat_tugas_independent' => true,
                'auto_allocate_honor_from_manmit' => false,
            ],
        ];
    }

    /**
     * Cari kandidat kegiatan_manmits lama sebagai petunjuk read-only (TIDAK mengubah record lama).
     * Wajib cocok secara periode (bulanan/triwulan/subround/semester/tahunan) agar tidak salah
     * menyarankan record beda periode (mis. IBS26 Tahunan ≠ IBS26-TW2, SERUTI TW IV ≠ TW II).
     *
     * @param  Collection<int, KegiatanManmit>  $legacyCache
     */
    public function findLegacyCandidate(
        Collection $legacyCache,
        string $kdSurvei,
        string $namaKegiatan,
        ?string $tglMulai
    ): ?KegiatanManmit {
        $kdLower = strtolower(trim($kdSurvei));
        if ($kdLower === '') {
            return null;
        }

        // Kumpulkan variasi kode survei yang aman (contoh: SERUTI26-TW -> juga cek SERUTI26,
        // namun TIDAK menyatukan SHPB26-BULANAN dengan SHPB26-MINGGUAN).
        $codeVariants = [$kdLower];
        if (str_ends_with($kdLower, '-tw')) {
            $base = substr($kdLower, 0, -3);
            if ($base !== '') {
                $codeVariants[] = $base;
            }
        }

        $matches = $legacyCache->filter(function (KegiatanManmit $km) use ($codeVariants) {
            $idLower = strtolower($km->id);
            $namaLower = strtolower($km->nama);

            foreach ($codeVariants as $code) {
                if (
                    $idLower === $code
                    || str_starts_with($idLower, $code.'-')
                    || str_contains($namaLower, "({$code})")
                ) {
                    return true;
                }
            }

            return false;
        });

        if ($matches->isEmpty()) {
            return null;
        }

        $period = self::parseManmitPeriod($namaKegiatan);

        $periodMatches = $matches->filter(function (KegiatanManmit $km) use ($period) {
            $haystack = strtolower($km->id.' '.$km->nama);
            $frek = strtoupper(trim((string) $km->frekuensi_kegiatan));

            if ($period['type'] === 'bulanan') {
                return str_contains($haystack, $period['month_name']);
            }

            if ($period['type'] === 'triwulanan') {
                $n = $period['number'];
                $roman = self::ROMAN_BY_INT[$n] ?? '';

                return preg_match("/\b(tw|triwulan|tri)[\s\-]*0?{$n}\b/i", $haystack) === 1
                    || ($roman !== '' && preg_match("/\btriwulan[\s\-]+{$roman}\b/i", $haystack) === 1);
            }

            if ($period['type'] === 'subround') {
                $n = $period['number'];
                $roman = self::ROMAN_BY_INT[$n] ?? '';

                return preg_match("/\b(sr|subround)[\s\-]*0?{$n}\b/i", $haystack) === 1
                    || ($roman !== '' && preg_match("/\bsubround[\s\-]+{$roman}\b/i", $haystack) === 1);
            }

            if ($period['type'] === 'semesteran') {
                $n = $period['number'];
                $roman = self::ROMAN_BY_INT[$n] ?? '';

                return preg_match("/\bsemester[\s\-]*0?{$n}\b/i", $haystack) === 1
                    || ($roman !== '' && preg_match("/\bsemester[\s\-]+{$roman}\b/i", $haystack) === 1);
            }

            // Tahunan / tanpa periode spesifik: tolak kandidat legacy yang clearly periodik (TW/SR/Bulan/Semester).
            if (in_array($frek, ['BULANAN', 'TRIWULANAN', 'SUBROUND', 'SEMESTERAN'], true)) {
                return false;
            }

            if (preg_match('/\b(tw|triwulan|sr|subround|semester)[\s\-]*(iv|iii|ii|i|[1-4])\b/i', $haystack) === 1) {
                return false;
            }

            foreach (self::MONTH_NAMES as $monthName) {
                if (str_contains($haystack, $monthName)) {
                    return false;
                }
            }

            return true;
        });

        // Jangan pernah fallback ke kandidat dari periode berbeda.
        if ($periodMatches->isEmpty()) {
            return null;
        }

        if ($periodMatches->count() === 1) {
            return $periodMatches->first();
        }

        // Bila ada >1 kandidat cocok pada periode yang sama (mis. UBINAN26 SR3 vs SR4 sama-sama "Subround 3"),
        // prioritaskan kecocokan exact kd_survei lalu tanggal mulai terdekat.
        $targetTs = $tglMulai ? strtotime($tglMulai) : null;

        return $periodMatches->sortBy(function (KegiatanManmit $km) use ($kdLower, $targetTs) {
            $idLower = strtolower($km->id);
            $exactRank = ($idLower === $kdLower || str_starts_with($idLower, $kdLower.'-')) ? 0 : 1;

            $dist = PHP_INT_MAX;
            if ($targetTs && $km->tgl_mulai_pelaksanaan) {
                $startTs = strtotime(substr((string) $km->tgl_mulai_pelaksanaan, 0, 10));
                if ($startTs !== false) {
                    $dist = abs($startTs - $targetTs);
                }
            }

            return [$exactRank, $dist, $km->id];
        })->first();
    }

    protected function generateNewKegiatanManmitId(string $kdSurvei, string $idKegiatan, string $syncKey): string
    {
        $cleanKd = preg_replace('/[^A-Z0-9\-]/', '', strtoupper(trim($kdSurvei))) ?: 'MANMIT';
        $cleanIdKeg = preg_replace('/[^A-Z0-9]/', '', strtoupper(trim($idKegiatan))) ?: '0';
        $shortHash = strtoupper(substr($syncKey, 0, 6));

        return "{$cleanKd}-K{$cleanIdKeg}-{$shortHash}";
    }

    /**
     * Format nama kegiatan_manmits yang bersih, natural, dan 100% ASCII-safe untuk
     * DomPDF (kontrak/pdf, kontrak/pdf_sensus, kontrak/lampiran_pdf, bast/pdf).
     */
    public static function formatKegiatanManmitNama(ManmitKegiatan $mk, bool $includeTahap = true): string
    {
        $kd = self::normalizePdfText($mk->kd_survei);
        $survei = self::cleanSurveyName($mk->nama_survei);
        $parts = self::parseManmitTahapAndPeriode($mk->nama_kegiatan);

        $nama = "({$kd}) {$survei}";

        if ($parts['periode'] !== null) {
            $periode = $parts['periode'];
            // Hindari duplikasi kata seperti "Survei Hortikultura Triwulan Triwulan IV"
            if (preg_match('/^Triwulan\s+(IV|III|II|I|\d+)$/i', $periode, $m) && preg_match('/\bTriwulan$/i', $survei)) {
                $nama .= ' '.$m[1];
            } else {
                $nama .= ' '.$periode;
            }
        }

        if ($includeTahap && $parts['tahap'] !== null) {
            $nama .= " ({$parts['tahap']})";
        }

        return self::normalizePdfText($nama);
    }

    /**
     * Deteksi jenis kegiatan (SENSUS vs SURVEI) secara akurat sesuai kode BPS.
     * Tidak menggunakan str_starts_with(..., 'SE') agar SERUTI* tidak salah diklasifikasi sebagai SENSUS.
     */
    public static function inferJenisKegiatan(string $kdSurvei, string $namaSurvei): string
    {
        $kd = strtoupper(trim($kdSurvei));
        $nama = trim($namaSurvei);

        if (preg_match('/\bsensus\b/i', $nama) === 1) {
            return 'SENSUS';
        }

        // Kode resmi sensus BPS: SE (Ekonomi), SP (Penduduk), ST (Pertanian), SUPAS
        if (preg_match('/^(SE|SP|ST)(?:20\d{2}|\d{2})(?:[-_]|$)/i', $kd) === 1
            || preg_match('/^SUPAS(?:20\d{2}|\d{2})?(?:[-_]|$)/i', $kd) === 1) {
            return 'SENSUS';
        }

        return 'SURVEI';
    }

    public static function inferFrekuensi(string $namaKegiatan): string
    {
        return match (self::parseManmitPeriod($namaKegiatan)['type']) {
            'bulanan' => 'BULANAN',
            'triwulanan' => 'TRIWULANAN',
            'subround' => 'SUBROUND',
            'semesteran' => 'SEMESTERAN',
            default => 'TAHUNAN',
        };
    }

    /** @var array<int, string> */
    private const MONTH_NAMES = [
        1 => 'januari', 2 => 'februari', 3 => 'maret', 4 => 'april',
        5 => 'mei', 6 => 'juni', 7 => 'juli', 8 => 'agustus',
        9 => 'september', 10 => 'oktober', 11 => 'november', 12 => 'desember',
    ];

    /** @var array<string, int> */
    private const ROMAN_TO_INT = [
        'i' => 1, 'ii' => 2, 'iii' => 3, 'iv' => 4, 'v' => 5, 'vi' => 6,
        'vii' => 7, 'viii' => 8, 'ix' => 9, 'x' => 10, 'xi' => 11, 'xii' => 12,
    ];

    /** @var array<int, string> */
    private const ROMAN_BY_INT = [
        1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI',
        7 => 'VII', 8 => 'VIII', 9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII',
    ];

    /**
     * @return array{type: string, number: ?int, month_name: ?string, label: ?string}
     */
    public static function parseManmitPeriod(string $namaKegiatan): array
    {
        $clean = self::normalizePdfText($namaKegiatan);

        if (preg_match('/\bbulan\s+(xii|xi|x|ix|viii|vii|vi|v|iv|iii|ii|i|1[0-2]|0?[1-9])\b/i', $clean, $m)) {
            $token = strtolower($m[1]);
            $num = self::ROMAN_TO_INT[$token] ?? (int) $token;
            if (isset(self::MONTH_NAMES[$num])) {
                return [
                    'type' => 'bulanan',
                    'number' => $num,
                    'month_name' => self::MONTH_NAMES[$num],
                    'label' => ucfirst(self::MONTH_NAMES[$num]),
                ];
            }
        }

        if (preg_match('/\btriwulan\s+(iv|iii|ii|i|[1-4])\b/i', $clean, $m)) {
            $token = strtolower($m[1]);
            $num = self::ROMAN_TO_INT[$token] ?? (int) $token;

            return [
                'type' => 'triwulanan',
                'number' => $num,
                'month_name' => null,
                'label' => 'Triwulan '.(self::ROMAN_BY_INT[$num] ?? (string) $num),
            ];
        }

        if (preg_match('/\bsubround\s+(iii|ii|i|[1-3])\b/i', $clean, $m)) {
            $token = strtolower($m[1]);
            $num = self::ROMAN_TO_INT[$token] ?? (int) $token;

            return [
                'type' => 'subround',
                'number' => $num,
                'month_name' => null,
                'label' => 'Subround '.(self::ROMAN_BY_INT[$num] ?? (string) $num),
            ];
        }

        if (preg_match('/\bsemester\s+(ii|i|[1-2])\b/i', $clean, $m)) {
            $token = strtolower($m[1]);
            $num = self::ROMAN_TO_INT[$token] ?? (int) $token;

            return [
                'type' => 'semesteran',
                'number' => $num,
                'month_name' => null,
                'label' => 'Semester '.(self::ROMAN_BY_INT[$num] ?? (string) $num),
            ];
        }

        return ['type' => 'tahunan', 'number' => null, 'month_name' => null, 'label' => null];
    }

    /**
     * Pisahkan "Pengolahan - Bulan XII" -> ['tahap' => 'Pengolahan', 'periode' => 'Desember'].
     *
     * @return array{tahap: ?string, periode: ?string}
     */
    private static function parseManmitTahapAndPeriode(string $namaKegiatan): array
    {
        $clean = self::normalizePdfText($namaKegiatan);
        if ($clean === '') {
            return ['tahap' => null, 'periode' => null];
        }

        $period = self::parseManmitPeriod($clean);
        $segments = array_values(array_filter(array_map('trim', explode(' - ', $clean))));

        $tahap = $segments[0] ?? $clean;
        $rawPeriode = isset($segments[1]) ? implode(' - ', array_slice($segments, 1)) : null;

        return [
            'tahap' => $tahap !== '' ? $tahap : null,
            'periode' => $period['label'] ?? $rawPeriode,
        ];
    }

    /**
     * Bersihkan typo umum API Manmit pusat tanpa merusak akronim BPS.
     */
    private static function cleanSurveyName(string $namaSurvei): string
    {
        $clean = self::normalizePdfText($namaSurvei);
        $replacements = [
            '/\bOpersional\b/i' => 'Operasional',
            '/\bdiluar\b/i' => 'di luar',
        ];

        foreach ($replacements as $pattern => $replacement) {
            $clean = preg_replace($pattern, $replacement, $clean) ?? $clean;
        }

        return trim($clean);
    }

    /**
     * Normalisasi karakter Unicode (em-dash, en-dash, non-breaking space) ke ASCII aman untuk DomPDF.
     */
    private static function normalizePdfText(string $value): string
    {
        $value = str_replace(
            ["\u{2014}", "\u{2013}", "\u{2212}", "\u{00A0}", "\u{2018}", "\u{2019}", "\u{201C}", "\u{201D}"],
            ['-', '-', '-', ' ', "'", "'", '"', '"'],
            $value
        );

        return trim(preg_replace('/\s+/', ' ', $value) ?? $value);
    }

    /**
     * @param  array<int, mixed>  $pesertaGroups
     * @return array<string, int>
     */
    protected function buildMitraSobatLookup(array $pesertaGroups): array
    {
        $sobatIds = [];
        foreach ($pesertaGroups as $group) {
            if (! is_array($group) || ! is_array($group['items'] ?? null)) {
                continue;
            }
            foreach ($group['items'] as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $detail = is_array($row['mitra_detail'] ?? null) ? $row['mitra_detail'] : [];
                $sobat = trim((string) ($row['sobat_id'] ?? ($detail['sobat_id'] ?? '')));
                if ($sobat !== '') {
                    $sobatIds[$sobat] = true;
                }
            }
        }

        if (empty($sobatIds)) {
            return [];
        }

        $keys = array_keys($sobatIds);
        $lookup = [];

        Mitra::query()
            ->whereIn('id_sobat', $keys)
            ->orWhereIn('sobat_id', $keys)
            ->get(['id', 'id_sobat', 'sobat_id'])
            ->each(function (Mitra $mitra) use (&$lookup) {
                if ($mitra->id_sobat) {
                    $lookup[trim($mitra->id_sobat)] = $mitra->id;
                }
                if ($mitra->sobat_id && ! isset($lookup[trim($mitra->sobat_id)])) {
                    $lookup[trim($mitra->sobat_id)] = $mitra->id;
                }
            });

        return $lookup;
    }

    /**
     * Ekstrak tanggal kalender YYYY-MM-DD murni tanpa pergeseran timezone.
     */
    public static function parseDateOnly(mixed $value): ?string
    {
        if (! is_string($value) && ! is_numeric($value)) {
            return null;
        }
        $str = trim((string) $value);
        if (preg_match('/^(\d{4}-\d{2}-\d{2})/', $str, $m)) {
            return $m[1];
        }

        return null;
    }

    protected static function parseNullableTimestamp(mixed $value): ?Carbon
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }
        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }

    protected static function toBool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return in_array(strtolower(trim((string) $value)), ['1', 'true', 'yes'], true);
    }

    protected static function nullableTrim(mixed $value, int $maxLength): ?string
    {
        if ($value === null) {
            return null;
        }
        $str = trim((string) $value);

        return $str === '' ? null : mb_substr($str, 0, $maxLength);
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    protected static function sanitizeKegiatanPayload(array $item): array
    {
        $allowed = [
            'kd_survei', 'id_kegiatan', 'nama_kegiatan', 'nama_survei',
            'tgl_mulai', 'tgl_selesai', 'tgl_rek_mulai', 'tgl_rek_selesai',
            'is_cocard_published', 'view_mitra', 'source_endpoint',
        ];

        return array_intersect_key($item, array_flip($allowed));
    }
}
