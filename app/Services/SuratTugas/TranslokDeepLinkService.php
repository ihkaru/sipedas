<?php

namespace App\Services\SuratTugas;

use App\Models\AlokasiTranslok;
use App\Models\JadwalTranslok;
use App\Models\Penugasan;
use App\Supports\Constants;
use App\Supports\TanggalMerah;
use Illuminate\Support\Carbon;

class TranslokDeepLinkService
{
    public static function baseAppUrl(): string
    {
        $pwaUrl = rtrim((string) config('pwa.url', ''), '/');
        if ((bool) config('pwa.enabled', false) && $pwaUrl !== '') {
            return $pwaUrl;
        }

        return rtrim((string) config('app.url', ''), '/');
    }

    public static function isPwaActive(): bool
    {
        return (bool) config('pwa.enabled', false) && rtrim((string) config('pwa.url', ''), '/') !== '';
    }

    public static function alokasiUrl(AlokasiTranslok $alokasi): string
    {
        if (self::isPwaActive()) {
            return self::baseAppUrl()."/alokasi-translok/{$alokasi->id}";
        }

        return url('/a/jadwal-transloks');
    }

    public static function jadwalUrl(JadwalTranslok $jadwal): string
    {
        if (self::isPwaActive()) {
            return self::baseAppUrl()."/jadwal-translok/{$jadwal->id}";
        }

        return url('/a/jadwal-transloks');
    }

    public static function laporanUrl(Penugasan $penugasan): string
    {
        if (self::isPwaActive()) {
            return self::baseAppUrl()."/penugasan/{$penugasan->id}/laporan";
        }

        return url("/a/laporan-perjadin/{$penugasan->id}");
    }

    public static function photoUploadUrl(Penugasan $penugasan): string
    {
        if (self::isPwaActive()) {
            return self::baseAppUrl()."/penugasan/{$penugasan->id}/laporan?tab=foto";
        }

        return url("/a/laporan-perjadin/{$penugasan->id}");
    }

    public static function cetakStUrl(Penugasan $penugasan): string
    {
        $rawCount = $penugasan->getAttribute('satu_grup_pengajuan_count');
        if ($rawCount !== null) {
            $isBersama = (int) $rawCount > 1;
        } else {
            $isBersama = $penugasan->isSuratTugasBersama() === true;
            if (! $isBersama && ! empty($penugasan->grup_id)) {
                $isBersama = $penugasan->satuGrupPengajuan()->count() > 1;
            }
        }

        return $isBersama
            ? url("/cetak/penugasan-bersama/{$penugasan->id}")
            : url("/cetak/penugasan/{$penugasan->id}");
    }

    public static function sptjmUrl(Penugasan $penugasan): string
    {
        return url("/cetak/laporan-perjadin/{$penugasan->id}/sptjm?format=pdf");
    }

    public static function dispensasiUrl(): string
    {
        if (self::isPwaActive()) {
            return self::baseAppUrl().'/dispensasi';
        }

        return url('/a/laporan-perjadin');
    }

    public static function requiresVisum(?string $jenisSuratTugas, ?bool $hasTranslok = null): bool
    {
        return $jenisSuratTugas !== Constants::NON_SPPD || $hasTranslok === true;
    }

    public static function requiresSpd(?string $jenisSuratTugas): bool
    {
        return $jenisSuratTugas !== Constants::NON_SPPD;
    }

    public static function isOfficeWorkday(Carbon $date): bool
    {
        return ! $date->isWeekend() && ! TanggalMerah::isLibur($date);
    }

    public static function previousWorkday(Carbon $date, int $maxSteps = 30): Carbon
    {
        $cursor = $date->copy()->startOfDay()->subDay();
        $steps = 0;

        while ($steps < $maxSteps && ! self::isOfficeWorkday($cursor)) {
            $cursor->subDay();
            $steps++;
        }

        return $cursor;
    }

    public static function nextWorkday(Carbon $date, int $maxSteps = 30): Carbon
    {
        $cursor = $date->copy()->startOfDay()->addDay();
        $steps = 0;

        while ($steps < $maxSteps && ! self::isOfficeWorkday($cursor)) {
            $cursor->addDay();
            $steps++;
        }

        return $cursor;
    }
}
