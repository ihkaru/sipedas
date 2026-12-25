<?php

namespace Tests\Feature;

use App\Filament\Resources\KegiatanResource;
use App\Models\AlokasiHonor;
use App\Models\BackofficePokItem;
use App\Models\BackofficePokSnapshot;
use App\Models\Honor;
use App\Models\Kegiatan;
use App\Models\KegiatanManmit;
use App\Models\Mitra;
use App\Models\NomorSurat;
use App\Models\Pegawai;
use App\Models\Penugasan;
use App\Services\Keuangan\KakDanAnalisisService;
use App\Services\Keuangan\KakPokContextService;
use App\Services\Keuangan\KuitansiDocumentService;
use App\Services\Keuangan\NominatifExportService;
use App\Services\Keuangan\NonRandisDocumentService;
use App\Services\Keuangan\PerincianDanDprService;
use App\Services\Keuangan\SkKpaHonorService;
use App\Supports\Constants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KeuanganPdfTemplatesLayoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_8_keuangan_templates_render_valid_a4_pdfs_and_official_bps_sections(): void
    {
        $ppk = Pegawai::create([
            'nip' => '199306062016021001',
            'nip9' => '199306001',
            'nama' => 'Pejabat PPK Uji',
            'panggilan' => 'PPK',
            'golongan' => 'a',
            'pangkat' => 'III',
            'jabatan' => 'PPK',
            'email' => 'ppk@example.test',
            'unit_kerja' => 'BPS Kabupaten Mempawah',
        ]);
        $kpa = Pegawai::create([
            'nip' => '196908031992111001',
            'nip9' => '196908001',
            'nama' => 'Pejabat KPA Uji',
            'panggilan' => 'KPA',
            'golongan' => 'b',
            'pangkat' => 'IV',
            'jabatan' => 'Kepala BPS Kabupaten Mempawah',
            'email' => 'kpa@example.test',
            'unit_kerja' => 'BPS Kabupaten Mempawah',
        ]);
        Pegawai::create([
            'nip' => '198801012010121001',
            'nip9' => '198801001',
            'nama' => 'Bendahara Uji',
            'panggilan' => 'Bendahara',
            'golongan' => 'b',
            'pangkat' => 'III',
            'jabatan' => 'Bendahara Pengeluaran',
            'email' => 'bendahara@example.test',
            'unit_kerja' => 'BPS Kabupaten Mempawah',
        ]);

        $snap = BackofficePokSnapshot::create([
            'tahun' => 2026,
            'as_of_date' => '2026-12-23',
            'satker_kode' => '6104',
            'satker_nama' => 'BPS Kabupaten Mempawah',
            'judul' => 'POK TA 2026',
            'payload_hash' => hash('sha256', 'layout-test'),
            'total_pagu' => 6_976_000,
            'total_sisa' => 6_976_000,
            'items_count' => 2,
            'is_latest' => true,
            'synced_at' => now(),
        ]);

        $key1 = BackofficePokItem::buildItemKey('GG 2904 BMA 006 005 A 521213 5');
        BackofficePokItem::create([
            'snapshot_id' => $snap->id,
            'item_key' => $key1,
            'kode_pok' => 'GG 2904 BMA 006 005 A 521213 5',
            'kode_program' => 'GG',
            'uraian_program' => 'PROGRAM PENYEDIAAN DAN PELAYANAN INFORMASI STATISTIK',
            'kode_kegiatan' => '2904',
            'uraian_kegiatan' => 'PENYEDIAAN DAN PENGEMBANGAN STATISTIK INDUSTRI',
            'kode_kro' => 'BMA',
            'uraian_kro' => 'Data dan Informasi Publik',
            'kode_ro' => '006',
            'uraian_ro' => 'PUBLIKASI/LAPORAN STATISTIK INDUSTRI',
            'kode_komponen' => '005',
            'uraian_komponen' => 'Dukungan Penyelenggaraan Tugas dan Fungsi Unit',
            'kode_subkomponen' => 'A',
            'kode_akun' => '521213',
            'uraian_akun' => 'Belanja Honor Output Kegiatan',
            'uraian' => 'Honor petugas pendataan lapangan IMK',
            'volume' => 122,
            'satuan' => 'DOK',
            'volume_label' => '122 DOK',
            'harga_satuan' => 53_000,
            'pagu_awal' => 6_000_000,
            'pagu' => 6_466_000,
            'realisasi' => 0,
            'sisa' => 6_466_000,
        ]);

        $key2 = BackofficePokItem::buildItemKey('GG 2904 BMA 006 005 A 524113 1');
        BackofficePokItem::create([
            'snapshot_id' => $snap->id,
            'item_key' => $key2,
            'kode_pok' => 'GG 2904 BMA 006 005 A 524113 1',
            'kode_program' => 'GG',
            'uraian_program' => 'PROGRAM PENYEDIAAN DAN PELAYANAN INFORMASI STATISTIK',
            'kode_kegiatan' => '2904',
            'uraian_kegiatan' => 'PENYEDIAAN DAN PENGEMBANGAN STATISTIK INDUSTRI',
            'kode_kro' => 'BMA',
            'uraian_kro' => 'Data dan Informasi Publik',
            'kode_ro' => '006',
            'uraian_ro' => 'PUBLIKASI/LAPORAN STATISTIK INDUSTRI',
            'kode_komponen' => '005',
            'uraian_komponen' => 'Dukungan Penyelenggaraan Tugas dan Fungsi Unit',
            'kode_subkomponen' => 'A',
            'kode_akun' => '524113',
            'uraian_akun' => 'Belanja Perjalanan Dinas Dalam Kota',
            'uraian' => 'Transport lokal pemeriksaan lapangan IMK',
            'volume' => 3,
            'satuan' => 'OK',
            'volume_label' => '3 OK',
            'harga_satuan' => 170_000,
            'pagu_awal' => 510_000,
            'pagu' => 510_000,
            'realisasi' => 0,
            'sisa' => 510_000,
        ]);

        $manmit = KegiatanManmit::create([
            'id' => 'IMK26-LAY',
            'nama' => 'Survei IMK Tahun 2026',
            'jenis_kegiatan' => 'SURVEI',
            'frekuensi_kegiatan' => 'TAHUNAN',
            'tgl_mulai_pelaksanaan' => '2026-01-01',
            'tgl_akhir_pelaksanaan' => '2026-12-31',
        ]);
        $kakSvc = app(KakDanAnalisisService::class);
        $kakSvc->ensureKakInduk($manmit, true, false, [
            'dasar_hukum' => 'Surat Deputi Bidang Statistik Produksi Nomor B-123/2026',
            'pok_item_keys' => [$key1, $key2],
        ]);

        $kegiatan = Kegiatan::create([
            'id' => 'imk26-lay-sup',
            'nama' => 'Supervisi Lapangan IMK 2026',
            'kegiatan_manmit_id' => $manmit->id,
            'pj_kegiatan_id' => $kpa->nip,
            'has_translok' => true,
            'tgl_awal_perjadin' => '2026-10-05',
            'tgl_akhir_perjadin' => '2026-10-06',
        ]);
        $stNo = NomorSurat::create(['nomor' => 101, 'tanggal_nomor' => '2026-10-01', 'tahun' => 2026, 'jenis' => 'ST']);
        $spdNo = NomorSurat::create(['nomor' => 202, 'tanggal_nomor' => '2026-10-01', 'tahun' => 2026, 'jenis' => 'SPD']);
        $penugasan = Penugasan::create([
            'kegiatan_id' => $kegiatan->id,
            'nip' => $ppk->nip,
            'nip_pengaju' => $ppk->nip,
            'jenis_surat_tugas' => Constants::PERJALANAN_DINAS_LUAR_KOTA,
            'jenis_peserta' => 'PEGAWAI',
            'plh_id' => $kpa->nip,
            'surat_tugas_id' => $stNo->id,
            'surat_perjadin_id' => $spdNo->id,
            'tgl_pengajuan_tugas' => '2026-10-01',
            'tgl_mulai_tugas' => '2026-10-05',
            'tgl_akhir_tugas' => '2026-10-06',
        ]);

        $honor = Honor::create([
            'kegiatan_manmit_id' => $manmit->id,
            'jabatan' => 'PPL',
            'jenis_honor' => 'PENDATAAN',
            'satuan_honor' => 'Dokumen',
            'harga_per_satuan' => 53_000,
            'tanggal_akhir_kegiatan' => '2026-10-31',
        ]);
        $mitra = Mitra::create([
            'id_sobat' => '6104999',
            'nama_1' => 'Mitra Uji Layout',
            'nik' => '1234567890123499',
            'email' => 'mitra@example.test',
        ]);
        AlokasiHonor::create([
            'honor_id' => $honor->id,
            'mitra_id' => $mitra->id,
            'target_per_satuan_honor' => 10,
            'total_honor' => 530_000,
        ]);

        // Verify high-res color BPS branding assets exist
        $this->assertFileExists(public_path('images/logo-bps.png'));
        $this->assertFileExists(public_path('images/logo-bps.svg'));
        $this->assertFileExists(public_path('images/logo-se2026.png'));
        $colorLogoB64 = 'data:image/png;base64,'.base64_encode((string) file_get_contents(public_path('images/logo-bps.png')));

        // Assert HTML views contain authentic BPS Mempawah elements
        $nomData = app(NominatifExportService::class)->buildFromHonor($honor, 0.0);
        $nomHtml = view('pdf.keuangan.nominatif', $nomData)->render();
        $this->assertStringContainsString('DAFTAR PENERIMAAN', $nomHtml);
        $this->assertStringContainsString('[9]', $nomHtml);
        $this->assertStringContainsString('TERBILANG:', $nomHtml);
        $this->assertStringContainsString('Nomor Rekening', $nomHtml);
        $this->assertStringNotContainsString('>NPWP<', $nomHtml);
        $this->assertStringNotContainsString('data:image/png;base64,', $nomHtml);

        $skHtml = view('pdf.keuangan.sk_kpa', app(SkKpaHonorService::class)->buildPayload($honor))->render();
        $this->assertStringContainsString($colorLogoB64, $skHtml);
        $this->assertStringContainsString('DejaVu Serif', $skHtml);
        $this->assertStringContainsString('Menimbang', $skHtml);
        $this->assertStringContainsString('Mengingat', $skHtml);
        $this->assertStringContainsString('Memperhatikan', $skHtml);
        $this->assertStringContainsString('Tembusan disampaikan kepada Yth', $skHtml);
        $this->assertStringContainsString('LAMPIRAN 1', $skHtml);

        $kakHtml = view('pdf.keuangan.kak_induk', [
            'satker' => 'BPS Kabupaten Mempawah',
            'satker_lengkap' => 'Badan Pusat Statistik Kabupaten Mempawah',
            'kabkot' => 'Kabupaten Mempawah',
            'ibukota' => 'Mempawah',
            'dipa_nomor' => 'SP DIPA-054.01.2.428403/2026',
            'dipa_tanggal' => '1 Desember 2025',
            'tanggal' => '6 Oktober 2026',
            'manmit' => $manmit->fresh(),
            'kpa' => $kpa,
            'ppk' => $ppk,
            'ketua_tim' => $ppk,
            'cover' => ['tahun' => 2026],
            'dasar_hukum_list' => ['UU Nomor 16 Tahun 1997 tentang Statistik.'],
            'tujuan_list' => ['Tersedianya data statistik.'],
            'kak' => $manmit->fresh()->kak_induk_json,
            'pok_grouped' => [],
        ])->render();
        $this->assertStringContainsString($colorLogoB64, $kakHtml);
        $this->assertStringContainsString('#0a2540', $kakHtml);
        $this->assertStringContainsString('border: 1.5px solid #111', $kakHtml);

        $kuiHtml = view('pdf.keuangan.kuitansi', app(KuitansiDocumentService::class)->buildPayload('Pembayaran Uji', 300000, '2026-10-06', 'Pelaksana Uji', 'NIP. 123', 'B-1/2026', 'B-101/2026', '2026-10-01', 'Jongkat'))->render();
        $this->assertStringContainsString($colorLogoB64, $kuiHtml);
        $this->assertStringContainsString('#0a2540', $kuiHtml);
        $this->assertStringContainsString('Lunas pada tanggal', $kuiHtml);
        $this->assertStringContainsString('Setuju dibayar', $kuiHtml);
        $this->assertStringContainsString('a.n. Kuasa Pengguna Anggaran', $kuiHtml);
        $this->assertStringContainsString('Yang menerima,', $kuiHtml);

        $nrHtml = view('pdf.keuangan.non_randis', app(NonRandisDocumentService::class)->buildPayload($penugasan))->render();
        $this->assertStringContainsString('DejaVu Serif', $nrHtml);
        $this->assertStringContainsString('<u>SURAT PERNYATAAN</u>', $nrHtml);
        $this->assertStringContainsString('Pangkat/Golongan', $nrHtml);
        $this->assertStringContainsString('Unit Kerja', $nrHtml);
        $this->assertStringContainsString('kas negara', $nrHtml);
        $this->assertStringNotContainsString('data:image/png;base64,', $nrHtml);

        $prHtml = view('pdf.keuangan.perincian_biaya', app(PerincianDanDprService::class)->buildPerincianPayload($penugasan, ['hari' => 2, 'uang_harian' => 150000, 'transport_riil' => 150000]))->render();
        $this->assertStringContainsString('text-decoration: underline', $prHtml);
        $this->assertStringContainsString('PERHITUNGAN SPD RAMPUNG', $prHtml);
        $this->assertStringContainsString('Telah dibayar sejumlah', $prHtml);
        $this->assertStringContainsString('Telah menerima uang sebesar', $prHtml);
        $this->assertStringNotContainsString('data:image/png;base64,', $prHtml);

        // Verify account-aware POK lookup picks 524113 for Translok/Perjadin instead of 521213[0]
        $pokCtx = app(KakPokContextService::class);
        $kakItems = $manmit->fresh()->kak_induk_json['pok_items'];
        $pickedTranslok = $pokCtx->findBestItemForAkun($kakItems, ['524113']);
        $this->assertSame('524113', $pickedTranslok['kode_akun'] ?? null);

        // Verify DPR without input does NOT fabricate Rp 150.000
        $emptyDprHtml = view('pdf.keuangan.dpr', [
            'satker' => 'BPS Kabupaten Mempawah',
            'ibukota' => 'Mempawah',
            'is_mitra' => false,
            'nama' => 'Pelaksana Uji',
            'identitas_label' => 'NIP',
            'identitas' => '123',
            'jabatan' => 'Statistisi',
            'nomor_spd' => '001/2026',
            'dasar_label' => 'Berdasarkan Surat Tugas (ST)',
            'tanggal_st' => '1 Oktober 2026',
            'pengeluaran' => [],
            'has_pengeluaran' => false,
            'total' => 0,
            'terbilang' => '........',
            'tanggal' => '6 Oktober 2026',
            'ppk' => $ppk,
        ])->render();
        $this->assertStringNotContainsString('150.000', $emptyDprHtml);
        $this->assertStringContainsString('Rp. ..............', $emptyDprHtml);

        // Verify SK KPA includes sk_kpa_pusat from config
        $this->assertStringContainsString('252/PA/2023', $skHtml);
        $this->assertStringContainsString('lima puluh tiga ribu rupiah', $skHtml);

        // Verify KAK Induk includes terbilang when POK total is present
        $kakWithPokHtml = view('pdf.keuangan.kak_induk', [
            'satker' => 'BPS Kabupaten Mempawah',
            'satker_lengkap' => 'Badan Pusat Statistik Kabupaten Mempawah',
            'kabkot' => 'Kabupaten Mempawah',
            'ibukota' => 'Mempawah',
            'dipa_nomor' => 'SP DIPA-054.01.2.428403/2026',
            'dipa_tanggal' => '1 Desember 2025',
            'tanggal' => '6 Oktober 2026',
            'manmit' => $manmit->fresh(),
            'kpa' => $kpa,
            'ppk' => $ppk,
            'ketua_tim' => $ppk,
            'cover' => ['tahun' => 2026],
            'dasar_hukum_list' => ['UU Nomor 16 Tahun 1997 tentang Statistik.'],
            'tujuan_list' => ['Tersedianya data statistik.'],
            'kak' => $manmit->fresh()->kak_induk_json,
            'pok_grouped' => [['komponen_header' => '005.A', 'akun_groups' => [['akun_kode' => '521213', 'akun_header' => '521213', 'has_revision' => false, 'subtotal_pagu' => 6_976_000, 'subtotal_pagu_awal' => 6_976_000, 'items' => [['uraian' => 'Uji', 'satuan_display' => 'DOK', 'volume_display' => '1', 'harga_satuan' => 6_976_000, 'pagu' => 6_976_000]]]]]],
        ])->render();
        $this->assertStringContainsString('Terbilang: Enam juta sembilan ratus tujuh puluh enam ribu rupiah', $kakWithPokHtml);

        // Verify rangkaianOptions avoids duplicate (KODE) (KODE) prefix
        KegiatanManmit::create([
            'id' => 'DUPTEST',
            'nama' => '(DUPTEST) Survei Uji Prefix',
            'jenis_kegiatan' => 'SURVEI',
            'frekuensi_kegiatan' => 'TAHUNAN',
            'tgl_mulai_pelaksanaan' => '2026-01-01',
            'tgl_akhir_pelaksanaan' => '2026-12-31',
        ]);
        $opts = KegiatanResource::rangkaianOptions();
        $this->assertSame('(DUPTEST) Survei Uji Prefix', $opts['DUPTEST'] ?? null);
        $this->assertSame('(IMK26-LAY) Survei IMK Tahun 2026', $opts['IMK26-LAY'] ?? null);

        // Verify progress-rangkaian template uses valid ST constant and visible teal checkbox
        $bladeSrc = (string) file_get_contents(resource_path('views/filament/resources/kegiatan-manmit/pages/progress-rangkaian.blade.php'));
        $this->assertStringNotContainsString('ST_BERSAMA', $bladeSrc);
        $this->assertStringContainsString('bg-teal-600', $bladeSrc);
        $this->assertStringContainsString('PERJALAN_DINAS_DALAM_KOTA', $bladeSrc);

        // Render ALL 8 PDFs and verify %PDF header + zero 00:00:00
        $pdfs = [
            'kak_induk' => $kakSvc->renderKakIndukPdf($manmit->fresh()),
            'analisis_kebutuhan' => $kakSvc->renderAnalisisKebutuhanPdf($kegiatan, 300_000),
            'nominatif' => app(NominatifExportService::class)->renderPdf($nomData),
            'kuitansi' => app(KuitansiDocumentService::class)->renderFromKegiatan($kegiatan, 300_000),
            'sk_kpa' => app(SkKpaHonorService::class)->renderPdf($honor),
            'non_randis' => app(NonRandisDocumentService::class)->renderPdf($penugasan),
            'perincian_biaya' => app(PerincianDanDprService::class)->renderPerincianPdf($penugasan, ['hari' => 2, 'uang_harian' => 150_000, 'transport_riil' => 150_000]),
            'dpr' => app(PerincianDanDprService::class)->renderDprPdf($penugasan),
        ];

        foreach ($pdfs as $name => $resp) {
            $bytes = (string) $resp->getContent();
            $this->assertStringStartsWith('%PDF', $bytes, "{$name} must be a valid PDF");
            $this->assertStringNotContainsString('00:00:00', $bytes, "{$name} must not leak raw timestamp");
        }
    }
}
