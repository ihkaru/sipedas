<?php

namespace App\Services;

use App\Models\AlokasiTranslok;
use App\Models\JadwalTranslok;
use App\Supports\TanggalMerah;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class TranslokReminderService
{
    public const DEFAULT_COOLDOWN_DAYS = 3;

    /**
     * Cek apakah tanggal termasuk hari kerja (bukan Sabtu/Minggu dan bukan libur nasional).
     */
    public function isWorkday(?Carbon $date = null): bool
    {
        $target = $date ?? now();

        return ! TanggalMerah::isLibur($target);
    }

    /**
     * Fase 1: Pegawai pada kegiatan aktif ber-translok yang belum melengkapi seluruh kuota tanggalnya.
     *
     * @return Collection<int, array{alokasi: AlokasiTranslok, terisi: int, sisa: int}>
     */
    public function findIncompleteAllocations(?Carbon $asOf = null, int $cooldownDays = self::DEFAULT_COOLDOWN_DAYS): Collection
    {
        $ref = $asOf ?? now();
        $today = $ref->toDateString();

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
            if ($cooldownDays > 0
                && $alokasi->last_incomplete_reminded_at !== null
                && $alokasi->last_incomplete_reminded_at->gt($ref->copy()->subDays($cooldownDays))
            ) {
                continue;
            }

            /** @var int $terisi */
            $terisi = (int) ($alokasi->jadwal_transloks_count ?? 0);
            if ($terisi < $alokasi->kuota_translok) {
                $results->push([
                    'alokasi' => $alokasi,
                    'terisi' => $terisi,
                    'sisa' => $alokasi->kuota_translok - $terisi,
                ]);
            }
        }

        return $results;
    }

    /**
     * Fase 2: Jadwal translok yang sudah lewat/jatuh tempo (bukan masa depan), belum dikumpulkan,
     * dan sudah melewati H+7 sejak tanggal translok pertama pada alokasi tsb.
     *
     * @return Collection<int, array{jadwal: JadwalTranslok, hari_sejak_pertama: int, tanggal_pertama: string}>
     */
    public function findUncollectedSchedules(?Carbon $asOf = null, int $cooldownDays = self::DEFAULT_COOLDOWN_DAYS): Collection
    {
        $ref = $asOf ?? now();
        $now = $ref->copy()->startOfDay();
        $today = $now->toDateString();

        $firstDatesByAlokasi = JadwalTranslok::applyActiveFilter(JadwalTranslok::query())
            ->selectRaw('alokasi_translok_id, MIN(tanggal) as first_date')
            ->groupBy('alokasi_translok_id')
            ->pluck('first_date', 'alokasi_translok_id');

        $uncollected = JadwalTranslok::applyActiveFilter(
            JadwalTranslok::query()
                ->with(['alokasiTranslok.pegawai', 'alokasiTranslok.mitra', 'kegiatan', 'penugasan.suratTugas'])
                ->where('sudah_dikumpulkan', false)
                ->whereDate('tanggal', '<=', $today)
                ->orderBy('tanggal', 'asc')
        )->get();

        $results = collect();

        foreach ($uncollected as $jadwal) {
            if ($cooldownDays > 0
                && $jadwal->last_uncollected_reminded_at !== null
                && $jadwal->last_uncollected_reminded_at->gt($ref->copy()->subDays($cooldownDays))
            ) {
                continue;
            }

            $firstDateStr = $firstDatesByAlokasi->get($jadwal->alokasi_translok_id);
            if (! $firstDateStr) {
                continue;
            }

            $firstDate = Carbon::parse((string) $firstDateStr)->startOfDay();
            $daysSinceFirst = (int) $firstDate->diffInDays($now, false);

            if ($daysSinceFirst >= 7) {
                $results->push([
                    'jadwal' => $jadwal,
                    'hari_sejak_pertama' => $daysSinceFirst,
                    'tanggal_pertama' => $firstDate->toDateString(),
                ]);
            }
        }

        return $results;
    }
}
