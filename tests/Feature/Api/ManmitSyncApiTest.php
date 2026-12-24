<?php

namespace Tests\Feature\Api;

use App\Models\AlokasiHonor;
use App\Models\Honor;
use App\Models\Kegiatan;
use App\Models\KegiatanManmit;
use App\Models\Kemitraan;
use App\Models\ManmitKegiatan;
use App\Models\ManmitPeserta;
use App\Models\Mitra;
use App\Models\User;
use App\Services\Manmit\ManmitKegiatanGrouper;
use App\Services\ManmitSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

class ManmitSyncApiTest extends TestCase
{
    use RefreshDatabase;

    protected string $apiKey = 'test-manmit-sync-key';

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'dokter_v.api_key' => $this->apiKey,
            'satker.kode' => '6104',
            'satker.nama' => 'BPS Kabupaten Mempawah',
        ]);

        $this->user = User::factory()->create([
            'email' => 'operator@bps.go.id',
            'name' => 'Operator Manmit',
        ]);
    }

    public function test_manmit_endpoints_require_api_key(): void
    {
        $this->getJson('/api/v1/integrations/manmit/status')->assertStatus(401);
        $this->postJson('/api/v1/integrations/manmit/preview', [])->assertStatus(401);
        $this->postJson('/api/v1/integrations/manmit/sync', [])->assertStatus(401);
    }

    public function test_preview_is_dry_run_and_does_not_mutate_tables(): void
    {
        $payload = [
            'satker_kode' => '6104',
            'extension_version' => '1.0.0',
            'options' => ['create_new_kegiatan_manmit' => true],
            'kegiatans' => [
                [
                    'kd_survei' => 'KSA26-JAGUNG',
                    'id_kegiatan' => '78',
                    'nama_kegiatan' => 'Pendataan - Bulan XII',
                    'nama_survei' => 'Survei Kerangka Sampel Area (KSA) Jagung Tahun 2026',
                    'tgl_mulai' => '2026-12-23T00:00:00Z',
                    'tgl_selesai' => '2026-12-30T00:00:00Z',
                    'is_cocard_published' => '1',
                    'view_mitra' => '0',
                ],
            ],
        ];

        $res = $this->withHeaders(['X-API-KEY' => $this->apiKey])
            ->postJson('/api/v1/integrations/manmit/preview', $payload);

        $res->assertStatus(200)
            ->assertJsonPath('data.mode', 'preview')
            ->assertJsonPath('data.stats.kegiatan_new', 1)
            ->assertJsonPath('data.items.0.action', 'will_create_in_dokterv');

        $this->assertDatabaseCount('manmit_kegiatans', 0);
        $this->assertDatabaseCount('kegiatan_manmits', 0);
        $this->assertDatabaseCount('kegiatans', 0);
        $this->assertDatabaseHas('manmit_sync_runs', ['mode' => 'preview']);
    }

    public function test_sync_protects_legacy_records_separates_stages_and_preserves_date_only(): void
    {
        // Legacy record yang sudah punya honor
        $legacy = KegiatanManmit::create([
            'id' => 'HD26-DESEMBER-desember',
            'nama' => '(HD26) SURVEI HARGA PRODUSEN PERDESAAN (HD) TAHUN 2026 Desember',
            'tgl_mulai_pelaksanaan' => '2026-12-01 00:00:00',
            'tgl_akhir_pelaksanaan' => '2026-12-20 00:00:00',
            'jenis_kegiatan' => 'SURVEI',
            'frekuensi_kegiatan' => 'BULANAN',
        ]);

        Honor::create([
            'id' => 'HD26-DES-PPL',
            'kegiatan_manmit_id' => $legacy->id,
            'jabatan' => 'PPL',
            'jenis_honor' => 'PENDATAAN',
            'satuan_honor' => 'DOKUMEN',
            'harga_per_satuan' => 50000,
            'tanggal_akhir_kegiatan' => '2026-12-20',
        ]);

        // Kegiatan Surat Tugas harus tetap 100% independen
        $stKegiatan = Kegiatan::create([
            'id' => 'st-independen-2026',
            'nama' => 'Pengawasan HD Desember 2026',
            'kegiatan_manmit_id' => null,
        ]);

        $payload = [
            'satker_kode' => '6104',
            'extension_version' => '1.0.0',
            'options' => ['create_new_kegiatan_manmit' => true],
            'kegiatans' => [
                [
                    'kd_survei' => 'HD26',
                    'id_kegiatan' => '63',
                    'nama_kegiatan' => 'Pengolahan - Bulan XII',
                    'nama_survei' => 'Survei Harga Produsen Perdesaan (HD) Tahun 2026',
                    'tgl_mulai' => '2026-12-15T00:00:00Z',
                    'tgl_selesai' => '2026-12-23T00:00:00Z',
                    'tgl_rek_mulai' => '2026-11-15T00:00:00Z',
                    'tgl_rek_selesai' => '2026-12-23T00:00:00Z',
                    'is_cocard_published' => '0',
                    'view_mitra' => '0',
                ],
                [
                    'kd_survei' => 'HD26',
                    'id_kegiatan' => '78',
                    'nama_kegiatan' => 'Pendataan - Bulan XII',
                    'nama_survei' => 'Survei Harga Produsen Perdesaan (HD) Tahun 2026',
                    'tgl_mulai' => '2026-12-15T00:00:00Z',
                    'tgl_selesai' => '2026-12-20T00:00:00Z',
                    'is_cocard_published' => '1',
                    'view_mitra' => '0',
                ],
                [
                    'kd_survei' => 'KSA26-JAGUNG',
                    'id_kegiatan' => '78',
                    'nama_kegiatan' => 'Pendataan - Bulan XII',
                    'nama_survei' => 'Survei Kerangka Sampel Area (KSA) Jagung Tahun 2026',
                    'tgl_mulai' => '2026-12-23T00:00:00Z',
                    'tgl_selesai' => '2026-12-30T00:00:00Z',
                    'is_cocard_published' => '1',
                    'view_mitra' => '0',
                ],
            ],
        ];

        $res = $this->withHeaders(['X-API-KEY' => $this->apiKey])
            ->postJson('/api/v1/integrations/manmit/sync', $payload);

        $res->assertStatus(200)
            ->assertJsonPath('data.mode', 'sync')
            ->assertJsonPath('data.stats.kegiatan_new', 3)
            ->assertJsonPath('data.stats.kegiatan_legacy_protected', 2)
            ->assertJsonPath('data.stats.kegiatan_created_in_dokterv', 1);

        // Dua tahap HD26 tersimpan terpisah (tidak saling menimpa) dan keduanya dilindungi
        $this->assertDatabaseCount('manmit_kegiatans', 3);
        $hdPengolahan = ManmitKegiatan::where('kd_survei', 'HD26')->where('id_kegiatan', '63')->firstOrFail();
        $hdPendataan = ManmitKegiatan::where('kd_survei', 'HD26')->where('id_kegiatan', '78')->firstOrFail();

        $this->assertSame('2026-12-15', $hdPengolahan->tgl_mulai->format('Y-m-d'));
        $this->assertSame('2026-12-23', $hdPengolahan->tgl_selesai->format('Y-m-d'));
        $this->assertSame(ManmitKegiatan::STATUS_LEGACY_PROTECTED, $hdPengolahan->match_status);
        $this->assertSame($legacy->id, $hdPengolahan->legacy_candidate_id);
        $this->assertNull($hdPengolahan->kegiatan_manmit_id);
        $this->assertSame(ManmitKegiatan::STATUS_LEGACY_PROTECTED, $hdPendataan->match_status);

        // Record legacy HD26-DESEMBER-desember 100% UTUH
        $legacy->refresh();
        $this->assertSame('2026-12-01 00:00:00', $legacy->tgl_mulai_pelaksanaan);
        $this->assertSame('2026-12-20 00:00:00', $legacy->tgl_akhir_pelaksanaan);
        $this->assertDatabaseHas('honors', ['id' => 'HD26-DES-PPL', 'kegiatan_manmit_id' => $legacy->id]);

        // KSA26-JAGUNG yang benar-benar baru dibuatkan record kegiatan_manmits baru
        $ksa = ManmitKegiatan::where('kd_survei', 'KSA26-JAGUNG')->firstOrFail();
        $this->assertSame(ManmitKegiatan::STATUS_CREATED_NEW, $ksa->match_status);
        $this->assertNotNull($ksa->kegiatan_manmit_id);
        $this->assertDatabaseHas('kegiatan_manmits', ['id' => $ksa->kegiatan_manmit_id]);

        // Kegiatan Surat Tugas 100% tidak berubah
        $this->assertDatabaseCount('kegiatans', 1);
        $this->assertNull($stKegiatan->fresh()->kegiatan_manmit_id);

        // Tercatat di audit log
        $this->assertDatabaseHas('api_audit_logs', ['action' => 'MANMIT_SYNC']);

        // Sync ulang bersifat idempotent
        $res2 = $this->withHeaders(['X-API-KEY' => $this->apiKey])
            ->postJson('/api/v1/integrations/manmit/sync', $payload);
        $res2->assertStatus(200)
            ->assertJsonPath('data.stats.kegiatan_new', 0)
            ->assertJsonPath('data.stats.kegiatan_unchanged', 3)
            ->assertJsonPath('data.stats.kegiatan_created_in_dokterv', 0);

        // Begitu operator menambah Honor ke KSA26-JAGUNG, sync berikutnya tidak boleh mengubah tanggalnya
        Honor::create([
            'id' => 'KSA26-JAGUNG-PPL',
            'kegiatan_manmit_id' => $ksa->kegiatan_manmit_id,
            'jabatan' => 'PPL',
            'jenis_honor' => 'PENDATAAN',
            'satuan_honor' => 'SEG',
            'harga_per_satuan' => 60000,
            'tanggal_akhir_kegiatan' => '2026-12-30',
        ]);

        $payloadChanged = $payload;
        $payloadChanged['kegiatans'][2]['tgl_selesai'] = '2027-01-05T00:00:00Z';

        $this->withHeaders(['X-API-KEY' => $this->apiKey])
            ->postJson('/api/v1/integrations/manmit/sync', $payloadChanged)
            ->assertStatus(200)
            ->assertJsonPath('data.stats.kegiatan_updated', 1)
            ->assertJsonPath('data.stats.kegiatan_updated_in_dokterv', 0);

        $this->assertSame('2026-12-30 00:00:00', KegiatanManmit::find($ksa->kegiatan_manmit_id)->tgl_akhir_pelaksanaan);
        $this->assertTrue($ksa->fresh()->is_legacy_protected);
    }

    public function test_diterima_di_manmit_does_not_auto_allocate_honor_and_strips_pii(): void
    {
        $km = KegiatanManmit::create([
            'id' => 'KSA26-JAGUNG-K78-MANUAL',
            'nama' => 'KSA Jagung Desember 2026',
            'tgl_mulai_pelaksanaan' => '2026-12-23 00:00:00',
            'tgl_akhir_pelaksanaan' => '2026-12-30 00:00:00',
            'jenis_kegiatan' => 'SURVEI',
            'frekuensi_kegiatan' => 'BULANAN',
        ]);

        $honor = Honor::create([
            'id' => 'KSA26-JAGUNG-HONOR',
            'kegiatan_manmit_id' => $km->id,
            'jabatan' => 'PPL',
            'jenis_honor' => 'PENDATAAN',
            'satuan_honor' => 'SEGMEN',
            'harga_per_satuan' => 50000,
            'tanggal_akhir_kegiatan' => '2026-12-30',
        ]);

        $mitraAllocated = Mitra::create([
            'id_sobat' => '610400000001',
            'nama_1' => 'Mitra Sudah Dialokasikan',
        ]);
        Kemitraan::create([
            'mitra_id' => $mitraAllocated->id,
            'tahun' => 2026,
            'status' => Kemitraan::STATUS_AKTIF,
            'status_rekrutmen' => Kemitraan::REKRUTMEN_TERVERIFIKASI,
        ]);

        $mitraAcceptedOnly = Mitra::create([
            'id_sobat' => '610400000002',
            'nama_1' => 'Mitra Diterima Belum Honor',
        ]);

        AlokasiHonor::create([
            'mitra_id' => $mitraAllocated->id,
            'honor_id' => $honor->id,
            'target_per_satuan_honor' => 2,
            'total_honor' => 100000,
            'status' => 'PENDING',
            'tanggal_mulai_perjanjian' => '2026-12-23',
            'tanggal_akhir_perjanjian' => '2026-12-30',
        ]);

        $mk = ManmitKegiatan::create([
            'kd_survei' => 'KSA26-JAGUNG',
            'id_kegiatan' => '78',
            'nama_kegiatan' => 'Pendataan - Bulan XII',
            'sync_key' => ManmitKegiatan::buildSyncKey('KSA26-JAGUNG', '78', 'Pendataan - Bulan XII'),
            'nama_survei' => 'KSA Jagung 2026',
            'kegiatan_manmit_id' => $km->id,
            'match_status' => ManmitKegiatan::STATUS_LINKED_MANUAL,
            'is_legacy_protected' => true,
        ]);

        $payload = [
            'pesertas' => [
                [
                    'kd_survei' => 'KSA26-JAGUNG',
                    'id_kegiatan' => '78',
                    'nama_kegiatan' => 'Pendataan - Bulan XII',
                    'items' => [
                        [
                            'id_mitra' => '101',
                            'status' => '1',
                            'ket_status' => 'Diterima',
                            'id_posisi' => '50',
                            'nama_pos' => 'PPL Survei',
                            'mitra_detail' => [
                                'id_mitra' => '101',
                                'sobat_id' => '610400000001',
                                'nama_lengkap' => 'Mitra Sudah Dialokasikan',
                                'nik' => '610401**********',
                                'foto_ktp' => 'https://example.com/ktp.png',
                                'rekening' => '1234567890',
                                'email' => 'secret@example.com',
                            ],
                        ],
                        [
                            'id_mitra' => '102',
                            'status' => '1',
                            'ket_status' => 'Diterima',
                            'id_posisi' => '50',
                            'nama_pos' => 'PPL Survei',
                            'mitra_detail' => [
                                'id_mitra' => '102',
                                'sobat_id' => '610400000002',
                                'nama_lengkap' => 'Mitra Diterima Belum Honor',
                            ],
                        ],
                        [
                            'id_mitra' => '103',
                            'status' => '1',
                            'ket_status' => 'Diterima',
                            'id_posisi' => '50',
                            'nama_pos' => 'PPL Survei',
                            'mitra_detail' => [
                                'id_mitra' => '103',
                                'sobat_id' => '610499999999',
                                'nama_lengkap' => 'Mitra Baru Belum Di DokterV',
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $this->withHeaders(['X-API-KEY' => $this->apiKey])
            ->postJson('/api/v1/integrations/manmit/sync', $payload)
            ->assertStatus(200)
            ->assertJsonPath('data.stats.peserta_diterima', 3)
            ->assertJsonPath('data.stats.peserta_matched_mitra', 2)
            ->assertJsonPath('data.stats.peserta_unmatched_mitra', 1)
            ->assertJsonPath('data.integrity_notes.alokasi_honors_auto_created', false);

        // Tidak boleh membuat alokasi_honors atau mitras otomatis
        $this->assertDatabaseCount('alokasi_honors', 1);
        $this->assertDatabaseCount('mitras', 2);
        $this->assertDatabaseCount('kemitraans', 1);

        // Pastikan PII sensitif tidak tersimpan
        $p1 = ManmitPeserta::where('id_mitra_manmit', '101')->firstOrFail();
        $attrs = json_encode($p1->getAttributes());
        $this->assertStringNotContainsString('ktp.png', $attrs);
        $this->assertStringNotContainsString('1234567890', $attrs);
        $this->assertStringNotContainsString('secret@example.com', $attrs);

        // Cek laporan 3-lapis
        $report = $this->withHeaders(['X-API-KEY' => $this->apiKey])
            ->getJson("/api/v1/integrations/manmit/kegiatan/{$mk->id}/peserta-status");

        $report->assertStatus(200)
            ->assertJsonPath('data.summary.diterima_count', 3)
            ->assertJsonPath('data.summary.dialokasikan_count', 1)
            ->assertJsonPath('data.summary.diterima_belum_dialokasikan_count', 1)
            ->assertJsonPath('data.summary.belum_terdaftar_mitra_count', 1);

        // Status endpoint akurat
        $this->withHeaders(['X-API-KEY' => $this->apiKey])
            ->getJson('/api/v1/integrations/manmit/status')
            ->assertStatus(200)
            ->assertJsonPath('data.counts.pesertas_diterima', 3)
            ->assertJsonPath('data.counts.pesertas_diterima_dialokasikan', 1)
            ->assertJsonPath('data.counts.pesertas_diterima_belum_dialokasikan', 2)
            ->assertJsonPath('data.satker.kd_prov', '61')
            ->assertJsonPath('data.satker.kd_kab', '04');
    }

    public function test_download_extension_zip_requires_auth_and_contains_dynamic_defaults(): void
    {
        $this->get('/download/manmit-extension')->assertRedirect();

        $res = $this->actingAs($this->user)->get('/download/manmit-extension');
        $res->assertStatus(200);
        $res->assertHeader('content-type', 'application/zip');

        $zipPath = $res->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($zipPath) === true);
        $this->assertNotFalse($zip->locateName('dokterv-manmit-sync/manifest.json'));
        $this->assertNotFalse($zip->locateName('dokterv-manmit-sync/background.js'));
        $this->assertNotFalse($zip->locateName('dokterv-manmit-sync/popup.html'));

        $defaults = json_decode($zip->getFromName('dokterv-manmit-sync/defaults.json'), true);
        $this->assertSame('6104', $defaults['satker_kode']);
        $this->assertSame('61', $defaults['kd_prov']);
        $this->assertSame('04', $defaults['kd_kab']);

        $manifest = json_decode($zip->getFromName('dokterv-manmit-sync/manifest.json'), true);
        $this->assertContains('https://admin.dvlpid.my.id/*', $manifest['host_permissions']);
        $this->assertContains('https://admin-stg.dvlpid.my.id/*', $manifest['host_permissions']);
        $this->assertContains('https://backoffice.bps.go.id/*', $manifest['host_permissions']);
        $this->assertNotFalse($zip->locateName('dokterv-manmit-sync/pok-proto.js'));
        $zip->close();
    }

    public function test_cors_preflight_allows_chrome_extension_origin(): void
    {
        $res = $this->withHeaders([
            'Origin' => 'chrome-extension://enhnioenohemlpjnfbifpknmjfeiilpd',
            'Access-Control-Request-Method' => 'GET',
            'Access-Control-Request-Headers' => 'x-api-key,accept',
        ])->options('/api/v1/integrations/manmit/status');

        $res->assertStatus(204);
        $this->assertNotEmpty($res->headers->get('Access-Control-Allow-Origin'));
    }

    public function test_pdf_safe_naming_sensus_detection_and_period_aware_legacy_matching(): void
    {
        $service = app(ManmitSyncService::class);

        // 1. Naming ASCII-safe untuk kontrak & BAST
        $mk1 = new ManmitKegiatan([
            'kd_survei' => 'HPBG26',
            'nama_survei' => 'Survei Harga Produsen Beras di Penggilingan (HPBG) 2026',
            'nama_kegiatan' => 'Pengolahan - Bulan XII',
        ]);
        $formatted1 = ManmitSyncService::formatKegiatanManmitNama($mk1);
        $this->assertSame('(HPBG26) Survei Harga Produsen Beras di Penggilingan (HPBG) 2026 Desember (Pengolahan)', $formatted1);
        $this->assertStringNotContainsString("\u{2014}", $formatted1);

        $mk2 = new ManmitKegiatan([
            'kd_survei' => 'SPH26-TW',
            'nama_survei' => 'Survei Hortikultura Triwulan',
            'nama_kegiatan' => 'Pendataan - Triwulan IV',
        ]);
        $this->assertSame('(SPH26-TW) Survei Hortikultura Triwulan IV (Pendataan)', ManmitSyncService::formatKegiatanManmitNama($mk2));

        $mk3 = new ManmitKegiatan([
            'kd_survei' => 'SIMOPPEL26',
            'nama_survei' => 'Pendataan Sistem Manajemen Opersional Pelabuhan Bulanan 2026',
            'nama_kegiatan' => 'Pendataan - Bulan XII',
        ]);
        $this->assertSame('(SIMOPPEL26) Pendataan Sistem Manajemen Operasional Pelabuhan Bulanan 2026 Desember (Pendataan)', ManmitSyncService::formatKegiatanManmitNama($mk3));

        $mk4 = new ManmitKegiatan([
            'kd_survei' => 'PPILB26',
            'nama_survei' => 'Pendataan lapangan data ekspor impor diluar dokumen bea cukai di perbatasan 2026',
            'nama_kegiatan' => 'Pendataan - Bulan XII',
        ]);
        $this->assertStringContainsString('di luar dokumen', ManmitSyncService::formatKegiatanManmitNama($mk4));

        // 2. Deteksi SENSUS vs SURVEI (SERUTI* tidak boleh salah jadi SENSUS!)
        $this->assertSame('SURVEI', ManmitSyncService::inferJenisKegiatan('SERUTI27-TW', 'Survei Ekonomi Rumah Tangga Triwulanan'));
        $this->assertSame('SURVEI', ManmitSyncService::inferJenisKegiatan('SIBSTR26', 'Survei Industri Besar dan Sedang Triwulanan 2026'));
        $this->assertSame('SENSUS', ManmitSyncService::inferJenisKegiatan('SE2026-MATCH-PES', 'Matching Post Enumeration Survey (PES) SE2026'));
        $this->assertSame('SENSUS', ManmitSyncService::inferJenisKegiatan('SUPAS25', 'Survei Penduduk Antar Sensus 2025'));
        $this->assertSame('SENSUS', ManmitSyncService::inferJenisKegiatan('SP2030', 'Sensus Penduduk 2030'));

        // 3. Period-aware legacy matching (IBS Tahunan ≠ IBS TW2, SERUTI TW4 ≠ TW2, HD Desember ≠ Agustus)
        $cache = collect([
            new KegiatanManmit(['id' => 'IBS26-TW2-TW2-triwulan-2', 'nama' => 'Survei IBS Triwulan 2 (IBS26-TW2) Triwulan 2', 'frekuensi_kegiatan' => 'TRIWULANAN']),
            new KegiatanManmit(['id' => 'SERUTI26', 'nama' => '(SERUTI26) SURVEI EKONOMI RUMAH TANGGA TRIWULAN TAHUN 2026 Triwulan IV', 'frekuensi_kegiatan' => 'TAHUNAN']),
            new KegiatanManmit(['id' => 'SERUTI26-TW', 'nama' => '(SERUTI26-TW) SURVEI EKONOMI RUMAH TANGGA TRIWULANAN TAHUN 2026 Triwulan II', 'frekuensi_kegiatan' => 'TAHUNAN']),
            new KegiatanManmit(['id' => 'HD26-AGUSTUS-agustus', 'nama' => '(HD26) HD 2026 Agustus', 'frekuensi_kegiatan' => 'BULANAN']),
            new KegiatanManmit(['id' => 'UBINAN26-SR3-subround-3', 'nama' => '(UBINAN26) Ubinan Des 2026 Subround 3', 'frekuensi_kegiatan' => 'SUBROUND', 'tgl_mulai_pelaksanaan' => '2026-12-05 00:00:00']),
            new KegiatanManmit(['id' => 'UBINAN26-SR4-subround-3', 'nama' => '(UBINAN26) Ubinan Sept-Nov 2026 Subround 3', 'frekuensi_kegiatan' => 'SUBROUND', 'tgl_mulai_pelaksanaan' => '2026-09-06 00:00:00']),
        ]);

        $this->assertNull($service->findLegacyCandidate($cache, 'IBS26', 'Pendataan', '2026-03-01'));
        $this->assertSame('SERUTI26', $service->findLegacyCandidate($cache, 'SERUTI26-TW', 'Pengolahan - Triwulan IV', '2026-11-17')?->id);
        $this->assertNull($service->findLegacyCandidate($cache, 'HD26', 'Pendataan - Bulan XII', '2026-12-15'));
        $this->assertSame('UBINAN26-SR4-subround-3', $service->findLegacyCandidate($cache, 'UBINAN26', 'Pendataan - Subround III', '2026-09-01')?->id);
    }

    public function test_default_sync_groups_stages_into_one_kegiatan_manmit_per_survey_period(): void
    {
        $payload = [
            'satker_kode' => '6104',
            'extension_version' => '2.0.0',
            'options' => ['create_new_kegiatan_manmit' => true],
            'kegiatans' => [
                [
                    'kd_survei' => 'SHK26-PASAR',
                    'id_kegiatan' => '63',
                    'nama_kegiatan' => 'Pengolahan - Bulan XII',
                    'nama_survei' => 'Survei Harga Konsumen (SHK) Pasar 2026',
                    'tgl_mulai' => '2026-11-01T00:00:00Z',
                    'tgl_selesai' => '2026-12-28T00:00:00Z',
                ],
                [
                    'kd_survei' => 'SHK26-PASAR',
                    'id_kegiatan' => '78',
                    'nama_kegiatan' => 'Pendataan - Bulan XII',
                    'nama_survei' => 'Survei Harga Konsumen (SHK) Pasar 2026',
                    'tgl_mulai' => '2026-12-01T00:00:00Z',
                    'tgl_selesai' => '2026-12-31T00:00:00Z',
                ],
                [
                    'kd_survei' => 'SHK26-PASAR',
                    'id_kegiatan' => '78',
                    'nama_kegiatan' => 'Pendataan - Bulan XI',
                    'nama_survei' => 'Survei Harga Konsumen (SHK) Pasar 2026',
                    'tgl_mulai' => '2026-11-01T00:00:00Z',
                    'tgl_selesai' => '2026-11-30T00:00:00Z',
                ],
            ],
        ];

        $preview = $this->withHeaders(['X-API-KEY' => $this->apiKey])
            ->postJson('/api/v1/integrations/manmit/preview', $payload);

        $preview->assertStatus(200)
            ->assertJsonPath('data.items.0.action', 'will_create_in_dokterv')
            ->assertJsonPath('data.items.0.target_kegiatan_manmit_id', 'SHK26-PASAR-DESEMBER')
            ->assertJsonPath('data.items.1.action', 'will_group_in_dokterv')
            ->assertJsonPath('data.items.1.target_kegiatan_manmit_id', 'SHK26-PASAR-DESEMBER')
            ->assertJsonPath('data.items.2.action', 'will_create_in_dokterv')
            ->assertJsonPath('data.items.2.target_kegiatan_manmit_id', 'SHK26-PASAR-NOVEMBER');

        $this->assertDatabaseCount('kegiatan_manmits', 0);

        $sync = $this->withHeaders(['X-API-KEY' => $this->apiKey])
            ->postJson('/api/v1/integrations/manmit/sync', $payload);

        $sync->assertStatus(200)
            ->assertJsonPath('data.stats.kegiatan_created_in_dokterv', 2)
            ->assertJsonPath('data.stats.kegiatan_grouped_in_dokterv', 1);

        // Mirror tetap 3 baris 1:1 dari BPS pusat, tetapi kegiatan_manmits hanya 2 (Desember + November).
        $this->assertDatabaseCount('manmit_kegiatans', 3);
        $this->assertDatabaseCount('kegiatan_manmits', 2);

        $des = KegiatanManmit::findOrFail('SHK26-PASAR-DESEMBER');
        $this->assertSame('(SHK26-PASAR) Survei Harga Konsumen (SHK) Pasar 2026 Desember', $des->nama);
        $this->assertSame('2026-11-01 00:00:00', $des->tgl_mulai_pelaksanaan);
        $this->assertSame('2026-12-31 00:00:00', $des->tgl_akhir_pelaksanaan);

        // Re-sync 1 tahap saja tidak boleh menyusutkan rentang tanggal induk gabungan.
        $resyncOne = [
            'satker_kode' => '6104',
            'extension_version' => '2.0.0',
            'options' => ['create_new_kegiatan_manmit' => true],
            'kegiatans' => [
                [
                    'kd_survei' => 'SHK26-PASAR',
                    'id_kegiatan' => '78',
                    'nama_kegiatan' => 'Pendataan - Bulan XII',
                    'nama_survei' => 'Survei Harga Konsumen (SHK) Pasar 2026',
                    'tgl_mulai' => '2026-12-02T00:00:00Z',
                    'tgl_selesai' => '2026-12-31T00:00:00Z',
                ],
            ],
        ];
        $this->withHeaders(['X-API-KEY' => $this->apiKey])
            ->postJson('/api/v1/integrations/manmit/sync', $resyncOne)
            ->assertStatus(200);

        $des->refresh();
        $this->assertSame('2026-11-01 00:00:00', $des->tgl_mulai_pelaksanaan);
        $this->assertSame('(SHK26-PASAR) Survei Harga Konsumen (SHK) Pasar 2026 Desember', $des->nama);
    }

    public function test_split_by_stage_opt_in_and_safe_consolidation(): void
    {
        $payload = [
            'satker_kode' => '6104',
            'extension_version' => '2.0.0',
            'options' => [
                'create_new_kegiatan_manmit' => true,
                'split_by_stage' => true,
            ],
            'kegiatans' => [
                [
                    'kd_survei' => 'SPH26-TW',
                    'id_kegiatan' => '37',
                    'nama_kegiatan' => 'Pengolahan - Triwulan IV',
                    'nama_survei' => 'Survei Hortikultura Triwulan',
                    'tgl_mulai' => '2026-12-10T00:00:00Z',
                    'tgl_selesai' => '2026-12-31T00:00:00Z',
                ],
                [
                    'kd_survei' => 'SPH26-TW',
                    'id_kegiatan' => '82',
                    'nama_kegiatan' => 'Pendataan - Triwulan IV',
                    'nama_survei' => 'Survei Hortikultura Triwulan',
                    'tgl_mulai' => '2026-10-01T00:00:00Z',
                    'tgl_selesai' => '2026-12-29T00:00:00Z',
                ],
                [
                    'kd_survei' => 'HPI26',
                    'id_kegiatan' => '63',
                    'nama_kegiatan' => 'Pengolahan - Bulan XII',
                    'nama_survei' => 'Survei Harga Perdagangan Internasional (HPI)',
                    'tgl_mulai' => '2026-12-01T00:00:00Z',
                    'tgl_selesai' => '2026-12-31T00:00:00Z',
                ],
                [
                    'kd_survei' => 'HPI26',
                    'id_kegiatan' => '78',
                    'nama_kegiatan' => 'Pendataan - Bulan XII',
                    'nama_survei' => 'Survei Harga Perdagangan Internasional (HPI)',
                    'tgl_mulai' => '2026-12-01T00:00:00Z',
                    'tgl_selesai' => '2026-12-31T00:00:00Z',
                ],
            ],
        ];

        $this->withHeaders(['X-API-KEY' => $this->apiKey])
            ->postJson('/api/v1/integrations/manmit/sync', $payload)
            ->assertStatus(200)
            ->assertJsonPath('data.stats.kegiatan_created_in_dokterv', 4);

        // Beri Honor pada HPI26 Pengolahan agar tidak boleh digabung otomatis.
        $hpiPengolahan = ManmitKegiatan::where('kd_survei', 'HPI26')->where('id_kegiatan', '63')->firstOrFail();
        Honor::create([
            'id' => 'HPI26-PPL',
            'kegiatan_manmit_id' => $hpiPengolahan->kegiatan_manmit_id,
            'jabatan' => 'PETUGAS ENTRI',
            'jenis_honor' => 'PENGOLAHAN',
            'satuan_honor' => 'DOK',
            'harga_per_satuan' => 25000,
            'tanggal_akhir_kegiatan' => '2026-12-31',
        ]);

        $grouper = app(ManmitKegiatanGrouper::class);
        $dry = $grouper->consolidateSplitCreatedGroups(true);
        $this->assertSame(2, $dry['groups_found']);
        $this->assertSame(1, $dry['groups_consolidated']);
        $this->assertSame(1, $dry['groups_skipped_has_data']);
        $this->assertDatabaseCount('kegiatan_manmits', 4);

        $real = $grouper->consolidateSplitCreatedGroups(false);
        $this->assertSame(1, $real['groups_consolidated']);
        $this->assertSame(1, $real['groups_skipped_has_data']);
        $this->assertSame(2, $real['orphans_removed']);

        // SPH26-TW tergabung menjadi SPH26-TW-TW4 dengan min/max tanggal; HPI26 tetap utuh.
        $this->assertDatabaseCount('kegiatan_manmits', 3);
        $sph = KegiatanManmit::findOrFail('SPH26-TW-TW4');
        $this->assertSame('(SPH26-TW) Survei Hortikultura Triwulan IV', $sph->nama);
        $this->assertSame('2026-10-01 00:00:00', $sph->tgl_mulai_pelaksanaan);
        $this->assertSame('2026-12-31 00:00:00', $sph->tgl_akhir_pelaksanaan);
        $this->assertSame(2, ManmitKegiatan::where('kegiatan_manmit_id', 'SPH26-TW-TW4')->count());
        $this->assertDatabaseHas('honors', ['id' => 'HPI26-PPL', 'kegiatan_manmit_id' => $hpiPengolahan->kegiatan_manmit_id]);

        // Tahun mulai berbeda tidak boleh digabung ke 1 induk yang sama (contoh: UBINAN26 Des 2025 vs Jan 2026)
        $k2025 = ManmitKegiatanGrouper::buildGroupKey('UBINAN26', 'Updating/Listing - Subround I', '2025-12-15');
        $k2026 = ManmitKegiatanGrouper::buildGroupKey('UBINAN26', 'Pendataan - Subround I', '2026-01-01');
        $this->assertNotSame($k2025, $k2026);

        // Bila kode survei mengandung tahun berbeda dari tgl_mulai (SPKRT27 mulai Nov 2026), ID diberi sufiks -2026
        $this->assertSame('SPKRT27-2026', ManmitKegiatanGrouper::generateGroupedId('SPKRT27', 'Pendataan', '2026-11-01'));
        $this->assertSame('SPKRT27', ManmitKegiatanGrouper::generateGroupedId('SPKRT27', 'Pendataan', '2027-02-01'));
    }
}
