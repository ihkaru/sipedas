<?php

namespace Tests\Feature;

use App\Filament\Support\SuratTugasBersamaAction;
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

    public function test_pelatihan_konsumsi_flow_uses_valid_st_constant_and_auto_detects_belanja_lain(): void
    {
        $manmit = KegiatanManmit::create([
            'id' => 'PELATIHAN-KONSUMSI',
            'nama' => 'Survei Konsumsi Pelatihan 2026',
            'jenis_kegiatan' => 'SURVEI',
            'frekuensi_kegiatan' => 'TAHUNAN',
            'profil_alur_json' => ['has_pelatihan' => true],
        ]);

        Pengajuan::create([
            'nomor_pengajuan' => '99',
            'nomor_form_pembayaran' => 'FP-099',
            'tanggal_pengajuan' => '2026-10-12',
            'uraian_pengajuan' => 'Konsumsi snack pelatihan petugas Gelombang 1',
            'nominal_pengajuan' => 1500000,
            'kegiatan_manmit_id' => $manmit->id,
            'jenis_belanja_kode' => '9_KONSUMSI',
            'posisi_dokumen_id' => PembayaranConstants::POSISI_PPSPM,
        ]);

        $data = app(RangkaianProgressService::class)->for($manmit);

        // Ensure ST_BERSAMA bug is gone and valid Constants are used on pelatihan create URLs
        $praPhase = collect($data['phases'])->firstWhere('key', 'pra');
        $pelatihanStep = collect($praPhase['steps'])->first(
            static fn (array $s): bool => str_contains((string) ($s['title'] ?? ''), 'Pelatihan / Briefing')
        );
        $this->assertNotNull($pelatihanStep);
        $this->assertStringNotContainsString('ST_BERSAMA', (string) $pelatihanStep['url']);
        $this->assertStringContainsString(Constants::PERJALAN_DINAS_DALAM_KOTA, (string) $pelatihanStep['url']);
        $this->assertStringContainsString(Constants::LEVEL_PENUGASAN_NAMA_TEMPAT, (string) $pelatihanStep['url']);
        $this->assertStringNotContainsString('ST_BERSAMA', (string) $pelatihanStep['extra_links'][0]['url']);

        // Ensure has_belanja_lain auto-detects konsumsi FP & surfaces in pasca phase
        $this->assertTrue($data['profile']['has_belanja_lain']);
        $this->assertCount(1, $data['konsumsi_barang_fps']);
        $this->assertSame('9_KONSUMSI', $data['konsumsi_barang_fps'][0]['jenis_belanja_kode']);

        $pascaPhase = collect($data['phases'])->firstWhere('key', 'pasca');
        $konsumsiStep = collect($pascaPhase['steps'])->first(
            static fn (array $s): bool => str_contains((string) ($s['title'] ?? ''), 'Konsumsi Pelatihan')
        );
        $this->assertNotNull($konsumsiStep);
        $this->assertSame('done', $konsumsiStep['status']);
        $this->assertStringContainsString('action=ajukan', (string) $konsumsiStep['url']);
        $this->assertStringContainsString('jenis_belanja_kode=9_KONSUMSI', (string) $konsumsiStep['url']);

        // Ensure Blade view renders the inline 3-item checklist cleanly without sparkles/emojis
        $blade = file_get_contents(resource_path('views/filament/resources/kegiatan-manmit/pages/progress-rangkaian.blade.php'));
        $this->assertIsString($blade);
        $this->assertStringContainsString('Pencairan Konsumsi Pelatihan / Briefing', $blade);
        $this->assertStringContainsString('Surat Undangan', $blade);
        $this->assertStringContainsString('Daftar Hadir Asli, Notulensi &amp; Foto Konsumsi', $blade);
        $this->assertStringContainsString('Kuitansi Rekanan/Katering + KTP/NPWP &amp; Pajak/SSP', $blade);
        $this->assertStringNotContainsString('ST_BERSAMA', $blade);
        $this->assertStringNotContainsString('sparkles', $blade);
    }

    public function test_inda_non_sppd_wireflow_shortcuts_and_smart_location_defaults(): void
    {
        $manmit = KegiatanManmit::create([
            'id' => 'INDA-FLOW',
            'nama' => 'Survei INDA 2027',
            'jenis_kegiatan' => 'SURVEI',
            'frekuensi_kegiatan' => 'TAHUNAN',
            'profil_alur_json' => ['has_pelatihan' => true],
        ]);

        $pelatihan = Kegiatan::create([
            'id' => 'pelatihan-inda-flow',
            'nama' => 'Pelatihan Petugas INDA Flow',
            'kegiatan_manmit_id' => $manmit->id,
            'jenis_surat_tugas_default' => Constants::PERJALAN_DINAS_DALAM_KOTA,
            'has_translok' => true,
            'tgl_awal_perjadin' => '2027-02-01',
            'tgl_akhir_perjadin' => '2027-02-03',
        ]);

        $inda = Kegiatan::create([
            'id' => 'inda-pelatihan-flow',
            'nama' => 'INDA Pelatihan Petugas INDA Flow',
            'kegiatan_manmit_id' => $manmit->id,
            'jenis_surat_tugas_default' => Constants::NON_SPPD,
            'has_translok' => false,
            'tgl_awal_perjadin' => '2027-02-01',
            'tgl_akhir_perjadin' => '2027-02-03',
        ]);

        // Smart default location: NON_SPPD without translok -> Tanpa Lokasi Tujuan
        $this->assertSame(
            Constants::LEVEL_PENUGASAN_TANPA_LOKASI,
            SuratTugasBersamaAction::defaultLevelTujuanForKegiatan($inda)
        );
        // Translok training keeps Nama Tempat default
        $this->assertSame(
            Constants::LEVEL_PENUGASAN_NAMA_TEMPAT,
            SuratTugasBersamaAction::defaultLevelTujuanForKegiatan($pelatihan)
        );

        // Progress E2E exposes INDA (Non-SPPD) shortcut with has_translok=0 and NON_SPPD
        $data = app(RangkaianProgressService::class)->for($manmit);
        $praPhase = collect($data['phases'])->firstWhere('key', 'pra');
        $pelatihanStep = collect($praPhase['steps'])->first(
            static fn (array $s): bool => str_contains((string) ($s['title'] ?? ''), 'Pelatihan / Briefing')
        );
        $this->assertNotNull($pelatihanStep);
        $indaLink = collect($pelatihanStep['extra_links'])->firstWhere('label', '+ INDA (Non-SPPD)');
        $this->assertNotNull($indaLink);
        $this->assertStringContainsString('has_translok=0', (string) $indaLink['url']);
        $this->assertStringContainsString('jenis_surat_tugas_default='.Constants::NON_SPPD, (string) $indaLink['url']);

        // Sub-kegiatan rows carry dates for 1-click + INDA prefill
        $subPel = collect($data['sub_kegiatans'])->firstWhere('id', $pelatihan->id);
        $this->assertSame('2027-02-01', $subPel['tgl_awal_perjadin']);
        $this->assertSame('2027-02-03', $subPel['tgl_akhir_perjadin']);

        // Verify Blade + action copy
        $blade = file_get_contents(resource_path('views/filament/resources/kegiatan-manmit/pages/progress-rangkaian.blade.php'));
        $this->assertIsString($blade);
        $this->assertStringContainsString('+ INDA (Non-SPPD)', $blade);
        $this->assertStringContainsString('+ INDA', $blade);

        $actionSrc = file_get_contents(app_path('Filament/Support/SuratTugasBersamaAction.php'));
        $this->assertIsString($actionSrc);
        $this->assertStringContainsString('Buat ST (Individu / Bersama)', $actionSrc);
        $this->assertStringContainsString('Pilih Saya', $actionSrc);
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
