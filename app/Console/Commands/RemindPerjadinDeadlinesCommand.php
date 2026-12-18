<?php

namespace App\Console\Commands;

use App\Models\AlokasiTranslok;
use App\Models\JadwalTranslok;
use App\Models\Penugasan;
use App\Services\PerjadinDeadlineService;
use App\Services\SuratTugas\TranslokDeepLinkService;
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

    protected $description = 'Kirim 1 digest WhatsApp pagi hari kerja per petugas (kuota belum lengkap, H+1 lapangan, berkas belum kumpul H+3+/target PJ, dan batas 1 bulan SPTJM).';

    public function handle(PerjadinDeadlineService $deadlineService, TranslokReminderService $translokReminder): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $forceWeekend = (bool) $this->option('force-weekend');
        $forceCooldown = (bool) $this->option('force');

        if (! $forceWeekend && ! $translokReminder->isWorkday()) {
            $this->info('Hari ini bukan hari kerja (akhir pekan / tanggal merah). Pengingat dilewati.');

            return self::SUCCESS;
        }

        $cooldownDays = $forceCooldown ? 0 : (int) config('dokter_v.reminders.cooldown_days', TranslokReminderService::DEFAULT_COOLDOWN_DAYS);

        /** @var array<string, array{nama: string, target_wa: string|null, t2: list<array<string, mixed>>, t5: list<array<string, mixed>>, t6: list<array<string, mixed>>, t8: list<array<string, mixed>>}> $buckets */
        $buckets = [];
        $totalItems = 0;

        $ensureBucket = static function (string $key, string $nama, ?string $targetWa) use (&$buckets): void {
            if (! isset($buckets[$key])) {
                $buckets[$key] = [
                    'nama' => $nama,
                    'target_wa' => $targetWa,
                    't2' => [],
                    't5' => [],
                    't6' => [],
                    't8' => [],
                ];
            } elseif (empty($buckets[$key]['target_wa']) && ! empty($targetWa)) {
                $buckets[$key]['target_wa'] = $targetWa;
            }
        };

        // T2 (Fase 1): Kuota tanggal belum lengkap
        foreach ($translokReminder->findIncompleteAllocations(null, $cooldownDays) as $item) {
            /** @var AlokasiTranslok $alokasi */
            $alokasi = $item['alokasi'];
            $nama = $alokasi->pegawai->nama ?? $alokasi->nip ?? 'Pegawai';
            $targetWa = $alokasi->pegawai?->nomor_wa;
            $key = 'pegawai:'.($alokasi->nip ?? $alokasi->id);

            $ensureBucket($key, $nama, $targetWa);
            $buckets[$key]['t2'][] = $item;
            $totalItems++;
            $this->line("[T2 BELUM LENGKAP] {$nama} | ".($alokasi->kegiatan->nama ?? '-')." | Terisi: {$item['terisi']}/{$alokasi->kuota_translok}");
        }

        // T5: H+1 pasca turun lapangan
        $postFieldIds = [];
        foreach ($translokReminder->findPostFieldSchedules(null, $forceCooldown) as $item) {
            /** @var JadwalTranslok $jadwal */
            $jadwal = $item['jadwal'];
            $alokasi = $jadwal->alokasiTranslok;
            $nama = $alokasi->nama_petugas ?? 'Petugas';
            $targetWa = $alokasi->pegawai?->nomor_wa;
            $key = 'pegawai:'.($alokasi->nip ?? $jadwal->alokasi_translok_id);

            $ensureBucket($key, $nama, $targetWa);
            $buckets[$key]['t5'][] = $item;
            $postFieldIds[$jadwal->id] = true;
            $totalItems++;
            $this->line("[T5 H+1 LAPANGAN] {$nama} | ".($jadwal->kegiatan->nama ?? '-').' | '.$jadwal->tanggal->toDateString());
        }

        // T6 (Fase 2): Belum dikumpulkan H+3+ / melewati target PJ (skip jadwal yang sudah masuk T5 hari ini)
        foreach ($translokReminder->findUncollectedSchedules(null, $cooldownDays) as $item) {
            /** @var JadwalTranslok $jadwal */
            $jadwal = $item['jadwal'];
            if (isset($postFieldIds[$jadwal->id])) {
                continue;
            }

            $alokasi = $jadwal->alokasiTranslok;
            $nama = $alokasi->nama_petugas ?? 'Petugas';
            $targetWa = $alokasi->pegawai->nomor_wa ?? $alokasi->mitra?->whatsapp_target;
            $key = $alokasi?->jenis_petugas === AlokasiTranslok::JENIS_MITRA
                ? 'mitra:'.($alokasi->id_sobat ?? $jadwal->alokasi_translok_id)
                : 'pegawai:'.($alokasi->nip ?? $jadwal->alokasi_translok_id);

            $ensureBucket($key, $nama, $targetWa);
            $buckets[$key]['t6'][] = $item;
            $totalItems++;
            $this->line("[T6 BELUM KUMPUL H+{$item['hari_terlewat']}] {$nama} | ".($jadwal->kegiatan->nama ?? '-').' | '.$jadwal->tanggal->toDateString());
        }

        // T8 (Fase 3): Batas 1 bulan SPTJM (H-7 / H-3 / H-1)
        foreach ($deadlineService->findDueForReminder(null, [7, 3, 1], ! $forceCooldown) as $item) {
            /** @var Penugasan $penugasan */
            $penugasan = $item['penugasan'];
            $eval = $item['evaluation'];
            $nama = $penugasan->pegawai->nama ?? $penugasan->mitra->nama_1 ?? 'Petugas';
            $targetWa = $penugasan->pegawai->nomor_wa ?? $penugasan->mitra?->whatsapp_target;
            $key = ! empty($penugasan->nip)
                ? 'pegawai:'.$penugasan->nip
                : 'mitra:'.($penugasan->id_sobat ?? $penugasan->id);
            $stage = "H-{$eval['sisa_hari']}";

            $ensureBucket($key, $nama, $targetWa);
            $buckets[$key]['t8'][] = $item;
            $totalItems++;
            $this->line("[T8 BATAS-1-BULAN {$stage}] {$nama} | ".($penugasan->kegiatan->nama ?? '-')." | Batas: {$eval['batas_pengajuan_at']}");
        }

        if ($totalItems === 0) {
            $this->info('Tidak ada pengingat translok atau batas perjadin hari ini.');

            return self::SUCCESS;
        }

        $totalSent = 0;

        foreach ($buckets as $bucket) {
            if ($dryRun || empty($bucket['target_wa'])) {
                continue;
            }

            $message = $this->composeDigestMessage($bucket);
            $response = WhatsappNotifier::send((string) $bucket['target_wa'], $message, 'whatsapp_notify_perjadin_deadline');

            if ($response !== null && $response->successful()) {
                $this->markSentTimestamps($bucket);
                $totalSent++;
            }
        }

        $this->info($dryRun
            ? "Dry-run selesai. Total {$totalItems} item pengingat untuk ".count($buckets).' penerima ditemukan.'
            : "Selesai. Mengirim {$totalSent} digest WA ({$totalItems} item) dari ".count($buckets).' penerima.');

        return self::SUCCESS;
    }

    /**
     * @param  array{nama: string, target_wa: string|null, t2: list<array<string, mixed>>, t5: list<array<string, mixed>>, t6: list<array<string, mixed>>, t8: list<array<string, mixed>>}  $bucket
     */
    protected function composeDigestMessage(array $bucket): string
    {
        $lines = [
            '*Ringkasan Pengingat Translok & Perjadin | DOKTER-V*',
            '',
            "Halo, *{$bucket['nama']}*, berikut tindak lanjut yang perlu diselesaikan:",
        ];

        if (! empty($bucket['t2'])) {
            $lines[] = '';
            $lines[] = '*1. Jadwal Translok Belum Lengkap*';
            foreach ($bucket['t2'] as $item) {
                /** @var AlokasiTranslok $alokasi */
                $alokasi = $item['alokasi'];
                $kegNama = $alokasi->kegiatan->nama ?? '-';
                $targetNote = ! empty($item['target_date']) ? " | Target: {$item['target_date']}" : '';
                $link = TranslokDeepLinkService::alokasiUrl($alokasi);
                $lines[] = "• *{$kegNama}*: baru {$item['terisi']}/{$alokasi->kuota_translok} tgl (kurang {$item['sisa']}{$targetNote}) → {$link}";
            }
        }

        if (! empty($bucket['t5'])) {
            $lines[] = '';
            $lines[] = '*2. Tindak Lanjut Baru Turun Lapangan (H+1)*';
            foreach ($bucket['t5'] as $item) {
                /** @var JadwalTranslok $jadwal */
                $jadwal = $item['jadwal'];
                $kegNama = $jadwal->kegiatan->nama ?? '-';
                $tglStr = $jadwal->tanggal->toDateString();
                $link = $jadwal->penugasan
                    ? TranslokDeepLinkService::laporanUrl($jadwal->penugasan)
                    : TranslokDeepLinkService::jadwalUrl($jadwal);
                $lines[] = "• *{$kegNama}* ({$tglStr}): {$item['action_hint']} → {$link}";
            }
        }

        if (! empty($bucket['t6'])) {
            $lines[] = '';
            $lines[] = '*3. Berkas Translok Belum Dikumpulkan*';
            $groupedT6 = collect($bucket['t6'])->groupBy(fn (array $i): int => (int) $i['jadwal']->alokasi_translok_id);
            foreach ($groupedT6 as $group) {
                $first = $group->first();
                if (! $first) {
                    continue;
                }
                /** @var JadwalTranslok $jadwal */
                $jadwal = $first['jadwal'];
                $kegNama = $jadwal->kegiatan->nama ?? '-';
                $datesStr = $group->map(fn (array $i): string => $i['jadwal']->tanggal->toDateString())->unique()->implode(', ');
                $maxDays = (int) $group->max('hari_terlewat');
                $link = $jadwal->penugasan
                    ? TranslokDeepLinkService::laporanUrl($jadwal->penugasan)
                    : TranslokDeepLinkService::jadwalUrl($jadwal);
                $lines[] = "• *{$kegNama}* (Tgl: {$datesStr}, H+{$maxDays}): {$first['action_hint']} → {$link}";
            }
        }

        if (! empty($bucket['t8'])) {
            $lines[] = '';
            $lines[] = '*4. Mendekati Batas Pengajuan 1 Bulan (SPTJM)*';
            foreach ($bucket['t8'] as $item) {
                /** @var Penugasan $penugasan */
                $penugasan = $item['penugasan'];
                $eval = $item['evaluation'];
                $kegNama = $penugasan->kegiatan->nama ?? '-';
                $noSt = $penugasan->suratTugas->nomor_surat_tugas ?? "Penugasan #{$penugasan->id}";
                $stage = "H-{$eval['sisa_hari']}";
                $link = TranslokDeepLinkService::laporanUrl($penugasan);
                $lines[] = "• *{$kegNama}* ({$noSt}, *{$stage}* — batas {$eval['batas_pengajuan_at']}) → {$link}";
            }
        }

        $lines[] = '';
        $lines[] = 'Terima kasih agar proses pencairan berjalan lancar.';

        return implode("\n", $lines);
    }

    /**
     * @param  array{nama: string, target_wa: string|null, t2: list<array<string, mixed>>, t5: list<array<string, mixed>>, t6: list<array<string, mixed>>, t8: list<array<string, mixed>>}  $bucket
     */
    protected function markSentTimestamps(array $bucket): void
    {
        $now = now();

        if (! empty($bucket['t2'])) {
            $alokasiIds = array_map(static fn (array $i): int => (int) $i['alokasi']->id, $bucket['t2']);
            AlokasiTranslok::whereIn('id', $alokasiIds)->update(['last_incomplete_reminded_at' => $now]);
        }

        if (! empty($bucket['t5'])) {
            $t5Ids = array_map(static fn (array $i): int => (int) $i['jadwal']->id, $bucket['t5']);
            JadwalTranslok::whereIn('id', $t5Ids)->update(['reminded_h1_post_at' => $now]);
        }

        if (! empty($bucket['t6'])) {
            $t6Ids = array_map(static fn (array $i): int => (int) $i['jadwal']->id, $bucket['t6']);
            JadwalTranslok::whereIn('id', $t6Ids)->update(['last_uncollected_reminded_at' => $now]);
        }

        foreach ($bucket['t8'] as $item) {
            /** @var Penugasan $penugasan */
            $penugasan = $item['penugasan'];
            $stage = "H-{$item['evaluation']['sisa_hari']}";
            Cache::put("perjadin_deadline_reminded:{$penugasan->id}:{$stage}", true, now()->addDays(2));
            if ($penugasan->laporanPerjadin) {
                $penugasan->laporanPerjadin->update([
                    'last_deadline_reminded_stage' => $stage,
                    'last_deadline_reminded_at' => $now,
                ]);
            }
        }
    }
}
