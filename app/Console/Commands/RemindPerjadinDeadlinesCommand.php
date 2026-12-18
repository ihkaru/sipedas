<?php

namespace App\Console\Commands;

use App\Models\JadwalTranslok;
use App\Services\PerjadinDeadlineService;
use App\Services\TranslokReminderService;
use App\Services\WhatsappNotifier;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class RemindPerjadinDeadlinesCommand extends Command
{
    protected $signature = 'perjadin:remind-deadlines
        {--dry-run : Tampilkan daftar pengingat tanpa mengirim WhatsApp}
        {--force-weekend : Tetap jalankan meskipun hari libur/akhir pekan}
        {--force : Abaikan jeda cooldown/deduplikasi pengingat}';

    protected $description = 'Kirim pengingat WhatsApp hari kerja untuk jadwal translok yang belum diisi, berkas belum dikumpulkan (H+7+), dan batas 1 bulan SPTJM.';

    public function handle(PerjadinDeadlineService $deadlineService, TranslokReminderService $translokReminder): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $forceWeekend = (bool) $this->option('force-weekend');
        $forceCooldown = (bool) $this->option('force');

        if (! $forceWeekend && ! $translokReminder->isWorkday()) {
            $this->info('Hari ini bukan hari kerja (akhir pekan / tanggal merah). Pengingat dilewati.');

            return self::SUCCESS;
        }

        $cooldownDays = $forceCooldown ? 0 : TranslokReminderService::DEFAULT_COOLDOWN_DAYS;
        $totalFound = 0;
        $totalSent = 0;

        // Fase 1: Pegawai belum melengkapi seluruh kuota tanggal translok (kegiatan aktif + cooldown)
        $incomplete = $translokReminder->findIncompleteAllocations(null, $cooldownDays);
        foreach ($incomplete as $item) {
            $alokasi = $item['alokasi'];
            $nama = $alokasi->pegawai->nama ?? $alokasi->nip ?? 'Pegawai';
            $targetWa = $alokasi->pegawai->nomor_wa ?? null;
            $kegiatanNama = $alokasi->kegiatan->nama ?? '-';
            $totalFound++;

            $this->line("[FASE-1 BELUM LENGKAP] {$nama} | {$kegiatanNama} | Terisi: {$item['terisi']}/{$alokasi->kuota_translok}");

            if (! $dryRun && ! empty($targetWa)) {
                $msg = "*Pengingat Jadwal Translok | DOKTER-V*\n\n"
                    . "Halo, *{$nama}*,\n"
                    . "Anda memiliki jatah *{$alokasi->kuota_translok} kali* translok pada kegiatan *{$kegiatanNama}*, namun baru mengisi *{$item['terisi']}* tanggal (kurang *{$item['sisa']}* tanggal).\n\n"
                    . 'Mohon segera lengkapi tanggal dan lokasi perjalanan dinas Anda di menu *Monitoring Translok* Dokter V.';
                $response = WhatsappNotifier::send((string) $targetWa, $msg, 'whatsapp_notify_perjadin_deadline');
                if ($response !== null && $response->successful()) {
                    $alokasi->update(['last_incomplete_reminded_at' => now()]);
                    $totalSent++;
                }
            }
        }

        // Fase 2: Jadwal sudah lewat >= 7 hari sejak translok pertama dan belum dikumpulkan (dikelompokkan per alokasi)
        $uncollected = $translokReminder->findUncollectedSchedules(null, $cooldownDays);
        $groupedUncollected = $uncollected->groupBy(fn (array $item): int => (int) $item['jadwal']->alokasi_translok_id);

        foreach ($groupedUncollected as $group) {
            $firstItem = $group->first();
            if (! $firstItem) {
                continue;
            }

            $jadwal = $firstItem['jadwal'];
            $alokasi = $jadwal->alokasiTranslok;
            $nama = $alokasi->nama_petugas ?? 'Petugas';
            $targetWa = $alokasi->pegawai->nomor_wa ?? $alokasi->mitra->whatsapp_target ?? null;
            $kegiatanNama = $jadwal->kegiatan->nama ?? '-';
            $maxDays = (int) $group->max('hari_sejak_pertama');
            $datesList = $group->map(fn (array $i): string => $i['jadwal']->tanggal->toDateString())->unique()->values()->all();
            $datesStr = implode(', ', $datesList);
            $totalFound += $group->count();

            $this->line("[FASE-2 BELUM KUMPUL H+{$maxDays}] {$nama} | {$kegiatanNama} | Tgl Translok: {$datesStr}");

            if (! $dryRun && ! empty($targetWa)) {
                $msg = "*Pengingat Pengumpulan Berkas Translok | DOKTER-V*\n\n"
                    . "Halo, *{$nama}*,\n"
                    . "Terdapat *" . count($datesList) . " berkas/dokumentasi translok* untuk kegiatan *{$kegiatanNama}* (tanggal: *{$datesStr}*) yang belum ditandai *Sudah Dikumpulkan* oleh PJ/Bendahara (sudah H+{$maxDays} sejak translok pertama).\n\n"
                    . 'Mohon segera unggah foto dokumentasi dan serahkan berkas ke PJ Kegiatan / Bendahara.';
                $response = WhatsappNotifier::send((string) $targetWa, $msg, 'whatsapp_notify_perjadin_deadline');
                if ($response !== null && $response->successful()) {
                    $jadwalIds = $group->map(fn (array $i): int => (int) $i['jadwal']->id)->all();
                    JadwalTranslok::whereIn('id', $jadwalIds)->update(['last_uncollected_reminded_at' => now()]);
                    $totalSent++;
                }
            }
        }

        // Fase 3: Batas 1 bulan SPTJM (dedup per stage H-7 / H-3 / H-1)
        $dueItems = $deadlineService->findDueForReminder(null, [7, 3, 1], ! $forceCooldown);
        foreach ($dueItems as $item) {
            $penugasan = $item['penugasan'];
            $eval = $item['evaluation'];
            $nama = $penugasan->pegawai->nama ?? $penugasan->mitra->nama_1 ?? 'Petugas';
            $targetWa = $penugasan->pegawai->nomor_wa ?? $penugasan->mitra->whatsapp_target ?? null;
            $kegiatanNama = $penugasan->kegiatan->nama ?? '-';
            $noSt = $penugasan->suratTugas->nomor_surat_tugas ?? "Penugasan #{$penugasan->id}";
            $sisaHari = $eval['sisa_hari'];
            $batas = $eval['batas_pengajuan_at'];
            $stage = "H-{$sisaHari}";
            $totalFound++;

            $this->line("[BATAS-1-BULAN {$stage}] {$nama} | {$noSt} | {$kegiatanNama} | Batas: {$batas}");

            if (! $dryRun && ! empty($targetWa)) {
                $message = "*Pengingat Batas Pengajuan Perjadin ({$stage}) | DOKTER-V*\n\n"
                    . "Halo, *{$nama}*,\n"
                    . "Laporan & pengajuan pencairan perjadin untuk *{$kegiatanNama}* ({$noSt}) akan mencapai batas waktu 1 bulan pada *{$batas}*.\n\n"
                    . 'Segera lengkapi laporan perjadin dan ajukan pencairan agar tidak memerlukan SPTJM keterlambatan.';
                $response = WhatsappNotifier::send((string) $targetWa, $message, 'whatsapp_notify_perjadin_deadline');
                if ($response !== null && $response->successful()) {
                    Cache::put("perjadin_deadline_reminded:{$penugasan->id}:{$stage}", true, now()->addDays(2));
                    if ($penugasan->laporanPerjadin) {
                        $penugasan->laporanPerjadin->update([
                            'last_deadline_reminded_stage' => $stage,
                            'last_deadline_reminded_at' => now(),
                        ]);
                    }
                    $totalSent++;
                }
            }
        }

        if ($totalFound === 0) {
            $this->info('Tidak ada pengingat translok atau batas perjadin hari ini.');
        } else {
            $this->info($dryRun
                ? "Dry-run selesai. Total {$totalFound} pengingat ditemukan."
                : "Selesai. Mengirim {$totalSent} dari {$totalFound} pengingat.");
        }

        return self::SUCCESS;
    }
}
