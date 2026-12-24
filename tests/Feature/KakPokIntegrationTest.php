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
}
