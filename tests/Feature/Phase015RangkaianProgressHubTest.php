<?php

namespace Tests\Feature;

use App\Models\AlokasiHonor;
use App\Models\Honor;
use App\Models\Kegiatan;
use App\Models\KegiatanManmit;
use App\Models\Mitra;
use App\Models\Pegawai;
use App\Models\Penugasan;
use App\Models\RiwayatPengajuan;
use App\Models\Sipancong\Pengajuan;
use App\Services\Rangkaian\RangkaianProgressService;
use App\Supports\Constants;
use App\Supports\PembayaranConstants;
use Database\Seeders\AturanJenisBelanjaSeeder;
use Database\Seeders\PembayaranSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase015RangkaianProgressHubTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PembayaranSeeder::class);
        $this->seed(AturanJenisBelanjaSeeder::class);
    }

    public function test_rangkaian_progress_rolls_up_honor_kegiatans_and_multiple_payment_cases(): void
    {
        $manmit = KegiatanManmit::create([
            'id' => 'IMK',
            'nama' => 'Survei Industri Mikro dan Kecil (IMK) Tahun 2026',
            'jenis_kegiatan' => 'SURVEI',
            'frekuensi_kegiatan' => 'TAHUNAN',
            'kak_induk_json' => ['latar_belakang' => 'Sudah ada'],
        ]);

        $honor = Honor::create([
            'kegiatan_manmit_id' => $manmit->id,
            'jabatan' => 'PPL',
            'jenis_honor' => 'PENDATAAN',
            'satuan_honor' => 'Dokumen',
            'harga_per_satuan' => 50000,
            'tanggal_akhir_kegiatan' => '2026-10-31',
        ]);
        $mitra = Mitra::create(['id_sobat' => '6104003', 'nama_1' => 'Mitra Tiga', 'nik' => '1234567890123458', 'email' => 'm3@example.test']);
        AlokasiHonor::create(['honor_id' => $honor->id, 'mitra_id' => $mitra->id, 'target_per_satuan_honor' => 4, 'total_honor' => 200000]);

        $keg = Kegiatan::create([
            'id' => 'imk-pelatihan-2026',
            'nama' => 'Pelatihan Petugas IMK 2026',
            'kegiatan_manmit_id' => $manmit->id,
            'has_translok' => true,
        ]);
        $peg = Pegawai::create([
            'nip' => '199201012020121001',
            'nip9' => '199201001',
            'nama' => 'Ani',
            'panggilan' => 'Ani',
            'golongan' => 'III/a',
            'pangkat' => 'Penata Muda',
            'jabatan' => 'Statistisi',
            'email' => 'ani@bps.go.id',
            'unit_kerja' => 'BPS',
        ]);
        $penugasan = Penugasan::create([
            'kegiatan_id' => $keg->id,
            'nip' => $peg->nip,
            'nip_pengaju' => $peg->nip,
            'jenis_surat_tugas' => Constants::NON_SPPD,
            'jenis_peserta' => 'PEGAWAI',
            'plh_id' => $peg->nip,
            'tgl_pengajuan_tugas' => '2026-10-01',
            'tgl_mulai_tugas' => '2026-10-05',
            'tgl_akhir_tugas' => '2026-10-05',
        ]);
        RiwayatPengajuan::create(['penugasan_id' => $penugasan->id, 'status' => Constants::STATUS_PENGAJUAN_DIKUMPULKAN]);

        Pengajuan::create([
            'nomor_pengajuan' => '1',
            'tanggal_pengajuan' => '2026-10-10',
            'nominal_pengajuan' => 200000,
            'kegiatan_manmit_id' => $manmit->id,
            'jenis_belanja_kode' => '1A_HONOR_PENDATAAN',
            'posisi_dokumen_id' => PembayaranConstants::POSISI_SELESAI,
            'status_pembayaran_id' => PembayaranConstants::PEMBAYARAN_SUDAH_CMS,
        ]);
        Pengajuan::create([
            'nomor_pengajuan' => '2',
            'tanggal_pengajuan' => '2026-10-11',
            'nominal_pengajuan' => 170000,
            'kegiatan_manmit_id' => $manmit->id,
            'kegiatan_id' => $keg->id,
            'jenis_belanja_kode' => '2_TRANSLOK',
            'posisi_dokumen_id' => PembayaranConstants::POSISI_PPSPM,
        ]);

        $data = app(RangkaianProgressService::class)->for($manmit);

        $this->assertTrue($data['has_kak_induk']);
        $this->assertCount(1, $data['honors']);
        $this->assertCount(1, $data['sub_kegiatans']);
        $this->assertSame(1, $data['sub_kegiatans'][0]['st_dikumpulkan']);
        $this->assertSame(1, $data['summary']['st_dikumpulkan']);
        $this->assertCount(2, $data['pengajuan_by_case']);
        $this->assertSame(2, $data['summary']['total_pengajuan']);
        $this->assertSame(1, $data['summary']['cair_count']);
        $this->assertSame(1, $data['summary']['ppspm_count']);
        $this->assertSame(50, $data['summary']['progress_percent']);
        $this->assertSame(['pra', 'saat', 'pasca'], array_column($data['phases'], 'key'));
        $this->assertStringContainsString('kegiatan_manmit_id=IMK', $data['links']['create_honor']);
        $this->assertStringContainsString('kegiatan_manmit_id=IMK', $data['links']['create_translok']);
        $this->assertStringNotContainsString('LEGACY', $data['sub_kegiatans'][0]['jenis_surat_tugas_default']);
        $this->assertNotEmpty($data['next_actions']);
    }

    public function test_blank_day_zero_rangkaian_shows_honest_zero_percent_even_with_kak(): void
    {
        $manmit = KegiatanManmit::create([
            'id' => 'DAYZERO',
            'nama' => 'Survei Day Zero',
            'jenis_kegiatan' => 'SURVEI',
            'frekuensi_kegiatan' => 'TAHUNAN',
        ]);

        $fresh = app(RangkaianProgressService::class)->for($manmit);
        $this->assertSame(0, $fresh['summary']['progress_percent']);
        $this->assertSame(0, $fresh['summary']['stages_done']);
        $this->assertSame(5, $fresh['summary']['stages_total']);
        $this->assertSame('kak', $fresh['primary_action']['key']);
        $saatFresh = collect($fresh['phases'])->firstWhere('key', 'saat');
        $this->assertSame('pending', $saatFresh['status']);

        $manmit->update(['kak_induk_json' => ['latar_belakang' => 'Ada KAK', 'sumber_ai' => true]]);
        $withKak = app(RangkaianProgressService::class)->for($manmit->fresh());
        $this->assertSame(0, $withKak['summary']['progress_percent']);
        $this->assertSame(1, $withKak['summary']['stages_done']);
        $this->assertTrue($withKak['kak_is_ai']);
        $this->assertSame('sub_kegiatan', $withKak['primary_action']['key']);
        $saatWithKak = collect($withKak['phases'])->firstWhere('key', 'saat');
        $this->assertSame('pending', $saatWithKak['status']);

        // Verify empty-state Blade view omits redundant empty 8-column table & uppercase tracking-wide
        $blade = file_get_contents(resource_path('views/filament/resources/kegiatan-manmit/pages/progress-rangkaian.blade.php'));
        $this->assertIsString($blade);
        $this->assertStringNotContainsString('uppercase tracking-wide', $blade);
        $this->assertStringContainsString('collapsible collapsed', $blade);
        $this->assertStringContainsString('aria-pressed=', $blade);
        $this->assertStringContainsString('Menunggu ST', $blade);
        $this->assertStringContainsString('@if(! empty($cases))', $blade);
    }

    public function test_suggest_rangkaian_links_command_dry_run_and_apply(): void
    {
        $manmit = KegiatanManmit::create([
            'id' => 'IMK',
            'nama' => 'Survei IMK Tahun 2026',
            'jenis_kegiatan' => 'SURVEI',
            'frekuensi_kegiatan' => 'TAHUNAN',
        ]);
        $other = KegiatanManmit::create([
            'id' => 'EXISTING',
            'nama' => 'Existing Manual Link',
            'jenis_kegiatan' => 'SURVEI',
            'frekuensi_kegiatan' => 'TAHUNAN',
        ]);

        $kUnlinked = Kegiatan::create(['id' => 'listing-imk-tw1', 'nama' => 'Listing Survei IMK TW I 2026']);
        $kLinked = Kegiatan::create(['id' => 'imk-already', 'nama' => 'IMK Already Linked', 'kegiatan_manmit_id' => $other->id]);
        $spUnlinked = Pengajuan::create([
            'nomor_pengajuan' => '10',
            'tanggal_pengajuan' => '2026-10-10',
            'uraian_pengajuan' => 'Pencetakan kuesioner vimk26 tahunan',
        ]);

        $year = now()->year;
        $this->artisan("rangkaian:suggest-links --year={$year}")->assertExitCode(0);
        $this->assertNull($kUnlinked->fresh()->kegiatan_manmit_id);
        $this->assertNull($spUnlinked->fresh()->kegiatan_manmit_id);

        $this->artisan("rangkaian:suggest-links --year={$year} --apply")->assertExitCode(0);
        $this->assertSame($manmit->id, $kUnlinked->fresh()->kegiatan_manmit_id);
        $this->assertSame($manmit->id, $spUnlinked->fresh()->kegiatan_manmit_id);
        // Existing link MUST NEVER be overwritten
        $this->assertSame($other->id, $kLinked->fresh()->kegiatan_manmit_id);
    }
}
