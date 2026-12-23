<?php

namespace Tests\Feature;

use App\Models\AlokasiHonor;
use App\Models\Honor;
use App\Models\KegiatanManmit;
use App\Models\Mitra;
use App\Models\Sipancong\AturanJenisBelanja;
use App\Services\Keuangan\KakDanAnalisisService;
use App\Services\Keuangan\PerincianDanDprService;
use App\Services\Keuangan\SkKpaHonorService;
use App\Services\Sipancong\GdriveChecklistService;
use Database\Seeders\AturanJenisBelanjaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Phase014AturanAndCoreArtifactsTest extends TestCase
{
    use RefreshDatabase;

    public function test_aturan_jenis_belanja_seeder_is_idempotent_and_enforces_guardrails(): void
    {
        $this->seed(AturanJenisBelanjaSeeder::class);
        $this->seed(AturanJenisBelanjaSeeder::class);

        $this->assertSame(16, AturanJenisBelanja::count());

        $translok = AturanJenisBelanja::where('kode', '2_TRANSLOK')->firstOrFail();
        $this->assertSame(AturanJenisBelanja::BLOK_DILARANG, $translok->blok_presensi);

        $jln = AturanJenisBelanja::where('kode', '3B_JLN_LUAR_KOTA')->firstOrFail();
        $this->assertSame(AturanJenisBelanja::BLOK_WAJIB, $jln->blok_presensi);

        $persediaan = AturanJenisBelanja::where('kode', '8A_PERSEDIAAN')->firstOrFail();
        $this->assertStringContainsString('521811', (string) $persediaan->banner_warning_sakti);
        $this->assertStringContainsString('117911', (string) $persediaan->banner_warning_sakti);

        $this->assertStringContainsString('Nota', AturanJenisBelanja::pbjRequirementForNominal(5_000_000));
        $this->assertStringContainsString('Kuitansi', AturanJenisBelanja::pbjRequirementForNominal(25_000_000));
        $this->assertStringContainsString('SPK', AturanJenisBelanja::pbjRequirementForNominal(75_000_000));
        $this->assertStringContainsString('Kontrak', AturanJenisBelanja::pbjRequirementForNominal(250_000_000));
    }

    public function test_kak_induk_generated_once_and_reused_without_repeated_ai_calls(): void
    {
        config()->set('services.ai.base_url', 'https://ai.test/v1');
        config()->set('services.ai.api_key', 'test-key');

        Http::fake([
            'https://ai.test/v1/chat/completions' => Http::response([
                'choices' => [[
                    'message' => [
                        'content' => json_encode([
                            'latar_belakang' => 'Latar belakang AI unik',
                            'maksud_tujuan' => 'Tujuan AI',
                            'sasaran' => 'Sasaran AI',
                            'ruang_lingkup' => 'Ruang lingkup AI',
                            'keluaran' => 'Keluaran AI',
                            'jadwal_pelaksanaan' => 'Jan-Des 2026',
                        ]),
                    ],
                ]],
            ], 200),
        ]);

        $manmit = KegiatanManmit::create([
            'id' => 'IMK26-KAK',
            'nama' => '(IMK26-KAK) Survei IMK',
            'jenis_kegiatan' => 'SURVEI',
            'frekuensi_kegiatan' => 'TAHUNAN',
            'tgl_mulai_pelaksanaan' => '2026-01-01',
            'tgl_akhir_pelaksanaan' => '2026-12-31',
        ]);

        $svc = app(KakDanAnalisisService::class);
        $first = $svc->ensureKakInduk($manmit);
        $second = $svc->ensureKakInduk($manmit->fresh());

        $this->assertTrue($first['sumber_ai']);
        $this->assertSame('Latar belakang AI unik', $second['latar_belakang']);
        Http::assertSentCount(1);
    }

    public function test_sk_kpa_diktum_consistency_bbm_ratio_lumpsum_and_gdrive_validation(): void
    {
        $manmit = KegiatanManmit::create([
            'id' => 'IMK26-SK',
            'nama' => '(IMK26-SK) Survei IMK',
            'jenis_kegiatan' => 'SURVEI',
            'frekuensi_kegiatan' => 'TAHUNAN',
        ]);
        $honor = Honor::create([
            'kegiatan_manmit_id' => $manmit->id,
            'jabatan' => 'PML',
            'jenis_honor' => 'PENDATAAN',
            'satuan_honor' => 'Dokumen',
            'harga_per_satuan' => 60000,
            'tanggal_akhir_kegiatan' => '2026-10-31',
        ]);
        $mitra = Mitra::create(['id_sobat' => '6104002', 'nama_1' => 'Mitra Dua', 'nik' => '1234567890123457', 'email' => 'm2@example.test']);
        AlokasiHonor::create(['honor_id' => $honor->id, 'mitra_id' => $mitra->id, 'target_per_satuan_honor' => 5, 'total_honor' => 300000]);

        $sk = app(SkKpaHonorService::class)->buildPayload($honor, 'B-99/61040/2026', 'kedua');
        $this->assertSame('KEDUA', $sk['diktum_lampiran']);
        $this->assertCount(1, $sk['lampiran']);

        $this->assertSame(129500.0, PerincianDanDprService::hitungBbmRasio10(100, 12950));
        $this->assertSame(300000.0, PerincianDanDprService::hitungPenginapanLumpsum30(500000, 2));

        $this->assertTrue(GdriveChecklistService::isValidGoogleDriveUrl('https://drive.google.com/drive/folders/abc123'));
        $this->assertFalse(GdriveChecklistService::isValidGoogleDriveUrl('https://example.com/folder'));
        $this->assertFalse(GdriveChecklistService::isValidGoogleDriveUrl('not-a-url'));
    }
}
