<?php

namespace Tests\Feature\Api;

use App\Models\AlokasiTranslok;
use App\Models\JadwalTranslok;
use App\Models\Kegiatan;
use App\Models\LaporanPerjadin;
use App\Models\MasterSls;
use App\Models\NomorSurat;
use App\Models\Pegawai;
use App\Models\Penugasan;
use App\Models\RiwayatPengajuan;
use App\Models\Setting;
use App\Models\User;
use App\Supports\Constants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PwaApiTest extends TestCase
{
    use RefreshDatabase;

    protected Pegawai $pegawaiA;

    protected Pegawai $pegawaiB;

    protected Pegawai $pjPegawai;

    protected Pegawai $ppkPegawai;

    protected User $userA;

    protected User $userB;

    protected User $userPj;

    protected User $userPpk;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        config()->set('pwa.enabled', true);
        config()->set('pwa.url', 'http://localhost:5173');
        config()->set('pwa.allowed_redirect_urls', ['http://localhost:5173']);

        Setting::updateOrCreate(['key' => 'st_approval_mode'], ['value' => 'delegasi_ppspm']);
        Setting::updateOrCreate(['key' => 'st_non_sppd_mode'], ['value' => 'auto_approve_notify']);
        Setting::updateOrCreate(['key' => 'whatsapp_notification_enabled'], ['value' => '0']);

        $this->pegawaiA = Pegawai::factory()->create([
            'nip' => '199101012018011001',
            'nama' => 'Pegawai Alpha',
            'email' => 'alpha@bps.go.id',
            'pangkat' => 'III',
            'golongan' => 'a',
            'jabatan' => 'Statistisi Pertama',
        ]);

        $this->pegawaiB = Pegawai::factory()->create([
            'nip' => '199202022018011002',
            'nama' => 'Pegawai Beta',
            'email' => 'beta@bps.go.id',
            'pangkat' => 'III',
            'golongan' => 'b',
            'jabatan' => 'Statistisi Muda',
        ]);

        $this->pjPegawai = Pegawai::factory()->create([
            'nip' => '198803032015011003',
            'nama' => 'Penanggung Jawab',
            'email' => 'pj@bps.go.id',
            'pangkat' => 'III',
            'golongan' => 'c',
            'jabatan' => 'Ketua Tim',
        ]);

        $this->ppkPegawai = Pegawai::factory()->create([
            'nip' => '198504042010011004',
            'nama' => 'Pejabat Pembuat Komitmen',
            'email' => 'ppk@bps.go.id',
            'pangkat' => 'III',
            'golongan' => 'd',
            'jabatan' => 'PPK',
        ]);

        $password = Hash::make('SecretPass123!');
        $this->userA = User::factory()->create(['email' => $this->pegawaiA->email, 'password' => $password]);
        $this->userB = User::factory()->create(['email' => $this->pegawaiB->email, 'password' => $password]);
        $this->userPj = User::factory()->create(['email' => $this->pjPegawai->email, 'password' => $password]);
        $this->userPpk = User::factory()->create(['email' => $this->ppkPegawai->email, 'password' => $password]);

        $ppkRole = Role::firstOrCreate(['name' => 'ppk', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'ppspm', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'kepala_satker', 'guard_name' => 'web']);
        $this->userPpk->assignRole($ppkRole);
    }

    protected function pwa(string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    public function test_auth_config_unauthenticated_json_password_login_token_isolation_and_logout(): void
    {
        // 1. Public config & unauthenticated 401 JSON even without Accept header
        $this->get('/api/pwa/auth/config')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['data' => ['auth_mode', 'password_login_enabled', 'sso_enabled', 'sso_start_url', 'satker']]);

        $this->get('/api/pwa/auth/me')
            ->assertStatus(401)
            ->assertJsonStructure(['message']);

        // 2. Password login blocked under sso_saml
        config()->set('satker.auth.mode', 'sso_saml');
        $this->postJson('/api/pwa/auth/login', [
            'email' => $this->userA->email,
            'password' => 'SecretPass123!',
        ])->assertStatus(403);

        // 3. Wrong password returns 422 under hybrid
        config()->set('satker.auth.mode', 'hybrid');
        $this->postJson('/api/pwa/auth/login', [
            'email' => $this->userA->email,
            'password' => 'WrongPass',
        ])->assertStatus(422);

        // 4. Valid login returns PWA-scoped token
        $loginRes = $this->postJson('/api/pwa/auth/login', [
            'email' => $this->userA->email,
            'password' => 'SecretPass123!',
            'device_name' => 'pixel-8',
        ])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.pegawai.nip', $this->pegawaiA->nip);

        $pwaToken = (string) $loginRes->json('data.token');
        $this->assertNotEmpty($pwaToken);

        // 5. PWA token works on /api/pwa/auth/me, but is rejected (403) on /api/v1/*
        $this->withToken($pwaToken)->getJson('/api/pwa/auth/me')
            ->assertOk()
            ->assertJsonPath('data.user.email', $this->userA->email);

        $this->withToken($pwaToken)->getJson('/api/v1/penugasan')->assertStatus(403);
        $this->withToken($pwaToken)->getJson('/api/v1/pegawais')->assertStatus(403);

        // 6. Token revocation: logout-all revokes PWA tokens, leaving agent ['*'] token intact
        $agentToken = $this->userA->createToken('agent-v1', ['*'])->plainTextToken;
        $pwaToken2 = $this->userA->createToken('pwa-2', ['pwa'])->plainTextToken;

        $this->withToken($pwaToken)->postJson('/api/pwa/auth/logout')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withToken($pwaToken)->getJson('/api/pwa/auth/me')->assertStatus(401);

        $this->withToken($pwaToken2)->postJson('/api/pwa/auth/logout-all')
            ->assertOk()
            ->assertJsonPath('revoked_count', 1);

        $this->app['auth']->forgetGuards();
        $this->withToken($pwaToken2)->getJson('/api/pwa/auth/me')->assertStatus(401);

        // Agent token with ['*'] still works on /api/v1 and is rejected (403) or works? Note: ['*'] can('*') is true,
        // wait: verify agent ['*'] token still works on /api/v1/pegawais
        $this->withToken($agentToken)->getJson('/api/v1/pegawais')->assertOk();
    }

    public function test_sso_one_time_code_handshake_and_cors_preflight(): void
    {
        config()->set('pwa.allowed_redirect_urls', ['http://localhost:5173']);

        // Disallowed redirect_uri rejected (including prefix-lookalike domain)
        $this->get('/pwa/sso/start?redirect_uri=https://evil.example.com/cb')->assertStatus(400);
        $this->get('/pwa/sso/start?redirect_uri=http://localhost:5173.evil.com/cb')->assertStatus(400);

        // Authenticated /pwa/sso/complete redirects with ?code=...
        $redirectRes = $this->actingAs($this->userA)
            ->get('/pwa/sso/complete?redirect_uri=http://localhost:5173/auth/callback');

        $redirectRes->assertRedirect();
        $location = (string) $redirectRes->headers->get('Location');
        $this->assertStringStartsWith('http://localhost:5173/auth/callback?code=', $location);

        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $code = (string) ($query['code'] ?? '');
        $this->assertNotEmpty($code);

        // Exchange works once
        $this->postJson('/api/pwa/auth/exchange', ['code' => $code])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.email', $this->userA->email);

        // Replay rejected (401)
        $this->postJson('/api/pwa/auth/exchange', ['code' => $code])
            ->assertStatus(401);

        // CORS preflight
        $this->call('OPTIONS', '/api/pwa/auth/config', [], [], [], [
            'HTTP_ORIGIN' => 'http://localhost:5173',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
        ])->assertHeader('Access-Control-Allow-Origin', 'http://localhost:5173');
    }

    public function test_schema_ownership_schedule_photo_sptjm_dispensasi_and_status_sync_lifecycle(): void
    {
        // Redundant photo columns are removed from jadwal_transloks
        $this->assertFalse(Schema::hasColumn('jadwal_transloks', 'foto_path'));
        $this->assertFalse(Schema::hasColumn('jadwal_transloks', 'foto_latitude'));
        $this->assertFalse(Schema::hasColumn('jadwal_transloks', 'catatan_lapangan'));

        $kegiatan = Kegiatan::create([
            'id' => 'KEG-PWA-01',
            'nama' => 'Survei Lapangan PWA',
            'pj_kegiatan_id' => $this->pegawaiA->nip !== $this->pjPegawai->nip ? $this->pjPegawai->nip : null,
            'has_translok' => true,
            'enforce_kuota_translok' => true,
            'jenis_surat_tugas_default' => Constants::PERJALAN_DINAS_DALAM_KOTA,
            'level_lokasi_pegawai' => Constants::LEVEL_PENUGASAN_NAMA_TEMPAT,
            'tgl_awal_perjadin' => '2026-10-01',
            'tgl_akhir_perjadin' => '2027-06-30',
        ]);

        $alokasiA = AlokasiTranslok::create([
            'kegiatan_id' => $kegiatan->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_PEGAWAI,
            'nip' => $this->pegawaiA->nip,
            'peran' => 'PEGAWAI',
            'kuota_translok' => 4,
        ]);

        $alokasiB = AlokasiTranslok::create([
            'kegiatan_id' => $kegiatan->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_PEGAWAI,
            'nip' => $this->pegawaiB->nip,
            'peran' => 'PEGAWAI',
            'kuota_translok' => 2,
        ]);

        $tokenA = $this->userA->createToken('pwa-a', ['pwa'])->plainTextToken;
        $tokenB = $this->userB->createToken('pwa-b', ['pwa'])->plainTextToken;
        $tokenPj = $this->userPj->createToken('pwa-pj', ['pwa'])->plainTextToken;
        $tokenPpk = $this->userPpk->createToken('pwa-ppk', ['pwa'])->plainTextToken;

        // 1. Pegawai A lists & inspects own alokasi, blocked from Pegawai B's alokasi & scope=all
        $this->withToken($tokenA)->getJson('/api/pwa/alokasi-translok')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $alokasiA->id);

        $this->withToken($tokenA)->getJson("/api/pwa/alokasi-translok/{$alokasiB->id}")->assertStatus(403);
        $this->withToken($tokenA)->getJson('/api/pwa/alokasi-translok?scope=all')->assertStatus(403);
        $this->withToken($tokenA)->getJson('/api/pwa/dispensasi')->assertStatus(403);

        $this->withToken($tokenA)->getJson("/api/pwa/alokasi-translok/{$alokasiA->id}")
            ->assertOk()
            ->assertJsonStructure(['data' => ['alokasi', 'jadwals', 'occupied_dates', 'libur_dates', 'disabled_dates', 'transportasi_options']]);

        // 2. Submit 2 non-consecutive weekday dates (creates 2 STs) & verify double-date collision blocked (422)
        $submitRes = $this->withToken($tokenA)->postJson("/api/pwa/alokasi-translok/{$alokasiA->id}/jadwal", [
            'items' => [
                [
                    'tanggal' => '2027-06-07',
                    'transportasi' => Constants::TRANSPORTASI_KENDARAAN_PRIBADI,
                    'lokasi_tujuan' => [['nama_tempat' => 'Desa A']],
                ],
                [
                    'tanggal' => '2027-06-09',
                    'transportasi' => Constants::TRANSPORTASI_KENDARAAN_PRIBADI,
                    'lokasi_tujuan' => [['nama_tempat' => 'Desa B']],
                ],
            ],
        ])->assertStatus(201)
            ->assertJsonPath('data.jadwals_saved', 2)
            ->assertJsonPath('data.st_created', 2);

        $penugasanId1 = (int) $submitRes->json('data.penugasans.0.id');
        $penugasanId2 = (int) $submitRes->json('data.penugasans.1.id');

        // Double-date rejected on same date
        $this->withToken($tokenA)->postJson("/api/pwa/alokasi-translok/{$alokasiA->id}/jadwal", [
            'items' => [
                [
                    'tanggal' => '2027-06-07',
                    'lokasi_tujuan' => [['nama_tempat' => 'Desa Lain']],
                ],
            ],
        ])->assertStatus(422);

        // 3. Reschedule & Cancel single-day schedule
        $jadwal1 = JadwalTranslok::where('penugasan_id', $penugasanId1)->firstOrFail();
        $jadwal2 = JadwalTranslok::where('penugasan_id', $penugasanId2)->firstOrFail();

        // Pegawai B cannot view/reschedule/cancel/collect Pegawai A's jadwal
        $this->pwa($tokenB)->getJson("/api/pwa/jadwal-translok/{$jadwal1->id}")->assertStatus(403);
        $this->pwa($tokenB)->patchJson("/api/pwa/jadwal-translok/{$jadwal1->id}/reschedule", ['tanggal' => '2027-06-08'])->assertStatus(403);
        $this->pwa($tokenB)->deleteJson("/api/pwa/jadwal-translok/{$jadwal2->id}")->assertStatus(403);
        $this->pwa($tokenB)->postJson("/api/pwa/jadwal-translok/{$jadwal1->id}/collect")->assertStatus(403);

        $this->pwa($tokenA)->patchJson("/api/pwa/jadwal-translok/{$jadwal1->id}/reschedule", [
            'tanggal' => '2027-06-08',
        ])->assertOk()->assertJsonPath('data.tanggal', '2027-06-08');

        $this->pwa($tokenA)->deleteJson("/api/pwa/jadwal-translok/{$jadwal2->id}")
            ->assertOk();
        $this->assertDatabaseMissing('jadwal_transloks', ['id' => $jadwal2->id]);

        // 4. Upload & delete field photo with GPS metadata into laporan_perjadins
        $photo = UploadedFile::fake()->image('lapangan.jpg', 640, 480);
        $uploadRes = $this->pwa($tokenA)->post("/api/pwa/penugasan/{$penugasanId1}/laporan-perjadin/photos", [
            'foto' => $photo,
            'latitude' => 0.354167,
            'longitude' => 108.961111,
            'lokasi_label' => 'Kantor Desa Sungai Purun',
            'tanggal' => '2027-06-08',
            'catatan' => 'Koordinasi kepala desa',
        ])->assertStatus(201)
            ->assertJsonPath('photo.coordinate', '0.354167, 108.961111')
            ->assertJsonPath('photo.lokasi_label', 'Kantor Desa Sungai Purun');

        $storedPhotoPath = (string) $uploadRes->json('photo.path');
        Storage::disk('public')->assertExists($storedPhotoPath);
        $this->assertDatabaseHas('laporan_perjadins', ['penugasan_id' => $penugasanId1]);

        $this->pwa($tokenB)->postJson("/api/pwa/penugasan/{$penugasanId1}/laporan-perjadin/photos", [])->assertStatus(403);

        // Delete unknown photo -> 404; delete existing photo -> 200
        $this->pwa($tokenA)->deleteJson("/api/pwa/penugasan/{$penugasanId1}/laporan-perjadin/photos", [
            'path' => 'laporan-perjadin/tidak-ada.jpg',
        ])->assertStatus(404);

        $this->pwa($tokenA)->deleteJson("/api/pwa/penugasan/{$penugasanId1}/laporan-perjadin/photos", [
            'path' => $storedPhotoPath,
        ])->assertOk()->assertJsonCount(0, 'data.foto_dokumentasi');
        Storage::disk('public')->assertMissing($storedPhotoPath);

        // 5. Upsert draft & full report with Idempotency-Key + reject fake raw sptjm_file_path
        $this->pwa($tokenA)->postJson("/api/pwa/penugasan/{$penugasanId1}/laporan-perjadin/check", [
            'is_draft' => true,
        ])->assertOk()->assertJsonPath('data.eligible', true);

        $upsertPayload = [
            'tabel_kegiatan' => [[
                'tanggal' => '2027-06-08',
                'waktu' => '08.00 - 15.00',
                'uraian_kegiatan' => 'Pengumpulan data lapangan.',
                'permasalahan_pemecahan' => '-',
                'keterangan' => 'Selesai',
            ]],
            'sptjm_file_path' => 'evil/bypass.pdf',
        ];
        $idem = ['Idempotency-Key' => 'pwa-lap-1'];
        $upsertRes = $this->pwa($tokenA)->withHeaders($idem)
            ->postJson("/api/pwa/penugasan/{$penugasanId1}/laporan-perjadin", $upsertPayload)
            ->assertOk()
            ->assertJsonPath('data.status', 'selesai');

        $this->assertNull($upsertRes->json('data.kepatuhan_tenggat.sptjm_file_path'));

        // Idempotent replay
        $this->pwa($tokenA)->withHeaders($idem)
            ->postJson("/api/pwa/penugasan/{$penugasanId1}/laporan-perjadin", $upsertPayload)
            ->assertOk()
            ->assertJsonPath('audit_log_id', $upsertRes->json('audit_log_id'));

        // 6. Late submission SPTJM + PPK dispensasi
        $lateNoSt = NomorSurat::create([
            'nomor' => 9901,
            'jenis' => Constants::JENIS_NOMOR_SURAT_TUGAS,
            'tanggal_nomor' => '2026-10-10',
            'tahun' => 2026,
        ]);
        $latePenugasan = Penugasan::create([
            'nip' => $this->pegawaiA->nip,
            'kegiatan_id' => $kegiatan->id,
            'tgl_pengajuan_tugas' => '2026-10-10',
            'tgl_mulai_tugas' => '2026-10-11',
            'tgl_akhir_tugas' => '2026-10-11',
            'jenis_surat_tugas' => Constants::PERJALAN_DINAS_DALAM_KOTA,
            'jenis_peserta' => Constants::JENIS_PESERTA_SURAT_TUGAS_PEGAWAI,
            'surat_tugas_id' => $lateNoSt->id,
            'nip_pengaju' => $this->pegawaiA->nip,
            'plh_id' => $this->pjPegawai->nip,
        ]);
        RiwayatPengajuan::create([
            'penugasan_id' => $latePenugasan->id,
            'status' => Constants::STATUS_PENGAJUAN_DISETUJUI,
            'last_status_timestamp' => now(),
        ]);

        // Late submit without alasan fails 422
        $this->pwa($tokenA)->postJson("/api/pwa/penugasan/{$latePenugasan->id}/laporan-perjadin/submit", [])
            ->assertStatus(422);

        $sptjmFile = UploadedFile::fake()->create('sptjm.pdf', 120, 'application/pdf');
        $this->pwa($tokenA)->post("/api/pwa/penugasan/{$latePenugasan->id}/laporan-perjadin/submit", [
            'alasan_keterlambatan' => 'Menunggu kelengkapan visum desa terpencil.',
            'sptjm_file' => $sptjmFile,
        ])->assertOk()
            ->assertJsonPath('data.kepatuhan_tenggat.is_terlambat', true)
            ->assertJsonPath('data.kepatuhan_tenggat.status_dispensasi', LaporanPerjadin::DISPENSASI_MENUNGGU_PPK);

        // Non-PPK cannot approve dispensasi; PPK can list & approve
        $this->pwa($tokenA)->postJson("/api/pwa/penugasan/{$latePenugasan->id}/laporan-perjadin/dispensasi", [
            'decision' => LaporanPerjadin::DISPENSASI_DISETUJUI,
        ])->assertStatus(403);

        $this->pwa($tokenPpk)->getJson('/api/pwa/dispensasi')
            ->assertOk()
            ->assertJsonPath('data.0.id', $latePenugasan->id);

        $this->pwa($tokenPpk)->postJson("/api/pwa/penugasan/{$latePenugasan->id}/laporan-perjadin/dispensasi", [
            'decision' => LaporanPerjadin::DISPENSASI_DISETUJUI,
        ])->assertOk()
            ->assertJsonPath('data.kepatuhan_tenggat.status_dispensasi', LaporanPerjadin::DISPENSASI_DISETUJUI);

        // 7. Status sync on multi-day ST collect (day 1 partial -> no ST flip; day 2 complete -> syncs diajukan_pencairan_at & DIKUMPULKAN)
        $multiStNo = NomorSurat::create([
            'nomor' => 9902,
            'jenis' => Constants::JENIS_NOMOR_SURAT_TUGAS,
            'tanggal_nomor' => '2026-10-12',
            'tahun' => 2026,
        ]);
        $multiPenugasan = Penugasan::create([
            'nip' => $this->pegawaiA->nip,
            'kegiatan_id' => $kegiatan->id,
            'tgl_pengajuan_tugas' => '2026-10-12',
            'tgl_mulai_tugas' => '2026-10-13',
            'tgl_akhir_tugas' => '2026-10-14',
            'jenis_surat_tugas' => Constants::PERJALAN_DINAS_DALAM_KOTA,
            'jenis_peserta' => Constants::JENIS_PESERTA_SURAT_TUGAS_PEGAWAI,
            'surat_tugas_id' => $multiStNo->id,
            'nip_pengaju' => $this->pegawaiA->nip,
            'plh_id' => $this->pjPegawai->nip,
        ]);
        RiwayatPengajuan::create([
            'penugasan_id' => $multiPenugasan->id,
            'status' => Constants::STATUS_PENGAJUAN_DISETUJUI,
            'last_status_timestamp' => now(),
        ]);

        $day1 = JadwalTranslok::create([
            'alokasi_translok_id' => $alokasiA->id,
            'kegiatan_id' => $kegiatan->id,
            'penugasan_id' => $multiPenugasan->id,
            'tanggal' => '2026-10-13',
        ]);
        $day2 = JadwalTranslok::create([
            'alokasi_translok_id' => $alokasiA->id,
            'kegiatan_id' => $kegiatan->id,
            'penugasan_id' => $multiPenugasan->id,
            'tanggal' => '2026-10-14',
        ]);

        // Collect day 1 only
        $this->pwa($tokenPj)->postJson("/api/pwa/jadwal-translok/{$day1->id}/collect", [
            'catatan_pengumpulan' => 'Hari 1 diterima',
        ])->assertOk()->assertJsonPath('data.sudah_dikumpulkan', true);

        $multiPenugasan->refresh();
        $this->assertSame(Constants::STATUS_PENGAJUAN_DISETUJUI, $multiPenugasan->riwayatPengajuan->status);
        $this->assertNull($multiPenugasan->laporanPerjadin);

        // Collect day 2 -> all days collected -> syncs status & deadline
        $this->pwa($tokenPj)->postJson("/api/pwa/jadwal-translok/{$day2->id}/collect")
            ->assertOk()
            ->assertJsonPath('data.sudah_dikumpulkan', true);

        // Idempotent repeat collect returns 200
        $this->pwa($tokenPj)->postJson("/api/pwa/jadwal-translok/{$day2->id}/collect")
            ->assertOk();

        $multiPenugasan->refresh();
        $this->assertSame(Constants::STATUS_PENGAJUAN_DIKUMPULKAN, $multiPenugasan->riwayatPengajuan->status);
        $this->assertNotNull($multiPenugasan->laporanPerjadin?->diajukan_pencairan_at);
        $this->assertTrue((bool) $multiPenugasan->laporanPerjadin?->is_terlambat);

        // 8. Dashboard & Master endpoints
        $this->pwa($tokenA)->getJson('/api/pwa/dashboard')
            ->assertOk()
            ->assertJsonStructure(['data' => ['translok_summary', 'laporan_summary', 'approval_summary', 'upcoming_jadwals']]);

        MasterSls::create([
            'prov_id' => '61',
            'provinsi' => 'KALIMANTAN BARAT',
            'kabkot_id' => '6104',
            'kabkot' => 'MEMPAWAH',
            'kec_id' => '6104010',
            'kecamatan' => 'MEMPAWAH HILIR',
            'desa_kel_id' => '6104010001',
            'desa_kel' => 'TERUSAN',
            'sls_id' => '61040100010001',
            'nama' => 'RT 001',
        ]);

        $this->pwa($tokenA)->getJson('/api/pwa/master/options')
            ->assertOk()
            ->assertJsonStructure(['data' => ['jenis_surat_tugas', 'transportasi', 'level_penugasan', 'status_dispensasi', 'satker']]);

        $this->pwa($tokenA)->getJson('/api/pwa/master/wilayah?level=kecamatan')
            ->assertOk()
            ->assertJsonPath('data.0.id', '6104010');

        $this->pwa($tokenA)->getJson('/api/pwa/master/kegiatan')
            ->assertOk()
            ->assertJsonPath('data.0.id', $kegiatan->id);
    }

    public function test_phase_006_remind_and_visum_stamped_endpoints(): void
    {
        Setting::updateOrCreate(['key' => 'whatsapp_notification_enabled'], ['value' => '1']);
        Setting::updateOrCreate(['key' => 'whatsapp_notify_perjadin_deadline'], ['value' => '1']);
        config()->set('services.whatsapp.provider', 'aina');
        config()->set('services.whatsapp.aina.base_url', 'https://wa.example.test');
        config()->set('services.whatsapp.aina.api_key', 'test-key');
        \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response(['status' => 'ok'], 200)]);

        $this->pegawaiA->update(['nomor_wa' => '081211112222']);

        $kegSppd = Kegiatan::create([
            'id' => 'KEG-PWA-P06-SPPD',
            'nama' => 'Kegiatan P06 SPPD',
            'pj_kegiatan_id' => $this->pjPegawai->nip,
            'has_translok' => true,
            'jenis_surat_tugas_default' => Constants::PERJALAN_DINAS_DALAM_KOTA,
            'target_pengumpulan_at' => '2027-07-25',
        ]);
        $alokasiSppd = AlokasiTranslok::create([
            'kegiatan_id' => $kegSppd->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_PEGAWAI,
            'nip' => $this->pegawaiA->nip,
            'kuota_translok' => 2,
        ]);
        $jadwalSppd = JadwalTranslok::create([
            'alokasi_translok_id' => $alokasiSppd->id,
            'kegiatan_id' => $kegSppd->id,
            'tanggal' => '2027-07-12',
        ]);

        $kegNon = Kegiatan::create([
            'id' => 'KEG-PWA-P06-NON',
            'nama' => 'Kegiatan P06 Non SPPD',
            'pj_kegiatan_id' => $this->pjPegawai->nip,
            'has_translok' => true,
            'jenis_surat_tugas_default' => Constants::NON_SPPD,
        ]);
        $alokasiNon = AlokasiTranslok::create([
            'kegiatan_id' => $kegNon->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_PEGAWAI,
            'nip' => $this->pegawaiA->nip,
            'kuota_translok' => 1,
        ]);
        $jadwalNon = JadwalTranslok::create([
            'alokasi_translok_id' => $alokasiNon->id,
            'kegiatan_id' => $kegNon->id,
            'tanggal' => '2027-07-13',
        ]);

        $kegNonTanpaTranslok = Kegiatan::create([
            'id' => 'KEG-PWA-P06-NON-NO-TL',
            'nama' => 'Kegiatan P06 Non SPPD Tanpa Translok',
            'pj_kegiatan_id' => $this->pjPegawai->nip,
            'has_translok' => false,
            'jenis_surat_tugas_default' => Constants::NON_SPPD,
        ]);
        $alokasiNonTanpaTranslok = AlokasiTranslok::create([
            'kegiatan_id' => $kegNonTanpaTranslok->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_PEGAWAI,
            'nip' => $this->pegawaiA->nip,
            'kuota_translok' => 1,
        ]);
        $jadwalNonTanpaTranslok = JadwalTranslok::create([
            'alokasi_translok_id' => $alokasiNonTanpaTranslok->id,
            'kegiatan_id' => $kegNonTanpaTranslok->id,
            'tanggal' => '2027-07-14',
        ]);

        $tokenA = $this->userA->createToken('pwa-a', ['pwa'])->plainTextToken;
        $tokenPj = $this->userPj->createToken('pwa-pj', ['pwa'])->plainTextToken;

        // Pegawai biasa tidak boleh colek
        $this->pwa($tokenA)->postJson("/api/pwa/alokasi-translok/{$alokasiSppd->id}/remind")->assertStatus(403);
        $this->pwa($tokenA)->postJson("/api/pwa/jadwal-translok/{$jadwalSppd->id}/remind")->assertStatus(403);

        // PJ bisa colek alokasi & jadwal; klik kedua dalam 24 jam ditolak 422
        $this->pwa($tokenPj)->postJson("/api/pwa/alokasi-translok/{$alokasiSppd->id}/remind")
            ->assertOk()
            ->assertJsonPath('sent', true);
        $this->pwa($tokenPj)->postJson("/api/pwa/alokasi-translok/{$alokasiSppd->id}/remind")
            ->assertStatus(422);

        $this->pwa($tokenPj)->postJson("/api/pwa/jadwal-translok/{$jadwalSppd->id}/remind")
            ->assertOk()
            ->assertJsonPath('sent', true);
        $this->pwa($tokenPj)->postJson("/api/pwa/jadwal-translok/{$jadwalSppd->id}/remind")
            ->assertStatus(422);

        // Visum stamped: SPPD 200, Non-SPPD ber-translok 200, Non-SPPD tanpa translok 422
        $this->pwa($tokenA)->postJson("/api/pwa/jadwal-translok/{$jadwalSppd->id}/visum-stamped")
            ->assertOk()
            ->assertJsonPath('data.permissions.can_mark_visum_stamped', false);
        $this->assertNotNull($jadwalSppd->fresh()->visum_dicap_at);

        $this->pwa($tokenA)->postJson("/api/pwa/jadwal-translok/{$jadwalNon->id}/visum-stamped")
            ->assertOk()
            ->assertJsonPath('data.permissions.can_mark_visum_stamped', false);
        $this->assertNotNull($jadwalNon->fresh()->visum_dicap_at);

        $this->pwa($tokenA)->postJson("/api/pwa/jadwal-translok/{$jadwalNonTanpaTranslok->id}/visum-stamped")
            ->assertStatus(422);
    }

    public function test_pwa_offline_first_headers_etag_if_match_idempotency_and_delta_sync(): void
    {
        $token = $this->userA->createToken('pwa-etag', ['pwa'])->plainTextToken;

        $kegiatan = Kegiatan::create([
            'id' => 'KEG-PWA-ETAG',
            'nama' => 'Survei ETag Offline',
            'pj_kegiatan_id' => $this->pjPegawai->nip,
            'has_translok' => true,
            'enforce_kuota_translok' => false,
            'jenis_surat_tugas_default' => Constants::PERJALAN_DINAS_DALAM_KOTA,
            'level_lokasi_pegawai' => Constants::LEVEL_PENUGASAN_NAMA_TEMPAT,
            'tgl_awal_perjadin' => '2026-10-01',
            'tgl_akhir_perjadin' => '2027-06-30',
        ]);

        $penugasan = Penugasan::create([
            'nip' => $this->pegawaiA->nip,
            'nip_pengaju' => $this->pegawaiA->nip,
            'plh_id' => $this->ppkPegawai->nip,
            'kegiatan_id' => $kegiatan->id,
            'tgl_pengajuan_tugas' => '2026-12-17',
            'tgl_mulai_tugas' => '2026-12-18',
            'tgl_akhir_tugas' => '2026-12-18',
            'level_tujuan_penugasan' => Constants::LEVEL_PENUGASAN_NAMA_TEMPAT,
            'nama_tempat_tujuan' => 'UPT BKN Pontianak',
            'jenis_surat_tugas' => Constants::PERJALAN_DINAS_DALAM_KOTA,
            'jenis_peserta' => Constants::JENIS_PESERTA_SURAT_TUGAS_PEGAWAI,
            'grup_id' => (string) \Illuminate\Support\Str::uuid(),
            'transportasi' => 'Kendaraan Pribadi',
        ]);

        // 1. Correlation headers (X-Request-Id, X-Server-Time) & ETag + 304 If-None-Match
        $getRes = $this->pwa($token)->withHeaders([
            'X-Request-Id' => 'req-pwa-etag-001',
        ])->getJson("/api/pwa/penugasan/{$penugasan->id}/laporan-perjadin")
            ->assertOk()
            ->assertHeader('X-Request-Id', 'req-pwa-etag-001');

        $this->assertNotEmpty($getRes->headers->get('X-Server-Time'));
        $initialEtag = (string) $getRes->headers->get('ETag');
        $this->assertNotEmpty($initialEtag);
        $this->assertSame($initialEtag, $getRes->json('data.version_etag'));

        $this->pwa($token)->withHeaders([
            'If-None-Match' => $initialEtag,
        ])->getJson("/api/pwa/penugasan/{$penugasan->id}/laporan-perjadin")
            ->assertStatus(304)
            ->assertHeader('ETag', $initialEtag);

        // 2. If-Match stale -> 412 Precondition Failed with RFC 9457 error metadata
        $staleRes = $this->pwa($token)->withHeaders([
            'If-Match' => '"lp-stale-etag"',
        ])->postJson("/api/pwa/penugasan/{$penugasan->id}/laporan-perjadin", [
            'uraian_kegiatan' => 'Harus ditolak 412',
        ])->assertStatus(412)
            ->assertJsonPath('code', 'PRECONDITION_FAILED')
            ->assertJsonPath('problem_type', 'urn:sipedas:error:precondition-failed')
            ->assertJsonPath('retryable', false);
        $this->assertSame($initialEtag, $staleRes->json('current_etag'));

        // 3. If-Match valid + Idempotency-Key -> 201, replay -> 200 with X-Idempotency-Replayed: true
        $createRes = $this->pwa($token)->withHeaders([
            'If-Match' => $initialEtag,
            'Idempotency-Key' => 'idem-pwa-001',
        ])->postJson("/api/pwa/penugasan/{$penugasan->id}/laporan-perjadin", [
            'uraian_kegiatan' => 'Laporan awal valid',
        ])->assertStatus(201);

        $newEtag = (string) $createRes->headers->get('ETag');
        $this->assertNotSame($initialEtag, $newEtag);

        $this->pwa($token)->withHeaders([
            'Idempotency-Key' => 'idem-pwa-001',
        ])->postJson("/api/pwa/penugasan/{$penugasan->id}/laporan-perjadin", [
            'uraian_kegiatan' => 'Laporan awal valid',
        ])->assertOk()
            ->assertHeader('X-Idempotency-Replayed', 'true')
            ->assertHeader('ETag', $newEtag);

        // 4. Delta sync updated_since
        $futureIso = urlencode(now()->addMinute()->toIso8601String());
        $this->pwa($token)->getJson("/api/pwa/penugasan?scope=mine&updated_since={$futureIso}")
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $pastIso = urlencode(now()->subMinute()->toIso8601String());
        $this->pwa($token)->getJson("/api/pwa/penugasan?scope=mine&updated_since={$pastIso}")
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }
}
