<?php

namespace App\Console\Commands;

use App\Models\Kegiatan;
use App\Models\Pegawai;
use App\Services\TranslokReminderService;
use App\Services\WhatsappNotifier;
use Illuminate\Console\Command;

class RemindPjTranslokSummaryCommand extends Command
{
    protected $signature = 'perjadin:remind-pj-summary
        {--dry-run : Tampilkan rekap PJ tanpa mengirim WhatsApp}
        {--force : Abaikan jadwal hari (Senin/Kamis/H-3/H-1 target) dan dedup harian}';

    protected $description = 'Kirim rekap tunggakan jadwal, laporan perjadin, dan pengumpulan visum ke WhatsApp PJ Kegiatan.';

    public function handle(TranslokReminderService $reminderService): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $force = (bool) $this->option('force');

        $summaries = $reminderService->findPjSummaries(null, $force);
        if ($summaries->isEmpty()) {
            $this->info('Tidak ada rekap PJ translok yang perlu dikirim hari ini.');

            return self::SUCCESS;
        }

        $totalSent = 0;

        foreach ($summaries as $bucket) {
            /** @var Pegawai $pj */
            $pj = $bucket['pj'];
            $items = $bucket['items'];

            $lines = [
                '*Rekap Monitoring Translok PJ | DOKTER-V*',
                '',
                "Halo, *{$pj->nama}* (PJ Kegiatan), berikut daftar tindak lanjut petugas yang masih tertunda:",
            ];

            $kegiatanIds = [];
            foreach ($items as $entry) {
                /** @var Kegiatan $kegiatan */
                $kegiatan = $entry['kegiatan'];
                $kegiatanIds[] = $kegiatan->id;
                $targetNote = $kegiatan->target_pengumpulan_at
                    ? ' (Target: '.$kegiatan->target_pengumpulan_at->toDateString().')'
                    : '';

                $lines[] = '';
                $lines[] = "*{$kegiatan->nama}*{$targetNote}";
                if (! empty($entry['belum_isi_tanggal'])) {
                    $lines[] = '• Belum isi tanggal ('.count($entry['belum_isi_tanggal']).'): '.implode(', ', $entry['belum_isi_tanggal']);
                }
                if (! empty($entry['belum_laporan'])) {
                    $lines[] = '• Belum buat/selesai laporan ('.count($entry['belum_laporan']).'): '.implode(', ', $entry['belum_laporan']);
                }
                if (! empty($entry['belum_kumpul'])) {
                    $lines[] = '• Laporan selesai, belum kumpul fisik ('.count($entry['belum_kumpul']).'): '.implode(', ', $entry['belum_kumpul']);
                }

                $this->line("[PJ REKAP] {$pj->nama} | {$kegiatan->nama}");
            }

            $lines[] = '';
            $lines[] = 'Kelola & kirim pengingat cepat di: '.url('/a/jadwal-transloks');

            if (! $dryRun && ! empty($pj->nomor_wa)) {
                $response = WhatsappNotifier::send((string) $pj->nomor_wa, implode("\n", $lines), 'whatsapp_notify_perjadin_pj_digest');
                if ($response !== null && $response->successful()) {
                    Kegiatan::whereIn('id', $kegiatanIds)->update(['last_pj_digest_at' => now()]);
                    $totalSent++;
                }
            }
        }

        $this->info($dryRun
            ? 'Dry-run selesai. Total '.$summaries->count().' rekap PJ ditemukan.'
            : "Selesai. Mengirim {$totalSent} dari ".$summaries->count().' rekap PJ.');

        return self::SUCCESS;
    }
}
