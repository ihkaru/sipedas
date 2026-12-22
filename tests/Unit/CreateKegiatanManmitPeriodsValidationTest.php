<?php

namespace Tests\Unit;

use App\Filament\Resources\KegiatanManmitResource\Pages\CreateKegiatanManmit;
use App\Models\KegiatanManmit;
use App\Supports\Constants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use ReflectionMethod;
use Tests\TestCase;

class CreateKegiatanManmitPeriodsValidationTest extends TestCase
{
    use RefreshDatabase;

    private function callHandleRecordCreation(array $data)
    {
        $page = new CreateKegiatanManmit();
        $method = new ReflectionMethod($page, 'handleRecordCreation');
        $method->setAccessible(true);

        return $method->invoke($page, $data);
    }

    public function test_recurring_frequency_with_empty_periods_throws_validation_exception(): void
    {
        $this->expectException(ValidationException::class);

        try {
            $this->callHandleRecordCreation([
                'nama' => '(UBINAN26) SURVEI PERTANIAN TANAMAN PANGAN DESEMBER 2026',
                'jenis_kegiatan' => Constants::SURVEI,
                'frekuensi_kegiatan' => Constants::FREKUENSI_SUBROUND,
                'periods' => [],
                'tgl_mulai_pelaksanaan' => null,
                'tgl_akhir_pelaksanaan' => null,
            ]);
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('data.periods', $e->errors());
            $this->assertDatabaseCount('kegiatan_manmits', 0);
            throw $e;
        }
    }

    public function test_recurring_frequency_with_period_creates_and_returns_saved_model(): void
    {
        $record = $this->callHandleRecordCreation([
            'nama' => '(UBINAN26) SURVEI PERTANIAN TANAMAN PANGAN DESEMBER 2026',
            'jenis_kegiatan' => Constants::SURVEI,
            'frekuensi_kegiatan' => Constants::FREKUENSI_SUBROUND,
            'periods' => [
                [
                    'period_key' => 'SR3',
                    'period_name' => 'Subround 3',
                    'tgl_mulai' => '2026-09-01',
                    'tgl_akhir' => '2026-12-31',
                ],
            ],
        ]);

        $this->assertInstanceOf(KegiatanManmit::class, $record);
        $this->assertTrue($record->exists);
        $this->assertSame('UBINAN26-SR3-subround-3', $record->getKey());
        $this->assertDatabaseHas('kegiatan_manmits', [
            'id' => 'UBINAN26-SR3-subround-3',
            'frekuensi_kegiatan' => Constants::FREKUENSI_SUBROUND,
        ]);
    }

    public function test_single_occurrence_frequency_creates_without_periods(): void
    {
        $record = $this->callHandleRecordCreation([
            'nama' => '(SKB26) Survei Perkebunan Tahunan 2026',
            'jenis_kegiatan' => Constants::SURVEI,
            'frekuensi_kegiatan' => Constants::FREKUENSI_TAHUNAN,
            'periods' => [],
            'tgl_mulai_pelaksanaan' => '2026-01-01',
            'tgl_akhir_pelaksanaan' => '2026-12-31',
        ]);

        $this->assertInstanceOf(KegiatanManmit::class, $record);
        $this->assertTrue($record->exists);
        $this->assertSame('SKB26', $record->getKey());
        $this->assertDatabaseHas('kegiatan_manmits', [
            'id' => 'SKB26',
            'frekuensi_kegiatan' => Constants::FREKUENSI_TAHUNAN,
        ]);
    }
}
