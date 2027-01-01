<?php

namespace Tests\Feature\Api;

use App\Models\FieldPhoto;
use App\Models\Kegiatan;
use App\Models\Pegawai;
use App\Models\Penugasan;
use App\Models\RiwayatPengajuan;
use App\Models\User;
use App\Services\FiscalYearScopeService;
use App\Supports\Constants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

class FiscalYearRolloverApiTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected Pegawai $pegawai;

    protected string $token;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'pwa.enabled' => true,
            'pwa.fiscal_cutoff_grace_days' => 0,
        ]);

        $this->pegawai = Pegawai::create([
            'nama' => 'Tester Multi Tahun',
            'nip' => '199401012020011009',
            'nip9' => '340059009',
            'golongan' => 'a',
            'pangkat' => 'III',
            'jabatan' => 'Statistisi',
            'email' => 'multitahun@bps.go.id',
            'unit_kerja' => 'IPDS',
            'panggilan' => 'Tester',
            'nomor_wa' => '081234569999',
        ]);

        $this->user = User::factory()->create(['email' => $this->pegawai->email]);
        $this->token = $this->user->createToken('pwa-test', ['pwa'])->plainTextToken;

        Kegiatan::create([
            'id' => 'KEG-FY-26',
            'nama' => 'Survei Akhir 2026',
            'pj_kegiatan_id' => $this->pegawai->nip,
        ]);
        Kegiatan::create([
            'id' => 'KEG-FY-CROSS',
            'nama' => 'Survei Lintas Tahun 2026-2027',
            'pj_kegiatan_id' => $this->pegawai->nip,
        ]);
        Kegiatan::create([
            'id' => 'KEG-FY-27',
            'nama' => 'Survei Awal 2027',
            'pj_kegiatan_id' => $this->pegawai->nip,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function createPenugasan(string $kegiatanId, string $start, string $end): Penugasan
    {
        $p = Penugasan::create([
            'nip' => $this->pegawai->nip,
            'nip_pengaju' => $this->pegawai->nip,
            'kegiatan_id' => $kegiatanId,
            'tgl_pengajuan_tugas' => $start,
            'tgl_mulai_tugas' => $start,
            'tgl_akhir_tugas' => $end,
            'level_tujuan_penugasan' => 'Kecamatan',
            'nama_tempat_tujuan' => 'Kecamatan Uji',
            'jenis_surat_tugas' => Constants::PERJALAN_DINAS_DALAM_KOTA,
            'jenis_peserta' => 'Individu',
            'plh_id' => $this->pegawai->nip,
            'transportasi' => null,
        ]);

        RiwayatPengajuan::create([
            'penugasan_id' => $p->id,
            'status' => Constants::STATUS_PENGAJUAN_DISETUJUI,
            'last_status_timestamp' => now(),
        ]);

        return $p;
    }

    protected function createPhoto(string $takenAt, string $status = FieldPhoto::STATUS_UNLINKED): FieldPhoto
    {
        return FieldPhoto::create([
            'user_id' => $this->user->id,
            'nip' => $this->pegawai->nip,
            'client_uuid' => (string) Str::uuid(),
            'status' => $status,
            'storage_disk' => 's3',
            'storage_key' => 'field-photos/'.Str::uuid().'.jpg',
            'mime_type' => 'image/jpeg',
            'size_bytes' => 1024,
            'sha256' => hash('sha256', Str::random(16)),
            'effective_taken_at' => $takenAt,
            'coord_source' => 'GPS_DEVICE',
            'time_source' => 'DEVICE_CLOCK',
        ]);
    }

    public function test_rollover_to_2027_scopes_dashboard_and_lists_to_active_year_and_keeps_cross_year_st(): void
    {
        Carbon::setTestNow(Carbon::create(2027, 1, 2, 9, 0, 0, 'Asia/Jakarta'));

        $st2026 = $this->createPenugasan('KEG-FY-26', '2026-11-10', '2026-11-12');
        $stCross = $this->createPenugasan('KEG-FY-CROSS', '2026-12-29', '2027-01-02');
        $st2027 = $this->createPenugasan('KEG-FY-27', '2027-01-02', '2027-01-03');

        $photo2026 = $this->createPhoto('2026-12-10 10:00:00');
        $photo2027 = $this->createPhoto('2027-01-02 08:30:00');

        // Dashboard default tahun 2027: hanya ST lintas tahun + ST 2027, dan foto 2027 saja
        $dash = $this->withToken($this->token)->getJson('/api/pwa/dashboard')->assertOk();
        $dash->assertJsonPath('data.fiscal_context.tahun_aktif', 2027)
            ->assertJsonPath('data.fiscal_context.tahun', 2027)
            ->assertJsonPath('data.fiscal_context.is_archived', false)
            ->assertJsonPath('data.laporan_summary.belum_dibuat', 2)
            ->assertJsonPath('data.field_photos_summary.unlinked_count', 1)
            ->assertJsonPath('data.archive_summary.previous_year', 2026)
            ->assertJsonPath('data.archive_summary.archived_penugasan_count', 1)
            ->assertJsonPath('data.archive_summary.archived_photos_count', 1)
            ->assertJsonPath('data.archive_summary.has_archived_data', true);

        // Penugasan default 2027: memuat ST lintas tahun & ST 2027, mengecualikan ST murni 2026
        $activeList = $this->withToken($this->token)->getJson('/api/pwa/penugasan')->assertOk();
        $activeIds = collect($activeList->json('data'))->pluck('id')->all();
        $this->assertContains($stCross->id, $activeIds);
        $this->assertContains($st2027->id, $activeIds);
        $this->assertNotContains($st2026->id, $activeIds);
        $activeList->assertJsonPath('meta.tahun_aktif', 2027)
            ->assertJsonPath('meta.is_archived', false)
            ->assertJsonPath('meta.available_years', [2027, 2026]);

        // Penugasan arsip 2026: memuat ST 2026 + ST lintas tahun, is_archived = true
        $archiveList = $this->withToken($this->token)->getJson('/api/pwa/penugasan?tahun=2026')->assertOk();
        $archiveIds = collect($archiveList->json('data'))->pluck('id')->all();
        $this->assertContains($st2026->id, $archiveIds);
        $this->assertContains($stCross->id, $archiveIds);
        $this->assertNotContains($st2027->id, $archiveIds);
        $archiveList->assertJsonPath('meta.is_archived', true);

        // Foto aktif UNLINKED hanya foto 2027; tab ARCHIVED memuat foto 2026 tanpa mutasi DB
        $activePhotos = $this->withToken($this->token)->getJson('/api/pwa/field-photos?status=UNLINKED')->assertOk();
        $this->assertSame([$photo2027->id], collect($activePhotos->json('data'))->pluck('id')->all());

        $archivedPhotos = $this->withToken($this->token)->getJson('/api/pwa/field-photos?status=ARCHIVED')->assertOk();
        $this->assertSame([$photo2026->id], collect($archivedPhotos->json('data'))->pluck('id')->all());
        $archivedPhotos->assertJsonPath('data.0.is_archived', true)
            ->assertJsonPath('data.0.fiscal_year', 2026);
        $this->assertSame(FieldPhoto::STATUS_UNLINKED, $photo2026->fresh()->status);
    }

    public function test_grace_days_keeps_previous_year_active_in_early_january(): void
    {
        config(['pwa.fiscal_cutoff_grace_days' => 10]);
        $service = app(FiscalYearScopeService::class);

        $this->assertSame(2026, $service->activeYear(Carbon::create(2027, 1, 5, 10, 0, 0, 'Asia/Jakarta')));
        $this->assertSame(2027, $service->activeYear(Carbon::create(2027, 1, 11, 10, 0, 0, 'Asia/Jakarta')));
    }
}
