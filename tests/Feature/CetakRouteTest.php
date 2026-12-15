<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class CetakRouteTest extends TestCase
{
    public function test_cetak_bast_route_is_defined(): void
    {
        $this->assertTrue(Route::has('cetak.bast'), 'Route [cetak.bast] must be registered in routes/web.php');

        $url = route('cetak.bast', [
            'tahun' => 2026,
            'bulan' => 10,
            'id_kegiatan_manmit' => 'SPUNP26-TW-TW3-triwulan-3',
        ]);

        $this->assertStringContainsString('/cetak/bast', $url);
        $this->assertStringContainsString('tahun=2026', $url);
        $this->assertStringContainsString('bulan=10', $url);
        $this->assertStringContainsString('id_kegiatan_manmit=SPUNP26-TW-TW3-triwulan-3', $url);
    }

    public function test_cetak_kontrak_route_is_defined(): void
    {
        $this->assertTrue(Route::has('cetak.kontrak'), 'Route [cetak.kontrak] must be registered in routes/web.php');

        $url = route('cetak.kontrak', [
            'tahun' => 2026,
            'bulan' => 10,
        ]);

        $this->assertStringContainsString('/cetak/kontrak', $url);
    }

    public function test_cetak_lampiran_kontrak_route_is_defined(): void
    {
        $this->assertTrue(Route::has('cetak.kontrak.lampiran'), 'Route [cetak.kontrak.lampiran] must be registered in routes/web.php');

        $url = route('cetak.kontrak.lampiran', [
            'tahun' => 2026,
            'bulan' => 10,
            'jenis_kegiatan' => 'SURVEI',
        ]);

        $this->assertStringContainsString('/cetak/kontrak/lampiran', $url);
        $this->assertStringContainsString('tahun=2026', $url);
        $this->assertStringContainsString('bulan=10', $url);
        $this->assertStringContainsString('jenis_kegiatan=SURVEI', $url);
    }

    public function test_cetak_laporan_perjadin_route_is_defined(): void
    {
        $this->assertTrue(Route::has('cetak.laporan-perjadin'), 'Route [cetak.laporan-perjadin] must be registered in routes/web.php');

        $url = route('cetak.laporan-perjadin', [
            'penugasan_id' => 6695,
        ]);

        $this->assertStringContainsString('/cetak/laporan-perjadin/6695', $url);
    }
}
