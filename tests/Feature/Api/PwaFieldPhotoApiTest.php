<?php

namespace Tests\Feature\Api;

use App\Models\FieldPhoto;
use App\Models\Kegiatan;
use App\Models\LaporanPerjadin;
use App\Models\NomorSurat;
use App\Models\Pegawai;
use App\Models\Penugasan;
use App\Models\RiwayatPengajuan;
use App\Models\User;
use App\Supports\Constants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class PwaFieldPhotoApiTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected User $otherUser;

    protected Pegawai $pegawai;

    protected Penugasan $penugasan;

    protected string $token;

    protected string $otherToken;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'pwa.enabled' => true,
            'pwa.field_photos_disk' => 's3',
            'pwa.field_photos_preview_ttl_minutes' => 60,
        ]);

        Storage::fake('s3');
        Storage::fake('public');

        $this->pegawai = Pegawai::create([
            'nama' => 'Budi Lapangan',
            'nip' => '199505052020011001',
            'nip9' => '340059001',
            'golongan' => 'a',
            'pangkat' => 'III',
            'jabatan' => 'Statistisi Ahli Pertama',
            'email' => 'budi.lapangan@bps.go.id',
            'unit_kerja' => 'IPDS',
            'panggilan' => 'Budi',
            'nomor_wa' => '081234560001',
        ]);

        $otherPegawai = Pegawai::create([
            'nama' => 'Siti Rekan',
            'nip' => '199606062020012002',
            'nip9' => '340059002',
            'golongan' => 'a',
            'pangkat' => 'III',
            'jabatan' => 'Statistisi Ahli Pertama',
            'email' => 'siti.rekan@bps.go.id',
            'unit_kerja' => 'IPDS',
            'panggilan' => 'Siti',
            'nomor_wa' => '081234560002',
        ]);

        $this->user = User::factory()->create(['email' => $this->pegawai->email]);
        $this->otherUser = User::factory()->create(['email' => $otherPegawai->email]);

        $this->token = $this->user->createToken('pwa-test', ['pwa'])->plainTextToken;
        $this->otherToken = $this->otherUser->createToken('pwa-test', ['pwa'])->plainTextToken;

        Kegiatan::create([
            'id' => 'KEG-SBR-TEST',
            'nama' => 'Pemeriksaan Data SBR pasca SE',
            'pj_kegiatan_id' => $this->pegawai->nip,
        ]);

        $nomorSt = NomorSurat::create([
            'nomor' => 7001,
            'sub_nomor' => null,
            'jenis' => Constants::JENIS_NOMOR_SURAT_TUGAS,
            'tanggal_nomor' => '2026-12-09',
            'tahun' => 2026,
        ]);

        $this->penugasan = Penugasan::create([
            'id' => 7001,
            'nip' => $this->pegawai->nip,
            'kegiatan_id' => 'KEG-SBR-TEST',
            'tgl_pengajuan_tugas' => '2026-12-09',
            'tgl_mulai_tugas' => '2026-12-10',
            'tgl_akhir_tugas' => '2026-12-14',
            'level_tujuan_penugasan' => 'Kecamatan',
            'nama_tempat_tujuan' => 'Jongkat',
            'nip_pengaju' => $this->pegawai->nip,
            'jenis_surat_tugas' => Constants::NON_SPPD,
            'jenis_peserta' => 'Individu',
            'surat_tugas_id' => $nomorSt->id,
            'plh_id' => $this->pegawai->nip,
            'transportasi' => null,
        ]);

        RiwayatPengajuan::create([
            'penugasan_id' => $this->penugasan->id,
            'status' => Constants::STATUS_PENGAJUAN_DISETUJUI,
            'last_status_timestamp' => now(),
        ]);
    }

    public function test_upload_idempotent_s3_provenance_signed_preview_and_dashboard_count(): void
    {
        $headers = ['Authorization' => "Bearer {$this->token}"];
        $clientUuid = (string) Str::uuid();
        $file = UploadedFile::fake()->image('sei-nipah.jpg', 640, 480);

        $createRes = $this->withHeaders($headers)->post('/api/pwa/field-photos', [
            'foto' => $file,
            'client_uuid' => $clientUuid,
            'captured_at' => '2026-12-10T14:25:00+07:00',
            'device_latitude' => 0.066299,
            'device_longitude' => 109.199213,
            'accuracy_m' => 7.5,
            'effective_taken_at' => '2026-12-10T14:25:00+07:00',
            'effective_latitude' => 0.066299,
            'effective_longitude' => 109.199213,
            'coord_source' => FieldPhoto::SOURCE_GPS_DEVICE,
            'time_source' => FieldPhoto::SOURCE_DEVICE_CLOCK,
            'alamat_terdeteksi' => 'Jl. Raya Jungkat, Sei Nipah, Jongkat',
            'catatan' => 'Verifikasi usaha kuliner donat.',
        ]);

        $createRes->assertStatus(201)
            ->assertJsonPath('data.status', FieldPhoto::STATUS_UNLINKED)
            ->assertJsonPath('data.storage_disk', 's3')
            ->assertJsonPath('data.is_manual_override', false)
            ->assertJsonPath('data.suggested_penugasans.0.penugasan_id', $this->penugasan->id);

        $photoId = (int) $createRes->json('data.id');
        $storageKey = (string) $createRes->json('data.storage_key');
        $previewUrl = (string) $createRes->json('data.preview_url');

        Storage::disk('s3')->assertExists($storageKey);

        // Idempotent retry by same user returns 200 without duplicating S3 object
        $this->withHeaders($headers)->post('/api/pwa/field-photos', [
            'foto' => UploadedFile::fake()->image('sei-nipah-dup.jpg', 640, 480),
            'client_uuid' => $clientUuid,
            'effective_taken_at' => '2026-12-10T14:25:00+07:00',
            'coord_source' => FieldPhoto::SOURCE_GPS_DEVICE,
            'time_source' => FieldPhoto::SOURCE_DEVICE_CLOCK,
        ])->assertOk()->assertJsonPath('data.id', $photoId);

        // Different user reusing client_uuid is rejected with 409
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => "Bearer {$this->otherToken}"])
            ->post('/api/pwa/field-photos', [
                'foto' => UploadedFile::fake()->image('hijack.jpg', 640, 480),
                'client_uuid' => $clientUuid,
                'effective_taken_at' => '2026-12-10T14:25:00+07:00',
                'coord_source' => FieldPhoto::SOURCE_GPS_DEVICE,
                'time_source' => FieldPhoto::SOURCE_DEVICE_CLOCK,
            ])->assertStatus(409);

        // Dashboard reports 1 unlinked photo
        $this->app['auth']->forgetGuards();
        $this->withHeaders($headers)
            ->getJson('/api/pwa/dashboard')
            ->assertOk()
            ->assertJsonPath('data.field_photos_summary.unlinked_count', 1);

        // Signed preview route streams image cleanly without Bearer header
        $this->get($previewUrl)->assertOk();

        // Unsigned direct hit is rejected 403
        $unsignedUrl = explode('?', $previewUrl)[0];
        $this->get($unsignedUrl)->assertStatus(403);
    }

    public function test_manual_override_preserves_origin_provenance_batch_link_unlink_and_pdf_print(): void
    {
        $headers = ['Authorization' => "Bearer {$this->token}"];

        $p1 = $this->withHeaders($headers)->post('/api/pwa/field-photos', [
            'foto' => UploadedFile::fake()->image('day1.jpg', 640, 480),
            'client_uuid' => (string) Str::uuid(),
            'captured_at' => '2026-12-10T14:00:00+07:00',
            'device_latitude' => 0.060000,
            'device_longitude' => 109.190000,
            'effective_taken_at' => '2026-12-10T14:00:00+07:00',
            'effective_latitude' => 0.060000,
            'effective_longitude' => 109.190000,
            'coord_source' => FieldPhoto::SOURCE_GPS_DEVICE,
            'time_source' => FieldPhoto::SOURCE_DEVICE_CLOCK,
            'alamat_terdeteksi' => 'Desa Sei Nipah, Jongkat',
        ])->assertStatus(201)->json('data.id');

        $p2 = $this->withHeaders($headers)->post('/api/pwa/field-photos', [
            'foto' => UploadedFile::fake()->image('day2.jpg', 640, 480),
            'client_uuid' => (string) Str::uuid(),
            'captured_at' => '2026-12-11T13:59:00+07:00',
            'device_latitude' => 0.062340,
            'device_longitude' => 109.205190,
            'effective_taken_at' => '2026-12-11T13:59:00+07:00',
            'effective_latitude' => 0.062340,
            'effective_longitude' => 109.205190,
            'coord_source' => FieldPhoto::SOURCE_GPS_DEVICE,
            'time_source' => FieldPhoto::SOURCE_DEVICE_CLOCK,
            'alamat_terdeteksi' => 'Desa Sei Nipah, Jongkat',
        ])->assertStatus(201)->json('data.id');

        // 7-tap manual adjustment updates effective fields while preserving origin device snapshot
        $this->withHeaders($headers)->patchJson("/api/pwa/field-photos/{$p1}", [
            'effective_taken_at' => '2026-12-10T14:25:00+07:00',
            'effective_latitude' => 0.066299,
            'effective_longitude' => 109.199213,
            'coord_source' => FieldPhoto::SOURCE_MANUAL_ADJUSTED,
            'time_source' => FieldPhoto::SOURCE_MANUAL_ADJUSTED,
        ])->assertOk()
            ->assertJsonPath('data.is_manual_override', true)
            ->assertJsonPath('data.device_latitude', 0.06)
            ->assertJsonPath('data.effective_latitude', 0.066299)
            ->assertJsonPath('data.coord_source', FieldPhoto::SOURCE_MANUAL_ADJUSTED)
            ->assertJsonPath('data.time_source', FieldPhoto::SOURCE_MANUAL_ADJUSTED);

        // Batch link both S3 photos atomically to penugasan #7001
        $this->withHeaders($headers)->postJson('/api/pwa/field-photos/link-batch', [
            'penugasan_id' => $this->penugasan->id,
            'photo_ids' => [$p1, $p2],
        ])->assertOk()
            ->assertJsonCount(2, 'data');

        $laporan = LaporanPerjadin::where('penugasan_id', $this->penugasan->id)->firstOrFail();
        $this->assertCount(2, $laporan->foto_dokumentasi);

        // Print PDF renders S3 photos via base64 cleanly
        $pdfRes = $this->get("/cetak/laporan-perjadin/{$this->penugasan->id}?format=pdf");
        $pdfRes->assertOk();
        $this->assertStringStartsWith('%PDF-', (string) $pdfRes->getContent());

        // HTML print shows adjusted effective coordinates (not Camat preset fallback)
        $this->get("/cetak/laporan-perjadin/{$this->penugasan->id}")
            ->assertOk()
            ->assertSee('0.066299, 109.199213');

        // Unlink returns photo to UNLINKED inbox without deleting S3 object
        $p1Key = (string) FieldPhoto::findOrFail($p1)->storage_key;
        $this->withHeaders($headers)->postJson("/api/pwa/field-photos/{$p1}/unlink")
            ->assertOk()
            ->assertJsonPath('data.status', FieldPhoto::STATUS_UNLINKED);

        Storage::disk('s3')->assertExists($p1Key);
        $this->assertCount(1, $laporan->fresh()->foto_dokumentasi);

        // Delete removes DB row & S3 object
        $this->withHeaders($headers)->deleteJson("/api/pwa/field-photos/{$p1}")->assertOk();
        $this->assertDatabaseMissing('field_photos', ['id' => $p1]);
        Storage::disk('s3')->assertMissing($p1Key);
    }

    public function test_other_user_cannot_modify_or_link_unowned_field_photo(): void
    {
        $ownerHeaders = ['Authorization' => "Bearer {$this->token}"];
        $otherHeaders = ['Authorization' => "Bearer {$this->otherToken}"];

        $photoId = $this->withHeaders($ownerHeaders)->post('/api/pwa/field-photos', [
            'foto' => UploadedFile::fake()->image('private.jpg', 640, 480),
            'client_uuid' => (string) Str::uuid(),
            'effective_taken_at' => '2026-12-10T14:00:00+07:00',
            'coord_source' => FieldPhoto::SOURCE_GPS_DEVICE,
            'time_source' => FieldPhoto::SOURCE_DEVICE_CLOCK,
        ])->assertStatus(201)->json('data.id');

        $this->app['auth']->forgetGuards();
        $this->withHeaders($otherHeaders)->patchJson("/api/pwa/field-photos/{$photoId}", [
            'catatan' => 'Unauthorized edit',
        ])->assertStatus(403);

        $this->withHeaders($otherHeaders)->deleteJson("/api/pwa/field-photos/{$photoId}")
            ->assertStatus(403);

        $this->withHeaders($otherHeaders)->postJson("/api/pwa/field-photos/{$photoId}/link", [
            'penugasan_id' => $this->penugasan->id,
        ])->assertStatus(403);
    }

    public function test_linking_field_photo_initializes_canonical_isi_kegiatan_with_items_array(): void
    {
        $headers = ['Authorization' => "Bearer {$this->token}"];

        $photoId = $this->withHeaders($headers)->post('/api/pwa/field-photos', [
            'foto' => UploadedFile::fake()->image('canonical.jpg', 640, 480),
            'client_uuid' => (string) Str::uuid(),
            'effective_taken_at' => '2026-12-10T10:00:00+07:00',
            'coord_source' => FieldPhoto::SOURCE_GPS_DEVICE,
            'time_source' => FieldPhoto::SOURCE_DEVICE_CLOCK,
        ])->assertStatus(201)->json('data.id');

        $this->withHeaders($headers)->postJson("/api/pwa/field-photos/{$photoId}/link", [
            'penugasan_id' => $this->penugasan->id,
        ])->assertOk();

        $laporan = LaporanPerjadin::where('penugasan_id', $this->penugasan->id)->firstOrFail();
        $this->assertSame('harian', $laporan->isi_kegiatan['mode_laporan'] ?? null);
        $this->assertSame([], $laporan->isi_kegiatan['items'] ?? null);
        $this->assertNotEmpty($laporan->isi_kegiatan['foto_metadata'] ?? []);
    }

    public function test_signed_preview_url_exposes_cors_header_for_allowed_pwa_origin(): void
    {
        config(['cors.allowed_origins' => ['https://dokterv.dvlpid.my.id']]);
        $headers = ['Authorization' => "Bearer {$this->token}"];

        $previewUrl = $this->withHeaders($headers)->post('/api/pwa/field-photos', [
            'foto' => UploadedFile::fake()->image('share-cors.jpg', 640, 480),
            'client_uuid' => (string) Str::uuid(),
            'effective_taken_at' => '2026-12-10T10:00:00+07:00',
            'coord_source' => FieldPhoto::SOURCE_GPS_DEVICE,
            'time_source' => FieldPhoto::SOURCE_DEVICE_CLOCK,
        ])->assertStatus(201)->json('data.preview_url');

        $this->assertNotEmpty($previewUrl);

        $response = $this->withHeaders(['Origin' => 'https://dokterv.dvlpid.my.id'])
            ->get($previewUrl);

        $response->assertOk();
        $response->assertHeader('Access-Control-Allow-Origin', 'https://dokterv.dvlpid.my.id');
    }

    public function test_search_filter_and_batch_delete_respect_ownership(): void
    {
        $ownerHeaders = ['Authorization' => "Bearer {$this->token}"];
        $otherHeaders = ['Authorization' => "Bearer {$this->otherToken}"];

        $p1Res = $this->withHeaders($ownerHeaders)->post('/api/pwa/field-photos', [
            'foto' => UploadedFile::fake()->image('a.jpg', 400, 400),
            'client_uuid' => (string) Str::uuid(),
            'effective_taken_at' => '2026-12-10T10:00:00+07:00',
            'coord_source' => FieldPhoto::SOURCE_GPS_DEVICE,
            'time_source' => FieldPhoto::SOURCE_DEVICE_CLOCK,
            'alamat_terdeteksi' => 'Sungai Pinyuh, Mempawah',
        ])->assertStatus(201);
        $p1 = $p1Res->json('data.id');
        $k1 = (string) $p1Res->json('data.storage_key');

        $p2Res = $this->withHeaders($ownerHeaders)->post('/api/pwa/field-photos', [
            'foto' => UploadedFile::fake()->image('b.jpg', 400, 400),
            'client_uuid' => (string) Str::uuid(),
            'effective_taken_at' => '2026-12-10T11:00:00+07:00',
            'coord_source' => FieldPhoto::SOURCE_GPS_DEVICE,
            'time_source' => FieldPhoto::SOURCE_DEVICE_CLOCK,
            'alamat_terdeteksi' => 'Jongkat, Mempawah',
        ])->assertStatus(201);
        $p2 = $p2Res->json('data.id');
        $k2 = (string) $p2Res->json('data.storage_key');

        // Search ?q=pinyuh hanya mengembalikan p1
        $this->withHeaders($ownerHeaders)->getJson('/api/pwa/field-photos?q=pinyuh')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $p1);

        // User lain ditolak 403
        $this->app['auth']->forgetGuards();
        $this->withHeaders($otherHeaders)->postJson('/api/pwa/field-photos/delete-batch', [
            'photo_ids' => [$p1, $p2],
        ])->assertStatus(403);

        // Pemilik berhasil hapus batch (DB + objek storage)
        $this->app['auth']->forgetGuards();
        $this->withHeaders($ownerHeaders)->postJson('/api/pwa/field-photos/delete-batch', [
            'photo_ids' => [$p1, $p2],
        ])->assertOk()->assertJsonPath('data.deleted', 2);

        $this->assertDatabaseMissing('field_photos', ['id' => $p1]);
        $this->assertDatabaseMissing('field_photos', ['id' => $p2]);
        Storage::disk('s3')->assertMissing($k1);
        Storage::disk('s3')->assertMissing($k2);
    }
}
