<?php

namespace Tests\Feature;

use App\Models\AlokasiHonor;
use App\Models\Honor;
use App\Models\Kegiatan;
use App\Models\KegiatanManmit;
use App\Models\Mitra;
use App\Models\NomorSurat;
use App\Models\Pegawai;
use App\Models\Penugasan;
use App\Models\RiwayatPengajuan;
use App\Models\Sipancong\Pengajuan;
use App\Services\Keuangan\KuitansiDocumentService;
use App\Services\Keuangan\NominatifExportService;
use App\Services\Keuangan\NonRandisDocumentService;
use App\Services\Keuangan\TerbilangHelper;
use App\Services\Sipancong\FpBosParserService;
use App\Services\Sipancong\PengajuanServices;
use App\Supports\Constants;
use App\Supports\PembayaranConstants;
use Database\Seeders\PembayaranSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class Phase013SipancongLeanAndGeneratorsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PembayaranSeeder::class);
    }

    public function test_active_status_options_contains_only_three_live_methods(): void
    {
        $options = PembayaranConstants::activeStatusOptions();
        $this->assertSame([
            PembayaranConstants::PEMBAYARAN_SUDAH_CMS => 'Sudah CMS',
            PembayaranConstants::PEMBAYARAN_SUDAH_LS => 'Sudah LS',
            PembayaranConstants::PEMBAYARAN_SUDAH_TUNAI => 'Sudah Tunai',
        ], $options);
    }

    public function test_bulk_pay_rejects_future_date_and_syncs_upstream_penugasan(): void
    {
        $manmit = KegiatanManmit::create([
            'id' => 'IMK26-TEST',
            'nama' => '(IMK26-TEST) Survei IMK 2026',
            'jenis_kegiatan' => 'SURVEI',
            'frekuensi_kegiatan' => 'TAHUNAN',
            'tgl_mulai_pelaksanaan' => '2026-01-01',
            'tgl_akhir_pelaksanaan' => '2026-12-31',
        ]);

        $keg = Kegiatan::create([
            'id' => 'imk26-translok',
            'nama' => 'Translok IMK 2026',
            'kegiatan_manmit_id' => $manmit->id,
            'has_translok' => true,
        ]);

        $pegawai = Pegawai::create([
            'nip' => '199001012020121099',
            'nip9' => '199001099',
            'nama' => 'Pegawai Uji',
            'panggilan' => 'Uji',
            'golongan' => 'III/a',
            'pangkat' => 'Penata Muda',
            'jabatan' => 'Statistisi',
            'email' => 'uji@bps.go.id',
            'unit_kerja' => 'BPS',
        ]);

        $penugasan = Penugasan::create([
            'kegiatan_id' => $keg->id,
            'nip' => $pegawai->nip,
            'nip_pengaju' => $pegawai->nip,
            'jenis_surat_tugas' => Constants::NON_SPPD,
            'jenis_peserta' => 'PEGAWAI',
            'plh_id' => $pegawai->nip,
            'tgl_pengajuan_tugas' => '2026-10-01',
            'tgl_mulai_tugas' => '2026-10-05',
            'tgl_akhir_tugas' => '2026-10-05',
        ]);

        RiwayatPengajuan::create([
            'penugasan_id' => $penugasan->id,
            'status' => Constants::STATUS_PENGAJUAN_DIKUMPULKAN,
        ]);

        $p = Pengajuan::create([
            'nomor_pengajuan' => '9001',
            'tanggal_pengajuan' => '2026-10-10',
            'nomor_form_pembayaran' => '100',
            'nomor_detail_fa' => '200',
            'uraian_pengajuan' => 'Translok Uji IMK',
            'nominal_pengajuan' => 170000,
            'kegiatan_manmit_id' => $manmit->id,
            'kegiatan_id' => $keg->id,
            'jenis_belanja_kode' => '2_TRANSLOK',
            'posisi_dokumen_id' => PembayaranConstants::POSISI_BENDAHARA,
            'status_pengajuan_ppk_id' => PembayaranConstants::STATUS_DISETUJUI_TANPA_CATATAN,
            'status_pengajuan_ppspm_id' => PembayaranConstants::STATUS_DISETUJUI_TANPA_CATATAN,
            'status_pengajuan_bendahara_id' => PembayaranConstants::STATUS_DISETUJUI_TANPA_CATATAN,
        ]);

        // Future date must throw
        $this->expectException(\InvalidArgumentException::class);
        try {
            PengajuanServices::bulkPayBendahara(now()->year, [
                'status_pembayaran_id' => PembayaranConstants::PEMBAYARAN_SUDAH_CMS,
                'tanggal_pembayaran' => now()->addDays(5)->toDateString(),
            ]);
        } finally {
            // Valid payment syncs upstream
            $count = PengajuanServices::bulkPayBendahara($p->created_at->year, [
                'status_pembayaran_id' => PembayaranConstants::PEMBAYARAN_SUDAH_CMS,
                'tanggal_pembayaran' => now()->toDateString(),
            ]);

            $this->assertSame(1, $count);
            $fresh = $p->fresh();
            $this->assertEquals(170000, (float) $fresh->nominal_dibayarkan);
            $this->assertEquals(0, (float) $fresh->nominal_dikembalikan);
            $this->assertSame(
                Constants::STATUS_PENGAJUAN_DICAIRKAN,
                $penugasan->riwayatPengajuan()->first()->status
            );
        }
    }

    public function test_fp_bos_parser_handles_multi_fp_and_rejects_non_pdf(): void
    {
        config()->set('services.ai.base_url', 'https://ai.test/v1');
        config()->set('services.ai.api_key', 'test-key');

        Http::fake([
            'https://ai.test/v1/chat/completions' => Http::response([
                'choices' => [[
                    'message' => [
                        'content' => json_encode([
                            'nomor_form_pembayaran' => '1021, 1022',
                            'nomor_detail_fa' => '000282, 000286',
                            'uraian_pengajuan' => 'Pencetakan Kuesioner Susenas September',
                            'nominal_pengajuan' => '5.454.000,00',
                            'tanggal_surat' => '2026-10-20',
                            'confidence' => 0.96,
                            'warnings' => [],
                        ]),
                    ],
                ]],
            ], 200),
        ]);

        $parser = app(FpBosParserService::class);
        $res = $parser->parsePdfBytes("%PDF-1.4\nDummy FP BOS", 'fp_multi.pdf');

        $this->assertSame('1021, 1022', $res['nomor_form_pembayaran']);
        $this->assertSame('282, 286', $res['nomor_detail_fa']);
        $this->assertSame(5_454_000, $res['nominal_pengajuan']);
        $this->assertSame('2026-10-20', $res['tanggal_surat']);
        $this->assertEmpty($res['warnings']);

        $this->expectException(RuntimeException::class);
        $parser->parsePdfBytes('NOT A PDF', 'bad.txt');
    }

    public function test_terbilang_and_quick_generators_omit_bank_account_and_match_st_vs_spd(): void
    {
        $this->assertSame('Lima juta empat ratus lima puluh empat ribu rupiah', TerbilangHelper::rupiah(5_454_000));

        $manmit = KegiatanManmit::create([
            'id' => 'IMK26-NOM',
            'nama' => '(IMK26-NOM) Survei IMK',
            'jenis_kegiatan' => 'SURVEI',
            'frekuensi_kegiatan' => 'TAHUNAN',
            'tgl_mulai_pelaksanaan' => '2026-01-01',
            'tgl_akhir_pelaksanaan' => '2026-12-31',
        ]);
        $honor = Honor::create([
            'kegiatan_manmit_id' => $manmit->id,
            'jabatan' => 'PPL',
            'jenis_honor' => 'PENDATAAN',
            'satuan_honor' => 'Dokumen',
            'harga_per_satuan' => 50000,
            'tanggal_akhir_kegiatan' => '2026-10-31',
        ]);
        $mitra = Mitra::create([
            'id_sobat' => '6104001',
            'nama_1' => 'Mitra Satu',
            'nik' => '1234567890123456',
            'email' => 'm1@example.test',
        ]);
        AlokasiHonor::create([
            'honor_id' => $honor->id,
            'mitra_id' => $mitra->id,
            'target_per_satuan_honor' => 10,
            'total_honor' => 500000,
        ]);

        $nomData = app(NominatifExportService::class)->buildFromHonor($honor, 0.025);
        $this->assertSame(500000.0, $nomData['total_bruto']);
        $this->assertSame(12500.0, $nomData['total_pph21']);
        $this->assertSame(487500.0, $nomData['total_netto']);
        $this->assertArrayHasKey('nomor_rekening', $nomData['rows'][0]);
        $this->assertSame('', $nomData['rows'][0]['nomor_rekening']);
        $this->assertArrayNotHasKey('npwp', $nomData['rows'][0]);

        $kuitansi = app(KuitansiDocumentService::class)->buildPayload('Honor PPL', 487500, '2026-10-31');
        $this->assertStringContainsString('rupiah', $kuitansi['terbilang']);

        // Non-Randis: NON_SPPD uses ST, SPPD uses SPD
        $peg = Pegawai::create([
            'nip' => '199101012020121001',
            'nip9' => '199101001',
            'nama' => 'Budi',
            'panggilan' => 'Budi',
            'golongan' => 'III/a',
            'pangkat' => 'Penata Muda',
            'jabatan' => 'Statistisi',
            'email' => 'budi@bps.go.id',
            'unit_kerja' => 'BPS',
        ]);
        $kegNr = Kegiatan::create(['id' => 'keg-nr', 'nama' => 'Kegiatan Non Randis']);
        $stNo = NomorSurat::create(['nomor' => 123, 'tanggal_nomor' => '2026-10-01', 'tahun' => 2026, 'jenis' => 'ST']);
        $spdNo = NomorSurat::create(['nomor' => 456, 'tanggal_nomor' => '2026-10-01', 'tahun' => 2026, 'jenis' => 'SPD']);

        $pTranslok = Penugasan::create([
            'kegiatan_id' => $kegNr->id,
            'nip' => $peg->nip,
            'nip_pengaju' => $peg->nip,
            'jenis_surat_tugas' => Constants::NON_SPPD,
            'jenis_peserta' => 'PEGAWAI',
            'plh_id' => $peg->nip,
            'surat_tugas_id' => $stNo->id,
            'tgl_pengajuan_tugas' => '2026-10-01',
            'tgl_mulai_tugas' => '2026-10-05',
            'tgl_akhir_tugas' => '2026-10-05',
        ]);
        $pJln = Penugasan::create([
            'kegiatan_id' => $kegNr->id,
            'nip' => $peg->nip,
            'nip_pengaju' => $peg->nip,
            'jenis_surat_tugas' => Constants::PERJALANAN_DINAS_LUAR_KOTA,
            'jenis_peserta' => 'PEGAWAI',
            'plh_id' => $peg->nip,
            'surat_tugas_id' => $stNo->id,
            'surat_perjadin_id' => $spdNo->id,
            'tgl_pengajuan_tugas' => '2026-10-01',
            'tgl_mulai_tugas' => '2026-10-06',
            'tgl_akhir_tugas' => '2026-10-07',
        ]);

        $nrService = app(NonRandisDocumentService::class);
        $this->assertSame('Nomor Surat Tugas', $nrService->buildPayload($pTranslok)['nomor_referensi_label']);
        $this->assertStringContainsString('123', $nrService->buildPayload($pTranslok)['nomor_referensi']);
        $this->assertSame('Nomor SPD', $nrService->buildPayload($pJln)['nomor_referensi_label']);
        $this->assertStringContainsString('456', $nrService->buildPayload($pJln)['nomor_referensi']);
    }
}
