<?php

namespace Tests\Unit;

use App\Services\SuratTugas\KegiatanDateBackfillService;
use PHPUnit\Framework\TestCase;

class KegiatanDateBackfillServiceTest extends TestCase
{
    public function test_predicts_month_and_year_full_month_range(): void
    {
        $svc = new KegiatanDateBackfillService();

        $res = $svc->predictRange('Pendataan Susenas Maret 2025');
        $this->assertSame('2025-03-01', $res['start']);
        $this->assertSame('2025-03-31', $res['end']);
        $this->assertSame('month_year', $res['source']);

        $leap = $svc->predictRange('Pelatihan Petugas Februari 2024');
        $this->assertSame('2024-02-01', $leap['start']);
        $this->assertSame('2024-02-29', $leap['end']);

        // Hindari false-positive singkatan survei BPS "SEP 2024" (Survei Ekonomi Pertanian)
        $sep = $svc->predictRange('Pendataan Survei Ekonomi Pertanian (SEP 2024)');
        $this->assertSame('2024-01-01', $sep['start']);
        $this->assertSame('2024-12-31', $sep['end']);
        $this->assertSame('year_only', $sep['source']);
    }

    public function test_predicts_month_range_with_year(): void
    {
        $svc = new KegiatanDateBackfillService();
        $res = $svc->predictRange('Supervisi Agustus - Oktober 2025');
        $this->assertSame('2025-08-01', $res['start']);
        $this->assertSame('2025-10-31', $res['end']);
        $this->assertSame('month_range_year', $res['source']);
    }

    public function test_predicts_year_only_full_year_range(): void
    {
        $svc = new KegiatanDateBackfillService();
        $res = $svc->predictRange('Sensus Ekonomi 2026');
        $this->assertSame('2026-01-01', $res['start']);
        $this->assertSame('2026-12-31', $res['end']);
        $this->assertSame('year_only', $res['source']);

        $embedded = $svc->predictRange('Pendataan VHTS2025 Gelombang 1');
        $this->assertSame('2025-01-01', $embedded['start']);
        $this->assertSame('2025-12-31', $embedded['end']);
    }

    public function test_falls_back_to_st_min_max_then_created_at_year(): void
    {
        $svc = new KegiatanDateBackfillService();

        $fromSt = $svc->predictRange('Rapat Koordinasi Internal', '2026-04-12', '2026-04-19', '2026-04-01 08:00:00');
        $this->assertSame('2026-04-12', $fromSt['start']);
        $this->assertSame('2026-04-19', $fromSt['end']);
        $this->assertSame('st_min_max', $fromSt['source']);

        $fromCreated = $svc->predictRange('Rapat Koordinasi Internal', null, null, '2025-09-10 08:00:00');
        $this->assertSame('2025-01-01', $fromCreated['start']);
        $this->assertSame('2025-12-31', $fromCreated['end']);
        $this->assertSame('created_at_year', $fromCreated['source']);
    }

    public function test_resolve_for_record_preserves_existing_non_null_side(): void
    {
        $svc = new KegiatanDateBackfillService();
        $res = $svc->resolveForRecord('Survei Mei 2026', '2026-05-10', null, null, null, '2026-05-01');
        $this->assertSame('2026-05-10', $res['tgl_awal_perjadin']);
        $this->assertSame('2026-05-31', $res['tgl_akhir_perjadin']);
    }
}
