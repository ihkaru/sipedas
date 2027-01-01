<?php

namespace Tests\Unit;

use App\Models\AlokasiTranslok;
use App\Models\JadwalTranslok;
use App\Models\Kegiatan;
use App\Models\Mitra;
use App\Models\Pegawai;
use App\Models\Penugasan;
use App\Models\RiwayatPengajuan;
use App\Models\Setting;
use App\Services\SuratTugas\SuratTugasService;
use App\Services\SuratTugas\TranslokScheduleService;
use App\Supports\Constants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TranslokNoDoubleDateTest extends TestCase
{
    use RefreshDatabase;

    protected Pegawai $kepala;

    protected Pegawai $pegawai;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::updateOrCreate(['key' => 'allow_weekend_travel'], ['value' => '1']);
        Setting::updateOrCreate(['key' => 'st_approval_mode'], ['value' => 'delegasi_ppspm']);
        Setting::updateOrCreate(['key' => 'st_non_sppd_mode'], ['value' => 'auto_approve_silent']);

        $this->kepala = Pegawai::factory()->create([
            'nip' => '198001012005011001',
            'nama' => 'Kepala Satker Uji',
            'jabatan' => 'Kepala BPS',
        ]);

        $this->pegawai = Pegawai::factory()->create([
            'nip' => '199202022019021002',
            'nama' => 'Pegawai Uji Anti Dobel',
            'jabatan' => 'Statistisi',
        ]);
    }

    protected function makeKegiatan(
        string $id,
        string $nama,
        ?string $jenisDefault = Constants::PERJALAN_DINAS_DALAM_KOTA,
        ?bool $hasTranslok = true,
        bool $enforce = true
    ): Kegiatan {
        return Kegiatan::create([
            'id' => $id,
            'nama' => $nama,
            'jenis_surat_tugas_default' => $jenisDefault,
            'has_translok' => $hasTranslok,
            'enforce_kuota_translok' => $enforce,
            'level_lokasi_pegawai' => Constants::LEVEL_PENUGASAN_NAMA_TEMPAT,
            'tgl_awal_perjadin' => '2027-04-01',
            'tgl_akhir_perjadin' => '2027-04-30',
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function makePayload(string $kegiatanId, string $jenisSurat, string $mulai, string $akhir, array $overrides = []): array
    {
        return array_merge([
            'kegiatan_id' => $kegiatanId,
            'jenis_surat_tugas' => $jenisSurat,
            'jenis_peserta' => Constants::JENIS_PESERTA_SURAT_TUGAS_PEGAWAI,
            'nips' => [$this->pegawai->nip],
            'tgl_mulai_tugas' => $mulai,
            'tgl_akhir_tugas' => $akhir,
            'tgl_pengajuan_tugas' => $mulai,
            'level_tujuan_penugasan' => Constants::LEVEL_PENUGASAN_NAMA_TEMPAT,
            'nama_tempat_tujuan' => 'Kantor Desa Uji',
            'transportasi' => Constants::TRANSPORTASI_KENDARAAN_PRIBADI,
        ], $overrides);
    }

    public function test_non_sppd_translok_blocks_another_non_sppd_translok_on_same_date(): void
    {
        $kegA = $this->makeKegiatan('keg-nonsppd-a', 'Survei Non-SPPD A', Constants::NON_SPPD, true);
        $kegB = $this->makeKegiatan('keg-nonsppd-b', 'Survei Non-SPPD B', Constants::NON_SPPD, true);

        $alokasiA = AlokasiTranslok::create([
            'kegiatan_id' => $kegA->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_PEGAWAI,
            'nip' => $this->pegawai->nip,
            'kuota_translok' => 2,
        ]);
        $alokasiB = AlokasiTranslok::create([
            'kegiatan_id' => $kegB->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_PEGAWAI,
            'nip' => $this->pegawai->nip,
            'kuota_translok' => 2,
        ]);

        $scheduleService = app(TranslokScheduleService::class);
        $scheduleService->submitPegawaiSchedules($alokasiA, [[
            'tanggal' => '2027-04-06',
            'lokasi_tujuan' => [['nama_tempat' => 'Desa Satu']],
        ]], $this->pegawai->nip);

        // Pre-flight check di kegiatan B pada tanggal sama harus ditolak
        $check = app(SuratTugasService::class)->check(
            $this->makePayload($kegB->id, Constants::NON_SPPD, '2027-04-06', '2027-04-06')
        );
        $this->assertFalse($check['eligible']);
        $this->assertArrayHasKey('jadwal_bentrok', $check['errors']);
        $this->assertStringContainsString('Survei Non-SPPD A', $check['errors']['jadwal_bentrok'][0]);

        // Submit jadwal di kegiatan B pada tanggal sama juga harus ditolak
        $this->expectException(ValidationException::class);
        $scheduleService->submitPegawaiSchedules($alokasiB, [[
            'tanggal' => '2027-04-06',
            'lokasi_tujuan' => [['nama_tempat' => 'Desa Dua']],
        ]], $this->pegawai->nip);
    }

    public function test_non_sppd_translok_and_sppd_variants_block_each_other_both_ways(): void
    {
        $kegNonSppd = $this->makeKegiatan('keg-ns-tr', 'Pendataan Non-SPPD', Constants::NON_SPPD, true);
        $kegDalamKota = $this->makeKegiatan('keg-dk', 'Pendataan Dalam Kota', Constants::PERJALAN_DINAS_DALAM_KOTA, true);
        $kegLuarKota = $this->makeKegiatan('keg-lk', 'Supervisi Luar Kota', Constants::PERJALANAN_DINAS_LUAR_KOTA, true);
        $kegPaketMeeting = $this->makeKegiatan('keg-pm', 'Rakor Paket Meeting', Constants::PERJALANAN_DINAS_PAKET_MEETING, true);

        foreach ([$kegNonSppd, $kegDalamKota, $kegLuarKota, $kegPaketMeeting] as $keg) {
            AlokasiTranslok::create([
                'kegiatan_id' => $keg->id,
                'jenis_petugas' => AlokasiTranslok::JENIS_PEGAWAI,
                'nip' => $this->pegawai->nip,
                'kuota_translok' => 5,
            ]);
        }

        $stService = app(SuratTugasService::class);
        $stService->create($this->makePayload($kegNonSppd->id, Constants::NON_SPPD, '2027-04-07', '2027-04-07'), $this->pegawai->nip);

        foreach ([
            [$kegDalamKota->id, Constants::PERJALAN_DINAS_DALAM_KOTA],
            [$kegLuarKota->id, Constants::PERJALANAN_DINAS_LUAR_KOTA],
            [$kegPaketMeeting->id, Constants::PERJALANAN_DINAS_PAKET_MEETING],
        ] as [$kegId, $jenis]) {
            $res = $stService->check($this->makePayload($kegId, $jenis, '2027-04-07', '2027-04-07'));
            $this->assertFalse($res['eligible'], "Expected {$jenis} to be blocked on 2027-04-07");
            $this->assertArrayHasKey('jadwal_bentrok', $res['errors']);
        }

        // Arah sebaliknya: SPPD Dalam Kota dibuat dulu, lalu Non-SPPD ber-translok di tanggal sama ditolak
        $stService->create($this->makePayload($kegDalamKota->id, Constants::PERJALAN_DINAS_DALAM_KOTA, '2027-04-08', '2027-04-08'), $this->pegawai->nip);
        $rev = $stService->check($this->makePayload($kegNonSppd->id, Constants::NON_SPPD, '2027-04-08', '2027-04-08'));
        $this->assertFalse($rev['eligible']);
        $this->assertArrayHasKey('jadwal_bentrok', $rev['errors']);
    }

    public function test_pending_dikirim_sppd_without_surat_perjadin_id_blocks_duplicate(): void
    {
        $kegA = $this->makeKegiatan('keg-sppd-1', 'Sensus Ekonomi', Constants::PERJALAN_DINAS_DALAM_KOTA, false);
        $kegB = $this->makeKegiatan('keg-sppd-2', 'Survei Harga', Constants::PERJALAN_DINAS_DALAM_KOTA, false);

        $stService = app(SuratTugasService::class);
        $created = $stService->create($this->makePayload($kegA->id, Constants::PERJALAN_DINAS_DALAM_KOTA, '2027-04-09', '2027-04-10'), $this->pegawai->nip);

        $this->assertNull($created[0]->surat_perjadin_id);
        $this->assertSame(Constants::STATUS_PENGAJUAN_DIKIRIM, $created[0]->riwayatPengajuan->status);

        $check = $stService->check($this->makePayload($kegB->id, Constants::PERJALAN_DINAS_DALAM_KOTA, '2027-04-10', '2027-04-11'));
        $this->assertFalse($check['eligible']);
        $this->assertContains('2027-04-10', $check['conflicts']['overlapping_dates']);

        $this->expectException(ValidationException::class);
        $stService->create($this->makePayload($kegB->id, Constants::PERJALAN_DINAS_DALAM_KOTA, '2027-04-10', '2027-04-11'), $this->pegawai->nip);
    }

    public function test_penugasan_setujui_blocks_existing_overlapping_dikirim_record(): void
    {
        $kegA = $this->makeKegiatan('keg-approve-a', 'Kegiatan Approve A', Constants::PERJALAN_DINAS_DALAM_KOTA, false);
        $kegB = $this->makeKegiatan('keg-approve-b', 'Kegiatan Approve B', Constants::PERJALAN_DINAS_DALAM_KOTA, false);

        $p1 = Penugasan::create([
            'nip' => $this->pegawai->nip,
            'kegiatan_id' => $kegA->id,
            'nip_pengaju' => $this->pegawai->nip,
            'level_tujuan_penugasan' => Constants::LEVEL_PENUGASAN_TANPA_LOKASI,
            'tgl_mulai_tugas' => '2027-04-12',
            'tgl_akhir_tugas' => '2027-04-12',
            'tgl_pengajuan_tugas' => '2027-04-12',
            'jenis_peserta' => Constants::JENIS_PESERTA_SURAT_TUGAS_PEGAWAI,
            'grup_id' => Penugasan::getGrupId(),
            'jenis_surat_tugas' => Constants::PERJALAN_DINAS_DALAM_KOTA,
            'plh_id' => $this->kepala->nip,
        ]);
        RiwayatPengajuan::kirim([$p1->id]);

        $p2 = Penugasan::create([
            'nip' => $this->pegawai->nip,
            'kegiatan_id' => $kegB->id,
            'nip_pengaju' => $this->pegawai->nip,
            'level_tujuan_penugasan' => Constants::LEVEL_PENUGASAN_TANPA_LOKASI,
            'tgl_mulai_tugas' => '2027-04-12',
            'tgl_akhir_tugas' => '2027-04-12',
            'tgl_pengajuan_tugas' => '2027-04-12',
            'jenis_peserta' => Constants::JENIS_PESERTA_SURAT_TUGAS_PEGAWAI,
            'grup_id' => Penugasan::getGrupId(),
            'jenis_surat_tugas' => Constants::PERJALAN_DINAS_DALAM_KOTA,
            'plh_id' => $this->kepala->nip,
        ]);
        RiwayatPengajuan::kirim([$p2->id]);

        $this->assertSame(0, $p2->setujui(checkRole: false));
        $this->assertSame(Constants::STATUS_PENGAJUAN_DIKIRIM, $p2->fresh('riwayatPengajuan')->riwayatPengajuan->status);
    }

    public function test_non_sppd_without_translok_and_non_sppd_on_sppd_kegiatan_remain_allowed(): void
    {
        $kegSppd = $this->makeKegiatan('keg-sppd-main', 'Lapangan Utama', Constants::PERJALAN_DINAS_DALAM_KOTA, true);
        AlokasiTranslok::create([
            'kegiatan_id' => $kegSppd->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_PEGAWAI,
            'nip' => $this->pegawai->nip,
            'kuota_translok' => 3,
        ]);

        $kegNonSppdFalse = $this->makeKegiatan('keg-ns-false', 'Rapat Tanpa Translok', Constants::NON_SPPD, false);
        $kegLegacyNull = $this->makeKegiatan('keg-ns-null', 'Rapat Legacy', null, null);
        $kegLegacyTranslok = $this->makeKegiatan('keg-sppd-legacy', 'Lapangan Legacy Fleksibel', null, true);
        AlokasiTranslok::create([
            'kegiatan_id' => $kegLegacyTranslok->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_PEGAWAI,
            'nip' => $this->pegawai->nip,
            'kuota_translok' => 3,
        ]);

        $stService = app(SuratTugasService::class);
        $stService->create($this->makePayload($kegSppd->id, Constants::PERJALAN_DINAS_DALAM_KOTA, '2027-04-13', '2027-04-13'), $this->pegawai->nip);

        $this->assertTrue($stService->check($this->makePayload($kegNonSppdFalse->id, Constants::NON_SPPD, '2027-04-13', '2027-04-13'))['eligible']);
        $this->assertTrue($stService->check($this->makePayload($kegLegacyNull->id, Constants::NON_SPPD, '2027-04-13', '2027-04-13'))['eligible']);
        $this->assertTrue($stService->check($this->makePayload($kegLegacyTranslok->id, Constants::NON_SPPD, '2027-04-13', '2027-04-13'))['eligible']);

        $mismatchCheck = $stService->check($this->makePayload($kegSppd->id, Constants::NON_SPPD, '2027-04-13', '2027-04-13'));
        $this->assertFalse($mismatchCheck['eligible']);
        $this->assertArrayHasKey('jenis_surat_tugas', $mismatchCheck['errors']);
    }

    public function test_cancelled_and_rejected_penugasans_do_not_block_same_date(): void
    {
        $kegA = $this->makeKegiatan('keg-cancel-a', 'Kegiatan Batal', Constants::NON_SPPD, true);
        $kegB = $this->makeKegiatan('keg-cancel-b', 'Kegiatan Tolak', Constants::PERJALAN_DINAS_DALAM_KOTA, false);
        $kegC = $this->makeKegiatan('keg-cancel-c', 'Kegiatan Baru', Constants::PERJALAN_DINAS_DALAM_KOTA, false);

        $pBatal = Penugasan::create([
            'nip' => $this->pegawai->nip,
            'kegiatan_id' => $kegA->id,
            'nip_pengaju' => $this->pegawai->nip,
            'level_tujuan_penugasan' => Constants::LEVEL_PENUGASAN_TANPA_LOKASI,
            'tgl_mulai_tugas' => '2027-04-14',
            'tgl_akhir_tugas' => '2027-04-14',
            'tgl_pengajuan_tugas' => '2027-04-14',
            'jenis_peserta' => Constants::JENIS_PESERTA_SURAT_TUGAS_PEGAWAI,
            'grup_id' => Penugasan::getGrupId(),
            'jenis_surat_tugas' => Constants::NON_SPPD,
            'plh_id' => $this->kepala->nip,
        ]);
        RiwayatPengajuan::create([
            'penugasan_id' => $pBatal->id,
            'status' => Constants::STATUS_PENGAJUAN_DIBATALKAN,
        ]);

        $pTolak = Penugasan::create([
            'nip' => $this->pegawai->nip,
            'kegiatan_id' => $kegB->id,
            'nip_pengaju' => $this->pegawai->nip,
            'level_tujuan_penugasan' => Constants::LEVEL_PENUGASAN_TANPA_LOKASI,
            'tgl_mulai_tugas' => '2027-04-14',
            'tgl_akhir_tugas' => '2027-04-14',
            'tgl_pengajuan_tugas' => '2027-04-14',
            'jenis_peserta' => Constants::JENIS_PESERTA_SURAT_TUGAS_PEGAWAI,
            'grup_id' => Penugasan::getGrupId(),
            'jenis_surat_tugas' => Constants::PERJALAN_DINAS_DALAM_KOTA,
            'plh_id' => $this->kepala->nip,
        ]);
        RiwayatPengajuan::create([
            'penugasan_id' => $pTolak->id,
            'status' => Constants::STATUS_PENGAJUAN_DITOLAK,
        ]);

        $check = app(SuratTugasService::class)->check(
            $this->makePayload($kegC->id, Constants::PERJALAN_DINAS_DALAM_KOTA, '2027-04-14', '2027-04-14')
        );
        $this->assertTrue($check['eligible']);
    }

    public function test_unlinked_jadwal_translok_blocks_other_kegiatan_while_cancelled_jadwal_does_not(): void
    {
        $kegA = $this->makeKegiatan('keg-jdw-a', 'Kegiatan Jadwal A', Constants::PERJALAN_DINAS_DALAM_KOTA, true);
        $kegB = $this->makeKegiatan('keg-jdw-b', 'Kegiatan Jadwal B', Constants::PERJALAN_DINAS_DALAM_KOTA, true);

        $alokasiA = AlokasiTranslok::create([
            'kegiatan_id' => $kegA->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_PEGAWAI,
            'nip' => $this->pegawai->nip,
            'kuota_translok' => 3,
        ]);
        $alokasiB = AlokasiTranslok::create([
            'kegiatan_id' => $kegB->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_PEGAWAI,
            'nip' => $this->pegawai->nip,
            'kuota_translok' => 3,
        ]);

        // Jadwal belum terhubung ke ST (penugasan_id = null) pada 2027-04-15
        JadwalTranslok::create([
            'alokasi_translok_id' => $alokasiA->id,
            'kegiatan_id' => $kegA->id,
            'penugasan_id' => null,
            'tanggal' => '2027-04-15',
            'level_lokasi' => Constants::LEVEL_PENUGASAN_NAMA_TEMPAT,
            'lokasi_tujuan' => [['nama_tempat' => 'Desa Alpha']],
        ]);

        // Jadwal yang terhubung ke Penugasan DIBATALKAN pada 2027-04-16 tidak boleh memblokir
        $pBatal = Penugasan::create([
            'nip' => $this->pegawai->nip,
            'kegiatan_id' => $kegA->id,
            'nip_pengaju' => $this->pegawai->nip,
            'level_tujuan_penugasan' => Constants::LEVEL_PENUGASAN_TANPA_LOKASI,
            'tgl_mulai_tugas' => '2027-04-16',
            'tgl_akhir_tugas' => '2027-04-16',
            'tgl_pengajuan_tugas' => '2027-04-16',
            'jenis_peserta' => Constants::JENIS_PESERTA_SURAT_TUGAS_PEGAWAI,
            'grup_id' => Penugasan::getGrupId(),
            'jenis_surat_tugas' => Constants::PERJALAN_DINAS_DALAM_KOTA,
            'plh_id' => $this->kepala->nip,
        ]);
        RiwayatPengajuan::create([
            'penugasan_id' => $pBatal->id,
            'status' => Constants::STATUS_PENGAJUAN_DIBATALKAN,
        ]);
        JadwalTranslok::create([
            'alokasi_translok_id' => $alokasiA->id,
            'kegiatan_id' => $kegA->id,
            'penugasan_id' => $pBatal->id,
            'tanggal' => '2027-04-16',
            'level_lokasi' => Constants::LEVEL_PENUGASAN_NAMA_TEMPAT,
            'lokasi_tujuan' => [['nama_tempat' => 'Desa Beta']],
        ]);

        $stService = app(SuratTugasService::class);
        $blocked = $stService->check($this->makePayload($kegB->id, Constants::PERJALAN_DINAS_DALAM_KOTA, '2027-04-15', '2027-04-15'));
        $this->assertFalse($blocked['eligible']);
        $this->assertArrayHasKey('jadwal_bentrok', $blocked['errors']);

        // 2027-04-16 bebas karena penugasannya DIBATALKAN
        $resB = app(TranslokScheduleService::class)->submitPegawaiSchedules($alokasiB, [[
            'tanggal' => '2027-04-16',
            'lokasi_tujuan' => [['nama_tempat' => 'Desa Gamma']],
        ]], $this->pegawai->nip);
        $this->assertSame(1, $resB['jadwals_saved']);

        // 2027-04-15 tetap ditolak di submitPegawaiSchedules()
        $this->expectException(ValidationException::class);
        app(TranslokScheduleService::class)->submitPegawaiSchedules($alokasiB, [[
            'tanggal' => '2027-04-15',
            'lokasi_tujuan' => [['nama_tempat' => 'Desa Delta']],
        ]], $this->pegawai->nip);
    }

    public function test_surat_tugas_update_blocks_moving_to_conflicting_date_and_allows_self_date(): void
    {
        $kegA = $this->makeKegiatan('keg-upd-a', 'Kegiatan Update A', Constants::PERJALAN_DINAS_DALAM_KOTA, false);
        $kegB = $this->makeKegiatan('keg-upd-b', 'Kegiatan Update B', Constants::PERJALAN_DINAS_DALAM_KOTA, false);

        $stService = app(SuratTugasService::class);
        $stService->create($this->makePayload($kegA->id, Constants::PERJALAN_DINAS_DALAM_KOTA, '2027-04-19', '2027-04-19'), $this->pegawai->nip);
        $second = $stService->create($this->makePayload($kegB->id, Constants::PERJALAN_DINAS_DALAM_KOTA, '2027-04-20', '2027-04-20'), $this->pegawai->nip)[0];

        // Ubah field non-konflik di tanggal sendiri tetap diizinkan
        $updated = $stService->update($second, [
            'nama_tempat_tujuan' => 'Kantor Desa Baru',
            'tgl_mulai_tugas' => '2027-04-20',
            'tgl_akhir_tugas' => '2027-04-20',
        ]);
        $this->assertSame('Kantor Desa Baru', $updated->nama_tempat_tujuan);

        // Pindah ke tanggal 2027-04-19 yang sudah terpakai harus ditolak
        $this->expectException(ValidationException::class);
        $stService->update($second, [
            'tgl_mulai_tugas' => '2027-04-19',
            'tgl_akhir_tugas' => '2027-04-19',
        ]);
    }

    public function test_get_disabled_dates_includes_pending_sppd_non_sppd_translok_and_unlinked_jadwal(): void
    {
        $tglSppdDikirim = now()->addDays(5)->toDateString();
        $tglNonSppdTranslok = now()->addDays(6)->toDateString();
        $tglJadwalUnlinked = now()->addDays(7)->toDateString();
        $tglNonSppdBiasa = now()->addDays(8)->toDateString();
        $tglDibatalkan = now()->addDays(9)->toDateString();

        $kegSppd = $this->makeKegiatan('keg-dis-sppd', 'Disabled SPPD', Constants::PERJALAN_DINAS_DALAM_KOTA, false);
        $kegNsTranslok = $this->makeKegiatan('keg-dis-ns-tr', 'Disabled NS Translok', Constants::NON_SPPD, true);
        $kegNsBiasa = $this->makeKegiatan('keg-dis-ns-no', 'Disabled NS Biasa', Constants::NON_SPPD, false);

        // 1. SPPD DIKIRIM tanpa surat_perjadin_id
        $p1 = Penugasan::create([
            'nip' => $this->pegawai->nip,
            'kegiatan_id' => $kegSppd->id,
            'nip_pengaju' => $this->pegawai->nip,
            'level_tujuan_penugasan' => Constants::LEVEL_PENUGASAN_TANPA_LOKASI,
            'tgl_mulai_tugas' => $tglSppdDikirim,
            'tgl_akhir_tugas' => $tglSppdDikirim,
            'tgl_pengajuan_tugas' => $tglSppdDikirim,
            'jenis_peserta' => Constants::JENIS_PESERTA_SURAT_TUGAS_PEGAWAI,
            'grup_id' => Penugasan::getGrupId(),
            'jenis_surat_tugas' => Constants::PERJALAN_DINAS_DALAM_KOTA,
            'plh_id' => $this->kepala->nip,
        ]);
        RiwayatPengajuan::kirim([$p1->id]);

        // 2. NON_SPPD ber-translok
        $p2 = Penugasan::create([
            'nip' => $this->pegawai->nip,
            'kegiatan_id' => $kegNsTranslok->id,
            'nip_pengaju' => $this->pegawai->nip,
            'level_tujuan_penugasan' => Constants::LEVEL_PENUGASAN_TANPA_LOKASI,
            'tgl_mulai_tugas' => $tglNonSppdTranslok,
            'tgl_akhir_tugas' => $tglNonSppdTranslok,
            'tgl_pengajuan_tugas' => $tglNonSppdTranslok,
            'jenis_peserta' => Constants::JENIS_PESERTA_SURAT_TUGAS_PEGAWAI,
            'grup_id' => Penugasan::getGrupId(),
            'jenis_surat_tugas' => Constants::NON_SPPD,
            'plh_id' => $this->kepala->nip,
        ]);
        RiwayatPengajuan::kirim([$p2->id]);

        // 3. JadwalTranslok tanpa penugasan_id
        $alokasi = AlokasiTranslok::create([
            'kegiatan_id' => $kegNsTranslok->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_PEGAWAI,
            'nip' => $this->pegawai->nip,
            'kuota_translok' => 2,
        ]);
        JadwalTranslok::create([
            'alokasi_translok_id' => $alokasi->id,
            'kegiatan_id' => $kegNsTranslok->id,
            'penugasan_id' => null,
            'tanggal' => $tglJadwalUnlinked,
        ]);

        // 4. NON_SPPD tanpa translok (tidak boleh disable)
        $p4 = Penugasan::create([
            'nip' => $this->pegawai->nip,
            'kegiatan_id' => $kegNsBiasa->id,
            'nip_pengaju' => $this->pegawai->nip,
            'level_tujuan_penugasan' => Constants::LEVEL_PENUGASAN_TANPA_LOKASI,
            'tgl_mulai_tugas' => $tglNonSppdBiasa,
            'tgl_akhir_tugas' => $tglNonSppdBiasa,
            'tgl_pengajuan_tugas' => $tglNonSppdBiasa,
            'jenis_peserta' => Constants::JENIS_PESERTA_SURAT_TUGAS_PEGAWAI,
            'grup_id' => Penugasan::getGrupId(),
            'jenis_surat_tugas' => Constants::NON_SPPD,
            'plh_id' => $this->kepala->nip,
        ]);
        RiwayatPengajuan::kirim([$p4->id]);

        // 5. SPPD DIBATALKAN (tidak boleh disable)
        $p5 = Penugasan::create([
            'nip' => $this->pegawai->nip,
            'kegiatan_id' => $kegSppd->id,
            'nip_pengaju' => $this->pegawai->nip,
            'level_tujuan_penugasan' => Constants::LEVEL_PENUGASAN_TANPA_LOKASI,
            'tgl_mulai_tugas' => $tglDibatalkan,
            'tgl_akhir_tugas' => $tglDibatalkan,
            'tgl_pengajuan_tugas' => $tglDibatalkan,
            'jenis_peserta' => Constants::JENIS_PESERTA_SURAT_TUGAS_PEGAWAI,
            'grup_id' => Penugasan::getGrupId(),
            'jenis_surat_tugas' => Constants::PERJALAN_DINAS_DALAM_KOTA,
            'plh_id' => $this->kepala->nip,
        ]);
        RiwayatPengajuan::create([
            'penugasan_id' => $p5->id,
            'status' => Constants::STATUS_PENGAJUAN_DIBATALKAN,
        ]);

        $disabled = Penugasan::getDisabledDates([$this->pegawai->nip]);

        $this->assertContains($tglSppdDikirim, $disabled);
        $this->assertContains($tglNonSppdTranslok, $disabled);
        $this->assertContains($tglJadwalUnlinked, $disabled);
        $this->assertNotContains($tglNonSppdBiasa, $disabled);
        $this->assertNotContains($tglDibatalkan, $disabled);
    }

    public function test_mitra_overlapping_kegiatan_ranges_remain_allowed(): void
    {
        $mitra = Mitra::create([
            'id_sobat' => '610400999',
            'nama_1' => 'Mitra Uji Dua Kegiatan',
        ]);

        $kegA = $this->makeKegiatan('keg-mitra-a', 'Survei Mitra A', Constants::PERJALAN_DINAS_DALAM_KOTA, true);
        $kegB = $this->makeKegiatan('keg-mitra-b', 'Survei Mitra B', Constants::PERJALAN_DINAS_DALAM_KOTA, true);

        AlokasiTranslok::create([
            'kegiatan_id' => $kegA->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_MITRA,
            'id_sobat' => $mitra->id_sobat,
            'peran' => 'PPL',
            'kuota_translok' => 3,
            'level_lokasi_mitra' => Constants::LEVEL_PENUGASAN_NAMA_TEMPAT,
            'lokasi_penugasan' => [['nama_tempat' => 'Desa A']],
        ]);
        AlokasiTranslok::create([
            'kegiatan_id' => $kegB->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_MITRA,
            'id_sobat' => $mitra->id_sobat,
            'peran' => 'PPL',
            'kuota_translok' => 2,
            'level_lokasi_mitra' => Constants::LEVEL_PENUGASAN_NAMA_TEMPAT,
            'lokasi_penugasan' => [['nama_tempat' => 'Desa B']],
        ]);

        $scheduleService = app(TranslokScheduleService::class);
        $resA = $scheduleService->submitMitraSuratTugas($kegA, $this->kepala->nip);
        $resB = $scheduleService->submitMitraSuratTugas($kegB, $this->kepala->nip);

        $this->assertSame(1, $resA['created']);
        $this->assertEmpty($resA['errors']);
        $this->assertSame(1, $resB['created']);
        $this->assertEmpty($resB['errors']);

        $check = app(SuratTugasService::class)->check([
            'kegiatan_id' => $kegB->id,
            'jenis_surat_tugas' => Constants::PERJALAN_DINAS_DALAM_KOTA,
            'jenis_peserta' => Constants::JENIS_PESERTA_SURAT_TUGAS_MITRA,
            'mitras' => [$mitra->id_sobat],
            'tgl_mulai_tugas' => '2027-04-05',
            'tgl_akhir_tugas' => '2027-04-20',
            'level_tujuan_penugasan' => Constants::LEVEL_PENUGASAN_NAMA_TEMPAT,
            'nama_tempat_tujuan' => 'Desa B',
            'transportasi' => Constants::TRANSPORTASI_KENDARAAN_PRIBADI,
        ]);

        $this->assertTrue($check['eligible']);
    }
}
