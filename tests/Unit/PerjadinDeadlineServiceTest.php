<?php

namespace Tests\Unit;

use App\Models\Kegiatan;
use App\Models\LaporanPerjadin;
use App\Models\Pegawai;
use App\Models\Penugasan;
use App\Services\LaporanPerjadinService;
use App\Services\PerjadinDeadlineService;
use App\Supports\Constants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class PerjadinDeadlineServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function makePenugasan(string $tglMulai, string $tglAkhir): Penugasan
    {
        $pegawai = Pegawai::factory()->create(['nip' => '199101012020011001', 'nama' => 'Pelaksana Uji']);
        $plh = Pegawai::factory()->create(['nip' => '198101012010011001', 'nama' => 'PPK Uji']);
        $kegiatan = Kegiatan::create(['id' => 'keg-deadline-test', 'nama' => 'Kegiatan Uji Tenggat']);

        return Penugasan::create([
            'nip' => $pegawai->nip,
            'kegiatan_id' => $kegiatan->id,
            'tgl_mulai_tugas' => $tglMulai,
            'tgl_akhir_tugas' => $tglAkhir,
            'nip_pengaju' => $pegawai->nip,
            'jenis_surat_tugas' => Constants::PERJALAN_DINAS_DALAM_KOTA,
            'jenis_peserta' => Constants::JENIS_PESERTA_SURAT_TUGAS_PEGAWAI,
            'plh_id' => $plh->nip,
        ]);
    }

    public function test_deadline_adds_one_month_without_overflow(): void
    {
        $penugasan = $this->makePenugasan('2027-01-31', '2027-01-31');
        $deadline = app(PerjadinDeadlineService::class)->calculateDeadline($penugasan);

        $this->assertNotNull($deadline);
        $this->assertSame('2027-02-28', $deadline->toDateString());
    }

    public function test_evaluate_statuses_aman_mendekati_terlambat_and_submitted(): void
    {
        $penugasan = $this->makePenugasan('2027-02-01', '2027-02-01');
        $service = app(PerjadinDeadlineService::class);

        $aman = $service->evaluate($penugasan, null, Carbon::parse('2027-02-10 10:00:00'));
        $this->assertSame('AMAN', $aman['status_tenggat']);
        $this->assertFalse($aman['wajib_sptjm']);

        $mendekati = $service->evaluate($penugasan, null, Carbon::parse('2027-02-26 10:00:00'));
        $this->assertSame('MENDEKATI_BATAS', $mendekati['status_tenggat']);
        $this->assertFalse($mendekati['wajib_sptjm']);

        $terlambat = $service->evaluate($penugasan, null, Carbon::parse('2027-03-05 10:00:00'));
        $this->assertSame('TERLAMBAT', $terlambat['status_tenggat']);
        $this->assertTrue($terlambat['wajib_sptjm']);

        $laporanTepat = new LaporanPerjadin([
            'batas_pengajuan_at' => '2027-03-01',
            'diajukan_pencairan_at' => Carbon::parse('2027-02-25 14:00:00'),
        ]);
        $selesai = $service->evaluate($penugasan, $laporanTepat, Carbon::parse('2027-03-10 10:00:00'));
        $this->assertSame('SELESAI_DIAJUKAN', $selesai['status_tenggat']);
        $this->assertFalse($selesai['wajib_sptjm']);
    }

    public function test_laporan_perjadin_check_requires_alasan_when_late_submission(): void
    {
        $penugasan = $this->makePenugasan('2026-01-10', '2026-01-10');
        $laporanService = app(LaporanPerjadinService::class);

        $missingAlasan = $laporanService->check($penugasan, [
            'uraian_kegiatan' => 'Monitoring lapangan',
            'submit_pencairan' => true,
        ]);
        $this->assertFalse($missingAlasan['eligible']);
        $this->assertNotEmpty($missingAlasan['errors']);

        $withAlasan = $laporanService->check($penugasan, [
            'uraian_kegiatan' => 'Monitoring lapangan',
            'submit_pencairan' => true,
            'alasan_keterlambatan' => 'Revisi kelengkapan administrasi dan kawal PPL.',
        ]);
        $this->assertTrue($withAlasan['eligible']);
    }

    public function test_cetak_sptjm_keterlambatan_route_renders_successfully(): void
    {
        $penugasan = $this->makePenugasan('2026-01-10', '2026-01-10');

        $response = $this->get(route('cetak.laporan-perjadin.sptjm', [
            'penugasan_id' => $penugasan->id,
            'alasan' => 'Beban kawal PPL di akhir periode',
        ]));

        $response->assertStatus(200);
        $response->assertSee('Surat Pernyataan Tanggung Jawab Mutlak');
        $response->assertSee('Beban kawal PPL di akhir periode');
    }
}
