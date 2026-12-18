<?php

namespace Tests\Feature;

use App\Models\AlokasiTranslok;
use App\Models\JadwalTranslok;
use App\Models\Kegiatan;
use App\Models\LaporanPerjadin;
use App\Models\MasterSls;
use App\Models\Mitra;
use App\Models\Pegawai;
use App\Models\Pengaturan;
use App\Models\Penugasan;
use App\Models\Setting;
use App\Models\User;
use App\Supports\Constants;
use Database\Seeders\StagingTranslokQaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StagingTranslokQaSeederTest extends TestCase
{
    use RefreshDatabase;

    private const TEST_PW_PEGAWAI = 'QaTestPegawai!2026';

    private const TEST_PW_PJ = 'QaTestPjKeg!2026';

    private const TEST_PW_PPK = 'QaTestPpkStg!2026';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        config()->set('pwa.enabled', true);
        config()->set('pwa.url', 'https://dokterv.dvlpid.my.id');
        config()->set('pwa.allowed_redirect_urls', ['https://dokterv.dvlpid.my.id']);
        config()->set('satker.auth.mode', 'hybrid');
        config()->set('app.url', 'https://admin-stg.dvlpid.my.id');

        Setting::updateOrCreate(['key' => 'whatsapp_notification_enabled'], ['value' => '0']);
        Setting::updateOrCreate(['key' => 'st_approval_mode'], ['value' => 'ppspm_only']);
        Setting::updateOrCreate(['key' => 'st_non_sppd_mode'], ['value' => 'auto_approve_notify']);

        foreach (['pegawai', 'ppk', 'super_admin'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
    }

    protected function tearDown(): void
    {
        $this->clearSeederEnv();
        parent::tearDown();
    }

    public function test_it_refuses_to_run_without_allow_flag(): void
    {
        $this->clearSeederEnv();
        $this->setPasswordEnvs();

        $this->expectException(RuntimeException::class);
        $this->app->make(StagingTranslokQaSeeder::class)->run();
    }

    public function test_it_refuses_to_run_on_production_app_url_or_when_whatsapp_enabled(): void
    {
        $this->setAllowEnv(true);
        $this->setPasswordEnvs();

        config()->set('app.url', 'https://admin.dvlpid.my.id');
        try {
            $this->app->make(StagingTranslokQaSeeder::class)->run();
            $this->fail('Seeder seharusnya menolak app.url produksi.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('produksi', $e->getMessage());
        }

        config()->set('app.url', 'https://admin-stg.dvlpid.my.id');
        Setting::updateOrCreate(['key' => 'whatsapp_notification_enabled'], ['value' => '1']);

        $this->expectException(RuntimeException::class);
        $this->app->make(StagingTranslokQaSeeder::class)->run();
    }

    public function test_it_seeds_isolated_fixtures_idempotently_and_satisfies_pwa_endpoints(): void
    {
        $this->setAllowEnv(true);
        $this->setPasswordEnvs();

        // Buat 1 pegawai PLH non-QA untuk memastikan purge tidak menyentuh data non-QA
        $plhPegawai = Pegawai::factory()->create([
            'nip' => '196908031992111001',
            'nama' => 'Kepala Satker Existing',
            'email' => 'kepala.existing@bps.go.id',
        ]);
        Pengaturan::create([
            'key' => 'ID_PLH_DEFAULT',
            'nilai' => $plhPegawai->nip,
            'deskripsi' => 'PLH Default',
        ]);

        foreach ([
            ['6104100001', '6104100', 'MEMPAWAH HILIR', 'TANJUNG'],
            ['6104100002', '6104100', 'MEMPAWAH HILIR', 'KUALA SECAPAH'],
            ['6104090001', '6104090', 'SUNGAI PINYUH', 'SUNGAI PURUN KECIL'],
            ['6104080001', '6104080', 'JONGKAT', 'SUNGAI NIPAH'],
            ['6104080002', '6104080', 'JONGKAT', 'JUNGKAT'],
        ] as [$desaId, $kecId, $kecNama, $desaNama]) {
            MasterSls::create([
                'desa_kel_id' => $desaId,
                'kec_id' => $kecId,
                'kabkot_id' => '6104',
                'prov_id' => '61',
                'sls_id' => "{$desaId}0001",
                'provinsi' => 'KALIMANTAN BARAT',
                'kabkot' => 'MEMPAWAH',
                'kecamatan' => $kecNama,
                'desa_kel' => $desaNama,
                'nama' => 'RT 001',
            ]);
        }

        $seeder = $this->app->make(StagingTranslokQaSeeder::class);
        $seeder->run();
        $seeder->run(); // Idempotensi: dijalankan dua kali

        $this->assertSame(4, Kegiatan::whereIn('id', StagingTranslokQaSeeder::KEGIATAN_IDS)->count());
        $this->assertSame(6, AlokasiTranslok::whereIn('kegiatan_id', StagingTranslokQaSeeder::KEGIATAN_IDS)->count());
        $this->assertSame(7, JadwalTranslok::whereIn('kegiatan_id', StagingTranslokQaSeeder::KEGIATAN_IDS)->count());
        $this->assertSame(7, Penugasan::whereIn('kegiatan_id', StagingTranslokQaSeeder::KEGIATAN_IDS)->count());
        $this->assertSame(
            5,
            LaporanPerjadin::whereHas('penugasan', fn ($q) => $q->whereIn('kegiatan_id', StagingTranslokQaSeeder::KEGIATAN_IDS))->count()
        );

        $this->assertTrue(Storage::disk('public')->exists(StagingTranslokQaSeeder::FIXTURE_FOTO_PATH));
        $this->assertTrue(Storage::disk('public')->exists(StagingTranslokQaSeeder::FIXTURE_SPTJM_PATH));

        // 1. Uji login & endpoint PWA untuk qa.pegawai
        $loginPegawai = $this->postJson('/api/pwa/auth/login', [
            'email' => StagingTranslokQaSeeder::QA_PEGAWAI_EMAIL,
            'password' => self::TEST_PW_PEGAWAI,
        ])->assertOk();

        $loginPegawai->assertJsonPath('data.user.capabilities.is_global_monitor', false);
        $loginPegawai->assertJsonPath('data.user.capabilities.is_pj_kegiatan', false);
        $loginPegawai->assertJsonPath('data.user.capabilities.can_approve_dispensasi', false);
        $tokenPegawai = (string) $loginPegawai->json('data.token');

        $dashboardPegawai = $this->withToken($tokenPegawai)
            ->getJson('/api/pwa/dashboard')
            ->assertOk();

        $dashboardPegawai->assertJsonPath('data.laporan_summary.belum_dibuat', 1);
        $dashboardPegawai->assertJsonPath('data.laporan_summary.draft', 1);
        $dashboardPegawai->assertJsonPath('data.laporan_summary.mendekati_batas', 1);
        $dashboardPegawai->assertJsonPath('data.laporan_summary.terlambat', 1);
        $dashboardPegawai->assertJsonPath('data.laporan_summary.menunggu_dispensasi_ppk', 1);
        $this->assertNotEmpty($dashboardPegawai->json('data.upcoming_jadwals'));

        $alokasiPegawai = $this->withToken($tokenPegawai)
            ->getJson('/api/pwa/alokasi-translok')
            ->assertOk();
        $this->assertCount(3, $alokasiPegawai->json('data'));

        $ubinanAlokasiId = collect($alokasiPegawai->json('data'))
            ->firstWhere('kegiatan_id', 'qa-translok-ubinan-palawija-2027')['id'];

        $ubinanDetail = $this->withToken($tokenPegawai)
            ->getJson("/api/pwa/alokasi-translok/{$ubinanAlokasiId}")
            ->assertOk();
        $this->assertGreaterThanOrEqual(4, count($ubinanDetail->json('data.occupied_dates')));

        $jadwalMine = $this->withToken($tokenPegawai)
            ->getJson('/api/pwa/jadwal-translok?scope=mine')
            ->assertOk();
        $this->assertCount(7, $jadwalMine->json('data'));

        $nonSppdItem = collect($jadwalMine->json('data'))
            ->first(fn (array $row): bool => ($row['penugasan']['jenis_surat_tugas'] ?? null) === Constants::NON_SPPD);
        $this->assertNotNull($nonSppdItem);
        $this->assertFalse($nonSppdItem['permissions']['can_mark_visum_stamped']);

        $this->withToken($tokenPegawai)->getJson('/api/pwa/jadwal-translok?scope=all')->assertForbidden();
        $this->withToken($tokenPegawai)->getJson('/api/pwa/dispensasi')->assertForbidden();

        // 2. Uji login & endpoint PWA untuk qa.pj
        $loginPj = $this->postJson('/api/pwa/auth/login', [
            'email' => StagingTranslokQaSeeder::QA_PJ_EMAIL,
            'password' => self::TEST_PW_PJ,
        ])->assertOk();

        $loginPj->assertJsonPath('data.user.capabilities.is_global_monitor', false);
        $loginPj->assertJsonPath('data.user.capabilities.is_pj_kegiatan', true);
        $loginPj->assertJsonPath('data.user.capabilities.can_approve_dispensasi', false);
        $tokenPj = (string) $loginPj->json('data.token');

        $this->app['auth']->forgetGuards();
        $jadwalPj = $this->withToken($tokenPj)
            ->getJson('/api/pwa/jadwal-translok?scope=pj')
            ->assertOk();
        $this->assertCount(7, $jadwalPj->json('data'));
        $this->withToken($tokenPj)->getJson('/api/pwa/jadwal-translok?scope=all')->assertForbidden();

        // 3. Uji login & endpoint PWA untuk qa.ppk
        $loginPpk = $this->postJson('/api/pwa/auth/login', [
            'email' => StagingTranslokQaSeeder::QA_PPK_EMAIL,
            'password' => self::TEST_PW_PPK,
        ])->assertOk();

        $loginPpk->assertJsonPath('data.user.capabilities.is_global_monitor', true);
        $loginPpk->assertJsonPath('data.user.capabilities.is_pj_kegiatan', false);
        $loginPpk->assertJsonPath('data.user.capabilities.can_approve_dispensasi', true);
        $tokenPpk = (string) $loginPpk->json('data.token');

        $this->app['auth']->forgetGuards();
        $dispensasi = $this->withToken($tokenPpk)
            ->getJson('/api/pwa/dispensasi')
            ->assertOk();
        $this->assertCount(1, $dispensasi->json('data'));
        $this->withToken($tokenPpk)->getJson('/api/pwa/jadwal-translok?scope=all')->assertOk();

        // 4. Uji purge() membersihkan data QA tanpa menghapus pegawai non-QA
        StagingTranslokQaSeeder::purge(includeAccounts: true);

        $this->assertSame(0, Kegiatan::whereIn('id', StagingTranslokQaSeeder::KEGIATAN_IDS)->count());
        $this->assertSame(0, User::whereIn('email', StagingTranslokQaSeeder::QA_EMAILS)->count());
        $this->assertSame(0, Pegawai::whereIn('nip', StagingTranslokQaSeeder::QA_NIPS)->count());
        $this->assertSame(0, Mitra::where('id_sobat', StagingTranslokQaSeeder::QA_MITRA_ID_SOBAT)->count());
        $this->assertDatabaseHas('pegawais', ['nip' => $plhPegawai->nip]);
    }

    private function setAllowEnv(bool $enabled): void
    {
        $val = $enabled ? 'true' : 'false';
        putenv("ALLOW_STAGING_QA_SEED={$val}");
        $_ENV['ALLOW_STAGING_QA_SEED'] = $val;
        $_SERVER['ALLOW_STAGING_QA_SEED'] = $val;
    }

    private function setPasswordEnvs(): void
    {
        foreach ([
            'STAGING_QA_PASSWORD_PEGAWAI' => self::TEST_PW_PEGAWAI,
            'STAGING_QA_PASSWORD_PJ' => self::TEST_PW_PJ,
            'STAGING_QA_PASSWORD_PPK' => self::TEST_PW_PPK,
        ] as $k => $v) {
            putenv("{$k}={$v}");
            $_ENV[$k] = $v;
            $_SERVER[$k] = $v;
        }
    }

    private function clearSeederEnv(): void
    {
        foreach ([
            'ALLOW_STAGING_QA_SEED',
            'STAGING_QA_PASSWORD_PEGAWAI',
            'STAGING_QA_PASSWORD_PJ',
            'STAGING_QA_PASSWORD_PPK',
        ] as $k) {
            putenv($k);
            unset($_ENV[$k], $_SERVER[$k]);
        }
    }
}
