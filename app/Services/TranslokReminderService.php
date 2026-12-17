<?php

namespace App\Services;

use App\Models\AlokasiTranslok;
use App\Models\JadwalTranslok;
use App\Supports\TanggalMerah;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class TranslokReminderService
{
    /**
     * Cek apakah tanggal termasuk hari kerja (bukan Sabtu/Minggu dan bukan libur nasional).
     */
    public function isWorkday(?Carbon $date = null): bool
    {
        $target = $date ?? now();

        return ! TanggalMerah::isLibur($target);
    }

    /**
     * Fase 1: Pegawai pada kegiatan ber-translok yang belum melengkapi seluruh kuota tanggalnya.
     *
     * @return Collection<int, array{alokasi: AlokasiTranslok, terisi: int, sisa: int}>
     */
    public function findIncompleteAllocations(): Collection
    {
        $alokasis = AlokasiTranslok::query()
            ->with(['kegiatan', 'pegawai'])
            ->withCount('jadwalTransloks')
            ->where('jenis_petugas', AlokasiTranslok::JENIS_PEGAWAI)
            ->whereHas('kegiatan', fn ($q) => $q->where('has_translok', true))
            ->get();

        $results = collect();

        foreach ($alokasis as $alokasi) {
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
     * Fase 2: Jadwal translok yang belum dikumpulkan dan sudah melewati H+7 sejak tanggal translok pertama pada alokasi tsb.
     *
     * @return Collection<int, array{jadwal: JadwalTranslok, hari_sejak_pertama: int, tanggal_pertama: string}>
     */
    public function findUncollectedSchedules(?Carbon $asOf = null): Collection
    {
        $now = ($asOf ?? now())->copy()->startOfDay();

        $firstDatesByAlokasi = JadwalTranslok::query()
            ->selectRaw('alokasi_translok_id, MIN(tanggal) as first_date')
            ->groupBy('alokasi_translok_id')
            ->pluck('first_date', 'alokasi_translok_id');

        $uncollected = JadwalTranslok::query()
            ->with(['alokasiTranslok.pegawai', 'alokasiTranslok.mitra', 'kegiatan', 'penugasan.suratTugas'])
            ->where('sudah_dikumpulkan', false)
            ->orderBy('tanggal', 'asc')
            ->get();

        $results = collect();

        foreach ($uncollected as $jadwal) {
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
