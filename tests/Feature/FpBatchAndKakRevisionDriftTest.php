<?php

namespace Tests\Feature;

use App\Models\BackofficePokItem;
use App\Models\BackofficePokSnapshot;
use App\Models\Honor;
use App\Models\Kegiatan;
use App\Models\KegiatanManmit;
use App\Models\KegiatanManmitKakRevision;
use App\Models\NomorSurat;
use App\Models\Pegawai;
use App\Models\Penugasan;
use App\Models\Sipancong\Pengajuan;
use App\Services\Keuangan\KakDanAnalisisService;
use App\Services\Keuangan\KakPokContextService;
use App\Services\Keuangan\KuitansiDocumentService;
use App\Services\Keuangan\NominatifExportService;
use App\Services\Rangkaian\RangkaianProgressService;
use App\Supports\Constants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FpBatchAndKakRevisionDriftTest extends TestCase
{
    use RefreshDatabase;

    public function test_kak_detects_pok_revision_drift_and_archives_previous_version_without_redundancy(): void
    {
        $itemKey = BackofficePokItem::buildItemKey('GG 2904 BMA 006 005 A 521213 5');

        $snap1 = BackofficePokSnapshot::create([
            'tahun' => 2026,
            'as_of_date' => '2026-01-10',
            'satker_kode' => '6104',
            'satker_nama' => 'BPS Kabupaten Mempawah',
            'judul' => 'POK Awal 2026',
            'payload_hash' => hash('sha256', 'snap-v1'),
            'total_pagu' => 6_000_000,
            'total_sisa' => 6_000_000,
            'items_count' => 1,
            'is_latest' => true,
            'synced_at' => now()->subDays(10),
        ]);
        BackofficePokItem::create([
            'snapshot_id' => $snap1->id,
            'item_key' => $itemKey,
            'kode_pok' => 'GG 2904 BMA 006 005 A 521213 5',
            'kode_program' => 'GG',
            'kode_kegiatan' => '2904',
            'kode_kro' => 'BMA',
            'kode_ro' => '006',
            'kode_komponen' => '005',
            'kode_subkomponen' => 'A',
            'kode_akun' => '521213',
            'uraian_akun' => 'Belanja Honor Output Kegiatan',
            'uraian' => 'Honor pendataan IMK',
            'volume' => 120,
            'satuan' => 'DOK',
            'volume_label' => '120 DOK',
            'harga_satuan' => 50_000,
            'pagu_awal' => 6_000_000,
            'pagu' => 6_000_000,
            'realisasi' => 0,
            'sisa' => 6_000_000,
        ]);

        $manmit = KegiatanManmit::create([
            'id' => 'IMK26-DRIFT',
            'nama' => 'Survei IMK Drift Test',
            'jenis_kegiatan' => 'SURVEI',
            'frekuensi_kegiatan' => 'TAHUNAN',
            'tgl_mulai_pelaksanaan' => '2026-01-01',
            'tgl_akhir_pelaksanaan' => '2026-12-31',
        ]);

        $kakSvc = app(KakDanAnalisisService::class);
        $pokCtx = app(KakPokContextService::class);

        $kak = $kakSvc->ensureKakInduk($manmit, true, false, [
            'pok_item_keys' => [$itemKey],
        ]);
        $this->assertSame(6_000_000.0, $kak['total_pagu']);
        $this->assertFalse($pokCtx->detectRevisionDrift($manmit->fresh())['has_drift']);
        $this->assertTrue($pokCtx->detectRevisionDrift($manmit->fresh())['sync_is_stale']);

        // Saving identical KAK must NOT create a redundant revision row
        $kakSvc->saveManualKak($manmit->fresh(), $kak);
        $this->assertSame(0, KegiatanManmitKakRevision::count());

        // Simulate Backoffice sync with revised POK snapshot v2
        $snap1->update(['is_latest' => false]);
        $snap2 = BackofficePokSnapshot::create([
            'tahun' => 2026,
            'as_of_date' => '2026-12-24',
            'satker_kode' => '6104',
            'satker_nama' => 'BPS Kabupaten Mempawah',
            'judul' => 'POK Revisi II 2026',
            'payload_hash' => hash('sha256', 'snap-v2'),
            'total_pagu' => 7_500_000,
            'total_sisa' => 7_500_000,
            'items_count' => 1,
            'is_latest' => true,
            'synced_at' => now(),
        ]);
        BackofficePokItem::create([
            'snapshot_id' => $snap2->id,
            'item_key' => $itemKey,
            'kode_pok' => 'GG 2904 BMA 006 005 A 521213 5',
            'kode_program' => 'GG',
            'kode_kegiatan' => '2904',
            'kode_kro' => 'BMA',
            'kode_ro' => '006',
            'kode_komponen' => '005',
            'kode_subkomponen' => 'A',
            'kode_akun' => '521213',
            'uraian_akun' => 'Belanja Honor Output Kegiatan',
            'uraian' => 'Honor pendataan IMK',
            'volume' => 150,
            'satuan' => 'DOK',
            'volume_label' => '150 DOK',
            'harga_satuan' => 50_000,
            'pagu_awal' => 6_000_000,
            'pagu' => 7_500_000,
            'realisasi' => 0,
            'sisa' => 7_500_000,
        ]);

        $drift = $pokCtx->detectRevisionDrift($manmit->fresh());
        $this->assertTrue($drift['has_drift']);
        $this->assertFalse($drift['sync_is_stale']);
        $this->assertSame(1, $drift['changed_count']);
        $this->assertStringContainsString('7.500.000', implode(' ', $drift['changes'][0]['fields']));

        // Refresh archives old version and clears drift
        $updated = $kakSvc->refreshPokAndArchive($manmit->fresh(), 'Revisi II DIPA');
        $this->assertSame(7_500_000.0, $updated['total_pagu']);
        $this->assertFalse($pokCtx->detectRevisionDrift($manmit->fresh())['has_drift']);
        $this->assertSame(1, KegiatanManmitKakRevision::count());

        $rev = KegiatanManmitKakRevision::firstOrFail();
        $this->assertSame(1, $rev->version_number);
        $this->assertEquals(6_000_000.0, (float) $rev->total_pagu);
        $this->assertSame($snap1->id, $rev->pok_snapshot_id);
    }

    public function test_multi_fp_batch_links_scope_nominatif_ak_and_kuitansi_precisely(): void
    {
        $manmit = KegiatanManmit::create([
            'id' => 'IMK26-BATCH',
            'nama' => 'Survei IMK Multi FP',
            'jenis_kegiatan' => 'SURVEI',
            'frekuensi_kegiatan' => 'TAHUNAN',
            'tgl_mulai_pelaksanaan' => '2026-01-01',
            'tgl_akhir_pelaksanaan' => '2026-12-31',
        ]);
        $keg = Kegiatan::create([
            'id' => 'imk26-translok-batch',
            'nama' => 'Translok Pemeriksaan IMK',
            'kegiatan_manmit_id' => $manmit->id,
            'has_translok' => true,
        ]);

        $p1 = Pegawai::create([
            'nip' => '199001012020121011',
            'nip9' => '199001011',
            'nama' => 'Pegawai Batch Satu',
            'panggilan' => 'Satu',
            'golongan' => 'a',
            'pangkat' => 'III',
            'jabatan' => 'Statistisi',
            'email' => 'satu@example.test',
            'unit_kerja' => 'BPS',
        ]);
        $p2 = Pegawai::create([
            'nip' => '199001012020121022',
            'nip9' => '199001022',
            'nama' => 'Pegawai Batch Dua',
            'panggilan' => 'Dua',
            'golongan' => 'b',
            'pangkat' => 'III',
            'jabatan' => 'Pranata Komputer',
            'email' => 'dua@example.test',
            'unit_kerja' => 'BPS',
        ]);

        $st1 = NomorSurat::create(['nomor' => 11, 'tanggal_nomor' => '2026-10-01', 'tahun' => 2026, 'jenis' => 'ST']);
        $st2 = NomorSurat::create(['nomor' => 12, 'tanggal_nomor' => '2026-10-01', 'tahun' => 2026, 'jenis' => 'ST']);

        $pen1 = Penugasan::create([
            'kegiatan_id' => $keg->id,
            'nip' => $p1->nip,
            'nip_pengaju' => $p1->nip,
            'jenis_surat_tugas' => Constants::NON_SPPD,
            'jenis_peserta' => 'PEGAWAI',
            'plh_id' => $p1->nip,
            'surat_tugas_id' => $st1->id,
            'tgl_pengajuan_tugas' => '2026-10-01',
            'tgl_mulai_tugas' => '2026-10-05',
            'tgl_akhir_tugas' => '2026-10-05',
        ]);
        $pen2 = Penugasan::create([
            'kegiatan_id' => $keg->id,
            'nip' => $p2->nip,
            'nip_pengaju' => $p2->nip,
            'jenis_surat_tugas' => Constants::NON_SPPD,
            'jenis_peserta' => 'PEGAWAI',
            'plh_id' => $p2->nip,
            'surat_tugas_id' => $st2->id,
            'tgl_pengajuan_tugas' => '2026-10-01',
            'tgl_mulai_tugas' => '2026-10-06',
            'tgl_akhir_tugas' => '2026-10-07',
        ]);

        $fp1 = Pengajuan::create([
            'nomor_pengajuan' => '801',
            'tanggal_pengajuan' => '2026-10-10',
            'nomor_form_pembayaran' => '1484',
            'nomor_detail_fa' => '921',
            'nomor_bukti_kuitansi' => 'BKT-1484/2026',
            'uraian_pengajuan' => 'Translok IMK Batch 1',
            'nominal_pengajuan' => 170_000,
            'kegiatan_manmit_id' => $manmit->id,
            'kegiatan_id' => $keg->id,
            'jenis_belanja_kode' => '2_TRANSLOK',
        ]);
        $fp1->penugasans()->sync([$pen1->id]);

        $fp2 = Pengajuan::create([
            'nomor_pengajuan' => '802',
            'tanggal_pengajuan' => '2026-10-15',
            'nomor_form_pembayaran' => '1485',
            'nomor_detail_fa' => '921',
            'uraian_pengajuan' => 'Translok IMK Batch 2',
            'nominal_pengajuan' => 340_000,
            'kegiatan_manmit_id' => $manmit->id,
            'kegiatan_id' => $keg->id,
            'jenis_belanja_kode' => '2_TRANSLOK',
        ]);
        $fp2->penugasans()->sync([$pen2->id]);

        // Nominatif per FP must include ONLY its own STs and match FP nominal
        $nomSvc = app(NominatifExportService::class);
        $nom1 = $nomSvc->buildFromPengajuan($fp1);
        $this->assertCount(1, $nom1['rows']);
        $this->assertSame('Pegawai Batch Satu', $nom1['rows'][0]['nama']);
        $this->assertSame(170_000.0, $nom1['total_netto']);

        $nom2 = $nomSvc->buildFromPengajuan($fp2);
        $this->assertCount(1, $nom2['rows']);
        $this->assertSame('Pegawai Batch Dua', $nom2['rows'][0]['nama']);
        $this->assertSame(170_000.0, $nom2['rows'][0]['tarif']);
        $this->assertSame(340_000.0, $nom2['total_netto']);

        // Per-FP AK, Kuitansi, Nominatif, and Per-ST Kuitansi all render valid %PDF
        $this->assertStringStartsWith('%PDF', (string) app(KakDanAnalisisService::class)->renderAnalisisKebutuhanFromPengajuan($fp1)->getContent());
        $this->assertStringStartsWith('%PDF', (string) $nomSvc->renderPdf($nom1)->getContent());
        $this->assertStringStartsWith('%PDF', (string) app(KuitansiDocumentService::class)->renderFromPengajuan($fp1)->getContent());
        $this->assertStringStartsWith('%PDF', (string) app(KuitansiDocumentService::class)->renderFromPenugasan($pen1, 170_000)->getContent());

        // Hub progress surfaces both FPs with exact penugasans_count
        $progress = app(RangkaianProgressService::class)->for($manmit);
        $this->assertCount(2, $progress['pengajuans_list']);
        $this->assertSame(1, $progress['pengajuans_list'][0]['penugasans_count']);
        $this->assertSame(1, $progress['pengajuans_list'][1]['penugasans_count']);
    }

    public function test_triage_profile_auto_detects_mitra_and_pelatihan_waves_in_correct_phases(): void
    {
        $manmit = KegiatanManmit::create([
            'id' => 'IMK26-TRIAGE',
            'nama' => 'Survei IMK Triage',
            'jenis_kegiatan' => 'SURVEI',
            'frekuensi_kegiatan' => 'TAHUNAN',
            'tgl_mulai_pelaksanaan' => '2026-01-01',
            'tgl_akhir_pelaksanaan' => '2026-12-31',
        ]);

        // Day-0 blank: Mitra & Pelatihan hidden by default so UI stays uncluttered
        $svc = app(RangkaianProgressService::class);
        $blank = $svc->for($manmit);
        $this->assertFalse($blank['profile']['has_mitra']);
        $this->assertFalse($blank['profile']['has_pelatihan']);
        $praTitlesBlank = array_column($blank['phases'][0]['steps'], 'title');
        $this->assertCount(2, $praTitlesBlank);

        // User toggles Pelatihan ON + Honor exists -> SPK/SK KPA appear in Fase 1, BAST in Fase 3, Pelatihan Pendataan/Pengolahan appear!
        Honor::create([
            'kegiatan_manmit_id' => $manmit->id,
            'jabatan' => 'PPL',
            'jenis_honor' => 'PENDATAAN',
            'satuan_honor' => 'Dokumen',
            'harga_per_satuan' => 50_000,
            'tanggal_akhir_kegiatan' => '2026-10-31',
        ]);
        Kegiatan::create([
            'id' => 'imk26-pel-gel1',
            'nama' => 'Pelatihan Pendataan Gel. 1',
            'kegiatan_manmit_id' => $manmit->id,
            'has_translok' => true,
        ]);

        $auto = $svc->for($manmit->fresh());
        $this->assertTrue($auto['profile']['has_mitra']);
        $this->assertTrue($auto['profile']['has_pelatihan']);
        $this->assertNotEmpty($auto['contract_links']);
        $this->assertNotEmpty($auto['bast_links']);

        $praTitles = implode(' | ', array_column($auto['phases'][0]['steps'], 'title'));
        $this->assertStringContainsString('SPK / Kontrak', $praTitles);
        $this->assertStringContainsString('Pelatihan', $praTitles);

        $pascaTitles = implode(' | ', array_column($auto['phases'][2]['steps'], 'title'));
        $this->assertStringContainsString('BAST', $pascaTitles);
    }
}
