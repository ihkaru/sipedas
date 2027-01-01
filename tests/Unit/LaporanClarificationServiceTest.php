<?php

namespace Tests\Unit;

use App\Services\AI\LaporanClarificationService;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class LaporanClarificationServiceTest extends TestCase
{
    private LaporanClarificationService $service;

    protected function setUp(): void
    {
        parent::setUp();
        Config::set('services.ai.clarification_mode', 'auto');
        Config::set('services.ai.clarification_max_rounds', 1);
        Config::set('satker.kabupaten', 'Mempawah');
        $this->service = new LaporanClarificationService;
    }

    public function test_omitted_mode_defaults_to_off_for_legacy_pwa_compatibility(): void
    {
        Config::set('services.ai.clarification_mode', 'off');
        $identitas = [
            'jenis_surat_tugas' => 'PERJALANAN_DINAS_LUAR_KOTA',
            'tgl_mulai_tugas' => '2026-12-10',
            'tgl_akhir_tugas' => '2026-12-10',
        ];
        $isi = ['mode_laporan' => 'harian'];
        $hasil = [
            'daerah_dikunjungi' => 'Kota Pontianak',
            'tabel_kegiatan' => [
                [
                    'tanggal' => '2026-12-10',
                    'waktu' => '07:00-18:00',
                    'uraian_kegiatan' => 'Rapat koordinasi teknis luar daerah.',
                ],
            ],
        ];

        $result = $this->service->evaluate($identitas, $isi, $hasil);
        $this->assertSame('off', $result['mode']);
        $this->assertSame('proceed', $result['status']);
    }

    public function test_out_of_district_coarse_time_block_triggers_single_round_clarification(): void
    {
        $identitas = [
            'jenis_surat_tugas' => 'PERJALANAN_DINAS_LUAR_KOTA',
            'tgl_mulai_tugas' => '2026-12-10',
            'tgl_akhir_tugas' => '2026-12-10',
        ];
        $isi = ['mode_laporan' => 'harian'];
        $hasil = [
            'daerah_dikunjungi' => 'Kota Pontianak',
            'tabel_kegiatan' => [
                [
                    'tanggal' => '2026-12-10',
                    'waktu' => '07:00-18:00',
                    'uraian_kegiatan' => 'Menghadiri rapat koordinasi teknis survei industri di Kantor BPS Provinsi Kalimantan Barat.',
                ],
            ],
        ];

        $result = $this->service->evaluate($identitas, $isi, $hasil);

        $this->assertSame('needs_clarification', $result['status']);
        $this->assertSame('auto', $result['mode']);
        $this->assertSame(0, $result['round']);
        $this->assertSame(1, $result['max_rounds']);
        $this->assertSame('coarse_time_block', $result['reason_code']);
        $this->assertNotEmpty($result['questions']);
        $this->assertLessThanOrEqual(4, count($result['questions']));
        $this->assertSame('session_breakdown', $result['questions'][0]['id']);
        $this->assertSame('jam_inti_siang', $result['questions'][1]['id']);
        $this->assertStringContainsString('luar daerah', (string) $result['summary']);
    }

    public function test_mode_off_skip_round_cap_and_answers_always_proceed(): void
    {
        $identitas = [
            'jenis_surat_tugas' => 'PERJALANAN_DINAS_LUAR_KOTA',
            'tgl_mulai_tugas' => '2026-12-10',
            'tgl_akhir_tugas' => '2026-12-10',
        ];
        $isi = ['mode_laporan' => 'harian'];
        $hasil = [
            'daerah_dikunjungi' => 'Kota Pontianak',
            'tabel_kegiatan' => [
                [
                    'tanggal' => '2026-12-10',
                    'waktu' => '07:00-18:00',
                    'uraian_kegiatan' => 'Kegiatan rapat koordinasi.',
                ],
            ],
        ];

        $this->assertSame('proceed', $this->service->evaluate($identitas, $isi, $hasil, ['clarification_mode' => 'off'])['status']);
        $this->assertSame('proceed', $this->service->evaluate($identitas, $isi, $hasil, ['skip_clarification' => true])['status']);
        $this->assertSame('proceed', $this->service->evaluate($identitas, $isi, $hasil, ['clarification_round' => 1])['status']);
        $this->assertSame('proceed', $this->service->evaluate($identitas, $isi, $hasil, [
            'clarification_answers' => [
                'session_breakdown' => ['Perjalanan berangkat & kembali', 'Sesi materi / rapat / pertemuan inti'],
                'jam_inti_siang' => '12.00 - 13.00',
            ],
        ])['status']);
    }

    public function test_photo_date_mismatch_is_strictly_non_blocking_advisory(): void
    {
        $identitas = [
            'jenis_surat_tugas' => 'PERJALAN_DINAS_DALAM_KOTA',
            'tgl_mulai_tugas' => '2026-12-10',
            'tgl_akhir_tugas' => '2026-12-10',
        ];
        $isi = [
            'mode_laporan' => 'harian',
            'foto_metadata' => [
                'laporan-perjadin/foto1.jpg' => ['taken_at' => '2026-11-26T09:15:00+07:00'],
            ],
        ];
        $hasil = [
            'daerah_dikunjungi' => 'Kecamatan Mempawah Hilir',
            'tabel_kegiatan' => [
                [
                    'tanggal' => '2026-12-10',
                    'waktu' => '08.00 - 11.30',
                    'uraian_kegiatan' => 'Melaksanakan supervisi dan pendataan lapangan sampel rumah tangga bersama PPL setempat.',
                ],
            ],
        ];

        $result = $this->service->evaluate($identitas, $isi, $hasil);

        $this->assertSame('proceed', $result['status']);
        $this->assertCount(1, $result['advisories']);
        $this->assertSame('photo_date_mismatch', $result['advisories'][0]['code']);
        $this->assertSame('info', $result['advisories'][0]['severity']);
        $this->assertFalse($result['advisories'][0]['blocking']);
        $this->assertSame(['2026-11-26'], $result['advisories'][0]['photo_dates']);
    }

    public function test_strict_mode_adds_kendala_question_and_ultra_thin_context_triggers_in_auto(): void
    {
        $identitas = [
            'jenis_surat_tugas' => 'PERJALAN_DINAS_DALAM_KOTA',
            'tgl_mulai_tugas' => '2026-12-10',
            'tgl_akhir_tugas' => '2026-12-10',
        ];
        $isi = ['mode_laporan' => 'harian'];
        $shortHasil = [
            'daerah_dikunjungi' => 'Kecamatan Segedong',
            'tabel_kegiatan' => [
                [
                    'tanggal' => '2026-12-10',
                    'waktu' => '08.00 - 11.00',
                    'uraian_kegiatan' => 'Koordinasi singkat',
                ],
            ],
        ];
        $ultraThinHasil = [
            'daerah_dikunjungi' => 'Kecamatan Segedong',
            'tabel_kegiatan' => [
                [
                    'tanggal' => '2026-12-10',
                    'waktu' => '08.00 - 11.00',
                    'uraian_kegiatan' => 'Rapat',
                ],
            ],
        ];

        // Mode auto tidak mengganggu catatan normal yang ringkas (>= 15 karakter)
        $this->assertSame('proceed', $this->service->evaluate($identitas, $isi, $shortHasil)['status']);

        // Mode auto tetap menanyakan konteks jika benar-benar sangat minim (< 15 karakter)
        $autoRes = $this->service->evaluate($identitas, $isi, $ultraThinHasil);
        $this->assertSame('needs_clarification', $autoRes['status']);
        $this->assertSame('incomplete_context', $autoRes['reason_code']);

        // Mode strict menerapkan ambang < 40 karakter dan menambah pertanyaan kendala
        $strictRes = $this->service->evaluate($identitas, $isi, $shortHasil, ['clarification_mode' => 'strict']);
        $this->assertSame('needs_clarification', $strictRes['status']);
        $ids = array_column($strictRes['questions'], 'id');
        $this->assertContains('output_utama', $ids);
        $this->assertContains('kendala_lapangan', $ids);
    }

    public function test_implicit_default_time_in_district_does_not_nag_in_auto_but_out_of_district_does(): void
    {
        $isi = ['mode_laporan' => 'harian'];
        $hasil = [
            'daerah_dikunjungi' => 'Kecamatan Segedong',
            'tabel_kegiatan' => [
                [
                    'tanggal' => '2026-12-10',
                    'waktu' => '08.00 - 15.00',
                    'uraian_kegiatan' => 'Supervisi sampel segedong bersama PPL',
                ],
            ],
        ];
        $payloadWithoutWaktu = [
            'mode_laporan' => 'harian',
            'harian' => [
                [
                    'tanggal' => '2026-12-10',
                    'rencana_kegiatan' => 'Supervisi sampel segedong bersama PPL',
                ],
            ],
        ];

        $inDistrict = $this->service->evaluate([
            'jenis_surat_tugas' => 'PERJALAN_DINAS_DALAM_KOTA',
            'tgl_mulai_tugas' => '2026-12-10',
            'tgl_akhir_tugas' => '2026-12-10',
        ], $isi, $hasil, $payloadWithoutWaktu);
        $this->assertSame('proceed', $inDistrict['status']);

        $outDistrict = $this->service->evaluate([
            'jenis_surat_tugas' => 'PERJALANAN_DINAS_LUAR_KOTA',
            'tgl_mulai_tugas' => '2026-12-10',
            'tgl_akhir_tugas' => '2026-12-10',
        ], $isi, array_merge($hasil, ['daerah_dikunjungi' => 'Kota Pontianak']), $payloadWithoutWaktu);
        $this->assertSame('needs_clarification', $outDistrict['status']);
        $this->assertSame('coarse_time_block', $outDistrict['reason_code']);
    }

    public function test_build_prompt_context_formats_answers_with_indonesian_labels(): void
    {
        $ctx = $this->service->buildPromptContextFromAnswers([
            'session_breakdown' => ['Perjalanan berangkat & kembali', 'Sesi materi / rapat / pertemuan inti'],
            'jam_inti_siang' => '12.00 - 13.00',
            'custom_note' => 'Bertemu Ketua Tim Statistik Produksi',
        ]);

        $this->assertArrayHasKey('klarifikasi_pengguna', $ctx);
        $this->assertSame(
            'Perjalanan berangkat & kembali, Sesi materi / rapat / pertemuan inti',
            $ctx['klarifikasi_pengguna']['Rangkaian sesi yang harus dipecah per slot jam']
        );
        $this->assertSame('12.00 - 13.00', $ctx['klarifikasi_pengguna']['Preferensi jeda istirahat siang / ishoma']);
        $this->assertSame('Bertemu Ketua Tim Statistik Produksi', $ctx['klarifikasi_pengguna']['custom_note']);
        $this->assertSame([], $this->service->buildPromptContextFromAnswers([]));
    }
}
