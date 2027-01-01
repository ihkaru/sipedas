<?php

namespace App\Services\Keuangan;

use Carbon\Carbon;
use DateTimeInterface;

/**
 * Formatter tanggal resmi Bahasa Indonesia (tanpa timestamp "00:00:00")
 * untuk prompt AI, tampilan UI, dan seluruh PDF Keuangan.
 */
final class TanggalIndonesiaHelper
{
    /** @var array<int, string> */
    private const BULAN = [
        1 => 'Januari',
        2 => 'Februari',
        3 => 'Maret',
        4 => 'April',
        5 => 'Mei',
        6 => 'Juni',
        7 => 'Juli',
        8 => 'Agustus',
        9 => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember',
    ];

    /**
     * Format tanggal menjadi "1 Januari 2026".
     */
    public static function format(mixed $value, string $fallback = '-'): string
    {
        $carbon = self::parse($value);
        if ($carbon === null) {
            return $fallback;
        }

        $bulan = self::BULAN[$carbon->month] ?? $carbon->format('F');

        return "{$carbon->day} {$bulan} {$carbon->year}";
    }

    /**
     * Format rentang tanggal menjadi "1 Januari 2026 s.d. 31 Desember 2026".
     */
    public static function range(mixed $start, mixed $end, string $fallback = '-'): string
    {
        $cStart = self::parse($start);
        $cEnd = self::parse($end);

        if ($cStart === null && $cEnd === null) {
            return $fallback;
        }
        if ($cEnd === null) {
            return self::format($cStart);
        }
        if ($cStart === null) {
            return self::format($cEnd);
        }
        if ($cStart->isSameDay($cEnd)) {
            return self::format($cStart);
        }

        return self::format($cStart).' s.d. '.self::format($cEnd);
    }

    /**
     * Format ISO date murni "YYYY-MM-DD" untuk query DB / lookup PPK.
     */
    public static function isoDate(mixed $value, ?string $fallback = null): ?string
    {
        $carbon = self::parse($value);

        return $carbon !== null ? $carbon->toDateString() : $fallback;
    }

    private static function parse(mixed $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof DateTimeInterface) {
            return Carbon::instance($value);
        }

        $str = trim((string) $value);
        if ($str === '' || $str === '-') {
            return null;
        }

        try {
            return Carbon::parse($str);
        } catch (\Throwable) {
            return null;
        }
    }
}
