<?php

namespace App\Console\Commands;

use App\Services\Surat\AgendaSuratSheetSyncService;
use Illuminate\Console\Command;

class SyncAgendaSuratSheetCommand extends Command
{
    protected $signature = 'agenda-surat:sync-gsheet
        {--sheet-id= : Override ID Google Sheet Agenda Surat}
        {--file= : Impor dari file .xlsx lokal (opsional)}
        {--year= : Tahun register surat (default tahun berjalan)}
        {--dry-run : Simulasi tanpa menulis ke database}
        {--json : Keluarkan ringkasan dalam format JSON}';

    protected $description = 'Sinkronisasi idempoten Google Sheet Agenda Surat & Klasifikasi Arsip BPS ke Dokter V';

    public function handle(AgendaSuratSheetSyncService $sync): int
    {
        $year = $this->option('year') ? (int) $this->option('year') : (int) now()->year;
        $dryRun = (bool) $this->option('dry-run');
        $file = $this->option('file');

        try {
            $stats = is_string($file) && $file !== ''
                ? $sync->syncFromFile($file, $year, $dryRun)
                : $sync->syncFromGoogleSheet($this->option('sheet-id') ?: null, $year, $dryRun);
        } catch (\Throwable $e) {
            if ($this->option('json')) {
                $this->line(json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE));
            } else {
                $this->error($e->getMessage());
            }

            return self::FAILURE;
        }

        if ($this->option('json')) {
            $this->line(json_encode(['ok' => true] + $stats, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

            return self::SUCCESS;
        }

        $modeLabel = $dryRun ? '[DRY-RUN] ' : '';
        $this->info("{$modeLabel}Sinkronisasi Agenda Surat TA {$year} selesai:");
        $this->line('  Tab diproses         : '.implode(', ', $stats['sheets_processed']));
        $this->line("  Klasifikasi upserted : {$stats['klasifikasi_upserted']}");
        $this->line("  Nomor diimpor        : {$stats['imported']}");
        $this->line("  Nomor diperbarui     : {$stats['updated']}");
        $this->line("  Dilewati             : {$stats['skipped']}");
        $this->line("  Anomali terdeteksi   : {$stats['anomalies_count']}");

        return self::SUCCESS;
    }
}
