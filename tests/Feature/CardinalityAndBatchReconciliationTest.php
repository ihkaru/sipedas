<?php

namespace Tests\Feature;

use App\Models\AlokasiHonor;
use App\Models\Honor;
use App\Models\KegiatanManmit;
use App\Models\Mitra;
use App\Models\Pegawai;
use App\Models\Sipancong\Pengajuan;
use App\Services\Keuangan\KuitansiDocumentService;
use App\Services\Keuangan\NominatifExportService;
use App\Services\Keuangan\SkKpaHonorService;
use App\Services\Rangkaian\RangkaianProgressService;
use App\Services\Surat\AgendaSuratService;
use App\Supports\Constants;
use App\Supports\PembayaranConstants;
use Database\Seeders\AturanJenisBelanjaSeeder;
use Database\Seeders\PembayaranSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CardinalityAndBatchReconciliationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PembayaranSeeder::class);
        $this->seed(AturanJenisBelanjaSeeder::class);
    }

    public function test_split_payment_honor_batch_tracks_partial_disbursement_and_reconciliation_delta(): void
    {
        Pegawai::create([
            'nip' => '199306062016021001',
            'nip9' => '199306001',
            'nama' => 'PPK Uji',
            'panggilan' => 'PPK',
            'golongan' => 'a',
            'pangkat' => 'III',
            'jabatan' => 'PPK',
            'email' => 'ppk@example.test',
            'unit_kerja' => 'BPS Kabupaten Mempawah',
        ]);

        $manmit = KegiatanManmit::create([
            'id' => 'KSA26-SPLIT',
            'nama' => 'Survei KSA 2026 Split Test',
            'jenis_kegiatan' => 'SURVEI',
            'frekuensi_kegiatan' => 'BULANAN',
        ]);
        $honor = Honor::create([
            'kegiatan_manmit_id' => $manmit->id,
            'jabatan' => 'PPL',
            'jenis_honor' => 'PENDATAAN',
            'satuan_honor' => 'Dokumen',
            'harga_per_satuan' => 100_000,
            'tanggal_akhir_kegiatan' => '2026-12-20',
        ]);

        $m1 = Mitra::create(['id_sobat' => '6104101', 'nama_1' => 'Mitra Satu', 'nik' => '1234567890120001', 'email' => 'm1@example.test']);
        $m2 = Mitra::create(['id_sobat' => '6104102', 'nama_1' => 'Mitra Dua', 'nik' => '1234567890120002', 'email' => 'm2@example.test']);
        $m3 = Mitra::create(['id_sobat' => '6104103', 'nama_1' => 'Mitra Tiga', 'nik' => '1234567890120003', 'email' => 'm3@example.test']);

        $ah1 = AlokasiHonor::create(['honor_id' => $honor->id, 'mitra_id' => $m1->id, 'target_per_satuan_honor' => 2, 'total_honor' => 200_000]);
        $ah2 = AlokasiHonor::create(['honor_id' => $honor->id, 'mitra_id' => $m2->id, 'target_per_satuan_honor' => 3, 'total_honor' => 300_000]);
        AlokasiHonor::create(['honor_id' => $honor->id, 'mitra_id' => $m3->id, 'target_per_satuan_honor' => 5, 'total_honor' => 500_000]);

        // FP Termin 1 hanya membayar 2 mitra pertama (500rb dari total 1jt)
        $fp1 = Pengajuan::create([
            'nomor_pengajuan' => '101',
            'nomor_form_pembayaran' => 'FP-001',
            'uraian_pengajuan' => 'Honor PPL KSA Termin 1',
            'tanggal_pengajuan' => '2026-12-22',
            'nominal_pengajuan' => 500_000,
            'kegiatan_manmit_id' => $manmit->id,
            'jenis_belanja_kode' => '1A_HONOR_PENDATAAN',
            'posisi_dokumen_id' => PembayaranConstants::POSISI_PPSPM,
        ]);
        $fp1->alokasiHonors()->sync([$ah1->id, $ah2->id]);

        $progress = app(RangkaianProgressService::class)->for($manmit);
        $honorRow = $progress['honors'][0];
        $this->assertSame('partial', $honorRow['disbursement_status']);
        $this->assertSame(2, $honorRow['disbursed_mitra_count']);
        $this->assertEquals(500_000.0, $honorRow['disbursed_nominal']);
        $this->assertEquals(500_000.0, $honorRow['remaining_nominal']);

        $fpRow = $progress['pengajuans_list'][0];
        $this->assertSame(2, $fpRow['alokasi_honors_count']);
        $this->assertSame('honor', $fpRow['batch_type']);
        $this->assertEquals(0.0, $fpRow['reconciliation_delta']);

        // Nominatif per FP hanya memuat Mitra Satu & Mitra Dua (bukan Mitra Tiga!)
        $nomData = app(NominatifExportService::class)->buildFromPengajuan($fp1);
        $this->assertCount(2, $nomData['rows']);
        $this->assertEquals(500_000.0, $nomData['total_netto']);
        $this->assertSame(['Mitra Satu', 'Mitra Dua'], array_column($nomData['rows'], 'nama'));

        // Kuitansi per FP tetap render PDF valid
        $kuiPdf = app(KuitansiDocumentService::class)->renderFromPengajuan($fp1);
        $this->assertStringStartsWith('%PDF', (string) $kuiPdf->getContent());
    }

    public function test_sk_kpa_amendment_chain_links_parent_and_renders_perubahan_heading(): void
    {
        $manmit = KegiatanManmit::create([
            'id' => 'SK-CHAIN',
            'nama' => 'Survei SK Chain 2026',
            'jenis_kegiatan' => 'SURVEI',
            'frekuensi_kegiatan' => 'TAHUNAN',
        ]);
        $honor = Honor::create([
            'kegiatan_manmit_id' => $manmit->id,
            'jabatan' => 'PPL',
            'jenis_honor' => 'PENDATAAN',
            'satuan_honor' => 'Dokumen',
            'harga_per_satuan' => 50_000,
            'tanggal_akhir_kegiatan' => '2026-12-20',
        ]);

        $svc = app(AgendaSuratService::class);
        $skInduk = $svc->allocate([
            'mode' => 'auto',
            'jenis' => Constants::JENIS_NOMOR_SK_KPA,
            'tanggal_nomor' => '2026-12-20',
            'perihal' => 'Penetapan Petugas PPL',
            'kegiatan_manmit_id' => $manmit->id,
            'honor_id' => $honor->id,
            'alasan_tanggal_mundur' => 'Terlewat / disusun pasca-kegiatan (TTD basah)',
        ]);
        $this->assertSame(0, (int) $skInduk->perubahan_ke);

        $skPerubahan = $svc->allocate([
            'mode' => 'auto',
            'jenis' => Constants::JENIS_NOMOR_SK_KPA,
            'tanggal_nomor' => '2026-12-24',
            'perihal' => 'Perubahan Penetapan Petugas PPL',
            'kegiatan_manmit_id' => $manmit->id,
            'honor_id' => $honor->id,
            'parent_nomor_surat_id' => $skInduk->id,
            'alasan_tanggal_mundur' => 'Perubahan / revisi dokumen sebelumnya',
        ]);
        $this->assertSame(1, (int) $skPerubahan->perubahan_ke);
        $this->assertSame($skInduk->id, $skPerubahan->parent_nomor_surat_id);

        $payload = app(SkKpaHonorService::class)->buildPayload($honor);
        $this->assertSame($skPerubahan->display_nomor, $payload['nomor_sk']);
        $this->assertTrue($payload['is_perubahan']);
        $this->assertSame($skInduk->display_nomor, $payload['parent_sk']['nomor']);

        $html = view('pdf.keuangan.sk_kpa', $payload)->render();
        $this->assertStringContainsString('PERUBAHAN KESATU ATAS KEPUTUSAN KUASA PENGGUNA ANGGARAN', $html);
        $this->assertStringContainsString($skInduk->display_nomor, $html);

        $progress = app(RangkaianProgressService::class)->for($manmit);
        $this->assertSame(1, $progress['honors'][0]['sk_kpa_perubahan_ke']);
        $this->assertSame($skInduk->display_nomor, $progress['honors'][0]['sk_kpa_parent_nomor']);
    }

    public function test_monthly_manmit_inherits_parent_kak_induk_without_duplication(): void
    {
        $parent = KegiatanManmit::create([
            'id' => 'KSA-2026',
            'nama' => 'Survei KSA Tahun 2026',
            'jenis_kegiatan' => 'SURVEI',
            'frekuensi_kegiatan' => 'TAHUNAN',
            'kak_induk_json' => [
                'latar_belakang' => 'KAK Induk Tahunan KSA 2026.',
                'maksud_tujuan' => 'Mendata luas panen padi.',
                'keluaran' => '12 Laporan Bulanan',
                'sasaran' => 'Mitra Statistik.',
                'ruang_lingkup' => '',
                'jadwal_pelaksanaan' => 'Januari s.d. Desember 2026',
                'total_pagu' => 10_000_000,
                'total_sisa' => 8_000_000,
                'pok_items' => [],
            ],
        ]);
        $child = KegiatanManmit::create([
            'id' => 'KSA-2026-JAN',
            'parent_manmit_id' => $parent->id,
            'nama' => 'Survei KSA Januari 2026',
            'jenis_kegiatan' => 'SURVEI',
            'frekuensi_kegiatan' => 'BULANAN',
        ]);

        $this->assertSame($parent->id, $child->resolveEffectiveKakManmit()->id);
        $progress = app(RangkaianProgressService::class)->for($child);
        $this->assertTrue($progress['has_kak_induk']);
        $this->assertSame('inherited', $progress['kak_source']);
        $this->assertSame($parent->id, $progress['parent_manmit']['id']);
        $this->assertSame(1, $progress['summary']['stages_done']);
    }
}
