<?php

namespace Tests\Feature;

use App\Models\BackofficePokItem;
use App\Models\BackofficePokSnapshot;
use App\Models\KegiatanManmit;
use App\Services\Keuangan\KakDanAnalisisService;
use App\Services\Keuangan\KakPokContextService;
use App\Services\Rangkaian\RangkaianProgressService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class KakPokIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private function seedSnapshotAndItems(): BackofficePokSnapshot
    {
        $snap = BackofficePokSnapshot::create([
            'tahun' => 2026,
            'as_of_date' => '2026-12-23',
            'satker_kode' => '6104',
            'satker_nama' => 'BPS Kabupaten Mempawah',
            'judul' => 'POK TA 2026',
            'payload_hash' => hash('sha256', 'snap-test'),
            'total_pagu' => 10_123_000,
            'total_sisa' => 6_466_000,
            'items_count' => 3,
            'is_latest' => true,
            'synced_at' => now(),
        ]);

        BackofficePokItem::create([
            'snapshot_id' => $snap->id,
            'item_key' => BackofficePokItem::buildItemKey('GG 2904 BMA 006 005 A 521213 5'),
            'kode_pok' => 'GG 2904 BMA 006 005 A 521213 5',
            'kode_program' => 'GG',
            'kode_kegiatan' => '2904',
            'kode_kro' => 'BMA',
            'kode_ro' => '006',
            'uraian_ro' => 'PUBLIKASI/LAPORAN STATISTIK INDUSTRI',
            'kode_komponen' => '005',
            'uraian_komponen' => 'Dukungan Penyelenggaraan Tugas dan Fungsi Unit',
            'kode_subkomponen' => 'A',
            'kode_akun' => '521213',
            'uraian_akun' => 'Belanja Honor Output Kegiatan',
            'uraian' => 'honor petugas pendataan lapangan survei imk tahunan',
            'volume' => 122,
            'satuan' => 'DOK',
            'volume_label' => '122 DOK',
            'harga_satuan' => 53000,
            'pagu' => 6466000,
            'realisasi' => 0,
            'sisa' => 6466000,
        ]);

        BackofficePokItem::create([
            'snapshot_id' => $snap->id,
            'item_key' => BackofficePokItem::buildItemKey('GG 2904 BMA 006 005 A 521213 1'),
            'kode_pok' => 'GG 2904 BMA 006 005 A 521213 1',
            'kode_akun' => '521213',
            'uraian' => 'honor petugas pendataan lapangan listing survei imk tahunan',
            'volume_label' => '0 BS',
            'harga_satuan' => 0,
            'pagu' => 0,
            'realisasi' => 0,
            'sisa' => 0,
        ]);

        BackofficePokItem::create([
            'snapshot_id' => $snap->id,
            'item_key' => BackofficePokItem::buildItemKey('GG 2904 BMA 006 005 A 524113 2'),
            'kode_pok' => 'GG 2904 BMA 006 005 A 524113 2',
            'kode_akun' => '524113',
            'uraian' => 'transport lokal supervisi survei lain',
            'volume_label' => '10 OT',
            'harga_satuan' => 170000,
            'pagu' => 1700000,
            'realisasi' => 1700000,
            'sisa' => 0,
        ]);

        return $snap;
    }

    public function test_suggests_only_nonzero_matching_pok_items_for_manmit(): void
    {
        $snap = $this->seedSnapshotAndItems();
        $manmit = KegiatanManmit::create([
            'id' => 'IMK26-UJI',
            'nama' => '(IMK26-UJI) Survei IMK 2026 Uji End-to-End',
            'jenis_kegiatan' => 'SURVEI',
            'frekuensi_kegiatan' => 'TAHUNAN',
            'tgl_mulai_pelaksanaan' => '2026-01-01',
            'tgl_akhir_pelaksanaan' => '2026-12-31',
        ]);

        $svc = app(KakPokContextService::class);
        $suggested = $svc->suggestItemKeys($manmit, $snap);

        $this->assertCount(1, $suggested);
        $this->assertSame(BackofficePokItem::buildItemKey('GG 2904 BMA 006 005 A 521213 5'), $suggested[0]);
    }

    public function test_kak_draft_injects_real_pok_context_and_keeps_deterministic_totals_and_pdf(): void
    {
        config()->set('services.ai.base_url', 'https://ai.test/v1');
        config()->set('services.ai.api_key', 'test-key');

        $capturedUserPrompt = '';
        Http::fake([
            'https://ai.test/v1/chat/completions' => function ($request) use (&$capturedUserPrompt) {
                $capturedUserPrompt = (string) ($request->data()['messages'][1]['content'] ?? '');

                return Http::response([
                    'choices' => [[
                        'message' => [
                            'content' => json_encode([
                                'latar_belakang' => 'Latar belakang spesifik IMK.',
                                'maksud_tujuan' => 'Tujuan spesifik IMK.',
                                'sasaran' => '122 dokumen IMK.',
                                'ruang_lingkup' => 'Pendataan lapangan.',
                                'keluaran' => 'Publikasi IMK 2026.',
                                'jadwal_pelaksanaan' => 'Jan–Des 2026.',
                            ]),
                        ],
                    ]],
                ], 200);
            },
        ]);

        $snap = $this->seedSnapshotAndItems();
        $manmit = KegiatanManmit::create([
            'id' => 'IMK26-UJI',
            'nama' => '(IMK26-UJI) Survei IMK 2026',
            'jenis_kegiatan' => 'SURVEI',
            'frekuensi_kegiatan' => 'TAHUNAN',
            'tgl_mulai_pelaksanaan' => '2026-01-01',
            'tgl_akhir_pelaksanaan' => '2026-12-31',
        ]);

        $key = BackofficePokItem::buildItemKey('GG 2904 BMA 006 005 A 521213 5');
        $kakSvc = app(KakDanAnalisisService::class);

        $saved = $kakSvc->ensureKakInduk($manmit, true, true, [
            'dasar_hukum' => 'Surat BPS RI Nomor B-123/2026',
            'konteks_tambahan' => 'Pendataan industri mikro di 9 kecamatan Mempawah.',
            'lokasi_kegiatan' => 'Kecamatan Mempawah Hilir',
            'tanggal_pengesahan' => '2026-12-23',
            'pok_item_keys' => [$key],
        ]);

        $this->assertTrue($saved['sumber_ai']);
        $this->assertStringContainsString('1 Januari 2026 s.d. 31 Desember 2026', $capturedUserPrompt);
        $this->assertStringNotContainsString('00:00:00', $capturedUserPrompt);
        $this->assertStringContainsString('521213', $capturedUserPrompt);
        $this->assertStringContainsString('Pendataan industri mikro di 9 kecamatan Mempawah.', $capturedUserPrompt);
        $this->assertStringContainsString('Kecamatan Mempawah Hilir', $capturedUserPrompt);
        $this->assertStringContainsString('B-123/2026', $capturedUserPrompt);
        // Prompt must NOT dump raw rupiah pagu lines so AI doesn't duplicate table G
        $this->assertStringNotContainsString('6.466.000', $capturedUserPrompt);
        $this->assertSame(6466000.0, $saved['total_pagu']);
        $this->assertSame(6466000.0, $saved['total_sisa']);
        $this->assertCount(1, $saved['pok_items']);

        // Manual edit preserves deterministic POK numbers without re-calling AI
        $edited = $kakSvc->saveManualKak($manmit->fresh(), array_merge($saved, [
            'latar_belakang' => 'Latar belakang hasil sunting Ketua Kegiatan.',
        ]));
        $this->assertSame('Latar belakang hasil sunting Ketua Kegiatan.', $edited['latar_belakang']);
        $this->assertSame(6466000.0, $edited['total_pagu']);
        Http::assertSentCount(1);

        // PDF renders cleanly with %PDF magic bytes
        $pdf = $kakSvc->renderKakIndukPdf($manmit->fresh());
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        // Hub service surfaces POK totals accurately
        $progress = app(RangkaianProgressService::class)->for($manmit->fresh());
        $this->assertSame(1, $progress['summary']['kak_pok_count']);
        $this->assertSame(6466000.0, $progress['summary']['kak_total_pagu']);
        $this->assertSame('23 Desember 2026', $progress['summary']['kak_as_of_date']);
        $this->assertSame(url('/a/sinkronisasi-data-bps'), $progress['links']['integrasi_manmit']);
        $this->assertSame($snap->id, $edited['pok_snapshot']['id']);

        // Referensi POK pada form Honor: state kosong menampilkan tautan ke KAK Induk
        $emptyManmit = KegiatanManmit::create([
            'id' => 'KOSONG26',
            'nama' => 'Kegiatan Tanpa KAK',
            'jenis_kegiatan' => 'SURVEI',
            'frekuensi_kegiatan' => 'TAHUNAN',
        ]);
        $emptyHtml = view('filament.resources.honor.partials.pok-kak-reference', [
            'manmit' => $emptyManmit,
            'pokItems' => [],
            'pokSnapshot' => null,
            'totalPagu' => 0.0,
            'totalSisa' => 0.0,
            'progressUrl' => 'https://admin-stg.dvlpid.my.id/a/kegiatan-manmit/KOSONG26/progress',
        ])->render();
        $this->assertStringContainsString('Belum ada rincian POK yang dipilih pada KAK Induk', $emptyHtml);
        $this->assertStringContainsString('KOSONG26/progress', $emptyHtml);

        // State terisi menampilkan tabel detail POK dengan highlight akun 521213 (Honor)
        $refHtml = view('filament.resources.honor.partials.pok-kak-reference', [
            'manmit' => $manmit->fresh(),
            'pokItems' => $edited['pok_items'],
            'pokSnapshot' => $edited['pok_snapshot'],
            'totalPagu' => (float) $edited['total_pagu'],
            'totalSisa' => (float) $edited['total_sisa'],
            'progressUrl' => 'https://admin-stg.dvlpid.my.id/a/kegiatan-manmit/IMK26-UJI/progress',
        ])->render();
        $this->assertStringContainsString('[521213]', $refHtml);
        $this->assertStringContainsString('Honor', $refHtml);
        $this->assertStringContainsString('122 DOK', $refHtml);
        $this->assertStringContainsString('Rp 53.000', $refHtml);
        $this->assertStringContainsString('Rp 6.466.000', $refHtml);
        $this->assertStringContainsString('23 Desember 2026', $refHtml);
    }

    public function test_suggestions_rank_by_frequency_block_status_and_multi_year_selection(): void
    {
        $snap2026 = $this->seedSnapshotAndItems();
        // Tambah item triwulanan & item terblokir penuh di 2026
        BackofficePokItem::create([
            'snapshot_id' => $snap2026->id,
            'item_key' => BackofficePokItem::buildItemKey('GG 2904 BMA 006 005 A 521213 6'),
            'kode_pok' => 'GG 2904 BMA 006 005 A 521213 6',
            'kode_akun' => '521213',
            'uraian' => 'honor petugas pendataan lapangan survei imk triwulanan',
            'volume_label' => '158 DOK',
            'harga_satuan' => 53000,
            'pagu' => 8374000,
            'sisa' => 8374000,
        ]);
        BackofficePokItem::create([
            'snapshot_id' => $snap2026->id,
            'item_key' => BackofficePokItem::buildItemKey('GG 2904 BMA 006 005 A 521213 99'),
            'kode_pok' => 'GG 2904 BMA 006 005 A 521213 99',
            'kode_akun' => '521213',
            'uraian' => 'honor petugas pendataan lapangan survei imk tahunan (cadangan)',
            'volume_label' => '10 DOK',
            'harga_satuan' => 53000,
            'pagu' => 530000,
            'self_blocking' => 530000,
            'sisa' => 0,
        ]);

        // Tambah snapshot TA 2027 untuk menguji kegiatan lintas tahun (SPKRT 2027)
        $snap2027 = BackofficePokSnapshot::create([
            'tahun' => 2027,
            'as_of_date' => '2027-01-05',
            'satker_kode' => '6104',
            'satker_nama' => 'BPS Kabupaten Mempawah',
            'judul' => 'POK TA 2027',
            'payload_hash' => hash('sha256', 'snap-2027'),
            'total_pagu' => 5_000_000,
            'total_sisa' => 5_000_000,
            'items_count' => 1,
            'is_latest' => true,
            'synced_at' => now(),
        ]);
        $key2027 = BackofficePokItem::buildItemKey('GG 2904 BMA 099 005 A 521213 1');
        BackofficePokItem::create([
            'snapshot_id' => $snap2027->id,
            'item_key' => $key2027,
            'kode_pok' => 'GG 2904 BMA 099 005 A 521213 1',
            'kode_ro' => '099',
            'kode_komponen' => '005',
            'kode_subkomponen' => 'A',
            'kode_akun' => '521213',
            'uraian' => 'honor petugas pendataan lapangan spkrt tahunan 2027',
            'volume_label' => '50 DOK',
            'harga_satuan' => 100000,
            'pagu' => 5000000,
            'sisa' => 5000000,
        ]);

        $svc = app(KakPokContextService::class);

        $imkTahunan = KegiatanManmit::create([
            'id' => 'IMK26-UJI',
            'nama' => '(IMK26-UJI) Survei IMK 2026',
            'jenis_kegiatan' => 'SURVEI',
            'frekuensi_kegiatan' => 'TAHUNAN',
            'tgl_mulai_pelaksanaan' => '2026-01-01',
            'tgl_akhir_pelaksanaan' => '2026-12-31',
        ]);

        $suggested = $svc->suggestItemKeys($imkTahunan, $snap2026);
        $this->assertSame([BackofficePokItem::buildItemKey('GG 2904 BMA 006 005 A 521213 5')], $suggested);
        $this->assertSame([2027, 2026], $svc->availableYears());

        // Kegiatan lintas tahun: SPKRT 2027 mulai Des 2026 s.d. Jun 2027
        $spkrt = KegiatanManmit::create([
            'id' => 'SPKRT27',
            'nama' => '(SPKRT27) Survei SPKRT 2027',
            'jenis_kegiatan' => 'SURVEI',
            'frekuensi_kegiatan' => 'TAHUNAN',
            'tgl_mulai_pelaksanaan' => '2026-11-01',
            'tgl_akhir_pelaksanaan' => '2027-06-30',
        ]);
        $this->assertTrue($svc->isMultiYear($spkrt));
        $this->assertSame(2026, $svc->defaultPokYear($spkrt, '2026-12-20'));
        $this->assertSame(2027, $svc->defaultPokYear($spkrt, '2027-01-10'));

        $kakSvc = app(KakDanAnalisisService::class);
        $saved2026 = $kakSvc->saveManualKak($spkrt, [
            'pok_tahun' => 2026,
            'pok_item_keys' => [BackofficePokItem::buildItemKey('GG 2904 BMA 006 005 A 521213 5')],
            'tanggal_pengesahan' => '2026-12-20',
            'latar_belakang' => 'Persiapan dan pelatihan SPKRT.',
            'maksud_tujuan' => 'Menyiapkan petugas.',
            'keluaran' => 'Petugas terlatih.',
            'sasaran' => 'Mitra.',
            'jadwal_pelaksanaan' => 'Nov-Des 2026',
        ]);
        $this->assertSame(2026, $saved2026['pok_snapshot']['tahun']);
        // Drift harus membandingkan terhadap TA 2026 yang tersimpan (bukan lompat ke 2027!)
        $drift = $svc->detectRevisionDrift($spkrt->fresh());
        $this->assertFalse($drift['has_drift']);
        $this->assertSame($snap2026->id, $drift['latest_snapshot_id']);
    }

    public function test_drift_detection_handles_self_blocking_zero_pagu_and_split_replacement(): void
    {
        $snap1 = $this->seedSnapshotAndItems();
        $key5 = BackofficePokItem::buildItemKey('GG 2904 BMA 006 005 A 521213 5');
        $key2 = BackofficePokItem::buildItemKey('GG 2904 BMA 006 005 A 524113 2');

        $manmit = KegiatanManmit::create([
            'id' => 'IMK26-DRIFT',
            'nama' => '(IMK26-DRIFT) Survei IMK 2026',
            'jenis_kegiatan' => 'SURVEI',
            'frekuensi_kegiatan' => 'TAHUNAN',
            'tgl_mulai_pelaksanaan' => '2026-01-01',
            'tgl_akhir_pelaksanaan' => '2026-12-31',
        ]);

        app(KakDanAnalisisService::class)->saveManualKak($manmit, [
            'pok_tahun' => 2026,
            'pok_item_keys' => [$key5, $key2],
            'latar_belakang' => 'Awal.',
            'maksud_tujuan' => 'Tujuan.',
            'keluaran' => 'Keluaran.',
            'sasaran' => 'Sasaran.',
            'jadwal_pelaksanaan' => '2026',
        ]);

        // Snapshot revisi baru: key5 dipecah/diganti nomor urut baru di RO.Komp.Sub.Akun sama,
        // sedangkan key2 kena self_blocking!
        $snap1->update(['is_latest' => false]);
        $snap2 = BackofficePokSnapshot::create([
            'tahun' => 2026,
            'as_of_date' => '2026-12-24',
            'satker_kode' => '6104',
            'satker_nama' => 'BPS Kabupaten Mempawah',
            'judul' => 'POK TA 2026 Rev 2',
            'payload_hash' => hash('sha256', 'snap-rev2'),
            'total_pagu' => 8_166_000,
            'total_sisa' => 1_000_000,
            'items_count' => 2,
            'is_latest' => true,
            'synced_at' => now(),
        ]);

        // key5 hilang, diganti 2 rincian pecahan pada prefix 006.005.A.521213
        BackofficePokItem::create([
            'snapshot_id' => $snap2->id,
            'item_key' => BackofficePokItem::buildItemKey('GG 2904 BMA 006 005 A 521213 5A'),
            'kode_pok' => 'GG 2904 BMA 006 005 A 521213 5A',
            'kode_ro' => '006',
            'kode_komponen' => '005',
            'kode_subkomponen' => 'A',
            'kode_akun' => '521213',
            'uraian' => 'honor pendataan imk tahunan termin 1',
            'pagu' => 3233000,
            'sisa' => 3233000,
        ]);
        // key2 tetap ada tapi diblokir Rp 700.000
        BackofficePokItem::create([
            'snapshot_id' => $snap2->id,
            'item_key' => $key2,
            'kode_pok' => 'GG 2904 BMA 006 005 A 524113 2',
            'kode_akun' => '524113',
            'uraian' => 'transport lokal supervisi survei lain',
            'volume_label' => '10 OT',
            'harga_satuan' => 170000,
            'pagu' => 1700000,
            'self_blocking' => 700000,
            'sisa' => 1000000,
        ]);

        $drift = app(KakPokContextService::class)->detectRevisionDrift($manmit->fresh());
        $this->assertTrue($drift['has_drift']);
        $this->assertSame(2, $drift['changed_count']);

        $allFieldsText = implode(' | ', array_merge(...array_column($drift['changes'], 'fields')));
        $this->assertStringContainsString('pengganti/pecahan/gabungan', $allFieldsText);
        $this->assertStringContainsString('blokir/self-blocking bertambah', $allFieldsText);
    }

    public function test_wib_timezone_eliminates_utc_dec31_false_positives_in_multi_year_detection(): void
    {
        $svc = app(KakPokContextService::class);

        // Artefak UTC: 2025-12-31 17:00:00 UTC = 2026-01-01 00:00:00 WIB (bukan lintas tahun!)
        $hdJan = KegiatanManmit::create([
            'id' => 'HD26-JANUARI-test',
            'nama' => '(HD26) HD 2026 Januari',
            'jenis_kegiatan' => 'SURVEI',
            'frekuensi_kegiatan' => 'BULANAN',
            'tgl_mulai_pelaksanaan' => '2025-12-31 17:00:00',
            'tgl_akhir_pelaksanaan' => '2026-01-17 17:00:00',
        ]);
        $this->assertFalse($svc->isMultiYear($hdJan));
        $this->assertSame(2026, $svc->yearFromManmit($hdJan));

        // Tanggal legacy terbalik tidak boleh dianggap lintas tahun
        $reversed = KegiatanManmit::create([
            'id' => 'VHTS24-REV',
            'nama' => 'VHTS 2024',
            'jenis_kegiatan' => 'SURVEI',
            'frekuensi_kegiatan' => 'BULANAN',
            'tgl_mulai_pelaksanaan' => '2025-11-30 10:00:00',
            'tgl_akhir_pelaksanaan' => '2024-12-11 10:00:00',
        ]);
        $this->assertFalse($svc->isMultiYear($reversed));

        // Lintas tahun nyata (24 Des 2026 -> 15 Jan 2027 WIB)
        $spunp = KegiatanManmit::create([
            'id' => 'SPUNP26-TW-TW4',
            'nama' => '(SPUNP26-TW) Survei Pola Usaha Non Pertanian TW 4',
            'jenis_kegiatan' => 'SURVEI',
            'frekuensi_kegiatan' => 'TRIWULANAN',
            'tgl_mulai_pelaksanaan' => '2026-12-23 17:00:00',
            'tgl_akhir_pelaksanaan' => '2027-01-14 17:00:00',
        ]);
        $this->assertTrue($svc->isMultiYear($spunp));
        $range = $svc->multiYearRange($spunp);
        $this->assertSame(2026, $range['start_year']);
        $this->assertSame(2027, $range['end_year']);
        $this->assertSame('2026-12-24', $range['start_date']);
        $this->assertSame('2027-01-15', $range['end_date']);

        $progress = app(RangkaianProgressService::class)->for($spunp);
        $this->assertTrue($progress['multi_year']['is_multi_year']);
        $this->assertSame('SPUNP26-TW-TW4-TA2027', $progress['multi_year']['continuation_id']);
        $this->assertFalse($progress['multi_year']['continuation_exists']);
    }

    public function test_target_keluaran_is_deterministic_from_output_pok_not_input_ok_or_ojp(): void
    {
        $svc = app(KakPokContextService::class);
        $manmit = KegiatanManmit::create([
            'id' => 'IMK26-OUT',
            'nama' => '(IMK26-OUT) Survei IMK 2026',
            'jenis_kegiatan' => 'SURVEI',
            'frekuensi_kegiatan' => 'TAHUNAN',
            'tgl_mulai_pelaksanaan' => '2026-01-01',
            'tgl_akhir_pelaksanaan' => '2026-12-31',
        ]);

        // Kasus 1: Campuran translok (524113 OK), pelatihan (521213 OJP), rapat evaluasi (521211), cetak (521811 LMBR), dan pendataan (521213 DOK)
        // Harus merangkum semua output tahapan nyata tanpa memasukkan input biaya OK/OJP/LMBR
        $mixed = [
            ['kode_akun' => '524113', 'uraian_ro' => 'PUBLIKASI/LAPORAN STATISTIK INDUSTRI', 'uraian' => 'transport pemeriksaan IMK', 'volume_label' => '17 O-K'],
            ['kode_akun' => '521213', 'uraian_ro' => 'PUBLIKASI/LAPORAN STATISTIK INDUSTRI', 'uraian' => 'honor pengajar pelatihan IMK', 'volume_label' => '18 OJP'],
            ['kode_akun' => '521213', 'uraian_ro' => 'PUBLIKASI/LAPORAN STATISTIK INDUSTRI', 'uraian' => 'honor petugas pendataan lapangan survei imk tahunan', 'volume_label' => '122 DOK'],
            ['kode_akun' => '521811', 'uraian_ro' => 'PUBLIKASI/LAPORAN STATISTIK INDUSTRI', 'uraian' => 'pencetakan buku pedoman', 'volume_label' => '1100 LMBR'],
            ['kode_akun' => '521211', 'uraian_ro' => 'PUBLIKASI/LAPORAN STATISTIK INDUSTRI', 'uraian' => 'biaya konsumsi rapat evaluasi survei imk tahunan', 'volume_label' => '20 O-K'],
        ];
        $this->assertSame(
            '122 Dokumen Pendataan, 1 Kegiatan Pelatihan Petugas, 1 Laporan Rapat Evaluasi (Survei IMK 2026)',
            $svc->deriveTargetKeluaran($manmit, $mixed)
        );

        // Kasus 1b: 1 output statistik murni tanpa pelatihan/evaluasi -> ringkas
        $singleOutput = [
            ['kode_akun' => '524113', 'uraian_ro' => 'PUBLIKASI/LAPORAN STATISTIK INDUSTRI', 'uraian' => 'transport pemeriksaan IMK', 'volume_label' => '17 O-K'],
            ['kode_akun' => '521213', 'uraian_ro' => 'PUBLIKASI/LAPORAN STATISTIK INDUSTRI', 'uraian' => 'honor petugas pendataan lapangan survei imk tahunan', 'volume_label' => '122 DOK'],
        ];
        $this->assertSame('122 Dokumen Survei IMK 2026', $svc->deriveTargetKeluaran($manmit, $singleOutput));

        // Kasus 1c: 3 tahap output statistik (listing + pendataan + pengolahan) -> tidak terpotong di 2 item
        $threeStages = [
            ['kode_akun' => '521213', 'uraian_ro' => 'RO', 'uraian' => 'honor listing IMK', 'volume_label' => '19 BS'],
            ['kode_akun' => '521213', 'uraian_ro' => 'RO', 'uraian' => 'honor pendataan IMK', 'volume_label' => '122 DOK'],
            ['kode_akun' => '521213', 'uraian_ro' => 'RO', 'uraian' => 'honor pengolahan IMK', 'volume_label' => '122 DOK'],
        ];
        $this->assertSame(
            '19 Blok Sensus Listing, 122 Dokumen Pendataan, 122 Dokumen Pengolahan (Survei IMK 2026)',
            $svc->deriveTargetKeluaran($manmit, $threeStages)
        );

        // Kasus 2: Hanya ada translok (tidak ada 521213 output) -> pakai RO, bukan "17 O-K"
        $onlyTranslok = [
            ['kode_akun' => '524113', 'uraian_ro' => 'PUBLIKASI/LAPORAN STATISTIK INDUSTRI', 'uraian' => 'transport pemeriksaan IMK', 'volume_label' => '17 O-K'],
        ];
        $this->assertSame('1 Publikasi/Laporan Statistik Industri', $svc->deriveTargetKeluaran($manmit, $onlyTranslok));

        // Prompt context harus memuat uraian rincian + target deterministik, bukan sekadar "122 DOK, 17 O-K"
        $ctx = $svc->buildPromptContext($manmit, '', [
            'pok_hierarchy' => [['kode' => 'GG.2904.BMA.006', 'label' => 'PUBLIKASI/LAPORAN STATISTIK INDUSTRI']],
            'pok_items' => $mixed,
        ]);
        $this->assertStringContainsString('122 Dokumen Pendataan, 1 Kegiatan Pelatihan Petugas, 1 Laporan Rapat Evaluasi (Survei IMK 2026)', $ctx);
        $this->assertStringContainsString('honor pengajar pelatihan IMK', $ctx);
        $this->assertStringContainsString('transport pemeriksaan IMK', $ctx);
    }
}
