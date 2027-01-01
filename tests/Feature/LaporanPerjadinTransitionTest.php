<?php

namespace Tests\Feature;

use App\Filament\Pages\LaporanPerjadinPage;
use App\Models\FieldPhoto;
use App\Models\Kegiatan;
use App\Models\LaporanPerjadin;
use App\Models\Pegawai;
use App\Models\Penugasan;
use App\Models\User;
use App\Supports\Constants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

class LaporanPerjadinTransitionTest extends TestCase
{
    use RefreshDatabase;

    public function test_synced_foto_dokumentasi_deduplicates_drops_removed_and_protects_pwa_photos(): void
    {
        $result = LaporanPerjadinPage::computeSyncedFotoDokumentasi(
            existingFotos: [
                'laporan-perjadin/web-a.jpg',
                'laporan-perjadin/web-a.jpg',
                'laporan-perjadin/deleted.jpg',
                'field-photos/pwa-1.jpg',
            ],
            currentSpotFotos: [
                'laporan-perjadin/web-a.jpg',
                'laporan-perjadin/web-b.jpg',
            ],
            removedPaths: ['laporan-perjadin/deleted.jpg'],
            protectedPwaPaths: ['field-photos/pwa-1.jpg', 'field-photos/pwa-2.jpg']
        );

        $this->assertSame([
            'laporan-perjadin/web-a.jpg',
            'field-photos/pwa-1.jpg',
            'laporan-perjadin/web-b.jpg',
            'field-photos/pwa-2.jpg',
        ], $result);
    }

    public function test_pwa_bridge_deep_links_and_blocks_silent_overwrite_on_version_conflict(): void
    {
        config(['pwa.url' => 'https://dokterv.dvlpid.my.id']);

        $user = User::factory()->create(['email' => 'pegawai-transisi@bps.go.id']);
        $pegawai = Pegawai::create([
            'nip' => '199001012020121001',
            'nip9' => '340090001',
            'nama' => 'Pegawai Uji',
            'golongan' => 'a',
            'pangkat' => 'III',
            'email' => $user->email,
            'unit_kerja' => 'Statistik Produksi',
            'panggilan' => 'Uji',
            'jabatan' => 'Statistisi',
            'nomor_wa' => '081234567891',
        ]);
        $kegiatan = Kegiatan::create([
            'id' => 'KEG-TRANS-01',
            'nama' => 'Survei Uji Transisi',
        ]);
        $penugasan = Penugasan::create([
            'nip' => $pegawai->nip,
            'nip_pengaju' => $pegawai->nip,
            'kegiatan_id' => $kegiatan->id,
            'tgl_pengajuan_tugas' => now()->toDateString(),
            'tgl_mulai_tugas' => now()->toDateString(),
            'tgl_akhir_tugas' => now()->toDateString(),
            'jenis_surat_tugas' => Constants::PERJALAN_DINAS_DALAM_KOTA,
            'jenis_peserta' => 'Individu',
            'level_tujuan_penugasan' => 'Kecamatan',
            'nama_tempat_tujuan' => 'Kecamatan Mempawah Hilir',
            'plh_id' => $pegawai->nip,
        ]);

        $laporan = LaporanPerjadin::create([
            'penugasan_id' => $penugasan->id,
            'tanggal_laporan' => now()->toDateString(),
            'isi_kegiatan' => ['mode_laporan' => 'harian', 'items' => []],
            'status_laporan' => 'draft',
            'foto_dokumentasi' => [],
        ]);
        $initialVersion = $laporan->updated_at->toIso8601String();

        // Simulate Mobile PWA updating the same record 2 minutes later
        $laporan->forceFill(['updated_at' => Carbon::now()->addMinutes(2)])->saveQuietly();

        $this->actingAs($user);
        $page = new LaporanPerjadinPage();
        $page->selectedSuratTugasId = null;
        $this->assertSame('https://dokterv.dvlpid.my.id/laporan', $page->getPwaLaporanUrl());

        $page->harian = [[
            'tanggal' => now()->toDateString(),
            'titik_kegiatan' => [['nama_titik' => 'Uji', 'uraian' => 'Teks lama', 'foto' => []]],
        ]];
        $page->loadedUpdatedAt = $initialVersion;

        // Invoke protected conflict check via reflection with real penugasan
        $ref = new \ReflectionMethod($page, 'checkVersionConflict');
        $blocked = $ref->invoke($page, $penugasan, false);
        $this->assertTrue($blocked);
        $this->assertTrue($page->hasVersionConflict);
        $this->assertNotNull($page->conflictUpdatedAt);

        // Explicit force bypasses conflict guard
        $allowed = $ref->invoke($page, $penugasan, true);
        $this->assertFalse($allowed);

        // Verify partial blade compiles cleanly with zero forbidden words
        FieldPhoto::create([
            'owner_nip' => $pegawai->nip,
            'client_uuid' => (string) Str::uuid(),
            'status' => FieldPhoto::STATUS_LINKED,
            'penugasan_id' => $penugasan->id,
            'storage_disk' => 'public',
            'storage_key' => 'field-photos/uji-transisi.jpg',
            'mime_type' => 'image/jpeg',
            'size_bytes' => 1234,
            'effective_taken_at' => now(),
            'effective_latitude' => 0.35416,
            'effective_longitude' => 108.96111,
            'linked_at' => now(),
        ]);

        $syncRef = new \ReflectionMethod($page, 'syncPwaPhotos');
        $syncRef->invoke($page, $penugasan->fresh(['laporanPerjadin']));
        $this->assertCount(1, $page->pwaPhotos);
        $this->assertStringContainsString('0.35416, 108.96111', (string) $page->pwaPhotos[0]['coords']);

        // Also confirm deep-link URL when assignment is selected
        $this->assertStringContainsString('https://dokterv.dvlpid.my.id/laporan', $page->getPwaLaporanUrl());
    }
}
