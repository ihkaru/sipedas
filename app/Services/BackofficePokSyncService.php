<?php

namespace App\Services;

use App\Models\ApiKey;
use App\Models\BackofficePokItem;
use App\Models\BackofficePokSnapshot;
use App\Models\BackofficePokSyncRun;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class BackofficePokSyncService
{
    /**
     * Proses preview (dry-run) atau sync snapshot read-only POK dari Backoffice BPS.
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
        $meta = is_array($payload['meta'] ?? null) ? $payload['meta'] : [];
        $rawItems = is_array($payload['items'] ?? null) ? $payload['items'] : [];

        $tahun = (int) ($meta['tahun'] ?? now()->year);
        $satkerKode = trim((string) ($meta['satker_kode'] ?? config('satker.kode', '6104')));
        $satkerId = isset($meta['satker_id']) ? trim((string) $meta['satker_id']) : null;
        $satkerNama = isset($meta['satker_nama']) ? mb_substr(trim((string) $meta['satker_nama']), 0, 255) : null;
        $orgKode = isset($meta['organisasi_kode']) ? trim((string) $meta['organisasi_kode']) : null;
        $orgNama = isset($meta['organisasi_nama']) ? mb_substr(trim((string) $meta['organisasi_nama']), 0, 255) : null;
        $reportMode = trim((string) ($meta['mode'] ?? 'organisasi')) ?: 'organisasi';
        $judul = isset($meta['judul']) ? mb_substr(trim((string) $meta['judul']), 0, 255) : null;
        $asOfDate = self::parseDateOnly($meta['as_of_date'] ?? $meta['server_generated_at'] ?? null) ?? now()->format('Y-m-d');
        $serverGeneratedAt = self::parseNullableTimestamp($meta['server_generated_at'] ?? null);
        $nodesCount = (int) ($meta['nodes_count'] ?? count($rawItems));
        $extensionVersion = isset($payload['extension_version']) ? substr((string) $payload['extension_version'], 0, 32) : null;

        $normalizedItems = [];
        $seenKeys = [];
        $totals = [
            'pagu_awal' => 0.0,
            'pagu' => 0.0,
            'self_blocking' => 0.0,
            'booked' => 0.0,
            'realisasi' => 0.0,
            'sisa' => 0.0,
        ];
        $skippedInvalid = 0;
        $mathMismatchCount = 0;

        foreach ($rawItems as $row) {
            if (! is_array($row)) {
                $skippedInvalid++;
                continue;
            }

            $kodePok = trim(preg_replace('/\s+/', ' ', (string) ($row['kode_pok'] ?? '')) ?? '');
            if ($kodePok === '') {
                $skippedInvalid++;
                continue;
            }

            $uraianRaw = trim((string) ($row['uraian'] ?? '-'));
            $itemKey = BackofficePokItem::buildItemKey($kodePok);
            // Hindari duplicate key dalam satu snapshot secara stabil (pakai uraian sebelum fallback counter).
            if (isset($seenKeys[$itemKey])) {
                $uraianNorm = mb_strtolower(preg_replace('/\s+/', ' ', $uraianRaw) ?? $uraianRaw);
                $altKey = hash('sha256', $kodePok.'|'.$uraianNorm);
                if (! isset($seenKeys[$altKey])) {
                    $itemKey = $altKey;
                    $seenKeys[$itemKey] = 1;
                } else {
                    $itemKey = hash('sha256', $kodePok.'|'.$uraianNorm.'#'.($seenKeys[$altKey]++));
                    $seenKeys[$itemKey] = 1;
                }
            } else {
                $seenKeys[$itemKey] = 1;
            }

            $volumeLabel = isset($row['volume_label']) ? trim((string) $row['volume_label']) : null;
            [$parsedVol, $parsedSatuan] = BackofficePokItem::parseVolumeLabel($volumeLabel);
            $volume = isset($row['volume']) && is_numeric($row['volume']) ? (float) $row['volume'] : $parsedVol;
            $satuan = isset($row['satuan']) && trim((string) $row['satuan']) !== ''
                ? mb_substr(trim((string) $row['satuan']), 0, 50)
                : $parsedSatuan;

            $paguAwal = round((float) ($row['pagu_awal'] ?? 0), 2);
            $pagu = round((float) ($row['pagu'] ?? 0), 2);
            $selfBlocking = round((float) ($row['self_blocking'] ?? 0), 2);
            $booked = round((float) ($row['booked'] ?? 0), 2);
            $realisasi = round((float) ($row['realisasi'] ?? 0), 2);
            $sisa = round((float) ($row['sisa'] ?? 0), 2);
            $hargaSatuan = round((float) ($row['harga_satuan'] ?? 0), 2);

            if (abs($pagu - ($selfBlocking + $booked + $realisasi + $sisa)) > 1.0) {
                $mathMismatchCount++;
            }

            $totals['pagu_awal'] += $paguAwal;
            $totals['pagu'] += $pagu;
            $totals['self_blocking'] += $selfBlocking;
            $totals['booked'] += $booked;
            $totals['realisasi'] += $realisasi;
            $totals['sisa'] += $sisa;

            $normalizedItems[] = [
                'item_key' => $itemKey,
                'kode_pok' => mb_substr($kodePok, 0, 160),
                'kode_program' => self::nullableStr($row['kode_program'] ?? null, 20),
                'uraian_program' => self::nullableStr($row['uraian_program'] ?? null, 255),
                'kode_kegiatan' => self::nullableStr($row['kode_kegiatan'] ?? null, 20),
                'uraian_kegiatan' => self::nullableStr($row['uraian_kegiatan'] ?? null, 255),
                'kode_kro' => self::nullableStr($row['kode_kro'] ?? null, 20),
                'uraian_kro' => self::nullableStr($row['uraian_kro'] ?? null, 255),
                'kode_ro' => self::nullableStr($row['kode_ro'] ?? null, 20),
                'uraian_ro' => self::nullableStr($row['uraian_ro'] ?? null, 255),
                'kode_komponen' => self::nullableStr($row['kode_komponen'] ?? null, 20),
                'uraian_komponen' => self::nullableStr($row['uraian_komponen'] ?? null, 255),
                'kode_subkomponen' => self::nullableStr($row['kode_subkomponen'] ?? null, 20),
                'uraian_subkomponen' => self::nullableStr($row['uraian_subkomponen'] ?? null, 255),
                'kode_akun' => self::nullableStr($row['kode_akun'] ?? null, 20),
                'uraian_akun' => self::nullableStr($row['uraian_akun'] ?? null, 255),
                'nomor_urut' => self::nullableStr($row['nomor_urut'] ?? null, 20),
                'uraian' => trim((string) ($row['uraian'] ?? '-')),
                'kode_ib' => self::nullableStr($row['kode_ib'] ?? null, 16),
                'volume' => $volume,
                'satuan' => $satuan,
                'volume_label' => $volumeLabel ? mb_substr($volumeLabel, 0, 80) : null,
                'harga_satuan' => $hargaSatuan,
                'pagu_awal' => $paguAwal,
                'pagu' => $pagu,
                'self_blocking' => $selfBlocking,
                'booked' => $booked,
                'realisasi' => $realisasi,
                'sisa' => $sisa,
            ];
        }

        // Canonical hash (stabil & independen dari urutan array)
        $hashRows = array_map(fn (array $it) => [
            $it['item_key'],
            $it['uraian'],
            $it['kode_ib'],
            $it['volume_label'],
            $it['harga_satuan'],
            $it['pagu_awal'],
            $it['pagu'],
            $it['self_blocking'],
            $it['booked'],
            $it['realisasi'],
            $it['sisa'],
        ], $normalizedItems);
        usort($hashRows, fn ($a, $b) => strcmp($a[0], $b[0]));
        $payloadHash = hash('sha256', json_encode($hashRows, JSON_UNESCAPED_UNICODE) ?: '');

        // Bandingkan terhadap snapshot terbaru untuk (satker_kode, tahun)
        $previous = BackofficePokSnapshot::latestFor($satkerKode, $tahun)->first();
        $isUnchanged = $previous !== null && $previous->payload_hash === $payloadHash;

        $diff = $this->computeDiff($previous, $normalizedItems);

        $stats = [
            'tahun' => $tahun,
            'satker_kode' => $satkerKode,
            'items_received' => count($rawItems),
            'items_valid' => count($normalizedItems),
            'items_skipped_invalid' => $skippedInvalid,
            'math_mismatch_count' => $mathMismatchCount,
            'unchanged' => $isUnchanged,
            'snapshot_created' => false,
            'total_pagu_awal' => round($totals['pagu_awal'], 2),
            'total_pagu' => round($totals['pagu'], 2),
            'total_self_blocking' => round($totals['self_blocking'], 2),
            'total_booked' => round($totals['booked'], 2),
            'total_realisasi' => round($totals['realisasi'], 2),
            'total_sisa' => round($totals['sisa'], 2),
            'diff' => $diff,
            'delta_totals' => [
                'pagu' => $previous ? round($totals['pagu'] - (float) $previous->total_pagu, 2) : round($totals['pagu'], 2),
                'self_blocking' => $previous ? round($totals['self_blocking'] - (float) $previous->total_self_blocking, 2) : round($totals['self_blocking'], 2),
                'booked' => $previous ? round($totals['booked'] - (float) $previous->total_booked, 2) : round($totals['booked'], 2),
                'realisasi' => $previous ? round($totals['realisasi'] - (float) $previous->total_realisasi, 2) : round($totals['realisasi'], 2),
                'sisa' => $previous ? round($totals['sisa'] - (float) $previous->total_sisa, 2) : round($totals['sisa'], 2),
            ],
        ];

        $snapshot = null;

        if ($isSync) {
            // Cegah race condition bila 2 operator menekan Sync POK di detik yang sama:
            // Cache::lock menyerialisasi lintas request/container, lockForUpdate + re-check
            // di dalam transaksi menjamin tidak pernah tercipta snapshot kembar / ganda is_latest.
            $snapshot = Cache::lock("bo-pok-sync:{$satkerKode}:{$tahun}", 30)->block(15, function () use (
                $tahun, $asOfDate, $serverGeneratedAt, $satkerId, $satkerKode, $satkerNama,
                $orgKode, $orgNama, $reportMode, $judul, $payloadHash, $totals,
                $normalizedItems, $nodesCount, $user, $apiKey, &$stats
            ) {
                return DB::transaction(function () use (
                    $tahun, $asOfDate, $serverGeneratedAt, $satkerId, $satkerKode, $satkerNama,
                    $orgKode, $orgNama, $reportMode, $judul, $payloadHash, $totals,
                    $normalizedItems, $nodesCount, $user, $apiKey, &$stats
                ) {
                    $lockedLatest = BackofficePokSnapshot::where('satker_kode', $satkerKode)
                        ->where('tahun', $tahun)
                        ->where('is_latest', true)
                        ->orderByDesc('id')
                        ->lockForUpdate()
                        ->first();

                    if ($lockedLatest && $lockedLatest->payload_hash === $payloadHash) {
                        $lockedLatest->update([
                            'as_of_date' => $asOfDate,
                            'server_generated_at' => $serverGeneratedAt ?? $lockedLatest->server_generated_at,
                            'synced_at' => now(),
                        ]);
                        $stats['unchanged'] = true;
                        $stats['snapshot_created'] = false;
                        $stats['diff'] = $this->computeDiff($lockedLatest, $normalizedItems);

                        return $lockedLatest;
                    }

                    BackofficePokSnapshot::where('satker_kode', $satkerKode)
                        ->where('tahun', $tahun)
                        ->where('is_latest', true)
                        ->update(['is_latest' => false]);

                    $snap = BackofficePokSnapshot::create([
                        'tahun' => $tahun,
                        'as_of_date' => $asOfDate,
                        'server_generated_at' => $serverGeneratedAt,
                        'satker_id' => $satkerId,
                        'satker_kode' => $satkerKode,
                        'satker_nama' => $satkerNama,
                        'organisasi_kode' => $orgKode,
                        'organisasi_nama' => $orgNama,
                        'mode' => $reportMode,
                        'judul' => $judul,
                        'payload_hash' => $payloadHash,
                        'total_pagu_awal' => round($totals['pagu_awal'], 2),
                        'total_pagu' => round($totals['pagu'], 2),
                        'total_self_blocking' => round($totals['self_blocking'], 2),
                        'total_booked' => round($totals['booked'], 2),
                        'total_realisasi' => round($totals['realisasi'], 2),
                        'total_sisa' => round($totals['sisa'], 2),
                        'items_count' => count($normalizedItems),
                        'nodes_count' => $nodesCount,
                        'is_latest' => true,
                        'user_id' => $user?->id,
                        'api_key_id' => $apiKey?->id,
                        'synced_at' => now(),
                    ]);

                    $now = now();
                    foreach (array_chunk($normalizedItems, 200) as $chunk) {
                        $rows = array_map(fn (array $it) => array_merge($it, [
                            'snapshot_id' => $snap->id,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]), $chunk);
                        DB::table('backoffice_pok_items')->insert($rows);
                    }

                    $stats['unchanged'] = false;
                    $stats['snapshot_created'] = true;

                    return $snap;
                });
            });
        }

        $run = BackofficePokSyncRun::create([
            'user_id' => $user?->id,
            'api_key_id' => $apiKey?->id,
            'snapshot_id' => $snapshot?->id,
            'mode' => $isSync ? 'sync' : 'preview',
            'tahun' => $tahun,
            'satker_kode' => $satkerKode,
            'extension_version' => $extensionVersion,
            'stats' => $stats,
            'status' => 'completed',
            'started_at' => $startedAt,
            'finished_at' => now(),
        ]);

        return [
            'mode' => $isSync ? 'sync' : 'preview',
            'sync_run_id' => $run->id,
            'snapshot_id' => $snapshot?->id,
            'stats' => $stats,
            'integrity_notes' => [
                'read_only_snapshot' => true,
                'sp_pengajuan_untouched' => true,
                'kegiatan_manmits_untouched' => true,
                'kegiatans_surat_tugas_untouched' => true,
            ],
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $incomingItems
     * @return array{new: int, changed: int, removed: int, unchanged: int}
     */
    protected function computeDiff(?BackofficePokSnapshot $previous, array $incomingItems): array
    {
        if (! $previous) {
            return [
                'new' => count($incomingItems),
                'changed' => 0,
                'removed' => 0,
                'unchanged' => 0,
            ];
        }

        $prevByKey = BackofficePokItem::where('snapshot_id', $previous->id)
            ->get(['item_key', 'pagu', 'self_blocking', 'booked', 'realisasi', 'sisa', 'uraian'])
            ->keyBy('item_key');

        $new = 0;
        $changed = 0;
        $unchanged = 0;
        $seen = [];

        foreach ($incomingItems as $it) {
            $k = $it['item_key'];
            $seen[$k] = true;
            $prev = $prevByKey->get($k);

            if (! $prev) {
                $new++;
                continue;
            }

            $same = abs((float) $prev->pagu - $it['pagu']) < 0.01
                && abs((float) $prev->self_blocking - $it['self_blocking']) < 0.01
                && abs((float) $prev->booked - $it['booked']) < 0.01
                && abs((float) $prev->realisasi - $it['realisasi']) < 0.01
                && abs((float) $prev->sisa - $it['sisa']) < 0.01
                && $prev->uraian === $it['uraian'];

            if ($same) {
                $unchanged++;
            } else {
                $changed++;
            }
        }

        $removed = $prevByKey->keys()->filter(fn ($k) => ! isset($seen[$k]))->count();

        return [
            'new' => $new,
            'changed' => $changed,
            'removed' => $removed,
            'unchanged' => $unchanged,
        ];
    }

    /**
     * Rincian perubahan Semula -> Menjadi antara dua snapshot POK (untuk audit revisi di UI).
     *
     * @return array{
     *     has_previous: bool,
     *     previous_id: ?int,
     *     previous_as_of: ?string,
     *     previous_synced_at: ?string,
     *     counts: array{new: int, changed: int, removed: int},
     *     items: array<int, array<string, mixed>>
     * }
     */
    public function getSnapshotDiffDetails(?BackofficePokSnapshot $current, ?BackofficePokSnapshot $previous = null, int $limit = 50): array
    {
        if (! $current) {
            return [
                'has_previous' => false,
                'previous_id' => null,
                'previous_as_of' => null,
                'previous_synced_at' => null,
                'counts' => ['new' => 0, 'changed' => 0, 'removed' => 0],
                'items' => [],
            ];
        }

        if ($previous === null) {
            $previous = BackofficePokSnapshot::query()
                ->where('satker_kode', $current->satker_kode)
                ->where('tahun', $current->tahun)
                ->where('id', '<', $current->id)
                ->orderByDesc('id')
                ->first();
        }

        if (! $previous) {
            return [
                'has_previous' => false,
                'previous_id' => null,
                'previous_as_of' => null,
                'previous_synced_at' => null,
                'counts' => ['new' => 0, 'changed' => 0, 'removed' => 0],
                'items' => [],
            ];
        }

        $cols = ['item_key', 'kode_pok', 'kode_akun', 'uraian', 'volume_label', 'harga_satuan', 'pagu', 'self_blocking', 'booked', 'realisasi', 'sisa'];
        $currByKey = BackofficePokItem::where('snapshot_id', $current->id)->get($cols)->keyBy('item_key');
        $prevByKey = BackofficePokItem::where('snapshot_id', $previous->id)->get($cols)->keyBy('item_key');

        $counts = ['new' => 0, 'changed' => 0, 'removed' => 0];
        $rows = [];

        foreach ($currByKey as $key => $curr) {
            $prev = $prevByKey->get($key);
            if (! $prev) {
                $counts['new']++;
                if (count($rows) < $limit) {
                    $rows[] = [
                        'type' => 'new',
                        'kode_pok' => $curr->kode_pok,
                        'kode_akun' => $curr->kode_akun,
                        'uraian' => $curr->uraian,
                        'fields' => ['Baru: pagu Rp '.number_format((float) $curr->pagu, 0, ',', '.')],
                    ];
                }

                continue;
            }

            $fields = [];
            if (abs((float) $prev->pagu - (float) $curr->pagu) >= 0.01) {
                $fields[] = 'Pagu: Rp '.number_format((float) $prev->pagu, 0, ',', '.').' → Rp '.number_format((float) $curr->pagu, 0, ',', '.');
            }
            if (abs((float) $prev->self_blocking - (float) $curr->self_blocking) >= 0.01) {
                $fields[] = 'Blokir: Rp '.number_format((float) $prev->self_blocking, 0, ',', '.').' → Rp '.number_format((float) $curr->self_blocking, 0, ',', '.');
            }
            if (abs((float) $prev->booked - (float) $curr->booked) >= 0.01) {
                $fields[] = 'Booked: Rp '.number_format((float) $prev->booked, 0, ',', '.').' → Rp '.number_format((float) $curr->booked, 0, ',', '.');
            }
            if (abs((float) $prev->realisasi - (float) $curr->realisasi) >= 0.01) {
                $fields[] = 'Realisasi: Rp '.number_format((float) $prev->realisasi, 0, ',', '.').' → Rp '.number_format((float) $curr->realisasi, 0, ',', '.');
            }
            if (abs((float) $prev->harga_satuan - (float) $curr->harga_satuan) >= 0.01) {
                $fields[] = 'Harga: Rp '.number_format((float) $prev->harga_satuan, 0, ',', '.').' → Rp '.number_format((float) $curr->harga_satuan, 0, ',', '.');
            }
            if (trim((string) $prev->volume_label) !== trim((string) $curr->volume_label)) {
                $fields[] = 'Volume: '.($prev->volume_label ?: '-').' → '.($curr->volume_label ?: '-');
            }
            if (trim((string) $prev->uraian) !== trim((string) $curr->uraian)) {
                $fields[] = 'Uraian berubah';
            }

            if ($fields !== []) {
                $counts['changed']++;
                if (count($rows) < $limit) {
                    $rows[] = [
                        'type' => 'changed',
                        'kode_pok' => $curr->kode_pok,
                        'kode_akun' => $curr->kode_akun,
                        'uraian' => $curr->uraian,
                        'fields' => $fields,
                    ];
                }
            }
        }

        foreach ($prevByKey as $key => $prev) {
            if (! $currByKey->has($key)) {
                $counts['removed']++;
                if (count($rows) < $limit) {
                    $rows[] = [
                        'type' => 'removed',
                        'kode_pok' => $prev->kode_pok,
                        'kode_akun' => $prev->kode_akun,
                        'uraian' => $prev->uraian,
                        'fields' => ['Dihapus / digeser / digabung (pagu semula Rp '.number_format((float) $prev->pagu, 0, ',', '.').')'],
                    ];
                }
            }
        }

        return [
            'has_previous' => true,
            'previous_id' => $previous->id,
            'previous_as_of' => $previous->as_of_date?->format('Y-m-d'),
            'previous_synced_at' => $previous->synced_at?->format('Y-m-d H:i'),
            'counts' => $counts,
            'items' => $rows,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getStatusSummary(): array
    {
        $latest = BackofficePokSnapshot::where('is_latest', true)
            ->orderByDesc('tahun')
            ->orderByDesc('synced_at')
            ->first();

        $latestRun = BackofficePokSyncRun::latest()->first();

        $snapshotsByYear = BackofficePokSnapshot::where('is_latest', true)
            ->orderByDesc('tahun')
            ->get(['id', 'tahun', 'satker_kode', 'organisasi_kode', 'judul', 'as_of_date', 'total_pagu', 'total_self_blocking', 'total_booked', 'total_realisasi', 'total_sisa', 'items_count', 'synced_at']);

        return [
            'counts' => [
                'total_snapshots' => BackofficePokSnapshot::count(),
                'active_years' => $snapshotsByYear->count(),
                'latest_items' => $latest?->items_count ?? 0,
            ],
            'latest_snapshot' => $latest ? [
                'id' => $latest->id,
                'tahun' => $latest->tahun,
                'satker_kode' => $latest->satker_kode,
                'satker_nama' => $latest->satker_nama,
                'organisasi_kode' => $latest->organisasi_kode,
                'organisasi_nama' => $latest->organisasi_nama,
                'judul' => $latest->judul,
                'as_of_date' => $latest->as_of_date?->format('Y-m-d'),
                'total_pagu_awal' => (float) $latest->total_pagu_awal,
                'total_pagu' => (float) $latest->total_pagu,
                'total_self_blocking' => (float) $latest->total_self_blocking,
                'total_booked' => (float) $latest->total_booked,
                'total_realisasi' => (float) $latest->total_realisasi,
                'total_sisa' => (float) $latest->total_sisa,
                'items_count' => $latest->items_count,
                'synced_at' => $latest->synced_at?->toIso8601String(),
            ] : null,
            'latest_run' => $latestRun ? [
                'id' => $latestRun->id,
                'mode' => $latestRun->mode,
                'status' => $latestRun->status,
                'extension_version' => $latestRun->extension_version,
                'finished_at' => $latestRun->finished_at?->toIso8601String(),
            ] : null,
            'snapshots_by_year' => $snapshotsByYear->map(fn ($s) => [
                'id' => $s->id,
                'tahun' => $s->tahun,
                'satker_kode' => $s->satker_kode,
                'judul' => $s->judul,
                'as_of_date' => $s->as_of_date?->format('Y-m-d'),
                'total_pagu' => (float) $s->total_pagu,
                'total_booked' => (float) $s->total_booked,
                'total_realisasi' => (float) $s->total_realisasi,
                'total_sisa' => (float) $s->total_sisa,
                'items_count' => $s->items_count,
                'synced_at' => $s->synced_at?->toIso8601String(),
            ])->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function searchItems(array $filters = []): array
    {
        $tahun = isset($filters['tahun']) && $filters['tahun'] !== '' ? (int) $filters['tahun'] : null;
        $snapQuery = BackofficePokSnapshot::where('is_latest', true);
        if ($tahun) {
            $snapQuery->where('tahun', $tahun);
        }
        $snapshot = $snapQuery->orderByDesc('tahun')->orderByDesc('synced_at')->first();

        if (! $snapshot) {
            return ['snapshot' => null, 'items' => [], 'total' => 0];
        }

        $query = BackofficePokItem::where('snapshot_id', $snapshot->id);

        if (! empty($filters['q'])) {
            $q = trim((string) $filters['q']);
            $query->where(function ($sub) use ($q) {
                $sub->where('kode_pok', 'like', "%{$q}%")
                    ->orWhere('uraian', 'like', "%{$q}%")
                    ->orWhere('uraian_ro', 'like', "%{$q}%")
                    ->orWhere('kode_akun', 'like', "%{$q}%");
            });
        }
        if (! empty($filters['akun'])) {
            $query->where('kode_akun', trim((string) $filters['akun']));
        }
        if (! empty($filters['kegiatan'])) {
            $query->where('kode_kegiatan', trim((string) $filters['kegiatan']));
        }
        if (! empty($filters['ro'])) {
            $query->where('kode_ro', trim((string) $filters['ro']));
        }
        if (! empty($filters['program'])) {
            $query->where('kode_program', trim((string) $filters['program']));
        }
        if (! empty($filters['kode_ib'])) {
            $query->where('kode_ib', trim((string) $filters['kode_ib']));
        }
        if (! empty($filters['has_sisa'])) {
            $query->where('sisa', '>', 0);
        }

        $perPage = min(max((int) ($filters['per_page'] ?? 50), 1), 200);
        $paginated = $query->orderBy('kode_pok')->paginate($perPage);

        return [
            'snapshot' => [
                'id' => $snapshot->id,
                'tahun' => $snapshot->tahun,
                'as_of_date' => $snapshot->as_of_date?->format('Y-m-d'),
                'synced_at' => $snapshot->synced_at?->toIso8601String(),
            ],
            'items' => $paginated->items(),
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'per_page' => $paginated->perPage(),
                'total' => $paginated->total(),
            ],
        ];
    }

    private static function parseDateOnly(mixed $value): ?string
    {
        if (! is_string($value) && ! is_numeric($value)) {
            return null;
        }
        if (preg_match('/^(\d{4}-\d{2}-\d{2})/', trim((string) $value), $m)) {
            return $m[1];
        }

        return null;
    }

    private static function parseNullableTimestamp(mixed $value): ?Carbon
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

    private static function nullableStr(mixed $value, int $maxLength): ?string
    {
        if ($value === null) {
            return null;
        }
        $str = trim((string) $value);

        return $str === '' ? null : mb_substr($str, 0, $maxLength);
    }
}
