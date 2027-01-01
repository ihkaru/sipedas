<?php

namespace Tests\Unit;

use App\Models\AlokasiHonor;
use App\Models\AlokasiTranslok;
use App\Models\Honor;
use App\Models\Kegiatan;
use App\Models\KegiatanManmit;
use App\Models\Mitra;
use App\Models\Pegawai;
use App\Models\Penugasan;
use App\Models\RiwayatPengajuan;
use App\Services\SuratTugas\TranslokQuotaService;
use App\Supports\Constants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TranslokQuotaServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_legacy_kegiatan_without_translok_is_not_blocked(): void
    {
        $pegawai = Pegawai::factory()->create(['nip' => '199001012020011001', 'nama' => 'Pegawai A']);
        $kegiatan = Kegiatan::create([
            'id' => 'keg-legacy-no-translok',
            'nama' => 'Rapat Internal Lama',
            'has_translok' => null,
        ]);

        $res = app(TranslokQuotaService::class)->validateAllocation(
            $kegiatan,
            Constants::PERJALAN_DINAS_DALAM_KOTA,
            [$pegawai->nip],
            [],
            2
        );

        $this->assertTrue($res['eligible']);
        $this->assertEmpty($res['errors']);
    }

    public function test_explicit_non_sppd_kegiatan_blocks_sppd_and_allows_non_sppd(): void
    {
        $pegawai = Pegawai::factory()->create(['nip' => '199001012020011099', 'nama' => 'Pegawai NonSppd']);
        $kegiatan = Kegiatan::create([
            'id' => 'keg-explicit-non-sppd',
            'nama' => 'Rapat Persiapan Non-SPPD',
            'jenis_surat_tugas_default' => Constants::NON_SPPD,
            'has_translok' => false,
        ]);

        $sppd = app(TranslokQuotaService::class)->validateAllocation(
            $kegiatan,
            Constants::PERJALAN_DINAS_DALAM_KOTA,
            [$pegawai->nip],
            [],
            1
        );
        $this->assertFalse($sppd['eligible']);
        $this->assertStringContainsString('Non-SPPD', $sppd['errors']['translok_quota'][0]);

        $nonSppd = app(TranslokQuotaService::class)->validateAllocation(
            $kegiatan,
            Constants::NON_SPPD,
            [$pegawai->nip],
            [],
            1
        );
        $this->assertTrue($nonSppd['eligible']);
    }

    public function test_non_sppd_with_has_translok_enforces_quota_matrix(): void
    {
        $pegawaiTerdaftar = Pegawai::factory()->create(['nip' => '199001012020011077', 'nama' => 'Pegawai NonSppd Translok']);
        $pegawaiLuar = Pegawai::factory()->create(['nip' => '199001012020011078', 'nama' => 'Pegawai Luar']);
        $kegiatan = Kegiatan::create([
            'id' => 'keg-non-sppd-translok',
            'nama' => 'Pelatihan Non-SPPD Bertranslok',
            'jenis_surat_tugas_default' => Constants::NON_SPPD,
            'has_translok' => true,
            'enforce_kuota_translok' => true,
        ]);

        AlokasiTranslok::create([
            'kegiatan_id' => $kegiatan->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_PEGAWAI,
            'nip' => $pegawaiTerdaftar->nip,
            'peran' => 'PEGAWAI',
            'kuota_translok' => 2,
        ]);

        $service = app(TranslokQuotaService::class);

        $unlisted = $service->validateAllocation($kegiatan, Constants::NON_SPPD, [$pegawaiLuar->nip], [], 1);
        $this->assertFalse($unlisted['eligible']);

        $ok = $service->validateAllocation($kegiatan, Constants::NON_SPPD, [$pegawaiTerdaftar->nip], [], 2);
        $this->assertTrue($ok['eligible']);

        $over = $service->validateAllocation($kegiatan, Constants::NON_SPPD, [$pegawaiTerdaftar->nip], [], 3);
        $this->assertFalse($over['eligible']);
    }

    public function test_non_sppd_is_never_blocked_even_when_translok_enforced(): void
    {
        $pegawai = Pegawai::factory()->create(['nip' => '199001012020011002', 'nama' => 'Pegawai B']);
        $kegiatan = Kegiatan::create([
            'id' => 'keg-translok-enforced',
            'nama' => 'Susenas Maret',
            'has_translok' => true,
            'enforce_kuota_translok' => true,
        ]);

        $res = app(TranslokQuotaService::class)->validateAllocation(
            $kegiatan,
            Constants::NON_SPPD,
            [$pegawai->nip],
            [],
            1
        );

        $this->assertTrue($res['eligible']);
    }

    public function test_unlisted_petugas_is_rejected_when_translok_enforced(): void
    {
        $pegawai = Pegawai::factory()->create(['nip' => '199001012020011003', 'nama' => 'Pegawai C']);
        $kegiatan = Kegiatan::create([
            'id' => 'keg-translok-strict',
            'nama' => 'Sakernas',
            'has_translok' => true,
            'enforce_kuota_translok' => true,
        ]);

        $res = app(TranslokQuotaService::class)->validateAllocation(
            $kegiatan,
            Constants::PERJALAN_DINAS_DALAM_KOTA,
            [$pegawai->nip],
            [],
            1
        );

        $this->assertFalse($res['eligible']);
        $this->assertArrayHasKey('translok_quota', $res['errors']);
        $this->assertStringContainsString('belum terdaftar pada Matriks Alokasi Translok', $res['errors']['translok_quota'][0]);
    }

    public function test_quota_allows_within_limit_and_blocks_over_limit_excluding_cancelled(): void
    {
        $pegawai = Pegawai::factory()->create(['nip' => '199001012020011004', 'nama' => 'Pegawai D']);
        $plh = Pegawai::factory()->create(['nip' => '198001012010011001', 'nama' => 'Kepala']);
        $kegiatan = Kegiatan::create([
            'id' => 'keg-translok-kuota',
            'nama' => 'Survei Ubinan',
            'has_translok' => true,
            'enforce_kuota_translok' => true,
        ]);

        AlokasiTranslok::create([
            'kegiatan_id' => $kegiatan->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_PEGAWAI,
            'nip' => $pegawai->nip,
            'peran' => 'PEGAWAI',
            'kuota_translok' => 2,
        ]);

        // 1 penugasan aktif (1 hari)
        $penAktif = Penugasan::create([
            'nip' => $pegawai->nip,
            'kegiatan_id' => $kegiatan->id,
            'tgl_mulai_tugas' => '2027-02-02',
            'tgl_akhir_tugas' => '2027-02-02',
            'nip_pengaju' => $pegawai->nip,
            'jenis_surat_tugas' => Constants::PERJALAN_DINAS_DALAM_KOTA,
            'jenis_peserta' => Constants::JENIS_PESERTA_SURAT_TUGAS_PEGAWAI,
            'plh_id' => $plh->nip,
        ]);
        RiwayatPengajuan::create([
            'penugasan_id' => $penAktif->id,
            'status' => Constants::STATUS_PENGAJUAN_DISETUJUI,
        ]);

        // 1 penugasan dibatalkan (tidak boleh dihitung)
        $penBatal = Penugasan::create([
            'nip' => $pegawai->nip,
            'kegiatan_id' => $kegiatan->id,
            'tgl_mulai_tugas' => '2027-02-03',
            'tgl_akhir_tugas' => '2027-02-04',
            'nip_pengaju' => $pegawai->nip,
            'jenis_surat_tugas' => Constants::PERJALAN_DINAS_DALAM_KOTA,
            'jenis_peserta' => Constants::JENIS_PESERTA_SURAT_TUGAS_PEGAWAI,
            'plh_id' => $plh->nip,
        ]);
        RiwayatPengajuan::create([
            'penugasan_id' => $penBatal->id,
            'status' => Constants::STATUS_PENGAJUAN_DIBATALKAN,
        ]);

        $service = app(TranslokQuotaService::class);

        // Sisa 1 hari -> ajukan 1 hari harus lolos
        $ok = $service->validateAllocation($kegiatan, Constants::PERJALAN_DINAS_DALAM_KOTA, [$pegawai->nip], [], 1);
        $this->assertTrue($ok['eligible']);

        // Sisa 1 hari -> ajukan 2 hari harus ditolak
        $over = $service->validateAllocation($kegiatan, Constants::PERJALAN_DINAS_DALAM_KOTA, [$pegawai->nip], [], 2);
        $this->assertFalse($over['eligible']);
        $this->assertStringContainsString('tidak mencukupi', $over['errors']['translok_quota'][0]);
    }

    public function test_import_from_kegiatan_manmit_is_idempotent(): void
    {
        $manmit = KegiatanManmit::create([
            'id' => 'MANMIT-2027-01',
            'nama' => 'SE2026 Lanjutan',
            'jenis_kegiatan' => 'SENSUS',
        ]);
        $honor = Honor::create([
            'id' => 'HON-M-01',
            'kegiatan_manmit_id' => $manmit->id,
            'jabatan' => 'PML Lapangan',
            'jenis_honor' => 'Honor',
            'satuan_honor' => 'O-B',
            'harga_per_satuan' => 100000,
            'tanggal_akhir_kegiatan' => '2027-02-28',
        ]);
        $mitra = Mitra::create(['id_sobat' => '61040099', 'nama_1' => 'Mitra PML']);
        AlokasiHonor::create([
            'mitra_id' => $mitra->id,
            'honor_id' => $honor->id,
            'target_per_satuan_honor' => 1,
            'total_honor' => 100000,
        ]);

        $kegiatan = Kegiatan::create([
            'id' => 'keg-manmit-sync',
            'nama' => 'Pengawasan SE',
            'kegiatan_manmit_id' => $manmit->id,
            'has_translok' => true,
        ]);

        $service = app(TranslokQuotaService::class);
        $first = $service->importFromKegiatanManmit($kegiatan, 4);
        $second = $service->importFromKegiatanManmit($kegiatan, 4);

        $this->assertSame(['created' => 1, 'skipped' => 0], $first);
        $this->assertSame(['created' => 0, 'skipped' => 1], $second);
        $this->assertDatabaseHas('alokasi_transloks', [
            'kegiatan_id' => $kegiatan->id,
            'id_sobat' => '61040099',
            'peran' => 'PML',
            'kuota_translok' => 4,
        ]);
    }
}
