<?php

namespace App\Console\Commands;

use App\Models\Kegiatan;
use App\Services\SuratTugas\KegiatanDateBackfillService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BackfillKegiatanDatesCommand extends Command
{
    protected $signature = 'kegiatan:backfill-dates
        {--apply : Terapkan perubahan ke database (tanpa flag ini otomatis dry-run)}
        {--backup= : Simpan snapshot nilai lama ke file JSON sebelum update}
        {--json : Keluarkan ringkasan dalam format JSON}';

    protected $description = 'Prediksi dan isi tgl_awal_perjadin & tgl_akhir_perjadin yang kosong pada tabel kegiatans';

    public function handle(KegiatanDateBackfillService $service): int
    {
        $apply = (bool) $this->option('apply');
        $backupPath = $this->option('backup');
        $asJson = (bool) $this->option('json');

        $rows = Kegiatan::query()
            ->where(function ($q): void {
                $q->whereNull('tgl_awal_perjadin')
                    ->orWhereNull('tgl_akhir_perjadin');
            })
            ->orderBy('created_at')
            ->get(['id', 'nama', 'tgl_awal_perjadin', 'tgl_akhir_perjadin', 'created_at']);

        if ($rows->isEmpty()) {
            if ($asJson) {
                $this->line(json_encode(['mode' => $apply ? 'apply' : 'dry-run', 'total_missing' => 0, 'updated' => 0], JSON_PRETTY_PRINT));
            } else {
                $this->info('Semua kegiatan sudah memiliki tgl_awal_perjadin & tgl_akhir_perjadin.');
            }

            return self::SUCCESS;
        }

        $ids = $rows->pluck('id')->all();
        $stStats = DB::table('penugasans')
            ->selectRaw('kegiatan_id, MIN(tgl_mulai_tugas) AS min_start, MAX(tgl_akhir_tugas) AS max_end')
            ->whereIn('kegiatan_id', $ids)
            ->groupBy('kegiatan_id')
            ->get()
            ->keyBy('kegiatan_id');

        $plan = [];
        $bySource = [];
        $backup = [];

        foreach ($rows as $row) {
            $stat = $stStats->get($row->id);
            $resolved = $service->resolveForRecord(
                (string) $row->nama,
                $row->tgl_awal_perjadin ? (string) $row->tgl_awal_perjadin : null,
                $row->tgl_akhir_perjadin ? (string) $row->tgl_akhir_perjadin : null,
                $stat?->min_start ? (string) $stat->min_start : null,
                $stat?->max_end ? (string) $stat->max_end : null,
                $row->created_at ? (string) $row->created_at : null,
            );

            $source = $resolved['source'];
            $bySource[$source] = ($bySource[$source] ?? 0) + 1;

            $backup[] = [
                'id' => $row->id,
                'tgl_awal_perjadin' => $row->tgl_awal_perjadin,
                'tgl_akhir_perjadin' => $row->tgl_akhir_perjadin,
            ];

            $plan[] = [
                'id' => $row->id,
                'nama' => (string) $row->nama,
                'start' => $resolved['tgl_awal_perjadin'],
                'end' => $resolved['tgl_akhir_perjadin'],
                'source' => $source,
            ];
        }

        if ($apply) {
            if (is_string($backupPath) && trim($backupPath) !== '') {
                $dir = dirname($backupPath);
                if (! is_dir($dir)) {
                    mkdir($dir, 0755, true);
                }
                file_put_contents($backupPath, json_encode($backup, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            }

            DB::transaction(function () use ($plan): void {
                foreach ($plan as $item) {
                    Kegiatan::where('id', $item['id'])->update([
                        'tgl_awal_perjadin' => $item['start'],
                        'tgl_akhir_perjadin' => $item['end'],
                    ]);
                }
            });
        }

        $summary = [
            'mode' => $apply ? 'apply' : 'dry-run',
            'total_missing' => count($plan),
            'updated' => $apply ? count($plan) : 0,
            'by_source' => $bySource,
            'samples' => array_slice($plan, 0, 12),
        ];

        if ($asJson) {
            $this->line(json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        } else {
            $this->info(sprintf(
                '[%s] total_missing=%d updated=%d',
                strtoupper($summary['mode']),
                $summary['total_missing'],
                $summary['updated']
            ));
            foreach ($bySource as $src => $cnt) {
                $this->line("  - {$src}: {$cnt}");
            }
            $this->table(
                ['ID', 'Nama', 'Mulai', 'Selesai', 'Sumber'],
                array_map(fn (array $p): array => [
                    substr($p['id'], 0, 28),
                    mb_strimwidth($p['nama'], 0, 42, '…'),
                    $p['start'],
                    $p['end'],
                    $p['source'],
                ], array_slice($plan, 0, 15))
            );
        }

        return self::SUCCESS;
    }
}
