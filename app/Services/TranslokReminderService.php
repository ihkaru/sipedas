<?php

namespace App\Services;

use App\Models\AlokasiTranslok;
use App\Models\JadwalTranslok;
use App\Models\Kegiatan;
use App\Models\Pegawai;
use App\Models\User;
use App\Services\SuratTugas\TranslokDeepLinkService;
use App\Supports\Constants;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class TranslokReminderService
{
    public const DEFAULT_COOLDOWN_DAYS = 3;

    public const DEFAULT_OVERDUE_START_DAYS = 3;

    public const DEFAULT_NUDGE_COOLDOWN_HOURS = 24;

    /**
     * Cek apakah tanggal termasuk hari kerja (bukan Sabtu/Minggu dan bukan libur nasional).
     */
    public function isWorkday(?Carbon $date = null): bool
    {
        return TranslokDeepLinkService::isOfficeWorkday($date ?? now());
    }

    public function effectiveCooldownDays(?Kegiatan $kegiatan, Carbon $ref, int $baseCooldownDays): int
    {
        if ($baseCooldownDays <= 0) {
            return 0;
        }

        $urgentThreshold = (int) config('dokter_v.reminders.urgent_days_threshold', 3);
        $candidates = [];

        if ($kegiatan?->target_pengumpulan_at) {
            $candidates[] = Carbon::parse($kegiatan->target_pengumpulan_at)->startOfDay();
        }
        if ($kegiatan?->tgl_akhir_perjadin) {
            $candidates[] = Carbon::parse($kegiatan->tgl_akhir_perjadin)->startOfDay();
        }

        if (empty($candidates)) {
            return $baseCooldownDays;
        }

        usort($candidates, static fn (Carbon $a, Carbon $b): int => $a->getTimestamp() <=> $b->getTimestamp());
        $earliest = $candidates[0];
        $daysRemaining = (int) $ref->copy()->startOfDay()->diffInDays($earliest, false);

        if ($daysRemaining <= $urgentThreshold) {
            return min($baseCooldownDays, 1);
        }

        return $baseCooldownDays;
    }

    /**
     * Fase 1 (T2): Pegawai pada kegiatan aktif ber-translok yang belum melengkapi seluruh kuota tanggalnya.
     *
     * @return Collection<int, array{alokasi: AlokasiTranslok, terisi: int, sisa: int, is_urgent: bool, target_date: string|null}>
     */
    public function findIncompleteAllocations(?Carbon $asOf = null, ?int $cooldownDays = null): Collection
    {
        $ref = $asOf ?? now();
        $today = $ref->toDateString();
        $baseCooldown = $cooldownDays ?? (int) config('dokter_v.reminders.cooldown_days', self::DEFAULT_COOLDOWN_DAYS);

        $alokasis = AlokasiTranslok::query()
            ->with(['kegiatan', 'pegawai'])
            ->withCount(['jadwalTransloks' => fn (Builder $q) => JadwalTranslok::applyActiveFilter($q)])
            ->where('jenis_petugas', AlokasiTranslok::JENIS_PEGAWAI)
            ->whereHas('kegiatan', function (Builder $q) use ($today): void {
                $q->where('has_translok', true)
                    ->where(function (Builder $dq) use ($today): void {
                        $dq->whereNull('tgl_akhir_perjadin')
                            ->orWhereDate('tgl_akhir_perjadin', '>=', $today);
                    });
            })
            ->get();

        $results = collect();

        foreach ($alokasis as $alokasi) {
            $effectiveCooldown = $this->effectiveCooldownDays($alokasi->kegiatan, $ref, $baseCooldown);
            if ($effectiveCooldown > 0
                && $alokasi->last_incomplete_reminded_at !== null
                && $alokasi->last_incomplete_reminded_at->gt($ref->copy()->subDays($effectiveCooldown))
            ) {
                continue;
            }

            /** @var int $terisi */
            $terisi = (int) ($alokasi->jadwal_transloks_count ?? 0);
            if ($terisi < $alokasi->kuota_translok) {
                $targetDate = $alokasi->kegiatan?->target_pengumpulan_at?->toDateString()
                    ?? $alokasi->kegiatan?->tgl_akhir_perjadin;

                $results->push([
                    'alokasi' => $alokasi,
                    'terisi' => $terisi,
                    'sisa' => $alokasi->kuota_translok - $terisi,
                    'is_urgent' => $effectiveCooldown > 0 && $effectiveCooldown < $baseCooldown,
                    'target_date' => $targetDate ? Carbon::parse((string) $targetDate)->toDateString() : null,
                ]);
            }
        }

        return $results;
    }

    /**
     * T5: Jadwal translok yang baru selesai turun lapangan (hari kerja sebelumnya s.d. kemarin),
     * belum dikumpulkan, dan belum pernah diingatkan pasca-lapangan.
     *
     * @return Collection<int, array{jadwal: JadwalTranslok, action_hint: string}>
     */
    public function findPostFieldSchedules(?Carbon $asOf = null, bool $force = false): Collection
    {
        $ref = $asOf ?? now();
        $today = $ref->copy()->startOfDay();
        $prevWorkday = TranslokDeepLinkService::previousWorkday($today);

        $query = JadwalTranslok::applyActiveFilter(
            JadwalTranslok::query()
                ->with(['alokasiTranslok.pegawai', 'alokasiTranslok.mitra', 'kegiatan', 'penugasan.suratTugas', 'penugasan.laporanPerjadin'])
                ->where('sudah_dikumpulkan', false)
                ->whereHas('alokasiTranslok', fn (Builder $aq) => $aq->where('jenis_petugas', AlokasiTranslok::JENIS_PEGAWAI))
                ->whereDate('tanggal', '>=', $prevWorkday->toDateString())
                ->whereDate('tanggal', '<', $today->toDateString())
                ->orderBy('tanggal', 'asc')
        );

        if (! $force) {
            $query->whereNull('reminded_h1_post_at');
        }

        return $query->get()->map(fn (JadwalTranslok $jadwal): array => [
            'jadwal' => $jadwal,
            'action_hint' => $this->describeScheduleAction($jadwal),
        ]);
    }

    /**
     * Fase 2 (T6): Jadwal translok yang sudah jatuh tempo (default >= H+3) atau melewati target_pengumpulan_at,
     * dan belum dikumpulkan.
     *
     * @return Collection<int, array{jadwal: JadwalTranslok, hari_terlewat: int, hari_sejak_pertama: int, tanggal_pertama: string, is_past_target: bool, action_hint: string}>
     */
    public function findUncollectedSchedules(?Carbon $asOf = null, ?int $cooldownDays = null, ?int $overdueStartDays = null): Collection
    {
        $ref = $asOf ?? now();
        $now = $ref->copy()->startOfDay();
        $today = $now->toDateString();
        $baseCooldown = $cooldownDays ?? (int) config('dokter_v.reminders.cooldown_days', self::DEFAULT_COOLDOWN_DAYS);
        $overdueThreshold = $overdueStartDays ?? (int) config('dokter_v.reminders.overdue_start_days', self::DEFAULT_OVERDUE_START_DAYS);

        $firstDatesByAlokasi = JadwalTranslok::applyActiveFilter(JadwalTranslok::query())
            ->selectRaw('alokasi_translok_id, MIN(tanggal) as first_date')
            ->groupBy('alokasi_translok_id')
            ->pluck('first_date', 'alokasi_translok_id');

        $uncollected = JadwalTranslok::applyActiveFilter(
            JadwalTranslok::query()
                ->with(['alokasiTranslok.pegawai', 'alokasiTranslok.mitra', 'kegiatan', 'penugasan.suratTugas', 'penugasan.laporanPerjadin'])
                ->where('sudah_dikumpulkan', false)
                ->whereDate('tanggal', '<=', $today)
                ->orderBy('tanggal', 'asc')
        )->get();

        $results = collect();

        foreach ($uncollected as $jadwal) {
            $effectiveCooldown = $this->effectiveCooldownDays($jadwal->kegiatan, $ref, $baseCooldown);
            if ($effectiveCooldown > 0
                && $jadwal->last_uncollected_reminded_at !== null
                && $jadwal->last_uncollected_reminded_at->gt($ref->copy()->subDays($effectiveCooldown))
            ) {
                continue;
            }

            $daysSinceSchedule = (int) $jadwal->tanggal->copy()->startOfDay()->diffInDays($now, false);
            $firstDateStr = $firstDatesByAlokasi->get($jadwal->alokasi_translok_id);
            $firstDate = $firstDateStr ? Carbon::parse((string) $firstDateStr)->startOfDay() : $jadwal->tanggal->copy()->startOfDay();
            $daysSinceFirst = (int) $firstDate->diffInDays($now, false);

            $targetDate = $jadwal->kegiatan?->target_pengumpulan_at?->copy()->startOfDay();
            $isPastTarget = $targetDate !== null && $now->gt($targetDate);

            if ($daysSinceSchedule >= $overdueThreshold || $isPastTarget) {
                $results->push([
                    'jadwal' => $jadwal,
                    'hari_terlewat' => $daysSinceSchedule,
                    'hari_sejak_pertama' => $daysSinceFirst,
                    'tanggal_pertama' => $firstDate->toDateString(),
                    'is_past_target' => $isPastTarget,
                    'action_hint' => $this->describeScheduleAction($jadwal),
                ]);
            }
        }

        return $results;
    }

    public function describeScheduleAction(JadwalTranslok $jadwal): string
    {
        $penugasan = $jadwal->penugasan;
        $laporan = $penugasan?->laporanPerjadin;
        $jenisSurat = $penugasan->jenis_surat_tugas
            ?? $jadwal->kegiatan->jenis_surat_tugas_default
            ?? Constants::PERJALAN_DINAS_DALAM_KOTA;
        $requiresVisum = TranslokDeepLinkService::requiresVisum($jenisSurat, $jadwal->kegiatan?->has_translok);

        if ($laporan === null) {
            return $requiresVisum
                ? 'Laporan belum dibuat, foto belum diunggah, & pastikan visum dicap'
                : 'Laporan belum dibuat & foto dokumentasi belum diunggah';
        }

        $hasil = is_array($laporan->hasil_kegiatan) ? $laporan->hasil_kegiatan : [];
        $hasContent = ! empty($hasil['tabel_kegiatan']) || ! empty($hasil['uraian_kegiatan_polished']);

        if (! $hasContent) {
            return 'Laporan masih draf (lengkapi & ajukan pencairan)';
        }

        if ($requiresVisum && $jadwal->visum_dicap_at === null) {
            return 'Laporan selesai — pastikan visum dicap & serahkan fisik ke PJ';
        }

        return 'Laporan selesai — tinggal serahkan berkas fisik ke PJ/Bendahara';
    }

    public static function canNudge(?User $user, ?Kegiatan $kegiatan): bool
    {
        if (! $user) {
            return false;
        }

        if ($user->hasAnyRole(['super_admin', 'bendahara', 'operator_umum'])) {
            return true;
        }

        $nip = $user->pegawai?->nip;

        return ! empty($nip) && ! empty($kegiatan->pj_kegiatan_id) && $nip === $kegiatan->pj_kegiatan_id;
    }

    /**
     * T1: Notifikasi batch awal dari PJ ke pegawai yang mendapat alokasi kuota translok.
     *
     * @return array{sent: int, skipped: int, errors: list<string>}
     */
    public function notifyMatrixAllocations(Kegiatan $kegiatan, bool $onlyUnnotified = true): array
    {
        $alokasis = AlokasiTranslok::query()
            ->with(['pegawai', 'kegiatan'])
            ->withCount(['jadwalTransloks' => fn (Builder $q) => JadwalTranslok::applyActiveFilter($q)])
            ->where('kegiatan_id', $kegiatan->id)
            ->where('jenis_petugas', AlokasiTranslok::JENIS_PEGAWAI)
            ->get();

        $sent = 0;
        $skipped = 0;
        $errors = [];

        $targetLabel = $kegiatan->target_pengumpulan_at
            ? $kegiatan->target_pengumpulan_at->locale('id')->translatedFormat('d M Y')
            : ($kegiatan->tgl_akhir_perjadin ? Carbon::parse($kegiatan->tgl_akhir_perjadin)->locale('id')->translatedFormat('d M Y') : null);

        foreach ($alokasis as $alokasi) {
            $terisi = (int) ($alokasi->jadwal_transloks_count ?? 0);
            $sisa = max(0, $alokasi->kuota_translok - $terisi);

            if ($sisa <= 0 || ($onlyUnnotified && $alokasi->last_notified_at !== null)) {
                $skipped++;
                continue;
            }

            $targetWa = $alokasi->pegawai?->nomor_wa;
            if (empty($targetWa)) {
                $skipped++;
                continue;
            }

            $nama = $alokasi->pegawai->nama ?? $alokasi->nip ?? 'Pegawai';
            $targetLine = $targetLabel ? "\nTarget pengumpulan berkas PJ: *{$targetLabel}*." : '';
            $link = TranslokDeepLinkService::alokasiUrl($alokasi);

            $msg = "*Pemberitahuan Jatah Translok | DOKTER-V*\n\n"
                ."Halo, *{$nama}*,\n"
                ."Anda dialokasikan jatah *{$alokasi->kuota_translok} kali* translok pada kegiatan *{$kegiatan->nama}* (sisa *{$sisa}* tanggal belum dijadwalkan).{$targetLine}\n\n"
                ."Silakan tentukan tanggal dan lokasi turun lapangan di sini:\n{$link}";

            try {
                $response = WhatsappNotifier::send((string) $targetWa, $msg, 'whatsapp_notify_perjadin_deadline');
                if ($response !== null && $response->successful()) {
                    $alokasi->update(['last_notified_at' => now()]);
                    $sent++;
                } else {
                    $skipped++;
                }
            } catch (\Throwable $e) {
                $errors[] = "{$nama}: {$e->getMessage()}";
            }
        }

        return [
            'sent' => $sent,
            'skipped' => $skipped,
            'errors' => $errors,
        ];
    }

    /**
     * T7 Manual: Colek 1 alokasi pegawai yang belum mengisi seluruh kuota tanggalnya (cooldown 24 jam).
     *
     * @throws ValidationException
     */
    public function nudgeAlokasi(AlokasiTranslok $alokasi, User $actor, bool $force = false): bool
    {
        $alokasi->loadMissing(['kegiatan', 'pegawai']);
        $kegiatan = $alokasi->kegiatan;

        if (! self::canNudge($actor, $kegiatan)) {
            throw ValidationException::withMessages([
                'alokasi' => ['Anda tidak memiliki izin mengirim pengingat untuk alokasi ini.'],
            ]);
        }

        if ($alokasi->jenis_petugas !== AlokasiTranslok::JENIS_PEGAWAI) {
            throw ValidationException::withMessages([
                'alokasi' => ['Pengingat manual saat ini hanya tersedia untuk Pegawai organik.'],
            ]);
        }

        $cooldownHours = (int) config('dokter_v.reminders.nudge_cooldown_hours', self::DEFAULT_NUDGE_COOLDOWN_HOURS);
        if (! $force && $alokasi->last_nudged_at !== null && $alokasi->last_nudged_at->gt(now()->subHours($cooldownHours))) {
            $nextAt = $alokasi->last_nudged_at->copy()->addHours($cooldownHours);
            $sisaJam = max(1, (int) ceil(now()->diffInMinutes($nextAt, false) / 60));
            throw ValidationException::withMessages([
                'cooldown' => ["Pegawai baru saja diingatkan. Silakan tunggu sekitar {$sisaJam} jam lagi."],
            ]);
        }

        $terisi = JadwalTranslok::applyActiveFilter($alokasi->jadwalTransloks()->getQuery())->count();
        $sisa = max(0, $alokasi->kuota_translok - $terisi);
        if ($sisa <= 0) {
            throw ValidationException::withMessages([
                'alokasi' => ['Seluruh kuota tanggal pada alokasi ini sudah terisi.'],
            ]);
        }

        $targetWa = $alokasi->pegawai?->nomor_wa;
        if (empty($targetWa)) {
            throw ValidationException::withMessages([
                'nomor_wa' => ['Nomor WhatsApp pegawai belum terdaftar.'],
            ]);
        }

        $nama = $alokasi->pegawai->nama ?? $alokasi->nip ?? 'Pegawai';
        $pjNama = $actor->pegawai->nama ?? $actor->name;
        $link = TranslokDeepLinkService::alokasiUrl($alokasi);

        $msg = "*Pengingat Segera Isi Jadwal Translok | DOKTER-V*\n\n"
            ."Halo, *{$nama}*,\n"
            ."*{$pjNama}* mengingatkan bahwa Anda masih memiliki sisa *{$sisa} tanggal* translok yang belum diisi pada kegiatan *{$kegiatan?->nama}*.\n\n"
            ."Mohon segera isi tanggal & lokasi di sini:\n{$link}";

        $response = WhatsappNotifier::send((string) $targetWa, $msg, 'whatsapp_notify_perjadin_deadline');
        if ($response !== null && $response->successful()) {
            $alokasi->update(['last_nudged_at' => now()]);

            return true;
        }

        return false;
    }

    /**
     * T7 Manual: Colek 1 jadwal translok yang belum dikumpulkan (cooldown 24 jam).
     *
     * @throws ValidationException
     */
    public function nudgeJadwal(JadwalTranslok $jadwal, User $actor, bool $force = false): bool
    {
        $jadwal->loadMissing(['kegiatan', 'alokasiTranslok.pegawai', 'penugasan.laporanPerjadin']);

        if (! self::canNudge($actor, $jadwal->kegiatan)) {
            throw ValidationException::withMessages([
                'jadwal' => ['Anda tidak memiliki izin mengirim pengingat untuk jadwal ini.'],
            ]);
        }

        if ($jadwal->sudah_dikumpulkan) {
            throw ValidationException::withMessages([
                'jadwal' => ['Jadwal translok ini sudah ditandai dikumpulkan.'],
            ]);
        }

        $cooldownHours = (int) config('dokter_v.reminders.nudge_cooldown_hours', self::DEFAULT_NUDGE_COOLDOWN_HOURS);
        if (! $force && $jadwal->last_nudged_at !== null && $jadwal->last_nudged_at->gt(now()->subHours($cooldownHours))) {
            $nextAt = $jadwal->last_nudged_at->copy()->addHours($cooldownHours);
            $sisaJam = max(1, (int) ceil(now()->diffInMinutes($nextAt, false) / 60));
            throw ValidationException::withMessages([
                'cooldown' => ["Jadwal ini baru saja diingatkan. Silakan tunggu sekitar {$sisaJam} jam lagi."],
            ]);
        }

        $targetWa = $jadwal->alokasiTranslok?->pegawai?->nomor_wa;
        if (empty($targetWa)) {
            throw ValidationException::withMessages([
                'nomor_wa' => ['Nomor WhatsApp pegawai belum terdaftar.'],
            ]);
        }

        $nama = $jadwal->alokasiTranslok->pegawai->nama ?? $jadwal->alokasiTranslok->nip ?? 'Pegawai';
        $pjNama = $actor->pegawai->nama ?? $actor->name;
        $tglStr = $jadwal->tanggal->toDateString();
        $actionHint = $this->describeScheduleAction($jadwal);
        $link = $jadwal->penugasan
            ? TranslokDeepLinkService::laporanUrl($jadwal->penugasan)
            : TranslokDeepLinkService::jadwalUrl($jadwal);

        $msg = "*Pengingat Berkas Translok | DOKTER-V*\n\n"
            ."Halo, *{$nama}*,\n"
            ."*{$pjNama}* mengingatkan kelengkapan berkas translok kegiatan *{$jadwal->kegiatan?->nama}* (tanggal *{$tglStr}*).\n"
            ."Status saat ini: _{$actionHint}_.\n\n"
            ."Tautan cepat:\n{$link}";

        $response = WhatsappNotifier::send((string) $targetWa, $msg, 'whatsapp_notify_perjadin_deadline');
        if ($response !== null && $response->successful()) {
            $jadwal->update(['last_nudged_at' => now()]);

            return true;
        }

        return false;
    }

    /**
     * T7 Terjadwal: Ringkasan tunggakan per kegiatan dikelompokkan per PJ Kegiatan.
     *
     * @return Collection<string, array{pj: Pegawai, items: non-empty-list<array{kegiatan: Kegiatan, belum_isi_tanggal: list<string>, belum_laporan: list<string>, belum_kumpul: list<string>}>}>
     */
    public function findPjSummaries(?Carbon $asOf = null, bool $force = false): Collection
    {
        $ref = $asOf ?? now();
        $today = $ref->copy()->startOfDay();
        $todayStr = $today->toDateString();
        $isMonOrThu = in_array($today->dayOfWeek, [Carbon::MONDAY, Carbon::THURSDAY], true);

        $kegiatans = Kegiatan::query()
            ->with(['pj'])
            ->where('has_translok', true)
            ->whereNotNull('pj_kegiatan_id')
            ->where(function (Builder $q) use ($todayStr): void {
                $q->whereNull('tgl_akhir_perjadin')
                    ->orWhereDate('tgl_akhir_perjadin', '>=', $todayStr)
                    ->orWhereHas('jadwalTransloks', function (Builder $jq): void {
                        JadwalTranslok::applyActiveFilter($jq)->where('sudah_dikumpulkan', false);
                    });
            })
            ->get();

        $groupedByPj = [];

        foreach ($kegiatans as $kegiatan) {
            $pj = $kegiatan->pj;
            if (! $pj || empty($pj->nomor_wa)) {
                continue;
            }

            if (! $force && $kegiatan->last_pj_digest_at !== null && $kegiatan->last_pj_digest_at->isSameDay($today)) {
                continue;
            }

            $isNearTarget = false;
            if ($kegiatan->target_pengumpulan_at) {
                $sisa = (int) $today->diffInDays($kegiatan->target_pengumpulan_at->copy()->startOfDay(), false);
                $isNearTarget = in_array($sisa, [3, 1, 0], true);
            }

            if (! $force && ! $isMonOrThu && ! $isNearTarget) {
                continue;
            }

            $alokasis = AlokasiTranslok::query()
                ->with(['pegawai'])
                ->withCount(['jadwalTransloks' => fn (Builder $q) => JadwalTranslok::applyActiveFilter($q)])
                ->where('kegiatan_id', $kegiatan->id)
                ->where('jenis_petugas', AlokasiTranslok::JENIS_PEGAWAI)
                ->get();

            $belumIsiTanggal = [];
            foreach ($alokasis as $alokasi) {
                $terisi = (int) ($alokasi->jadwal_transloks_count ?? 0);
                if ($terisi < $alokasi->kuota_translok) {
                    $sisa = $alokasi->kuota_translok - $terisi;
                    $belumIsiTanggal[] = ($alokasi->pegawai->nama ?? $alokasi->nip)." (kurang {$sisa})";
                }
            }

            $uncollectedJadwals = JadwalTranslok::applyActiveFilter(
                JadwalTranslok::query()
                    ->with(['alokasiTranslok.pegawai', 'penugasan.laporanPerjadin'])
                    ->where('kegiatan_id', $kegiatan->id)
                    ->where('sudah_dikumpulkan', false)
                    ->whereDate('tanggal', '<=', $todayStr)
                    ->whereHas('alokasiTranslok', fn (Builder $aq) => $aq->where('jenis_petugas', AlokasiTranslok::JENIS_PEGAWAI))
                    ->orderBy('tanggal', 'asc')
            )->get();

            $belumLaporan = [];
            $belumKumpul = [];

            foreach ($uncollectedJadwals as $jadwal) {
                $nama = $jadwal->alokasiTranslok->pegawai->nama ?? $jadwal->alokasiTranslok->nip ?? 'Pegawai';
                $label = "{$nama} (".$jadwal->tanggal->format('d/m').')';
                $laporan = $jadwal->penugasan?->laporanPerjadin;
                $hasil = is_array($laporan?->hasil_kegiatan) ? $laporan->hasil_kegiatan : [];
                $hasContent = ! empty($hasil['tabel_kegiatan']) || ! empty($hasil['uraian_kegiatan_polished']);

                if ($laporan === null || ! $hasContent) {
                    $belumLaporan[] = $label;
                } else {
                    $belumKumpul[] = $label;
                }
            }

            if (empty($belumIsiTanggal) && empty($belumLaporan) && empty($belumKumpul)) {
                continue;
            }

            if (! isset($groupedByPj[$pj->nip])) {
                $groupedByPj[$pj->nip] = [
                    'pj' => $pj,
                    'items' => [],
                ];
            }

            $groupedByPj[$pj->nip]['items'][] = [
                'kegiatan' => $kegiatan,
                'belum_isi_tanggal' => array_values(array_unique($belumIsiTanggal)),
                'belum_laporan' => array_values(array_unique($belumLaporan)),
                'belum_kumpul' => array_values(array_unique($belumKumpul)),
            ];
        }

        return collect($groupedByPj);
    }
}
