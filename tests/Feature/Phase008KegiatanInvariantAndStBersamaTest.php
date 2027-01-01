<?php

namespace Tests\Feature;

use App\Filament\Resources\PenugasanResource;
use App\Filament\Resources\PenugasanResource\Pages\ListPenugasans;
use App\Models\AlokasiTranslok;
use App\Models\JadwalTranslok;
use App\Models\Kegiatan;
use App\Models\KegiatanManmit;
use App\Models\Mitra;
use App\Models\Pegawai;
use App\Models\Pengaturan;
use App\Models\Penugasan;
use App\Models\Setting;
use App\Services\SuratTugas\SuratTugasService;
use App\Services\SuratTugas\TranslokQuotaService;
use App\Services\SuratTugas\TranslokScheduleService;
use App\Supports\Constants;
use Filament\Schemas\Schema;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class Phase008KegiatanInvariantAndStBersamaTest extends TestCase
{
    use RefreshDatabase;

    private Pegawai $plh;

    private Pegawai $pj;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::updateOrCreate(['key' => 'whatsapp_notification_enabled'], ['value' => '0']);
        Setting::updateOrCreate(['key' => 'st_approval_mode'], ['value' => 'ppspm_only']);
        Setting::updateOrCreate(['key' => 'st_non_sppd_mode'], ['value' => 'auto_approve_notify']);

        $this->plh = Pegawai::factory()->create([
            'nip' => '196908031992111001',
            'nama' => 'Kepala Satker Phase8',
            'email' => 'kepala.p8@bps.go.id',
        ]);
        Pengaturan::create([
            'key' => 'ID_PLH_DEFAULT',
            'nilai' => $this->plh->nip,
            'deskripsi' => 'PLH Default Test',
        ]);

        $this->pj = Pegawai::factory()->create([
            'nip' => '198801012015011001',
            'nama' => 'PJ Phase8',
            'email' => 'pj.p8@bps.go.id',
        ]);
    }

    public function test_auto_inherits_jenis_surat_tugas_when_omitted_from_payload(): void
    {
        $pegawai = Pegawai::factory()->create(['nip' => '199101012020011001', 'nama' => 'Pegawai Inherit']);

        $kegiatan = Kegiatan::create([
            'id' => 'keg-paket-meeting-inherit',
            'nama' => 'Pelatihan Hotel Paket Meeting',
            'pj_kegiatan_id' => $this->pj->nip,
            'jenis_surat_tugas_default' => Constants::PERJALANAN_DINAS_PAKET_MEETING,
            'has_translok' => false,
            'tgl_awal_perjadin' => '2026-12-14',
            'tgl_akhir_perjadin' => '2026-12-16',
        ]);

        $created = app(SuratTugasService::class)->create([
            'kegiatan_id' => $kegiatan->id,
            'nips' => [$pegawai->nip],
            'tgl_mulai_tugas' => '2026-12-14',
            'tgl_akhir_tugas' => '2026-12-14',
            'level_tujuan_penugasan' => Constants::LEVEL_PENUGASAN_NAMA_TEMPAT,
            'nama_tempat_tujuan' => 'Hotel Orchardz',
            'transportasi' => Constants::TRANSPORTASI_KENDARAAN_UMUM,
        ], $this->pj->nip);

        $this->assertCount(1, $created);
        $this->assertSame(Constants::PERJALANAN_DINAS_PAKET_MEETING, $created[0]->jenis_surat_tugas);
    }

    public function test_rejects_mismatched_jenis_surat_tugas_in_both_directions_across_create_update_revisi_and_quota(): void
    {
        $pegawai = Pegawai::factory()->create(['nip' => '199101012020011002', 'nama' => 'Pegawai TwoWay']);

        $kegPdk = Kegiatan::create([
            'id' => 'keg-pdk-strict',
            'nama' => 'Pendataan PDK Ketat',
            'pj_kegiatan_id' => $this->pj->nip,
            'jenis_surat_tugas_default' => Constants::PERJALAN_DINAS_DALAM_KOTA,
            'has_translok' => false,
            'tgl_awal_perjadin' => '2026-12-14',
            'tgl_akhir_perjadin' => '2026-12-18',
        ]);

        $kegNonSppd = Kegiatan::create([
            'id' => 'keg-non-sppd-strict',
            'nama' => 'Rapat Zoom Non-SPPD',
            'pj_kegiatan_id' => $this->pj->nip,
            'jenis_surat_tugas_default' => Constants::NON_SPPD,
            'has_translok' => false,
            'tgl_awal_perjadin' => '2026-12-14',
            'tgl_akhir_perjadin' => '2026-12-18',
        ]);

        $service = app(SuratTugasService::class);
        $quotaService = app(TranslokQuotaService::class);

        // 1. PDK Kegiatan rejects NON_SPPD & PAKET_MEETING on create
        foreach ([Constants::NON_SPPD, Constants::PERJALANAN_DINAS_PAKET_MEETING] as $wrongJenis) {
            try {
                $service->create([
                    'kegiatan_id' => $kegPdk->id,
                    'jenis_surat_tugas' => $wrongJenis,
                    'nips' => [$pegawai->nip],
                    'tgl_mulai_tugas' => '2026-12-14',
                    'tgl_akhir_tugas' => '2026-12-14',
                    'level_tujuan_penugasan' => Constants::LEVEL_PENUGASAN_TANPA_LOKASI,
                ], $this->pj->nip);
                $this->fail("Expected ValidationException for {$wrongJenis} on PDK kegiatan");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('jenis_surat_tugas', $e->errors());
            }
        }

        // 2. NON_SPPD Kegiatan rejects PDK on create
        try {
            $service->create([
                'kegiatan_id' => $kegNonSppd->id,
                'jenis_surat_tugas' => Constants::PERJALAN_DINAS_DALAM_KOTA,
                'nips' => [$pegawai->nip],
                'tgl_mulai_tugas' => '2026-12-14',
                'tgl_akhir_tugas' => '2026-12-14',
                'level_tujuan_penugasan' => Constants::LEVEL_PENUGASAN_TANPA_LOKASI,
            ], $this->pj->nip);
            $this->fail('Expected ValidationException for PDK on NON_SPPD kegiatan');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('jenis_surat_tugas', $e->errors());
        }

        // 3. Quota service rejects 2-way mismatch
        $quotaMismatch = $quotaService->validateAllocation($kegPdk, Constants::NON_SPPD, [$pegawai->nip], [], 1);
        $this->assertFalse($quotaMismatch['eligible']);
        $this->assertArrayHasKey('translok_quota', $quotaMismatch['errors']);

        // 4. Create valid PDK penugasan, then test update() & ajukanRevisi() rejection
        $penugasan = $service->create([
            'kegiatan_id' => $kegPdk->id,
            'nips' => [$pegawai->nip],
            'tgl_mulai_tugas' => '2026-12-14',
            'tgl_akhir_tugas' => '2026-12-14',
            'level_tujuan_penugasan' => Constants::LEVEL_PENUGASAN_TANPA_LOKASI,
        ], $this->pj->nip)[0];

        try {
            $service->update($penugasan, ['jenis_surat_tugas' => Constants::NON_SPPD]);
            $this->fail('Expected ValidationException on update() mismatch');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('jenis_surat_tugas', $e->errors());
        }

        $penugasan->riwayatPengajuan->updateStatus(Constants::STATUS_PENGAJUAN_PERLU_REVISI, 'tgl_arahan_revisi', now());
        $revisiBlocked = Penugasan::ajukanRevisi([
            'id' => $penugasan->id,
            'jenis_surat_tugas' => Constants::NON_SPPD,
        ]);
        $this->assertSame(0, $revisiBlocked);
        $this->assertSame(Constants::PERJALAN_DINAS_DALAM_KOTA, $penugasan->fresh()->jenis_surat_tugas);
    }

    public function test_legacy_kegiatan_with_null_jenis_default_remains_flexible(): void
    {
        $pegawai = Pegawai::factory()->create(['nip' => '199101012020011003', 'nama' => 'Pegawai Legacy']);

        $legacyKegiatan = Kegiatan::create([
            'id' => 'keg-legacy-null-default',
            'nama' => 'Kegiatan Legacy Campuran',
            'pj_kegiatan_id' => $this->pj->nip,
            'jenis_surat_tugas_default' => null,
            'has_translok' => null,
        ]);

        $service = app(SuratTugasService::class);

        $stDefault = $service->create([
            'kegiatan_id' => $legacyKegiatan->id,
            'nips' => [$pegawai->nip],
            'tgl_mulai_tugas' => '2026-12-14',
            'tgl_akhir_tugas' => '2026-12-14',
            'level_tujuan_penugasan' => Constants::LEVEL_PENUGASAN_TANPA_LOKASI,
        ], $this->pj->nip)[0];
        $this->assertSame(Constants::NON_SPPD, $stDefault->jenis_surat_tugas);

        $stPdk = $service->create([
            'kegiatan_id' => $legacyKegiatan->id,
            'jenis_surat_tugas' => Constants::PERJALAN_DINAS_DALAM_KOTA,
            'nips' => [$pegawai->nip],
            'tgl_mulai_tugas' => '2026-12-15',
            'tgl_akhir_tugas' => '2026-12-15',
            'level_tujuan_penugasan' => Constants::LEVEL_PENUGASAN_TANPA_LOKASI,
        ], $this->pj->nip)[0];
        $this->assertSame(Constants::PERJALAN_DINAS_DALAM_KOTA, $stPdk->jenis_surat_tugas);
    }

    public function test_update_auto_inherits_when_changing_kegiatan_and_clears_transportasi_for_non_sppd(): void
    {
        $pegawai = Pegawai::factory()->create(['nip' => '199101012020011004', 'nama' => 'Pegawai Move']);

        $kegPdk = Kegiatan::create([
            'id' => 'keg-asal-pdk',
            'nama' => 'Kegiatan Asal PDK',
            'pj_kegiatan_id' => $this->pj->nip,
            'jenis_surat_tugas_default' => Constants::PERJALAN_DINAS_DALAM_KOTA,
            'has_translok' => false,
        ]);

        $kegNonSppd = Kegiatan::create([
            'id' => 'keg-tujuan-non-sppd',
            'nama' => 'Kegiatan Tujuan Non-SPPD',
            'pj_kegiatan_id' => $this->pj->nip,
            'jenis_surat_tugas_default' => Constants::NON_SPPD,
            'has_translok' => false,
        ]);

        $service = app(SuratTugasService::class);
        $penugasan = $service->create([
            'kegiatan_id' => $kegPdk->id,
            'nips' => [$pegawai->nip],
            'tgl_mulai_tugas' => '2026-12-14',
            'tgl_akhir_tugas' => '2026-12-14',
            'level_tujuan_penugasan' => Constants::LEVEL_PENUGASAN_NAMA_TEMPAT,
            'nama_tempat_tujuan' => 'Kantor Desa',
            'transportasi' => Constants::TRANSPORTASI_KENDARAAN_PRIBADI,
        ], $this->pj->nip)[0];

        $updated = $service->update($penugasan, ['kegiatan_id' => $kegNonSppd->id]);

        $this->assertSame($kegNonSppd->id, $updated->kegiatan_id);
        $this->assertSame(Constants::NON_SPPD, $updated->jenis_surat_tugas);
        $this->assertNull($updated->transportasi);
    }

    public function test_kegiatan_config_lock_blocks_changes_only_when_active_penugasan_exists(): void
    {
        $pegawai = Pegawai::factory()->create(['nip' => '199101012020011005', 'nama' => 'Pegawai Lock']);

        $kegiatan = Kegiatan::create([
            'id' => 'keg-lock-check',
            'nama' => 'Kegiatan Lock Check',
            'pj_kegiatan_id' => $this->pj->nip,
            'jenis_surat_tugas_default' => Constants::PERJALAN_DINAS_DALAM_KOTA,
            'has_translok' => true,
        ]);

        // No penugasan yet -> allowed
        $kegiatan->assertConfigChangeAllowed([
            'jenis_surat_tugas_default' => Constants::NON_SPPD,
            'has_translok' => false,
        ]);

        // Create active penugasan (tanpa enforce matrix by keeping has_translok false initially? No, add alokasi first)
        AlokasiTranslok::create([
            'kegiatan_id' => $kegiatan->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_PEGAWAI,
            'nip' => $pegawai->nip,
            'peran' => 'PEGAWAI',
            'kuota_translok' => 2,
        ]);

        $penugasan = app(SuratTugasService::class)->create([
            'kegiatan_id' => $kegiatan->id,
            'nips' => [$pegawai->nip],
            'tgl_mulai_tugas' => '2026-12-14',
            'tgl_akhir_tugas' => '2026-12-14',
            'level_tujuan_penugasan' => Constants::LEVEL_PENUGASAN_TANPA_LOKASI,
        ], $this->pj->nip)[0];

        $this->assertTrue($kegiatan->hasActivePenugasans());

        // Same config -> allowed
        $kegiatan->assertConfigChangeAllowed([
            'jenis_surat_tugas_default' => Constants::PERJALAN_DINAS_DALAM_KOTA,
            'has_translok' => true,
        ]);

        // Changing jenis_surat_tugas_default -> blocked
        try {
            $kegiatan->assertConfigChangeAllowed([
                'jenis_surat_tugas_default' => Constants::NON_SPPD,
                'has_translok' => true,
            ]);
            $this->fail('Expected ValidationException when changing jenis_surat_tugas_default with active ST');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('jenis_surat_tugas_default', $e->errors());
        }

        // Changing has_translok -> blocked
        try {
            $kegiatan->assertConfigChangeAllowed([
                'jenis_surat_tugas_default' => Constants::PERJALAN_DINAS_DALAM_KOTA,
                'has_translok' => false,
            ]);
            $this->fail('Expected ValidationException when changing has_translok with active ST');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('has_translok', $e->errors());
        }

        // After cancellation -> allowed again
        $penugasan->batalkan(checkRole: false);
        $this->assertFalse($kegiatan->hasActivePenugasans());
        $kegiatan->assertConfigChangeAllowed([
            'jenis_surat_tugas_default' => Constants::NON_SPPD,
            'has_translok' => false,
        ]);
    }

    public function test_submit_mitra_surat_tugas_supports_per_mitra_bersama_per_lokasi_and_transportasi_defaults(): void
    {
        Setting::updateOrCreate(['key' => 'st_approval_mode'], ['value' => 'auto_approve']);

        $mitra1 = Mitra::create(['id_sobat' => '610499001', 'nama_1' => 'Mitra Satu']);
        $mitra2 = Mitra::create(['id_sobat' => '610499002', 'nama_1' => 'Mitra Dua']);
        $mitra3 = Mitra::create(['id_sobat' => '610499003', 'nama_1' => 'Mitra Tiga']);

        $kegiatan = Kegiatan::create([
            'id' => 'keg-mitra-bersama',
            'nama' => 'Pelatihan Petugas Hotel',
            'pj_kegiatan_id' => $this->pj->nip,
            'jenis_surat_tugas_default' => Constants::PERJALANAN_DINAS_PAKET_MEETING,
            'has_translok' => true,
            'enforce_kuota_translok' => true,
            'tgl_awal_perjadin' => '2026-12-14',
            'tgl_akhir_perjadin' => '2026-12-15',
        ]);

        $al1 = AlokasiTranslok::create([
            'kegiatan_id' => $kegiatan->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_MITRA,
            'id_sobat' => $mitra1->id_sobat,
            'peran' => 'PPL',
            'kuota_translok' => 2,
            'level_lokasi_mitra' => Constants::LEVEL_PENUGASAN_NAMA_TEMPAT,
            'lokasi_penugasan' => [['nama_tempat' => 'Hotel Orchardz']],
        ]);
        $al2 = AlokasiTranslok::create([
            'kegiatan_id' => $kegiatan->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_MITRA,
            'id_sobat' => $mitra2->id_sobat,
            'peran' => 'PPL',
            'kuota_translok' => 2,
            'level_lokasi_mitra' => Constants::LEVEL_PENUGASAN_NAMA_TEMPAT,
            'lokasi_penugasan' => [['nama_tempat' => '  hotel   orchardz ']],
        ]);
        $al3 = AlokasiTranslok::create([
            'kegiatan_id' => $kegiatan->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_MITRA,
            'id_sobat' => $mitra3->id_sobat,
            'peran' => 'PML',
            'kuota_translok' => 2,
            'level_lokasi_mitra' => Constants::LEVEL_PENUGASAN_NAMA_TEMPAT,
            'lokasi_penugasan' => [['nama_tempat' => 'Balai Desa A']],
        ]);

        /** @var TranslokScheduleService $scheduleService */
        $scheduleService = app(TranslokScheduleService::class);
        $res = $scheduleService->submitMitraSuratTugas(
            $kegiatan,
            $this->pj->nip,
            TranslokScheduleService::MITRA_SUBMIT_BERSAMA_PER_LOKASI
        );

        $this->assertSame(3, $res['created']);
        $this->assertSame(2, $res['groups_created']);
        $this->assertEmpty($res['errors']);

        $al1->refresh();
        $al2->refresh();
        $al3->refresh();

        $p1 = Penugasan::findOrFail($al1->penugasan_mitra_id);
        $p2 = Penugasan::findOrFail($al2->penugasan_mitra_id);
        $p3 = Penugasan::findOrFail($al3->penugasan_mitra_id);

        // Mitra 1 & 2 share 1 grup_id AND 1 surat_tugas_id; Mitra 3 is separate
        $this->assertSame($p1->grup_id, $p2->grup_id);
        $this->assertNotNull($p1->surat_tugas_id);
        $this->assertSame($p1->surat_tugas_id, $p2->surat_tugas_id);
        $this->assertNotSame($p1->grup_id, $p3->grup_id);
        $this->assertSame(Constants::TRANSPORTASI_KENDARAAN_UMUM, $p1->transportasi);

        // Check desa_kel_ids canonical order-independent grouping key
        $keyA = TranslokScheduleService::buildMitraLocationGroupKey(Constants::LEVEL_PENUGASAN_DESA_KELURAHAN, [
            'desa_kel_ids' => ['6104010002', '6104010001'],
        ]);
        $keyB = TranslokScheduleService::buildMitraLocationGroupKey(Constants::LEVEL_PENUGASAN_DESA_KELURAHAN, [
            'desa_kel_ids' => ['6104010001', '6104010002'],
        ]);
        $this->assertSame($keyA, $keyB);

        // NON_SPPD always stores transportasi = null even if caller passes PRIBADI
        $kegNonSppd = Kegiatan::create([
            'id' => 'keg-mitra-non-sppd-zoom',
            'nama' => 'Pelatihan Zoom Mitra',
            'pj_kegiatan_id' => $this->pj->nip,
            'jenis_surat_tugas_default' => Constants::NON_SPPD,
            'has_translok' => false,
            'tgl_awal_perjadin' => '2026-12-16',
            'tgl_akhir_perjadin' => '2026-12-16',
        ]);
        $alNon = AlokasiTranslok::create([
            'kegiatan_id' => $kegNonSppd->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_MITRA,
            'id_sobat' => $mitra1->id_sobat,
            'peran' => 'PPL',
            'kuota_translok' => 1,
            'level_lokasi_mitra' => Constants::LEVEL_PENUGASAN_NAMA_TEMPAT,
            'lokasi_penugasan' => [['nama_tempat' => 'Zoom Meeting']],
        ]);
        $resNon = $scheduleService->submitMitraSuratTugas(
            $kegNonSppd,
            $this->pj->nip,
            TranslokScheduleService::MITRA_SUBMIT_PER_MITRA,
            Constants::TRANSPORTASI_KENDARAAN_PRIBADI
        );
        $this->assertSame(1, $resNon['created']);
        $alNon->refresh();
        $pNon = Penugasan::findOrFail($alNon->penugasan_mitra_id);
        $this->assertNull($pNon->transportasi);

        // Invalid mode throws ValidationException
        $this->expectException(ValidationException::class);
        $scheduleService->submitMitraSuratTugas($kegiatan, $this->pj->nip, 'invalid_mode');
    }

    public function test_manual_mixed_pegawai_mitra_st_bersama_auto_links_both_jadwal_and_alokasi_mitra(): void
    {
        $pegawai = Pegawai::factory()->create(['nip' => '199101012020011006', 'nama' => 'Pegawai Campuran']);
        $mitra = Mitra::create(['id_sobat' => '610499004', 'nama_1' => 'Mitra Campuran']);

        $kegiatan = Kegiatan::create([
            'id' => 'keg-mixed-sync',
            'nama' => 'Kegiatan Campuran Sync',
            'pj_kegiatan_id' => $this->pj->nip,
            'jenis_surat_tugas_default' => Constants::PERJALAN_DINAS_DALAM_KOTA,
            'has_translok' => true,
            'enforce_kuota_translok' => true,
            'tgl_awal_perjadin' => '2026-12-14',
            'tgl_akhir_perjadin' => '2026-12-16',
        ]);

        $alPegawai = AlokasiTranslok::create([
            'kegiatan_id' => $kegiatan->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_PEGAWAI,
            'nip' => $pegawai->nip,
            'peran' => 'PML',
            'kuota_translok' => 2,
        ]);
        $alMitra = AlokasiTranslok::create([
            'kegiatan_id' => $kegiatan->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_MITRA,
            'id_sobat' => $mitra->id_sobat,
            'peran' => 'PPL',
            'kuota_translok' => 2,
        ]);

        $created = app(SuratTugasService::class)->create([
            'kegiatan_id' => $kegiatan->id,
            'nips' => [$pegawai->nip],
            'mitras' => [$mitra->id_sobat],
            'tgl_mulai_tugas' => '2026-12-14',
            'tgl_akhir_tugas' => '2026-12-14',
            'level_tujuan_penugasan' => Constants::LEVEL_PENUGASAN_NAMA_TEMPAT,
            'nama_tempat_tujuan' => 'Kantor Camat',
            'transportasi' => Constants::TRANSPORTASI_KENDARAAN_PRIBADI,
        ], $this->pj->nip);

        $this->assertCount(2, $created);
        $this->assertSame($created[0]->grup_id, $created[1]->grup_id);

        $alMitra->refresh();
        $this->assertSame($created[1]->id, $alMitra->penugasan_mitra_id);
        $this->assertSame(1, JadwalTranslok::where('alokasi_translok_id', $alPegawai->id)->where('penugasan_id', $created[0]->id)->count());
    }

    public function test_form_pengajuan_places_kegiatan_id_before_jenis_surat_tugas(): void
    {
        $page = new ListPenugasans;
        $schema = Schema::make($page)->components(PenugasanResource::formPengajuan());

        $names = [];
        foreach ($schema->getComponents(withHidden: true) as $component) {
            if (method_exists($component, 'getName')) {
                $names[] = $component->getName();
            }
        }

        $kegPos = array_search('kegiatan_id', $names, true);
        $jenisPos = array_search('jenis_surat_tugas', $names, true);

        $this->assertNotFalse($kegPos);
        $this->assertNotFalse($jenisPos);
        $this->assertLessThan($jenisPos, $kegPos);
    }

    public function test_kegiatan_and_rangkaian_slug_generators_produce_unique_ids(): void
    {
        KegiatanManmit::create(['id' => 'DESCAN26', 'nama' => '(DESCAN26) Desa Cantik']);
        $this->assertSame('DESCAN26-2', KegiatanManmit::generateUniqueId('(DESCAN26) Desa Cantik'));

        $plainId = KegiatanManmit::generateUniqueId('Pembinaan Desa Cantik 2026');
        $this->assertSame('PEMBINAAN-DESA-CANTIK-2026', $plainId);

        Kegiatan::create(['id' => 'rapat-koordinasi', 'nama' => 'Rapat Koordinasi']);
        $this->assertSame('rapat-koordinasi-2', Kegiatan::generateUniqueSlug('Rapat Koordinasi'));
    }
}
