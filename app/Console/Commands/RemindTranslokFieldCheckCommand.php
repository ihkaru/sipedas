<?php

namespace App\Console\Commands;

use App\Models\AlokasiTranslok;
use App\Models\JadwalTranslok;
use App\Services\SuratTugas\TranslokDeepLinkService;
use App\Services\WhatsappNotifier;
use App\Supports\Constants;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class RemindTranslokFieldCheckCommand extends Command
{
    protected $signature = 'perjadin:remind-field-check
        {--window=all : Window pengingat (all|h1|h0_pagi|h0_siang)}
        {--dry-run : Tampilkan daftar pengingat tanpa mengirim WhatsApp}
        {--force-weekend : Tetap jalankan meskipun hari libur/akhir pekan}
        {--force : Abaikan timestamp dedup reminder}';

    protected $description = 'Kirim pengingat WhatsApp pra-berangkat (H-1 15:30), hari-H pagi (07:00), dan hari-H siang (14:00) untuk lembar visum & foto GPS.';

    public function handle(): int
    {
        $now = now();
        $window = strtolower((string) $this->option('window'));
        $dryRun = (bool) $this->option('dry-run');
        $forceWeekend = (bool) $this->option('force-weekend');
        $force = (bool) $this->option('force');

        if (! in_array($window, ['all', 'h1', 'h0_pagi', 'h0_siang'], true)) {
            $this->error("Window '{$window}' tidak dikenal. Gunakan: all, h1, h0_pagi, atau h0_siang.");

            return self::FAILURE;
        }

        if (! $forceWeekend && ! TranslokDeepLinkService::isOfficeWorkday($now)) {
            $this->info('Hari ini bukan hari kerja (akhir pekan / tanggal merah). Pengingat dilewati.');

            return self::SUCCESS;
        }

        $totalFound = 0;
        $totalSent = 0;

        if ($window === 'all' || $window === 'h1') {
            [$found, $sent] = $this->runH1Window($now, $dryRun, $force);
            $totalFound += $found;
            $totalSent += $sent;
        }

        if ($window === 'all' || $window === 'h0_pagi') {
            [$found, $sent] = $this->runH0PagiWindow($now, $dryRun, $force);
            $totalFound += $found;
            $totalSent += $sent;
        }

        if ($window === 'all' || $window === 'h0_siang') {
            [$found, $sent] = $this->runH0SiangWindow($now, $dryRun, $force);
            $totalFound += $found;
            $totalSent += $sent;
        }

        if ($totalFound === 0) {
            $this->info('Tidak ada jadwal translok untuk pengingat pra-berangkat/visum saat ini.');
        } else {
            $this->info($dryRun
                ? "Dry-run selesai. Total {$totalFound} pengingat ditemukan."
                : "Selesai. Mengirim {$totalSent} dari {$totalFound} pengingat.");
        }

        return self::SUCCESS;
    }

    /**
     * T3: H-1 sore (hari kerja terakhir sebelum turun lapangan).
     *
     * @return array{0: int, 1: int}
     */
    protected function runH1Window(Carbon $now, bool $dryRun, bool $force): array
    {
        $today = $now->copy()->startOfDay();
        $rangeStart = $today->copy()->addDay()->toDateString();
        $rangeEnd = TranslokDeepLinkService::nextWorkday($today)->toDateString();

        $query = $this->basePegawaiScheduleQuery()
            ->whereDate('tanggal', '>=', $rangeStart)
            ->whereDate('tanggal', '<=', $rangeEnd);

        if (! $force) {
            $query->whereNull('reminded_h1_at');
        }

        $found = 0;
        $sent = 0;

        foreach ($query->get() as $jadwal) {
            $penugasan = $jadwal->penugasan;
            if ($penugasan && $penugasan->tgl_mulai_tugas && $penugasan->tgl_akhir_tugas) {
                $mulai = Carbon::parse($penugasan->tgl_mulai_tugas)->toDateString();
                $akhir = Carbon::parse($penugasan->tgl_akhir_tugas)->toDateString();
                if ($mulai !== $akhir && $jadwal->tanggal->toDateString() !== $mulai) {
                    continue;
                }
            }

            $pegawai = $jadwal->alokasiTranslok?->pegawai;
            $nama = $pegawai->nama ?? $jadwal->alokasiTranslok->nip ?? 'Pegawai';
            $targetWa = $pegawai?->nomor_wa;
            $kegiatanNama = $jadwal->kegiatan->nama ?? '-';
            $lokasi = $jadwal->ringkasan_lokasi;
            $tglLabel = $jadwal->tanggal->locale('id')->translatedFormat('l, d M Y');
            $jenisSurat = $penugasan->jenis_surat_tugas
                ?? $jadwal->kegiatan->jenis_surat_tugas_default
                ?? Constants::PERJALAN_DINAS_DALAM_KOTA;
            $hasTranslok = $jadwal->kegiatan?->has_translok;
            $requiresVisum = TranslokDeepLinkService::requiresVisum($jenisSurat, $hasTranslok);
            $requiresSpd = TranslokDeepLinkService::requiresSpd($jenisSurat);

            $found++;
            $this->line("[T3 H-1] {$nama} | {$kegiatanNama} | {$tglLabel}");

            if (! $dryRun && ! empty($targetWa)) {
                $docLabel = $requiresSpd ? 'Surat Tugas / SPD' : 'Surat Tugas';
                $actionLine = $requiresVisum
                    ? "Pastikan {$docLabel} sudah dicetak dan *lembar visum sudah dimasukkan ke tas* sebelum berangkat."
                    : 'Pastikan kesiapan jadwal turun lapangan dan siapkan dokumentasi foto GPS saat bertugas.';

                $link = $penugasan
                    ? ($requiresVisum ? TranslokDeepLinkService::cetakStUrl($penugasan) : TranslokDeepLinkService::laporanUrl($penugasan))
                    : TranslokDeepLinkService::jadwalUrl($jadwal);

                $msg = "*Pengingat Persiapan Lapangan (H-1) | DOKTER-V*\n\n"
                    ."Halo, *{$nama}*,\n"
                    ."Besok / hari kerja berikutnya (*{$tglLabel}*) Anda memiliki jadwal translok kegiatan *{$kegiatanNama}* ke *{$lokasi}*.\n\n"
                    ."{$actionLine}\n"
                    ."Tautan cepat: {$link}";

                $response = WhatsappNotifier::send((string) $targetWa, $msg, 'whatsapp_notify_perjadin_visum');
                if ($response !== null && $response->successful()) {
                    $jadwal->update(['reminded_h1_at' => now()]);
                    $sent++;
                }
            }
        }

        return [$found, $sent];
    }

    /**
     * T4a: H-0 pagi (07:00 sebelum berangkat).
     *
     * @return array{0: int, 1: int}
     */
    protected function runH0PagiWindow(Carbon $now, bool $dryRun, bool $force): array
    {
        $todayStr = $now->toDateString();

        $query = $this->basePegawaiScheduleQuery()
            ->whereDate('tanggal', $todayStr);

        if (! $force) {
            $query->whereNull('reminded_h0_pagi_at');
        }

        $found = 0;
        $sent = 0;

        foreach ($query->get() as $jadwal) {
            $penugasan = $jadwal->penugasan;
            $pegawai = $jadwal->alokasiTranslok?->pegawai;
            $nama = $pegawai->nama ?? $jadwal->alokasiTranslok->nip ?? 'Pegawai';
            $targetWa = $pegawai?->nomor_wa;
            $kegiatanNama = $jadwal->kegiatan->nama ?? '-';
            $lokasi = $jadwal->ringkasan_lokasi;
            $jenisSurat = $penugasan->jenis_surat_tugas
                ?? $jadwal->kegiatan->jenis_surat_tugas_default
                ?? Constants::PERJALAN_DINAS_DALAM_KOTA;
            $requiresVisum = TranslokDeepLinkService::requiresVisum($jenisSurat, $jadwal->kegiatan?->has_translok);

            $found++;
            $this->line("[T4a H-0 PAGI] {$nama} | {$kegiatanNama} | {$lokasi}");

            if (! $dryRun && ! empty($targetWa)) {
                $ceklist = $requiresVisum
                    ? 'Ceklist akhir sebelum berangkat: pastikan ST sudah disetujui dan *lembar visum terbawa*.'
                    : 'Ceklist akhir sebelum berangkat: pastikan ST sudah disetujui dan siapkan foto dokumentasi GPS.';

                $link = $penugasan
                    ? TranslokDeepLinkService::photoUploadUrl($penugasan)
                    : TranslokDeepLinkService::jadwalUrl($jadwal);

                $msg = "*Ceklist Keberangkatan Hari Ini | DOKTER-V*\n\n"
                    ."Selamat bertugas, *{$nama}*!\n"
                    ."Hari ini Anda dijadwalkan turun lapangan untuk *{$kegiatanNama}* ke *{$lokasi}*.\n\n"
                    ."{$ceklist}\n"
                    ."Tautan cepat: {$link}";

                $response = WhatsappNotifier::send((string) $targetWa, $msg, 'whatsapp_notify_perjadin_visum');
                if ($response !== null && $response->successful()) {
                    $jadwal->update(['reminded_h0_pagi_at' => now()]);
                    $sent++;
                }
            }
        }

        return [$found, $sent];
    }

    /**
     * T4b: H-0 siang (14:00 sebelum kantor desa/kecamatan tutup).
     *
     * @return array{0: int, 1: int}
     */
    protected function runH0SiangWindow(Carbon $now, bool $dryRun, bool $force): array
    {
        $todayStr = $now->toDateString();

        $query = $this->basePegawaiScheduleQuery()
            ->whereDate('tanggal', $todayStr);

        if (! $force) {
            $query->whereNull('reminded_h0_siang_at');
        }

        $found = 0;
        $sent = 0;

        foreach ($query->get() as $jadwal) {
            $penugasan = $jadwal->penugasan;
            $jenisSurat = $penugasan->jenis_surat_tugas
                ?? $jadwal->kegiatan->jenis_surat_tugas_default
                ?? Constants::PERJALAN_DINAS_DALAM_KOTA;
            $requiresVisum = TranslokDeepLinkService::requiresVisum($jenisSurat, $jadwal->kegiatan?->has_translok);

            if ($requiresVisum && $jadwal->visum_dicap_at !== null && ! $force) {
                continue;
            }

            $pegawai = $jadwal->alokasiTranslok?->pegawai;
            $nama = $pegawai->nama ?? $jadwal->alokasiTranslok->nip ?? 'Pegawai';
            $targetWa = $pegawai?->nomor_wa;
            $kegiatanNama = $jadwal->kegiatan->nama ?? '-';
            $lokasi = $jadwal->ringkasan_lokasi;

            $found++;
            $this->line("[T4b H-0 SIANG] {$nama} | {$kegiatanNama} | {$lokasi}");

            if (! $dryRun && ! empty($targetWa)) {
                $body = $requiresVisum
                    ? 'Sebelum meninggalkan lokasi atau kantor desa/kecamatan tutup, pastikan *lembar visum sudah dicap & ditandatangani* serta *foto GPS lapangan* sudah diambil.'
                    : 'Sebelum meninggalkan lokasi, pastikan *foto dokumentasi GPS* dan catatan lapangan sudah diambil agar laporan cepat selesai.';

                $link = $penugasan
                    ? TranslokDeepLinkService::photoUploadUrl($penugasan)
                    : TranslokDeepLinkService::jadwalUrl($jadwal);

                $msg = "*Pengingat Di Lokasi Lapangan | DOKTER-V*\n\n"
                    ."Halo, *{$nama}*,\n"
                    ."Untuk tugas *{$kegiatanNama}* di *{$lokasi}* hari ini:\n"
                    ."{$body}\n\n"
                    ."Unggah foto cepat: {$link}";

                $response = WhatsappNotifier::send((string) $targetWa, $msg, 'whatsapp_notify_perjadin_visum');
                if ($response !== null && $response->successful()) {
                    $jadwal->update(['reminded_h0_siang_at' => now()]);
                    $sent++;
                }
            }
        }

        return [$found, $sent];
    }

    /**
     * @return Builder<JadwalTranslok>
     */
    protected function basePegawaiScheduleQuery(): Builder
    {
        $query = JadwalTranslok::query()
            ->with(['alokasiTranslok.pegawai', 'kegiatan', 'penugasan.suratTugas'])
            ->where('sudah_dikumpulkan', false)
            ->whereHas('alokasiTranslok', fn (Builder $aq) => $aq->where('jenis_petugas', AlokasiTranslok::JENIS_PEGAWAI))
            ->orderBy('tanggal', 'asc');

        return JadwalTranslok::applyActiveFilter($query);
    }
}
