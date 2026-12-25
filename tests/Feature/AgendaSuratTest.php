<?php

namespace Tests\Feature;

use App\Filament\Resources\KegiatanManmitResource\Pages\ProgressRangkaian;
use App\Models\Honor;
use App\Models\KegiatanManmit;
use App\Models\KlasifikasiSurat;
use App\Models\NomorSurat;
use App\Services\AI\AiJsonClient;
use App\Services\Keuangan\NominatifExportService;
use App\Services\Keuangan\SkKpaHonorService;
use App\Services\Surat\AgendaSuratService;
use App\Services\Surat\AgendaSuratSheetSyncService;
use App\Services\Surat\KlasifikasiSuratAdvisorService;
use App\Supports\Constants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use Mockery;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class AgendaSuratTest extends TestCase
{
    use RefreshDatabase;

    public function test_auto_numbering_and_sisipan_on_earlier_date(): void
    {
        $service = app(AgendaSuratService::class);
        $today = now()->toDateString();
        $earlier = now()->subDays(5)->toDateString();

        $first = $service->allocate([
            'mode' => 'auto',
            'jenis' => Constants::JENIS_NOMOR_SURAT_KELUAR,
            'tanggal_nomor' => $today,
            'kode_unit' => '61043',
            'kode_klasifikasi' => 'VS.220',
            'perihal' => 'Undangan Pelatihan IMK',
        ]);

        $this->assertSame(1, $first->nomor);
        $this->assertNull($first->sub_nomor);
        $this->assertStringContainsString('B-001/61043/VS.220/', $first->display_nomor);

        $sisipan = $service->allocate([
            'mode' => 'auto',
            'jenis' => Constants::JENIS_NOMOR_SURAT_KELUAR,
            'tanggal_nomor' => $earlier,
            'kode_unit' => '61043',
            'kode_klasifikasi' => 'VS.220',
            'perihal' => 'Surat susulan arsip basah',
            'alasan_tanggal_mundur' => 'Penyelarasan register TTD basah pra-migrasi',
        ]);

        $this->assertSame(1, $sisipan->nomor);
        $this->assertSame(1, $sisipan->sub_nomor);
        $this->assertStringContainsString('B-001.1/61043/VS.220/', $sisipan->display_nomor);

        $detail = $service->previewDetail([
            'mode' => 'auto',
            'jenis' => Constants::JENIS_NOMOR_SURAT_KELUAR,
            'tanggal_nomor' => $earlier,
            'kode_unit' => '61043',
            'kode_klasifikasi' => 'VS.220',
        ]);
        $this->assertTrue($detail['is_sisipan']);
        $this->assertSame($first->display_nomor, $detail['anchor_nomor']);
        $this->assertNotNull($detail['anchor_tanggal']);
    }

    public function test_backdate_with_tte_is_blocked_and_non_tte_requires_reason(): void
    {
        $service = app(AgendaSuratService::class);
        $yesterday = now()->subDay()->toDateString();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('TTE BSrE');
        $service->allocate([
            'mode' => 'auto',
            'jenis' => Constants::JENIS_NOMOR_SK_KPA,
            'tanggal_nomor' => $yesterday,
            'uses_tte' => true,
            'perihal' => 'SK KPA IMK',
        ]);
    }

    public function test_backdate_without_tte_requires_audit_reason(): void
    {
        $service = app(AgendaSuratService::class);
        $yesterday = now()->subDay()->toDateString();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Alasan tanggal mundur');
        $service->allocate([
            'mode' => 'auto',
            'jenis' => Constants::JENIS_NOMOR_SK_KPA,
            'tanggal_nomor' => $yesterday,
            'uses_tte' => false,
            'perihal' => 'SK KPA IMK',
        ]);
    }

    public function test_reserve_claim_cancel_and_manual_duplicate_guard(): void
    {
        $service = app(AgendaSuratService::class);
        $today = now()->toDateString();

        $reserved = $service->allocate([
            'mode' => 'reserve',
            'jenis' => Constants::JENIS_NOMOR_SK_KPA,
            'tanggal_nomor' => $today,
            'perihal' => 'Slot cadangan SK Tim',
        ]);
        $this->assertSame(Constants::STATUS_NOMOR_SURAT_RESERVED, $reserved->status);
        $this->assertCount(1, $service->availableReservedSlots(Constants::JENIS_NOMOR_SK_KPA, now()->year));

        $claimed = $service->allocate([
            'mode' => 'claim_reserved',
            'reserved_id' => $reserved->id,
            'jenis' => Constants::JENIS_NOMOR_SK_KPA,
            'tanggal_nomor' => $today,
            'perihal' => 'SK KPA Petugas IMK',
        ]);
        $this->assertSame(Constants::STATUS_NOMOR_SURAT_TERPAKAI, $claimed->status);
        $this->assertSame('SK KPA Petugas IMK', $claimed->perihal);

        try {
            $service->allocate([
                'mode' => 'manual',
                'jenis' => Constants::JENIS_NOMOR_SK_KPA,
                'tanggal_nomor' => $today,
                'nomor' => 1,
                'perihal' => 'Duplikat',
            ]);
            $this->fail('Seharusnya menolak nomor duplikat');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('sudah tercatat', $e->getMessage());
        }

        $cancelled = $service->cancelSlot($claimed, 'Diganti SK perubahan');
        $this->assertSame(Constants::STATUS_NOMOR_SURAT_BATAL, $cancelled->status);
        $this->assertDatabaseHas('nomor_surats', ['id' => $claimed->id, 'status' => 'BATAL']);
    }

    public function test_ai_klasifikasi_advisor_constrained_enum_and_fallback(): void
    {
        KlasifikasiSurat::create(['kode' => 'VS.220', 'kelompok' => 'VS', 'uraian' => 'Pelatihan Petugas Survei']);
        KlasifikasiSurat::create(['kode' => 'HM.310', 'kelompok' => 'HM', 'uraian' => 'Permintaan Data dan Publikasi']);

        $mockClient = Mockery::mock(AiJsonClient::class);
        $mockClient->shouldReceive('requestJson')
            ->once()
            ->andReturnUsing(function (array $messages, string $label, $pref, $temp, $timeout, $schema, callable $validator): array {
                return $validator([
                    'kode_klasifikasi' => 'VS.220',
                    'kode_unit' => '61043',
                    'jenis' => Constants::JENIS_NOMOR_SURAT_KELUAR,
                    'sifat' => 'B',
                    'rationale' => 'Pelatihan petugas survei produksi.',
                ]);
            });

        $advisor = new KlasifikasiSuratAdvisorService($mockClient);
        $rec = $advisor->recommend('Undangan Pelatihan Petugas Survei IMK', 'Produksi', null, true);

        $this->assertSame('ai', $rec['source']);
        $this->assertSame('VS.220', $rec['kode_klasifikasi']);
        $this->assertSame('61043', $rec['kode_unit']);

        $fallback = $advisor->recommend('Permintaan data PDRB', 'Neraca', null, false, 'Dinas Penanaman Modal');
        $this->assertSame('deterministic', $fallback['source']);
        $this->assertSame('HM.310', $fallback['kode_klasifikasi']);
        $this->assertSame('61045', $fallback['kode_unit']);

        $tujuanFallback = $advisor->recommend('Surat Pesanan ATK', 'Umum', null, false, 'Rekanan Penyedia INAPROC');
        $this->assertSame(Constants::JENIS_NOMOR_SURAT_PESANAN, $tujuanFallback['jenis']);
        $this->assertSame('61041', $tujuanFallback['kode_unit']);

        // Regression test: Penetapan Petugas + KPA MUST map to SK KPA (NOT Surat Keluar / VS.220)
        $skKpaFallback = $advisor->recommend('Penetapan Petugas PPL (PENDATAAN) (IMK26-UJI) Survei IMK 2026 Uji End-to-End', 'KPA', null, false);
        $this->assertSame(Constants::JENIS_NOMOR_SK_KPA, $skKpaFallback['jenis']);

        // Regression test: strict validator MUST reject partial AI JSON omitting jenis & rationale
        $partialMock = Mockery::mock(AiJsonClient::class);
        $partialMock->shouldReceive('requestJson')
            ->once()
            ->andReturnUsing(function (array $messages, string $label, $pref, $temp, $timeout, $schema, callable $validator): array {
                return $validator([
                    'kode_klasifikasi' => 'VS.220',
                    'kode_unit' => '61041',
                ]);
            });
        $partialAdvisor = new KlasifikasiSuratAdvisorService($partialMock);
        $partialRec = $partialAdvisor->recommend('Undangan Pelatihan Survei IMK', 'Distribusi', null, true, 'Petugas');
        $this->assertSame('deterministic', $partialRec['source']);
        $this->assertSame(Constants::JENIS_NOMOR_SURAT_KELUAR, $partialRec['jenis']);
        $this->assertSame('61044', $partialRec['kode_unit']);

        // Regression test: hallucinated klasifikasi code outside DB enum MUST be rejected
        $hallucMock = Mockery::mock(AiJsonClient::class);
        $hallucMock->shouldReceive('requestJson')
            ->once()
            ->andReturnUsing(function (array $messages, string $label, $pref, $temp, $timeout, $schema, callable $validator): array {
                return $validator([
                    'kode_klasifikasi' => 'ZZ.999',
                    'kode_unit' => '61044',
                    'jenis' => Constants::JENIS_NOMOR_SURAT_KELUAR,
                    'sifat' => 'B',
                    'rationale' => 'Kode halusinasi',
                ]);
            });
        $hallucAdvisor = new KlasifikasiSuratAdvisorService($hallucMock);
        $hallucRec = $hallucAdvisor->recommend('Undangan Pelatihan Survei IMK', 'Distribusi', null, true, 'Petugas');
        $this->assertSame('deterministic', $hallucRec['source']);
        $this->assertSame('VS.220', $hallucRec['kode_klasifikasi']);
    }

    public function test_gsheet_sync_is_idempotent_and_flags_anomalies(): void
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'agenda_test_').'.xlsx';
        $wb = new Spreadsheet;

        $klas = $wb->getActiveSheet();
        $klas->setTitle('Klasifikasi');
        $klas->fromArray([
            ['KODE', 'KLASIFIKASI'],
            ['SS 190', 'Koordinasi Sensus'],
            ['VS.220', 'Pelatihan Survei'],
        ]);

        $sk = $wb->createSheet();
        $sk->setTitle('Surat Keluar 2026');
        $sk->fromArray([
            ['No.', 'Tanggal Surat', 'Nomor Surat', 'Perihal', 'Tujuan', 'Pembuat', 'File'],
            [1, '2026-01-05', 'B-1/61041/SS.190/2026', 'Koordinasi SE2026', 'BPS Prov', 'Umum', ''],
            [2, '4 Febuari', 'B-1.1/61043/VS.220/2025', 'Undangan Pelatihan', 'Mitra', 'Produksi', ''],
            [3, '', 'B-2/61041/HM.310/2026', '', '', 'Umum', ''],
        ]);

        $skKpa = $wb->createSheet();
        $skKpa->setTitle('SK_KPA_2026');
        $skKpa->fromArray([
            ['No', 'Tanggal Surat', 'Nomor Surat', 'Perihal / keterangan', 'Link Dokumen', 'Status'],
            [1, '2026-01-02', '001.1/KPA/2026', 'SK Perubahan Tim', '', 'Perubahan'],
        ]);

        (new Xlsx($wb))->save($tmpPath);

        try {
            $sync = app(AgendaSuratSheetSyncService::class);
            $stats1 = $sync->syncFromFile($tmpPath, 2026, false);
            $this->assertSame(2, $stats1['klasifikasi_upserted']);
            $this->assertSame(4, $stats1['imported']);
            $this->assertGreaterThanOrEqual(2, $stats1['anomalies_count']);

            // Idempotent re-run
            $stats2 = $sync->syncFromFile($tmpPath, 2026, false);
            $this->assertSame(0, $stats2['imported']);
            $this->assertSame(4, $stats2['updated']);

            $this->assertDatabaseHas('klasifikasi_surats', ['kode' => 'SS.190']);
            $this->assertDatabaseHas('nomor_surats', [
                'nomor' => 2,
                'status' => Constants::STATUS_NOMOR_SURAT_RESERVED,
                'sumber' => 'GSHEET',
            ]);
            $this->assertDatabaseHas('nomor_surats', [
                'jenis' => Constants::JENIS_NOMOR_SK_KPA,
                'sub_nomor' => 1,
                'status' => Constants::STATUS_NOMOR_SURAT_PERUBAHAN,
            ]);
        } finally {
            @unlink($tmpPath);
        }
    }

    public function test_sk_kpa_honor_service_uses_registered_nomor_surat(): void
    {
        $manmit = KegiatanManmit::create([
            'id' => 'IMK26-SK-TEST',
            'nama' => 'Survei IMK Uji SK KPA',
            'tgl_mulai_pelaksanaan' => '2026-01-01',
            'tgl_akhir_pelaksanaan' => '2026-12-31',
        ]);
        $honor = Honor::create([
            'id' => 'HNR-SK-TEST',
            'kegiatan_manmit_id' => $manmit->id,
            'jabatan' => 'PPL',
            'jenis_honor' => 'PENDATAAN',
            'harga_per_satuan' => 53000,
            'satuan_honor' => 'DOK',
            'tanggal_akhir_kegiatan' => '2026-06-30',
        ]);

        NomorSurat::create([
            'nomor' => 17,
            'sub_nomor' => 1,
            'tanggal_nomor' => Carbon::parse('2026-06-02'),
            'tahun' => 2026,
            'jenis' => Constants::JENIS_NOMOR_SK_KPA,
            'nomor_formatted' => '017.1/KPA/2026',
            'status' => Constants::STATUS_NOMOR_SURAT_TERPAKAI,
            'honor_id' => $honor->id,
            'kegiatan_manmit_id' => $manmit->id,
        ]);

        $payload = app(SkKpaHonorService::class)->buildPayload($honor);
        $this->assertSame('017.1/KPA/2026', $payload['nomor_sk']);
        $this->assertStringContainsString('Juni 2026', $payload['tanggal']);

        // Daftar Nominatif Honor otomatis menarik dasar SK KPA terdaftar
        $nominatif = app(NominatifExportService::class)->buildFromHonor($honor);
        $this->assertSame('Dasar SK KPA', $nominatif['pok_meta']['dasar_label'] ?? null);
        $this->assertStringContainsString('017.1/KPA/2026', (string) ($nominatif['pok_meta']['dasar_nomor'] ?? ''));
    }

    public function test_legacy_st_spd_spk_bast_generators_populate_agenda_surat_metadata(): void
    {
        $manmit = KegiatanManmit::create([
            'id' => 'IMK26-META-TEST',
            'nama' => 'Survei IMK Metadata',
            'tgl_mulai_pelaksanaan' => '2026-01-01',
            'tgl_akhir_pelaksanaan' => '2026-12-31',
        ]);
        $honor = Honor::create([
            'id' => 'HNR-META-TEST',
            'kegiatan_manmit_id' => $manmit->id,
            'jabatan' => 'PPL',
            'jenis_honor' => 'PENDATAAN',
            'harga_per_satuan' => 53000,
            'satuan_honor' => 'DOK',
            'tanggal_akhir_kegiatan' => '2026-05-31',
        ]);

        $st = NomorSurat::generateNomorSuratTugas(Carbon::parse('2026-05-10'), [
            'perihal' => 'Surat Tugas: Pengawasan IMK',
            'kode_klasifikasi' => 'KP.650',
            'kegiatan_manmit_id' => $manmit->id,
        ]);
        $this->assertSame(Constants::STATUS_NOMOR_SURAT_TERPAKAI, $st->status);
        $this->assertSame('DOKTERV', $st->sumber);
        $this->assertNotEmpty($st->nomor_formatted);
        $this->assertSame($manmit->id, $st->kegiatan_manmit_id);

        // Tandai batal lalu pastikan generator berikutnya tetap menghitung nomor dengan aman
        app(AgendaSuratService::class)->cancelSlot($st, 'Batal uji');
        $st2 = NomorSurat::generateNomorSuratTugas(Carbon::parse('2026-05-05'), [
            'perihal' => 'ST kedua setelah batal',
            'kegiatan_manmit_id' => $manmit->id,
        ]);
        $this->assertSame(1, $st2->nomor);
        $this->assertNull($st2->sub_nomor);

        $spk = NomorSurat::generateNomorSuratPerjanjianKerja(Carbon::parse('2026-04-30'), [
            'perihal' => 'SPK Mitra PPL',
            'kegiatan_manmit_id' => $manmit->id,
            'honor_id' => $honor->id,
        ]);
        $this->assertSame(Constants::STATUS_NOMOR_SURAT_TERPAKAI, $spk->status);
        $this->assertNotEmpty($spk->nomor_formatted);
        $this->assertSame($honor->id, $spk->honor_id);

        $bast = NomorSurat::generateNomorSuratBast(Carbon::parse('2026-05-29'), [
            'perihal' => 'BAST Mitra PPL',
            'kegiatan_manmit_id' => $manmit->id,
            'honor_id' => $honor->id,
        ]);
        $this->assertSame(Constants::STATUS_NOMOR_SURAT_TERPAKAI, $bast->status);
        $this->assertNotEmpty($bast->nomor_formatted);
        $this->assertSame($honor->id, $bast->honor_id);
    }

    public function test_progress_rangkaian_modal_actions_resolve_and_blade_passes_string_honor_id(): void
    {
        $manmit = KegiatanManmit::create([
            'id' => 'IMK26-ACT-TEST',
            'nama' => 'Survei IMK Uji Action',
            'tgl_mulai_pelaksanaan' => '2026-01-01',
            'tgl_akhir_pelaksanaan' => '2026-12-31',
        ]);

        $page = new ProgressRangkaian;
        $page->mount($manmit);

        foreach (['terbitkanSkKpa', 'refreshPokKak', 'kelolaBatchFp', 'buatIndukTaBerikutnya'] as $actionName) {
            $action = $page->getAction($actionName);
            $this->assertNotNull($action, "Action '{$actionName}' harus dapat di-resolve oleh Filament mountAction().");
        }

        $blade = file_get_contents(resource_path('views/filament/resources/kegiatan-manmit/pages/progress-rangkaian.blade.php'));
        $this->assertIsString($blade);
        $this->assertStringContainsString("mountAction('terbitkanSkKpa'", $blade);
        $this->assertStringNotContainsString('(int) $h[\'id\']', $blade);
        $this->assertStringContainsString("@js((string) \$h['id'])", $blade);
    }

    public function test_cutoff_2027_config_and_yearly_reset_plus_excel_export(): void
    {
        $this->assertSame('2027-01-01', config('satker.agenda_surat.ssot_cutoff_date'));

        $service = app(AgendaSuratService::class);
        $n2026 = $service->allocate([
            'mode' => 'auto',
            'jenis' => Constants::JENIS_NOMOR_SK_KPA,
            'tanggal_nomor' => '2026-12-28',
            'perihal' => 'SK KPA Akhir 2026',
        ]);
        $n2027 = $service->allocate([
            'mode' => 'auto',
            'jenis' => Constants::JENIS_NOMOR_SK_KPA,
            'tanggal_nomor' => '2027-01-04',
            'perihal' => 'SK KPA Pertama 2027',
        ]);

        $this->assertSame(1, $n2026->nomor);
        $this->assertSame(1, $n2027->nomor);
        $this->assertSame('001/KPA/2027', $n2027->display_nomor);
    }
}
