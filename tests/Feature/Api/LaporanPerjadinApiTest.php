<?php

namespace Tests\Feature\Api;

use App\Models\ApiAuditLog;
use App\Models\ApiKey;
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
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LaporanPerjadinApiTest extends TestCase
{
    use RefreshDatabase;

    protected string $apiKeyPlain;

    protected Pegawai $pegawai;

    protected Penugasan $penugasan;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $this->pegawai = Pegawai::create([
            'nama' => 'Budi Santoso',
            'nip' => '199401012018021001',
            'nip9' => '340058001',
            'golongan' => 'a',
            'pangkat' => 'III',
            'jabatan' => 'Statistisi Ahli Pertama',
            'email' => 'budi.santoso@bps.go.id',
            'unit_kerja' => 'Statistik Produksi',
            'panggilan' => 'Budi',
            'nomor_wa' => '081234567890',
        ]);

        $user = User::factory()->create([
            'email' => 'budi.santoso@bps.go.id',
        ]);

        $this->apiKeyPlain = 'spk_test_laporan_perjadin_key';
        ApiKey::create([
            'user_id' => $user->id,
            'name' => 'Agentic Laporan Test Key',
            'key' => $this->apiKeyPlain,
            'is_active' => true,
        ]);

        Kegiatan::create([
            'id' => 'KEG-LAP-01',
            'nama' => 'Survei Ubinan Padi 2026',
            'pj_kegiatan_id' => $this->pegawai->nip,
        ]);

        $nomorSt = NomorSurat::create([
            'nomor' => 6695,
            'sub_nomor' => null,
            'jenis' => Constants::JENIS_NOMOR_SURAT_TUGAS,
            'tanggal_nomor' => '2026-11-09',
            'tahun' => 2026,
        ]);

        $nomorSpd = NomorSurat::create([
            'nomor' => 1201,
            'sub_nomor' => null,
            'jenis' => Constants::JENIS_NOMOR_SURAT_PERJALAN_DINAS,
            'tanggal_nomor' => '2026-11-09',
            'tahun' => 2026,
        ]);

        $this->penugasan = Penugasan::create([
            'id' => 6695,
            'nip' => $this->pegawai->nip,
            'kegiatan_id' => 'KEG-LAP-01',
            'tgl_pengajuan_tugas' => '2026-11-09',
            'tgl_mulai_tugas' => '2026-11-10',
            'tgl_akhir_tugas' => '2026-11-10',
            'level_tujuan_penugasan' => 'Kecamatan',
            'nama_tempat_tujuan' => 'Kecamatan Segedong',
            'nip_pengaju' => $this->pegawai->nip,
            'jenis_surat_tugas' => Constants::PERJALAN_DINAS_DALAM_KOTA,
            'jenis_peserta' => 'Individu',
            'surat_tugas_id' => $nomorSt->id,
            'surat_perjadin_id' => $nomorSpd->id,
            'plh_id' => $this->pegawai->nip,
            'transportasi' => Constants::TRANSPORTASI_KENDARAAN_PRIBADI,
        ]);

        RiwayatPengajuan::create([
            'penugasan_id' => $this->penugasan->id,
            'status' => Constants::STATUS_PENGAJUAN_DISETUJUI,
            'last_status_timestamp' => now(),
        ]);
    }

    public function test_pegawai_and_penugasan_responses_include_complete_pangkat_golongan_and_laporan_links(): void
    {
        $headers = ['X-API-KEY' => $this->apiKeyPlain];

        $this->getJson("/api/v1/pegawais/{$this->pegawai->nip}", $headers)
            ->assertOk()
            ->assertJsonPath('data.pangkat', 'III')
            ->assertJsonPath('data.golongan', 'a')
            ->assertJsonPath('data.pangkat_golongan', 'Penata Muda (III/a)');

        $this->getJson('/api/v1/pegawais?compact=1', $headers)
            ->assertOk()
            ->assertJsonPath('data.0.pangkat_golongan', 'Penata Muda (III/a)');

        $this->getJson("/api/v1/penugasan/{$this->penugasan->id}", $headers)
            ->assertOk()
            ->assertJsonPath('data.personil.pangkat', 'III')
            ->assertJsonPath('data.personil.golongan', 'a')
            ->assertJsonPath('data.personil.pangkat_golongan', 'Penata Muda (III/a)')
            ->assertJsonPath('data.dokumen.laporan_perjadin.sudah_dibuat', false)
            ->assertJsonPath('data.dokumen.laporan_perjadin.status', 'belum_dibuat')
            ->assertJsonPath('data.dokumen.laporan_perjadin.url_api', url("/api/v1/penugasan/{$this->penugasan->id}/laporan-perjadin"))
            ->assertJsonPath('data.dokumen.laporan_perjadin.url_cetak', url("/cetak/laporan-perjadin/{$this->penugasan->id}"));
    }

    public function test_agent_can_discover_template_check_dry_run_save_with_base64_photo_and_print(): void
    {
        $headers = ['X-API-KEY' => $this->apiKeyPlain];

        // 1. Discovery endpoint provides template & preset
        $this->getJson("/api/v1/penugasan/{$this->penugasan->id}/laporan-perjadin", $headers)
            ->assertOk()
            ->assertJsonPath('data.sudah_dibuat', false)
            ->assertJsonPath('data.status', 'belum_dibuat')
            ->assertJsonPath('data.identitas.pangkat_golongan', 'Penata Muda (III/a)')
            ->assertJsonStructure([
                'data' => [
                    'dokumen' => ['url_api', 'url_check', 'url_cetak', 'url_cetak_pdf'],
                    'agent_discovery' => ['ready_template', 'preset_rute'],
                ],
            ]);

        // 2. Dry-run check rejects empty payload cleanly with hint
        $this->postJson("/api/v1/penugasan/{$this->penugasan->id}/laporan-perjadin/check", [], $headers)
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('data.eligible', false);

        $samplePng = 'data:image/png;base64,'.base64_encode(
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+ip1sAAAAASUVORK5CYII=')
        );

        $payload = [
            'tanggal_laporan' => '2026-11-10',
            'tabel_kegiatan' => [
                [
                    'tanggal' => '2026-11-10',
                    'waktu' => '08.00 - 12.00',
                    'uraian_kegiatan' => 'Pengawasan ubinan padi di Desa Peniti Besar.',
                    'masalah' => 'Akses jalan sedikit berlumpur setelah hujan',
                    'solusi' => 'Menggunakan jalur alternatif desa bersama PPL',
                    'keterangan' => '2 plot ubinan selesai diukur',
                ],
            ],
            'foto_base64' => [$samplePng],
            'ringkasan' => 'Pengawasan ubinan berjalan lancar.',
            'kesimpulan' => 'Data ubinan valid dan lengkap.',
            'tindak_lanjut' => 'Rekapitulasi ke aplikasi FASIH.',
        ];

        // 3. Dry-run valid payload does not write DB
        $this->postJson("/api/v1/penugasan/{$this->penugasan->id}/laporan-perjadin/check", $payload, $headers)
            ->assertOk()
            ->assertJsonPath('data.eligible', true)
            ->assertJsonPath('data.normalized_preview.jumlah_baris_tabel', 1);

        $this->assertDatabaseCount('laporan_perjadins', 0);

        // 4. POST create report with Idempotency-Key
        $idempotentHeaders = array_merge($headers, ['Idempotency-Key' => 'lap-st-6695-v1']);
        $createRes = $this->postJson("/api/v1/penugasan/{$this->penugasan->id}/laporan-perjadin", $payload, $idempotentHeaders);

        $createRes->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'selesai')
            ->assertJsonPath('data.hasil_kegiatan.tabel_kegiatan.0.permasalahan_pemecahan', 'Permasalahan: Akses jalan sedikit berlumpur setelah hujan. Solusi: Menggunakan jalur alternatif desa bersama PPL.');

        $storedPhotoPath = $createRes->json('data.foto_dokumentasi.0');
        $this->assertNotEmpty($storedPhotoPath);
        Storage::disk('public')->assertExists($storedPhotoPath);

        $auditLogId = $createRes->json('audit_log_id');

        // 5. Idempotency replay returns cached response with status 200
        $this->postJson("/api/v1/penugasan/{$this->penugasan->id}/laporan-perjadin", $payload, $idempotentHeaders)
            ->assertOk()
            ->assertJsonPath('audit_log_id', $auditLogId);

        $this->assertDatabaseCount('laporan_perjadins', 1);

        // 6. Penugasan show reflects laporan_perjadin created
        $this->getJson("/api/v1/penugasan/{$this->penugasan->id}", $headers)
            ->assertOk()
            ->assertJsonPath('data.dokumen.laporan_perjadin.sudah_dibuat', true)
            ->assertJsonPath('data.dokumen.laporan_perjadin.status', 'selesai');

        // 7. Official print route HTML + PDF
        $this->get("/cetak/laporan-perjadin/{$this->penugasan->id}")
            ->assertOk()
            ->assertSee('LAPORAN HASIL PERJALANAN DINAS')
            ->assertSee('Budi Santoso')
            ->assertSee('Penata Muda (III/a)')
            ->assertSee('Pengawasan ubinan padi di Desa Peniti Besar.')
            ->assertSee('LAMPIRAN DOKUMENTASI KEGIATAN');

        $pdfResponse = $this->get("/cetak/laporan-perjadin/{$this->penugasan->id}?format=pdf");
        $pdfResponse->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfResponse->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF-', $pdfResponse->getContent());
    }

    public function test_update_multipart_ai_polish_delete_and_audit_rollback(): void
    {
        $headers = ['X-API-KEY' => $this->apiKeyPlain];

        // Create initial report via single-summary ergonomic fields
        $this->postJson("/api/v1/penugasan/{$this->penugasan->id}/laporan-perjadin", [
            'uraian_kegiatan' => 'Koordinasi awal di Kecamatan Segedong.',
            'masalah' => 'Dokumen desa perlu pemutakhiran',
            'solusi' => 'Sinkronisasi daftar desa dengan operator kecamatan',
            'keterangan' => 'Koordinasi selesai',
        ], $headers)->assertStatus(201);

        // Update via PUT with AI polish mocked
        Http::fake([
            '*' => Http::response([
                'choices' => [
                    [
                        'message' => [
                            'content' => json_encode([
                                'dasar_pelaksanaan' => 'Surat Tugas Nomor B-6695',
                                'moda_transportasi' => 'Kendaraan Pribadi',
                                'daerah_dikunjungi' => 'Kecamatan Segedong',
                                'tabel_kegiatan' => [
                                    [
                                        'tanggal' => '2026-11-10',
                                        'waktu' => '08.00 - 15.00',
                                        'uraian_kegiatan' => 'Melaksanakan supervisi dan validasi sampel terstandar BPS.',
                                        'permasalahan_pemecahan' => '-',
                                        'keterangan' => '1. Terlaksana 100%',
                                    ],
                                ],
                                'ringkasan' => 'Ringkasan terstandar AI.',
                                'kesimpulan' => 'Kesimpulan terstandar AI.',
                                'tindak_lanjut' => 'Arsip laporan.',
                            ]),
                        ],
                    ],
                ],
            ], 200),
        ]);

        $putRes = $this->putJson("/api/v1/penugasan/{$this->penugasan->id}/laporan-perjadin", [
            'mode_laporan' => 'harian',
            'use_ai' => true,
            'harian' => [
                [
                    'tanggal' => '2026-11-10',
                    'rencana_kegiatan' => 'Supervisi sampel segedong',
                ],
            ],
        ], $headers);

        $putRes->assertOk()
            ->assertJsonPath('ai_used', true)
            ->assertJsonPath('data.hasil_kegiatan.ringkasan', 'Ringkasan terstandar AI.');

        $updateAuditId = $putRes->json('audit_log_id');

        // Multipart file upload appends photo cleanly
        $photoUpload = UploadedFile::fake()->image('kegiatan.jpg', 640, 480);
        $this->withHeaders($headers)
            ->post("/api/v1/penugasan/{$this->penugasan->id}/laporan-perjadin", [
                'uraian_kegiatan' => 'Dengan foto upload multipart.',
                'foto_files' => [$photoUpload],
            ])
            ->assertOk()
            ->assertJsonCount(1, 'data.foto_dokumentasi');

        // Audit rollback of UPDATE restores prior tabel_kegiatan
        $auditLog = ApiAuditLog::findOrFail($updateAuditId);
        $rollbackResult = $auditLog->executeRollback();
        $this->assertTrue($rollbackResult['success']);

        $restoredLaporan = LaporanPerjadin::where('penugasan_id', $this->penugasan->id)->firstOrFail();
        $this->assertSame(
            'Koordinasi awal di Kecamatan Segedong.',
            $restoredLaporan->hasil_kegiatan['tabel_kegiatan'][0]['uraian_kegiatan']
        );

        // DELETE and rollback restore
        $delRes = $this->deleteJson("/api/v1/penugasan/{$this->penugasan->id}/laporan-perjadin", [], $headers)
            ->assertOk();

        $this->assertDatabaseCount('laporan_perjadins', 0);

        $this->postJson('/api/v1/audit-logs/'.$delRes->json('audit_log_id').'/rollback', [
            'reason' => 'Pulihkan laporan perjadin uji coba',
        ], $headers)->assertOk();

        $this->assertDatabaseCount('laporan_perjadins', 1);
    }

    public function test_cetak_route_returns_404_when_laporan_not_created_yet(): void
    {
        $this->get("/cetak/laporan-perjadin/{$this->penugasan->id}")
            ->assertStatus(404);
    }

    public function test_non_sppd_omits_visum_sppd_wording_and_supports_workdays_only_template(): void
    {
        $nonSppd = Penugasan::create([
            'id' => 6696,
            'nip' => $this->pegawai->nip,
            'kegiatan_id' => 'KEG-LAP-01',
            'tgl_pengajuan_tugas' => '2026-12-09',
            'tgl_mulai_tugas' => '2026-12-10', // Kamis
            'tgl_akhir_tugas' => '2026-12-14', // Senin (mencakup Sabtu 12 Des & Minggu 13 Des)
            'level_tujuan_penugasan' => 'Kecamatan',
            'nama_tempat_tujuan' => 'Kecamatan Jongkat',
            'nip_pengaju' => $this->pegawai->nip,
            'jenis_surat_tugas' => Constants::NON_SPPD,
            'jenis_peserta' => 'Individu',
            'plh_id' => $this->pegawai->nip,
            'transportasi' => Constants::TRANSPORTASI_KENDARAAN_PRIBADI,
        ]);

        $headers = ['X-API-KEY' => $this->apiKeyPlain];

        // Default full calendar range (5 hari: 10-14 Des), tanpa wording visum SPPD
        $fullRes = $this->getJson("/api/v1/penugasan/{$nonSppd->id}/laporan-perjadin", $headers)
            ->assertOk();

        $step1Default = $fullRes->json('data.agent_discovery.preset_rute.default_steps_sample.0.uraian');
        $this->assertStringNotContainsString('visum SPPD', $step1Default);
        $this->assertCount(5, $fullRes->json('data.identitas.tanggal_rentang'));
        $this->assertSame(['2026-12-10', '2026-12-11', '2026-12-14'], $fullRes->json('data.identitas.tanggal_hari_kerja'));
        $this->assertSame(['2026-12-12', '2026-12-13'], $fullRes->json('data.identitas.tanggal_libur_akhir_pekan'));

        // workdays_only=1 memfilter ready_template ke hari kerja saja (3 hari x 6 langkah = 18 baris)
        $workdaysRes = $this->getJson("/api/v1/penugasan/{$nonSppd->id}/laporan-perjadin?workdays_only=1", $headers)
            ->assertOk();

        $datesInTemplate = collect($workdaysRes->json('data.agent_discovery.ready_template.tabel_kegiatan'))
            ->pluck('tanggal')
            ->unique()
            ->values()
            ->toArray();

        $this->assertSame(['2026-12-10', '2026-12-11', '2026-12-14'], $datesInTemplate);
        $this->assertStringNotContainsString(
            'visum SPPD',
            (string) $workdaysRes->json('data.agent_discovery.ready_template.tabel_kegiatan.0.uraian_kegiatan')
        );
    }

    public function test_manual_fallback_when_ai_fails_and_re_ai_polish_after_manual_fill(): void
    {
        $headers = ['X-API-KEY' => $this->apiKeyPlain];
        config()->set('services.ai.fallback_models', '');
        config()->set('services.ai.fallback_base_url', null);
        config()->set('services.ai.fallback_api_key', null);
        config()->set('services.ai.fallback_model', null);

        // 1. Call 1: AI mati (503) -> fallback manual tetap tersimpan
        // 2. Call 2: AI pulih (200) -> laporan manual dapat di-AI-kan ulang (re-AI)
        $aiCall = 0;
        Http::fake(function () use (&$aiCall) {
            $aiCall++;
            if ($aiCall === 1) {
                return Http::response(['error' => 'gateway down'], 503);
            }

            return Http::response([
                'choices' => [[
                    'message' => [
                        'content' => json_encode([
                            'dasar_pelaksanaan' => '123/ST/2026',
                            'moda_transportasi' => 'Kendaraan Pribadi',
                            'daerah_dikunjungi' => 'Kecamatan Mempawah Timur',
                            'tabel_kegiatan' => [
                                [
                                    'tanggal' => '2026-10-04',
                                    'waktu' => '08.00 - 12.00',
                                    'uraian_kegiatan' => 'Narasi resmi BPS hasil penyempurnaan AI dari draf manual.',
                                    'permasalahan_pemecahan' => '-',
                                    'keterangan' => '1. Terlaksana sesuai SOP',
                                ],
                            ],
                            'ringkasan' => 'Ringkasan resmi hasil AI.',
                            'kesimpulan' => 'Kesimpulan resmi.',
                            'tindak_lanjut' => '-',
                        ]),
                    ],
                ]],
            ], 200);
        });

        $manualRows = [
            [
                'tanggal' => '2026-10-04',
                'waktu' => '08.00 - 12.00',
                'uraian_kegiatan' => 'Input manual sementara saat AI mati',
                'permasalahan_pemecahan' => '-',
                'keterangan' => '-',
            ],
        ];

        $fallbackRes = $this->postJson("/api/v1/penugasan/{$this->penugasan->id}/laporan-perjadin", [
            'use_ai' => true,
            'tabel_kegiatan' => $manualRows,
        ], $headers)->assertStatus(201);

        $this->assertFalse($fallbackRes->json('ai_used'));
        $this->assertNotEmpty($fallbackRes->json('ai_error'));
        $this->assertSame('Input manual sementara saat AI mati', $fallbackRes->json('data.hasil_kegiatan.tabel_kegiatan.0.uraian_kegiatan'));

        $reAiRes = $this->postJson("/api/v1/penugasan/{$this->penugasan->id}/laporan-perjadin", [
            'use_ai' => true,
            'tabel_kegiatan' => $manualRows,
        ], $headers)->assertOk();

        $this->assertTrue($reAiRes->json('ai_used'));
        $this->assertNull($reAiRes->json('ai_error'));
        $this->assertSame(
            'Narasi resmi BPS hasil penyempurnaan AI dari draf manual.',
            $reAiRes->json('data.hasil_kegiatan.tabel_kegiatan.0.uraian_kegiatan')
        );

        // 3. Enforce type check: payload tabel_kegiatan string ditolak 422
        $this->postJson("/api/v1/penugasan/{$this->penugasan->id}/laporan-perjadin", [
            'tabel_kegiatan' => 'invalid-string',
        ], $headers)->assertStatus(422);
    }

    public function test_selective_clarification_saves_draft_and_resumes_after_one_round_with_non_blocking_photo_advisory(): void
    {
        $headers = ['X-API-KEY' => $this->apiKeyPlain];
        $this->penugasan->update([
            'jenis_surat_tugas' => Constants::PERJALANAN_DINAS_LUAR_KOTA,
            'nama_tempat_tujuan' => 'Kota Pontianak',
        ]);

        Http::fake([
            '*' => Http::response([
                'choices' => [[
                    'message' => [
                        'content' => json_encode([
                            'dasar_pelaksanaan' => '6695/ST/2026',
                            'moda_transportasi' => 'Kendaraan Pribadi',
                            'daerah_dikunjungi' => 'Kota Pontianak',
                            'tabel_kegiatan' => [
                                ['tanggal' => '2026-11-10', 'waktu' => '07.00 - 09.00', 'uraian_kegiatan' => 'Perjalanan menuju Pontianak.', 'permasalahan_pemecahan' => '-', 'keterangan' => '-'],
                                ['tanggal' => '2026-11-10', 'waktu' => '09.00 - 12.00', 'uraian_kegiatan' => 'Rapat koordinasi teknis.', 'permasalahan_pemecahan' => '-', 'keterangan' => '-'],
                                ['tanggal' => '2026-11-10', 'waktu' => '12.00 - 13.00', 'uraian_kegiatan' => 'Ishoma.', 'permasalahan_pemecahan' => '-', 'keterangan' => '-'],
                                ['tanggal' => '2026-11-10', 'waktu' => '13.00 - 16.00', 'uraian_kegiatan' => 'Diskusi dan resume hasil.', 'permasalahan_pemecahan' => '-', 'keterangan' => '-'],
                                ['tanggal' => '2026-11-10', 'waktu' => '16.00 - 18.00', 'uraian_kegiatan' => 'Perjalanan kembali ke Mempawah.', 'permasalahan_pemecahan' => '-', 'keterangan' => '-'],
                            ],
                            'ringkasan' => 'Rapat koordinasi terlaksana lancar.',
                            'kesimpulan' => 'Hasil disepakati.',
                            'tindak_lanjut' => '-',
                        ]),
                    ],
                ]],
            ], 200),
        ]);

        $coarsePayload = [
            'use_ai' => true,
            'clarification_mode' => 'auto',
            'tanggal_laporan' => '2026-11-10',
            'tabel_kegiatan' => [
                [
                    'tanggal' => '2026-11-10',
                    'waktu' => '07:00-18:00',
                    'uraian_kegiatan' => 'Menghadiri rapat koordinasi teknis survei industri di BPS Provinsi Kalbar.',
                ],
            ],
        ];

        // 0. Legacy PWA (tanpa clarification_mode) tetap langsung diproses AI tanpa tertahan
        $legacyRes = $this->postJson("/api/v1/penugasan/{$this->penugasan->id}/laporan-perjadin/check", [
            'use_ai' => true,
            'tanggal_laporan' => '2026-11-10',
            'tabel_kegiatan' => $coarsePayload['tabel_kegiatan'],
        ], $headers)
            ->assertOk()
            ->assertJsonPath('data.clarification.mode', 'off')
            ->assertJsonPath('data.clarification.status', 'proceed');
        $this->assertNotNull($legacyRes->json('data.clarification'));

        // 1. Dry-run check preview melaporkan needs_clarification tanpa menyimpan DB
        $this->postJson("/api/v1/penugasan/{$this->penugasan->id}/laporan-perjadin/check", $coarsePayload, $headers)
            ->assertOk()
            ->assertJsonPath('data.clarification.status', 'needs_clarification')
            ->assertJsonPath('data.clarification.max_rounds', 1)
            ->assertJsonPath('data.clarification.reason_code', 'coarse_time_block');
        $this->assertDatabaseCount('laporan_perjadins', 0);

        // 2. Submit pertama menyimpan draf, menunda AI, mengembalikan pertanyaan 1 sesi
        $first = $this->postJson("/api/v1/penugasan/{$this->penugasan->id}/laporan-perjadin", $coarsePayload, $headers)
            ->assertStatus(201)
            ->assertJsonPath('ai_used', false)
            ->assertJsonPath('clarification_required', true)
            ->assertJsonPath('clarification.status', 'needs_clarification');
        $this->assertDatabaseCount('laporan_perjadins', 1);
        $this->assertSame('07:00-18:00', $first->json('data.hasil_kegiatan.tabel_kegiatan.0.waktu'));

        // 3. Submit kedua dengan jawaban 1 sesi -> AI dipanggil dan jadwal dipecah kronologis
        $second = $this->postJson("/api/v1/penugasan/{$this->penugasan->id}/laporan-perjadin", array_merge($coarsePayload, [
            'clarification_round' => 1,
            'clarification_answers' => [
                'session_breakdown' => ['Perjalanan berangkat & kembali', 'Sesi materi / rapat / pertemuan inti', 'Istirahat, sholat, & makan siang (ishoma)'],
                'jam_inti_siang' => '12.00 - 13.00',
            ],
        ]), $headers)
            ->assertOk()
            ->assertJsonPath('ai_used', true)
            ->assertJsonPath('clarification_required', false)
            ->assertJsonPath('clarification.status', 'proceed');
        $this->assertCount(5, $second->json('data.hasil_kegiatan.tabel_kegiatan'));

        // 4. Foto dengan EXIF tanggal berbeda jauh tetap non-blocking (advisory info)
        $laporan = LaporanPerjadin::where('penugasan_id', $this->penugasan->id)->firstOrFail();
        $isiWithPhotoMeta = is_array($laporan->isi_kegiatan) ? $laporan->isi_kegiatan : [];
        $isiWithPhotoMeta['foto_metadata'] = [
            'laporan-perjadin/sample-exif.jpg' => ['taken_at' => '2026-10-20T09:00:00+07:00'],
        ];
        $laporan->update([
            'isi_kegiatan' => $isiWithPhotoMeta,
            'foto_dokumentasi' => ['laporan-perjadin/sample-exif.jpg'],
        ]);

        $photoRes = $this->postJson("/api/v1/penugasan/{$this->penugasan->id}/laporan-perjadin", [
            'use_ai' => false,
            'tabel_kegiatan' => [
                ['tanggal' => '2026-11-10', 'waktu' => '08.00 - 11.30', 'uraian_kegiatan' => 'Rapat koordinasi sesi pagi selesai dilaksanakan dengan baik.'],
            ],
        ], $headers)->assertOk();
        $this->assertFalse((bool) $photoRes->json('clarification_required'));
        $this->assertSame('proceed', $photoRes->json('clarification.status'));
        $this->assertSame('photo_date_mismatch', $photoRes->json('clarification.advisories.0.code'));
        $this->assertFalse((bool) $photoRes->json('clarification.advisories.0.blocking'));
    }

    public function test_print_formats_transportasi_merges_photo_section_and_preserves_wib_photo_metadata(): void
    {
        $photoKey = 'field-photos/sample/embedded.jpg';
        LaporanPerjadin::create([
            'penugasan_id' => $this->penugasan->id,
            'tanggal_laporan' => '2026-12-30',
            'foto_dokumentasi' => [$photoKey],
            'isi_kegiatan' => [
                'mode_laporan' => 'harian',
                'items' => [],
                'foto_metadata' => [
                    $photoKey => [
                        'field_photo_id' => 99,
                        'storage_disk' => 's3',
                        // 2026-12-29 20:18 UTC == 2026-12-30 03:18 WIB (simulasi tanggal lama tergeser UTC)
                        'taken_at' => '2026-12-29T20:18:00Z',
                        'tanggal' => '2026-12-29',
                        'latitude' => -0.152267,
                        'longitude' => 109.422549,
                        'koordinat' => '-0.152267, 109.422549',
                        'lokasi_label' => null,
                    ],
                ],
            ],
            'hasil_kegiatan' => [
                'moda_transportasi' => Constants::TRANSPORTASI_KENDARAAN_PRIBADI,
                'tabel_kegiatan' => [
                    ['tanggal' => '2026-12-30', 'waktu' => '08.00 - 11.00', 'uraian_kegiatan' => 'Koordinasi lapangan.'],
                ],
            ],
        ]);

        $htmlRes = $this->get("/cetak/laporan-perjadin/{$this->penugasan->id}")
            ->assertOk();

        $html = $htmlRes->getContent();
        $this->assertStringContainsString('Kendaraan Pribadi', $html);
        $this->assertStringNotContainsString('TRANSPORTASI_KENDARAAN_PRIBADI', $html);
        $this->assertStringNotContainsString('class="f4-sheet page-break"', $html);
        $this->assertStringContainsString('30 Desember 2026', $html);
        $this->assertStringContainsString('-0.152267, 109.422549', $html);
        $this->assertStringNotContainsString('Jl. Raden Kusno', $html);
        $this->assertStringContainsString('Timestamp &amp; koordinat tertanam dari kamera lapangan', $html);
    }
}
