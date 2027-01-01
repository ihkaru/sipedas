<?php

namespace Tests\Feature\Api;

use App\Models\BackofficePokItem;
use App\Models\BackofficePokSnapshot;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BackofficePokSyncApiTest extends TestCase
{
    use RefreshDatabase;

    protected string $apiKey = 'test-backoffice-pok-key';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'dokter_v.api_key' => $this->apiKey,
            'satker.kode' => '6104',
        ]);

        User::factory()->create(['email' => 'pok@bps.go.id', 'name' => 'Operator POK']);
    }

    /**
     * @return array<string, mixed>
     */
    protected function samplePayload(float $booked = 1820000, float $realisasi = 1820000, float $sisa = 0): array
    {
        return [
            'extension_version' => '2.0.0',
            'meta' => [
                'mode' => 'organisasi',
                'tahun' => 2026,
                'as_of_date' => '2026-12-23',
                'server_generated_at' => '2026-12-23 21:48:36',
                'satker_id' => '853',
                'satker_kode' => '6104',
                'satker_nama' => 'BPS KAB. PONTIANAK',
                'organisasi_kode' => '92800',
                'organisasi_nama' => 'BPS Kabupaten/Kota',
                'judul' => 'POK [92800] BPS Kabupaten/Kota TA 2026',
                'nodes_count' => 9,
            ],
            'items' => [
                [
                    'kode_program' => 'GG',
                    'uraian_program' => 'Program Penyediaan dan Pelayanan Informasi Statistik',
                    'kode_kegiatan' => '2898',
                    'uraian_kegiatan' => 'Penyediaan dan Pengembangan Statistik Neraca Pengeluaran',
                    'kode_kro' => 'BMA',
                    'uraian_kro' => 'Data dan Informasi Publik',
                    'kode_ro' => '007',
                    'uraian_ro' => 'LAPORAN NERACA PENGELUARAN',
                    'kode_komponen' => '005',
                    'uraian_komponen' => 'DUKUNGAN',
                    'kode_subkomponen' => 'A',
                    'uraian_subkomponen' => 'TANPA SUB KOMPONEN',
                    'kode_akun' => '521213',
                    'uraian_akun' => 'Belanja Honor Output Kegiatan',
                    'nomor_urut' => '1',
                    'kode_pok' => 'GG 2898 BMA 007 005 A 521213 1',
                    'uraian' => 'honor petugas pendataan lapangan SKLNP',
                    'kode_ib' => '00',
                    'volume_label' => '40 DOK',
                    'harga_satuan' => 91000,
                    'pagu_awal' => 3640000,
                    'pagu' => 3640000,
                    'self_blocking' => 0,
                    'booked' => $booked,
                    'realisasi' => $realisasi,
                    'sisa' => $sisa,
                ],
                [
                    'kode_program' => 'GG',
                    'kode_kegiatan' => '2897',
                    'kode_kro' => 'QDB',
                    'kode_ro' => '003',
                    'kode_komponen' => '052',
                    'kode_subkomponen' => 'A',
                    'kode_akun' => '524113',
                    'nomor_urut' => '1',
                    'kode_pok' => 'GG 2897 QDB 003 052 A 524113 1',
                    'uraian' => 'Transport lokal pembinaan statistik sektoral',
                    'kode_ib' => '9A',
                    'volume_label' => '9 OK',
                    'harga_satuan' => 170000,
                    'pagu_awal' => 1530000,
                    'pagu' => 1530000,
                    'self_blocking' => 0,
                    'booked' => 680000,
                    'realisasi' => 0,
                    'sisa' => 850000,
                ],
            ],
        ];
    }

    public function test_pok_endpoints_require_api_key(): void
    {
        $this->getJson('/api/v1/integrations/backoffice/pok/status')->assertStatus(401);
        $this->getJson('/api/v1/integrations/backoffice/pok/items')->assertStatus(401);
        $this->postJson('/api/v1/integrations/backoffice/pok/preview', [])->assertStatus(401);
        $this->postJson('/api/v1/integrations/backoffice/pok/sync', [])->assertStatus(401);
    }

    public function test_preview_is_dry_run_and_does_not_create_snapshot(): void
    {
        $res = $this->withHeaders(['X-API-KEY' => $this->apiKey])
            ->postJson('/api/v1/integrations/backoffice/pok/preview', $this->samplePayload());

        $res->assertStatus(200)
            ->assertJsonPath('data.mode', 'preview')
            ->assertJsonPath('data.stats.items_valid', 2)
            ->assertJsonPath('data.stats.diff.new', 2)
            ->assertJsonPath('data.stats.total_pagu', 5170000)
            ->assertJsonPath('data.stats.math_mismatch_count', 0);

        $this->assertDatabaseCount('backoffice_pok_snapshots', 0);
        $this->assertDatabaseCount('backoffice_pok_items', 0);
        $this->assertDatabaseHas('backoffice_pok_sync_runs', ['mode' => 'preview']);
    }

    public function test_sync_is_idempotent_tracks_revisions_and_supports_search(): void
    {
        // Sync 1: membuat snapshot pertama
        $r1 = $this->withHeaders(['X-API-KEY' => $this->apiKey])
            ->postJson('/api/v1/integrations/backoffice/pok/sync', $this->samplePayload());

        $r1->assertStatus(200)
            ->assertJsonPath('data.stats.snapshot_created', true)
            ->assertJsonPath('data.stats.unchanged', false)
            ->assertJsonPath('data.integrity_notes.read_only_snapshot', true)
            ->assertJsonPath('data.integrity_notes.sp_pengajuan_untouched', true);

        $snap1Id = $r1->json('data.snapshot_id');
        $this->assertDatabaseCount('backoffice_pok_snapshots', 1);
        $this->assertDatabaseCount('backoffice_pok_items', 2);
        $this->assertDatabaseHas('api_audit_logs', ['action' => 'BACKOFFICE_POK_SYNC']);

        // Pastikan volume & satuan ter-parse akurat
        $item1 = BackofficePokItem::where('kode_akun', '521213')->firstOrFail();
        $this->assertSame('40.000', (string) $item1->volume);
        $this->assertSame('DOK', $item1->satuan);
        $this->assertSame('00', $item1->kode_ib);

        // Sync 2 (identik): idempotent, tidak membuat snapshot duplikat
        $r2 = $this->withHeaders(['X-API-KEY' => $this->apiKey])
            ->postJson('/api/v1/integrations/backoffice/pok/sync', $this->samplePayload());

        $r2->assertStatus(200)
            ->assertJsonPath('data.stats.snapshot_created', false)
            ->assertJsonPath('data.stats.unchanged', true)
            ->assertJsonPath('data.snapshot_id', $snap1Id);
        $this->assertDatabaseCount('backoffice_pok_snapshots', 1);

        // Sync 3 (realisasi berubah): membuat snapshot baru & memindahkan flag is_latest
        $r3 = $this->withHeaders(['X-API-KEY' => $this->apiKey])
            ->postJson('/api/v1/integrations/backoffice/pok/sync', $this->samplePayload(0, 3640000, 0));

        $r3->assertStatus(200)
            ->assertJsonPath('data.stats.snapshot_created', true)
            ->assertJsonPath('data.stats.diff.changed', 1)
            ->assertJsonPath('data.stats.diff.unchanged', 1)
            ->assertJsonPath('data.stats.delta_totals.realisasi', 1820000)
            ->assertJsonPath('data.stats.delta_totals.booked', -1820000);

        $this->assertDatabaseCount('backoffice_pok_snapshots', 2);
        $this->assertFalse(BackofficePokSnapshot::find($snap1Id)->is_latest);
        $this->assertTrue(BackofficePokSnapshot::find($r3->json('data.snapshot_id'))->is_latest);

        // Lookup & filter items
        $this->withHeaders(['X-API-KEY' => $this->apiKey])
            ->getJson('/api/v1/integrations/backoffice/pok/items?akun=524113&kode_ib=9A&has_sisa=1')
            ->assertStatus(200)
            ->assertJsonPath('data.meta.total', 1)
            ->assertJsonPath('data.items.0.kode_pok', 'GG 2897 QDB 003 052 A 524113 1');

        // Status summary
        $this->withHeaders(['X-API-KEY' => $this->apiKey])
            ->getJson('/api/v1/integrations/backoffice/pok/status')
            ->assertStatus(200)
            ->assertJsonPath('data.counts.total_snapshots', 2)
            ->assertJsonPath('data.latest_snapshot.total_realisasi', 3640000)
            ->assertJsonPath('data.latest_snapshot.total_sisa', 850000);
    }
}
