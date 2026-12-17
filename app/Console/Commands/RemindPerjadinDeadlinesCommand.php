<?php

namespace App\Console\Commands;

use App\Services\PerjadinDeadlineService;
use App\Services\TranslokReminderService;
use App\Services\WhatsappNotifier;
use Illuminate\Console\Command;

class RemindPerjadinDeadlinesCommand extends Command
{
    protected $signature = 'perjadin:remind-deadlines {--dry-run : Tampilkan daftar pengingat tanpa mengirim WhatsApp} {--force-weekend : Tetap jalankan meskipun hari libur/akhir pekan}';

    protected $description = 'Kirim pengingat WhatsApp hari kerja untuk jadwal translok yang belum diisi, berkas belum dikumpulkan (H+7+), dan batas 1 bulan SPTJM.';

    public function handle(PerjadinDeadlineService $deadlineService, TranslokReminderService $translokReminder): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $forceWeekend = (bool) $this->option('force-weekend');

        if (! $forceWeekend && ! $translokReminder->isWorkday()) {
            $this->info('Hari ini bukan hari kerja (akhir pekan / tanggal merah). Pengingat dilewati.');

            return self::SUCCESS;
        }

        $totalFound = 0;
        $totalSent = 0;

        // Fase 1: Pegawai belum melengkapi seluruh kuota tanggal translok
        $incomplete = $translokReminder->findIncompleteAllocations();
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
                    . "Mohon segera lengkapi tanggal dan lokasi perjalanan dinas Anda di menu *Monitoring Translok* Dokter V.";
                WhatsappNotifier::send((string) $targetWa, $msg, 'whatsapp_notify_perjadin_deadline');
                $totalSent++;
            }
        }

        // Fase 2: Jadwal sudah lewat >= 7 hari sejak translok pertama dan belum dikumpulkan
        $uncollected = $translokReminder->findUncollectedSchedules();
        foreach ($uncollected as $item) {
            $jadwal = $item['jadwal'];
            $alokasi = $jadwal->alokasiTranslok;
            $nama = $alokasi->nama_petugas ?? 'Petugas';
            $targetWa = $alokasi->pegawai->nomor_wa ?? $alokasi->mitra->whatsapp_target ?? null;
            $kegiatanNama = $jadwal->kegiatan->nama ?? '-';
            $tglStr = $jadwal->tanggal->toDateString();
            $totalFound++;

            $this->line("[FASE-2 BELUM KUMPUL H+{$item['hari_sejak_pertama']}] {$nama} | {$kegiatanNama} | Tgl Translok: {$tglStr}");

            if (! $dryRun && ! empty($targetWa)) {
                $msg = "*Pengingat Pengumpulan Berkas Translok | DOKTER-V*\n\n"
                    . "Halo, *{$nama}*,\n"
                    . "Berkas & dokumentasi translok tanggal *{$tglStr}* untuk kegiatan *{$kegiatanNama}* belum ditandai *Sudah Dikumpulkan* oleh PJ/Bendahara (sudah H+{$item['hari_sejak_pertama']} sejak translok pertama).\n\n"
                    . "Mohon segera unggah foto dokumentasi dan serahkan berkas ke PJ Kegiatan / Bendahara.";
                WhatsappNotifier::send((string) $targetWa, $msg, 'whatsapp_notify_perjadin_deadline');
                $totalSent++;
            }
        }

        // Fase 3: Batas 1 bulan SPTJM
        $dueItems = $deadlineService->findDueForReminder();
        foreach ($dueItems as $item) {
            $penugasan = $item['penugasan'];
            $eval = $item['evaluation'];
            $nama = $penugasan->pegawai->nama ?? $penugasan->mitra->nama_1 ?? 'Petugas';
            $targetWa = $penugasan->pegawai->nomor_wa ?? $penugasan->mitra->whatsapp_target ?? null;
            $kegiatanNama = $penugasan->kegiatan->nama ?? '-';
            $noSt = $penugasan->suratTugas->nomor_surat_tugas ?? "Penugasan #{$penugasan->id}";
            $sisaHari = $eval['sisa_hari'];
            $batas = $eval['batas_pengajuan_at'];
            $totalFound++;

            $this->line("[BATAS-1-BULAN H-{$sisaHari}] {$nama} | {$noSt} | {$kegiatanNama} | Batas: {$batas}");

            if (! $dryRun && ! empty($targetWa)) {
                $message = "*Pengingat Batas Pengajuan Perjadin (H-{$sisaHari}) | DOKTER-V*\n\n"
                    . "Halo, *{$nama}*,\n"
                    . "Laporan & pengajuan pencairan perjadin untuk *{$kegiatanNama}* ({$noSt}) akan mencapai batas waktu 1 bulan pada *{$batas}*.\n\n"
                    . "Segera lengkapi laporan perjadin dan ajukan pencairan agar tidak memerlukan SPTJM keterlambatan.";
                WhatsappNotifier::send((string) $targetWa, $message, 'whatsapp_notify_perjadin_deadline');
                $totalSent++;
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
