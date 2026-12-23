<?php

namespace Tests\Feature;

use App\Models\Kegiatan;
use App\Models\Pegawai;
use App\Models\Penugasan;
use App\Models\Sipancong\Pengajuan;
use App\Services\AI\PreFlightSpjAuditorService;
use App\Services\AI\VisumSoftVerifierService;
use App\Services\SuratTugas\TranslokDeepLinkService;
use App\Supports\Constants;
use Database\Seeders\AturanJenisBelanjaSeeder;
use Database\Seeders\PembayaranSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Phase016GeotagAndSoftGuardrailsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PembayaranSeeder::class);
        $this->seed(AturanJenisBelanjaSeeder::class);
    }

    public function test_geotag_policy_requires_four_points_only_for_spd_jln(): void
    {
        $translok = TranslokDeepLinkService::geotagPolicy(Constants::NON_SPPD);
        $this->assertSame('STANDARD_1_POINT', $translok['code']);
        $this->assertSame(1, $translok['min_points']);

        $jln = TranslokDeepLinkService::geotagPolicy(Constants::PERJALANAN_DINAS_LUAR_KOTA);
        $this->assertSame('SPD_4_POINTS', $jln['code']);
        $this->assertSame(4, $jln['min_points']);
        $this->assertSame(['berangkat', 'tiba', 'kegiatan', 'kembali'], $jln['labels']);
    }

    public function test_visum_soft_verifier_never_blocks_even_on_missing_fields_or_http_failure(): void
    {
        config()->set('services.ai.base_url', 'https://ai.test/v1');
        config()->set('services.ai.api_key', 'test-key');

        Http::fakeSequence()
            ->push([
                'choices' => [[
                    'message' => [
                        'content' => json_encode([
                            'has_signature' => true,
                            'has_stamp' => true,
                            'has_official_title' => true,
                            'has_respondent_name' => false,
                            'warnings' => [],
                        ]),
                    ],
                ]],
            ], 200)
            ->push('Server Error', 500);

        $svc = app(VisumSoftVerifierService::class);

        $first = $svc->inspectImageBytes('fake-jpeg-bytes');
        $this->assertTrue($first['checked']);
        $this->assertFalse($first['blocking']);
        $this->assertFalse($first['has_respondent_name']);
        $this->assertNotEmpty($first['warnings']);

        $second = $svc->inspectImageBytes('fake-jpeg-bytes');
        $this->assertFalse($second['checked']);
        $this->assertFalse($second['blocking']);
        $this->assertNotEmpty($second['warnings']);
    }

    public function test_preflight_spj_auditor_flags_date_mismatch_and_sakti_banner_as_soft_warning(): void
    {
        $keg = Kegiatan::create(['id' => 'keg-audit', 'nama' => 'Audit Kegiatan']);
        $peg = Pegawai::create([
            'nip' => '199301012020121001',
            'nip9' => '199301001',
            'nama' => 'Cici',
            'panggilan' => 'Cici',
            'golongan' => 'III/a',
            'pangkat' => 'Penata Muda',
            'jabatan' => 'Statistisi',
            'email' => 'cici@bps.go.id',
            'unit_kerja' => 'BPS',
        ]);
        Penugasan::create([
            'kegiatan_id' => $keg->id,
            'nip' => $peg->nip,
            'nip_pengaju' => $peg->nip,
            'jenis_surat_tugas' => Constants::NON_SPPD,
            'jenis_peserta' => 'PEGAWAI',
            'plh_id' => $peg->nip,
            'tgl_pengajuan_tugas' => '2026-10-10',
            'tgl_mulai_tugas' => '2026-10-15',
            'tgl_akhir_tugas' => '2026-10-15',
        ]);

        $p = Pengajuan::create([
            'nomor_pengajuan' => '88',
            'tanggal_pengajuan' => '2026-10-12', // lebih awal dari ST 15 Okt
            'nomor_form_pembayaran' => '123',
            'nomor_detail_fa' => '456',
            'nominal_pengajuan' => 500000,
            'link_folder_dokumen' => 'https://example.com/not-gdrive',
            'kegiatan_id' => $keg->id,
            'jenis_belanja_kode' => '8A_PERSEDIAAN',
        ]);

        $audit = app(PreFlightSpjAuditorService::class)->audit($p);
        $this->assertFalse($audit['ready']);
        $this->assertFalse($audit['blocking']);
        $joined = implode(' | ', $audit['warnings']);
        $this->assertStringContainsString('lebih awal', $joined);
        $this->assertStringContainsString('Google Drive', $joined);
        $this->assertStringContainsString('521811', $joined);
    }
}
