<?php

namespace App\Services\Keuangan;

/**
 * Konversi angka Rupiah ke teks terbilang Bahasa Indonesia.
 */
final class TerbilangHelper
{
    private const SATUAN = [
        '',
        'satu',
        'dua',
        'tiga',
        'empat',
        'lima',
        'enam',
        'tujuh',
        'delapan',
        'sembilan',
        'sepuluh',
        'sebelas',
    ];

    public static function rupiah(int|float $angka): string
    {
        $n = (int) round(abs($angka));
        if ($n === 0) {
            return 'Nol rupiah';
        }

        $prefix = $angka < 0 ? 'Minus ' : '';
        $words = trim((string) preg_replace('/\s+/', ' ', self::convert($n)));

        return ucfirst($prefix.$words).' rupiah';
    }

    private static function convert(int $n): string
    {
        return match (true) {
            $n < 12 => self::SATUAN[$n],
            $n < 20 => self::convert($n - 10).' belas',
            $n < 100 => self::convert(intdiv($n, 10)).' puluh '.self::convert($n % 10),
            $n < 200 => 'seratus '.self::convert($n - 100),
            $n < 1000 => self::convert(intdiv($n, 100)).' ratus '.self::convert($n % 100),
            $n < 2000 => 'seribu '.self::convert($n - 1000),
            $n < 1_000_000 => self::convert(intdiv($n, 1000)).' ribu '.self::convert($n % 1000),
            $n < 1_000_000_000 => self::convert(intdiv($n, 1_000_000)).' juta '.self::convert($n % 1_000_000),
            $n < 1_000_000_000_000 => self::convert(intdiv($n, 1_000_000_000)).' miliar '.self::convert($n % 1_000_000_000),
            default => self::convert(intdiv($n, 1_000_000_000_000)).' triliun '.self::convert($n % 1_000_000_000_000),
        };
    }
}
