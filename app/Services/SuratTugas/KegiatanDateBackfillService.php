<?php

namespace App\Services\SuratTugas;

use Illuminate\Support\Carbon;

class KegiatanDateBackfillService
{
    /** @var array<string, int> */
    private const MONTH_MAP = [
        'januari' => 1, 'january' => 1, 'jan' => 1,
        'februari' => 2, 'february' => 2, 'pebruari' => 2, 'feb' => 2,
        'maret' => 3, 'march' => 3, 'mar' => 3,
        'april' => 4, 'apr' => 4,
        'mei' => 5, 'may' => 5,
        'juni' => 6, 'june' => 6, 'jun' => 6,
        'juli' => 7, 'july' => 7, 'jul' => 7,
        'agustus' => 8, 'august' => 8, 'agust' => 8, 'agu' => 8, 'agt' => 8, 'aug' => 8,
        'september' => 9, 'sept' => 9, 'sep' => 9,
        'oktober' => 10, 'october' => 10, 'okt' => 10, 'oct' => 10,
        'november' => 11, 'nopember' => 11, 'nov' => 11,
        'desember' => 12, 'december' => 12, 'des' => 12, 'dec' => 12,
    ];

    /**
     * Prediksi rentang tanggal kegiatan secara deterministik sesuai urutan prioritas:
     * 1. Bulan (atau rentang bulan) + Tahun di nama kegiatan -> tgl 1 s.d. akhir bulan.
     * 2. Tahun (20xx) saja di nama kegiatan -> 1 Jan s.d. 31 Des tahun tsb.
     * 3. MIN(tgl_mulai_tugas) s.d. MAX(tgl_akhir_tugas) dari ST yang memakai kegiatan tsb.
     * 4. Fallback terakhir: tahun created_at -> 1 Jan s.d. 31 Des tahun tsb.
     *
     * @return array{start: string, end: string, source: string}
     */
    public function predictRange(
        string $nama,
        ?string $stMinDate = null,
        ?string $stMaxDate = null,
        ?string $createdAt = null,
    ): array {
        $normalized = strtolower(trim($nama));

        $monthPattern = implode('|', array_keys(self::MONTH_MAP));

        // 1a. Rentang bulan + tahun (contoh: "Agustus - Oktober 2025", "Mei s.d. Juni 2026")
        if (preg_match('/\b('.$monthPattern.')\b\s*(?:-|–|—|s\.?d\.?|sd|sampai|hingga|to)\s*\b('.$monthPattern.')\b[^0-9]{0,6}\b(20\d{2})\b/iu', $normalized, $m)) {
            $m1 = self::MONTH_MAP[strtolower($m[1])];
            $m2 = self::MONTH_MAP[strtolower($m[2])];
            $year = (int) $m[3];
            $start = Carbon::create($year, $m1, 1)->startOfMonth();
            $end = ($m2 >= $m1)
                ? Carbon::create($year, $m2, 1)->endOfMonth()
                : Carbon::create($year, $m1, 1)->endOfMonth();

            return ['start' => $start->toDateString(), 'end' => $end->toDateString(), 'source' => 'month_range_year'];
        }

        // 1b. Satu bulan + tahun (contoh: "Susenas Maret 2025", "SAKERNAS Feb 2026")
        if (preg_match('/\b('.$monthPattern.')\b[^0-9]{0,6}\b(20\d{2})\b/iu', $normalized, $m)) {
            $month = self::MONTH_MAP[strtolower($m[1])];
            $year = (int) $m[2];
            $start = Carbon::create($year, $month, 1)->startOfMonth();
            $end = $start->copy()->endOfMonth();

            return ['start' => $start->toDateString(), 'end' => $end->toDateString(), 'source' => 'month_year'];
        }

        // 2. Tahun saja (contoh: "Sensus Ekonomi 2026", "VHTS2025" dengan batas non-digit)
        if (preg_match('/(?<!\d)(20\d{2})(?!\d)/', $normalized, $m)) {
            $year = (int) $m[1];
            if ($year >= 2020 && $year <= 2035) {
                return [
                    'start' => sprintf('%04d-01-01', $year),
                    'end' => sprintf('%04d-12-31', $year),
                    'source' => 'year_only',
                ];
            }
        }

        // 3. MIN/MAX dari Surat Tugas (penugasans)
        if ($stMinDate || $stMaxDate) {
            $start = $this->parseDate($stMinDate ?? $stMaxDate);
            $end = $this->parseDate($stMaxDate ?? $stMinDate);
            if ($start && $end) {
                if ($end->lt($start)) {
                    [$start, $end] = [$end, $start];
                }

                return [
                    'start' => $start->toDateString(),
                    'end' => $end->toDateString(),
                    'source' => 'st_min_max',
                ];
            }
        }

        // 4. Fallback terakhir: tahun created_at
        $fallbackYear = $this->parseDate($createdAt)?->year ?? (int) now()->year;

        return [
            'start' => sprintf('%04d-01-01', $fallbackYear),
            'end' => sprintf('%04d-12-31', $fallbackYear),
            'source' => 'created_at_year',
        ];
    }

    /**
     * Tentukan nilai akhir tanpa menimpa sisi tanggal yang sudah terisi.
     *
     * @return array{tgl_awal_perjadin: string, tgl_akhir_perjadin: string, source: string}
     */
    public function resolveForRecord(
        string $nama,
        ?string $existingStart,
        ?string $existingEnd,
        ?string $stMinDate,
        ?string $stMaxDate,
        ?string $createdAt,
    ): array {
        $pred = $this->predictRange($nama, $stMinDate, $stMaxDate, $createdAt);

        $finalStart = $existingStart ?: $pred['start'];
        $finalEnd = $existingEnd ?: $pred['end'];

        $s = $this->parseDate($finalStart);
        $e = $this->parseDate($finalEnd);
        if ($s && $e && $e->lt($s)) {
            $finalEnd = $existingEnd ? $finalEnd : $finalStart;
            $finalStart = $existingStart ? $finalStart : $finalEnd;
        }

        return [
            'tgl_awal_perjadin' => $finalStart,
            'tgl_akhir_perjadin' => $finalEnd,
            'source' => $pred['source'],
        ];
    }

    private function parseDate(?string $value): ?Carbon
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }
}
