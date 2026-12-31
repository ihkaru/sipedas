<?php

namespace Tests\Unit;

use App\Services\FieldPhotoService;
use Illuminate\Support\Carbon;
use ReflectionMethod;
use Tests\TestCase;

class FieldPhotoTimezoneTest extends TestCase
{
    public function test_parses_utc_iso_timestamp_into_app_timezone_wib(): void
    {
        config(['app.timezone' => 'Asia/Jakarta']);

        $service = app(FieldPhotoService::class);
        $parse = new ReflectionMethod($service, 'parseToAppTimezone');
        $format = new ReflectionMethod($service, 'formatIsoInAppTimezone');

        /** @var Carbon $parsed */
        $parsed = $parse->invoke($service, '2026-12-30T05:44:30.000Z');
        $this->assertSame('Asia/Jakarta', $parsed->timezoneName);
        $this->assertSame('2026-12-30 12:44:30', $parsed->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-30T12:44:30+07:00', $format->invoke($service, $parsed));
    }

    public function test_keeps_naive_timestamp_anchored_in_app_timezone_wib(): void
    {
        config(['app.timezone' => 'Asia/Jakarta']);

        $service = app(FieldPhotoService::class);
        $parse = new ReflectionMethod($service, 'parseToAppTimezone');

        /** @var Carbon $parsed */
        $parsed = $parse->invoke($service, '2026-12-30 12:44:30');
        $this->assertSame('Asia/Jakarta', $parsed->timezoneName);
        $this->assertSame('2026-12-30 12:44:30', $parsed->format('Y-m-d H:i:s'));
    }

    public function test_converts_midnight_rollover_from_utc_to_next_day_wib(): void
    {
        config(['app.timezone' => 'Asia/Jakarta']);

        $service = app(FieldPhotoService::class);
        $parse = new ReflectionMethod($service, 'parseToAppTimezone');

        /** @var Carbon $parsed */
        $parsed = $parse->invoke($service, '2026-12-31T18:15:00.000Z');
        $this->assertSame('2027-01-01 01:15:00', $parsed->format('Y-m-d H:i:s'));
    }
}
