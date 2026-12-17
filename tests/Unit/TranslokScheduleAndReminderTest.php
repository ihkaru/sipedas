<?php

namespace Tests\Unit;

use App\Models\AlokasiTranslok;
use App\Models\JadwalTranslok;
use App\Models\Kegiatan;
use App\Models\Kemitraan;
use App\Models\MasterSls;
use App\Models\Mitra;
use App\Models\Pegawai;
use App\Models\Pengaturan;
use App\Models\Penugasan;
use App\Models\Setting;
use App\Models\User;
use App\Services\SuratTugas\TranslokScheduleService;
use App\Services\TranslokReminderService;
use App\Supports\Constants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TranslokScheduleAndReminderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::updateOrCreate(['key' => 'st_approval_mode'], ['value' => 'delegasi_ppspm']);
        Setting::updateOrCreate(['key' => 'allow_weekend_travel'], ['value' => 'true']);
        Role::findOrCreate('super_admin', 'web');
        Role::findOrCreate('bendahara', 'web');
        Role::findOrCreate('pegawai', 'web');
        Role::findOrCreate('ppspm', 'web');
        Role::findOrCreate('kepala_satker', 'web');

        $kepala = Pegawai::factory()->create(['nip' => '198008112005021004', 'nama' => 'Kepala Satker']);
        Pengaturan::create(['key' => 'ID_PLH_DEFAULT', 'nilai' => $kepala->nip, 'deskripsi' => 'PLH Default']);
    }

    public function test_consecutive_dates_grouped_into_one_st_and_gaps_split_into_separate_sts(): void
    {
        MasterSls::create([
            'prov_id' => '61',
            'kabkot_id' => '6104',
            'kec_id' => '6104010',
            'desa_kel_id' => '6104010001',
            'sls_id' => '61040100010001',
            'provinsi' => 'KALIMANTAN BARAT',
            'kabkot' => 'MEMPAWAH',
            'kecamatan' => 'MEMPAWAH HILIR',
            'desa_kel' => 'TERUSAN',
            'nama' => 'SLS 1',
        ]);
        MasterSls::create([
            'prov_id' => '61',
            'kabkot_id' => '6104',
            'kec_id' => '6104020',
            'desa_kel_id' => '6104020001',
            'sls_id' => '61040200010001',
            'provinsi' => 'KALIMANTAN BARAT',
            'kabkot' => 'MEMPAWAH',
            'kecamatan' => 'TOHO',
            'desa_kel' => 'PAK LAHENG',
            'nama' => 'SLS 2',
        ]);

        $pegawai = Pegawai::factory()->create(['nip' => '199201012020011001', 'nama' => 'Petugas Lapangan']);
        $kegiatan = Kegiatan::create([
            'id' => 'keg-group-st',
            'nama' => 'Survei Lintas Kecamatan',
            'has_translok' => true,
            'enforce_kuota_translok' => true,
            'jenis_surat_tugas_default' => Constants::PERJALAN_DINAS_DALAM_KOTA,
            'level_lokasi_pegawai' => Constants::LEVEL_PENUGASAN_DESA_KELURAHAN,
            'tgl_awal_perjadin' => '2027-02-01',
            'tgl_akhir_perjadin' => '2027-02-28',
        ]);

        $alokasi = AlokasiTranslok::create([
            'kegiatan_id' => $kegiatan->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_PEGAWAI,
            'nip' => $pegawai->nip,
            'peran' => 'PEGAWAI',
            'kuota_translok' => 3,
        ]);

        $res = app(TranslokScheduleService::class)->submitPegawaiSchedules($alokasi, [
            [
                'tanggal' => '2027-02-10',
                'lokasi_tujuan' => [['desa_kel_ids' => ['6104010001']], ['desa_kel_ids' => ['6104020001']]],
                'transportasi' => Constants::TRANSPORTASI_KENDARAAN_PRIBADI,
            ],
            [
                'tanggal' => '2027-02-11',
                'lokasi_tujuan' => [['desa_kel_ids' => ['6104010001']]],
                'transportasi' => Constants::TRANSPORTASI_KENDARAAN_PRIBADI,
            ],
            [
                'tanggal' => '2027-02-15',
                'lokasi_tujuan' => [['desa_kel_ids' => ['6104020001']]],
                'transportasi' => Constants::TRANSPORTASI_KENDARAAN_PRIBADI,
            ],
        ], $pegawai->nip);

        $this->assertSame(3, $res['jadwals_saved']);
        $this->assertSame(2, $res['st_created']);

        /** @var Penugasan $st1 */
        $st1 = $res['penugasans'][0];
        /** @var Penugasan $st2 */
        $st2 = $res['penugasans'][1];

        $this->assertSame('2027-02-10', Carbon::parse($st1->tgl_mulai_tugas)->toDateString());
        $this->assertSame('2027-02-11', Carbon::parse($st1->tgl_akhir_tugas)->toDateString());
        $this->assertSame('2027-02-15', Carbon::parse($st2->tgl_mulai_tugas)->toDateString());
        $this->assertSame('2027-02-15', Carbon::parse($st2->tgl_akhir_tugas)->toDateString());

        // Verifikasi lintas kecamatan tersimpan dengan kecamatan_id masing-masing
        $this->assertDatabaseHas('tujuan_surat_tugas', [
            'penugasan_id' => $st1->id,
            'kecamatan_id' => '6104010',
            'desa_kel_id' => '6104010001',
        ]);
        $this->assertDatabaseHas('tujuan_surat_tugas', [
            'penugasan_id' => $st1->id,
            'kecamatan_id' => '6104020',
            'desa_kel_id' => '6104020001',
        ]);
    }

    public function test_backdated_schedule_sets_tgl_pengajuan_to_tgl_mulai_tugas(): void
    {
        $pegawai = Pegawai::factory()->create(['nip' => '199201012020011002', 'nama' => 'Petugas Backdate']);
        $kegiatan = Kegiatan::create([
            'id' => 'keg-backdate',
            'nama' => 'Lapangan Dulu',
            'has_translok' => true,
            'enforce_kuota_translok' => true,
            'jenis_surat_tugas_default' => Constants::PERJALAN_DINAS_DALAM_KOTA,
            'level_lokasi_pegawai' => Constants::LEVEL_PENUGASAN_NAMA_TEMPAT,
            'tgl_awal_perjadin' => '2026-12-01',
            'tgl_akhir_perjadin' => '2026-12-30',
        ]);

        $alokasi = AlokasiTranslok::create([
            'kegiatan_id' => $kegiatan->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_PEGAWAI,
            'nip' => $pegawai->nip,
            'peran' => 'PEGAWAI',
            'kuota_translok' => 1,
        ]);

        $res = app(TranslokScheduleService::class)->submitPegawaiSchedules($alokasi, [
            [
                'tanggal' => '2026-12-10',
                'lokasi_tujuan' => [['nama_tempat' => 'Kantor Desa Wajok']],
                'transportasi' => Constants::TRANSPORTASI_KENDARAAN_PRIBADI,
                'foto_path' => 'translok-foto/bukti.jpg',
                'foto_taken_at' => '2026-12-10 10:15:00',
            ],
        ], $pegawai->nip);

        /** @var Penugasan $st */
        $st = $res['penugasans'][0];
        $this->assertSame('2026-12-10', Carbon::parse($st->tgl_pengajuan_tugas)->toDateString());
        $this->assertSame('2026-12-10', Carbon::parse($st->tgl_mulai_tugas)->toDateString());
    }

    public function test_mitra_st_uses_kegiatan_start_and_end_dates(): void
    {
        $pj = Pegawai::factory()->create(['nip' => '198801012015011001', 'nama' => 'PJ Mitra']);
        $mitra = Mitra::create(['id_sobat' => '61048888', 'nama_1' => 'Mitra Lapangan']);
        Kemitraan::create(['mitra_id' => $mitra->id, 'tahun' => 2027, 'status' => 'AKTIF']);

        $kegiatan = Kegiatan::create([
            'id' => 'keg-mitra-opsi-a',
            'nama' => 'Pendataan Mitra',
            'has_translok' => true,
            'enforce_kuota_translok' => true,
            'jenis_surat_tugas_default' => Constants::PERJALAN_DINAS_DALAM_KOTA,
            'tgl_awal_perjadin' => '2027-03-01',
            'tgl_akhir_perjadin' => '2027-03-20',
            'pj_kegiatan_id' => $pj->nip,
        ]);

        $alokasi = AlokasiTranslok::create([
            'kegiatan_id' => $kegiatan->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_MITRA,
            'id_sobat' => $mitra->id_sobat,
            'peran' => 'PPL',
            'kuota_translok' => 5,
            'level_lokasi_mitra' => Constants::LEVEL_PENUGASAN_NAMA_TEMPAT,
            'lokasi_penugasan' => [['nama_tempat' => 'Desa Sungai Purun']],
        ]);

        $res = app(TranslokScheduleService::class)->submitMitraSuratTugas($kegiatan, $pj->nip);

        $this->assertSame(1, $res['created']);
        $this->assertEmpty($res['errors']);

        $alokasi->refresh();
        $this->assertNotNull($alokasi->penugasan_mitra_id);

        /** @var Penugasan $penugasan */
        $penugasan = Penugasan::findOrFail($alokasi->penugasan_mitra_id);
        $this->assertSame('2027-03-01', Carbon::parse($penugasan->tgl_mulai_tugas)->toDateString());
        $this->assertSame('2027-03-20', Carbon::parse($penugasan->tgl_akhir_tugas)->toDateString());
    }

    public function test_reminders_trigger_for_incomplete_dates_and_seven_days_after_first_date_until_collected(): void
    {
        $pj = Pegawai::factory()->create(['nip' => '198901012015011001', 'nama' => 'PJ Reminder']);
        $pegawai = Pegawai::factory()->create(['nip' => '199301012020011001', 'nama' => 'Pegawai Reminder']);
        $kegiatan = Kegiatan::create([
            'id' => 'keg-reminder',
            'nama' => 'Kegiatan Reminder',
            'has_translok' => true,
            'pj_kegiatan_id' => $pj->nip,
        ]);

        $alokasi = AlokasiTranslok::create([
            'kegiatan_id' => $kegiatan->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_PEGAWAI,
            'nip' => $pegawai->nip,
            'peran' => 'PEGAWAI',
            'kuota_translok' => 2,
        ]);

        $jadwal1 = JadwalTranslok::create([
            'alokasi_translok_id' => $alokasi->id,
            'kegiatan_id' => $kegiatan->id,
            'tanggal' => '2026-12-01',
            'sudah_dikumpulkan' => false,
        ]);

        $reminderService = app(TranslokReminderService::class);

        // Fase 1: kuota 2, baru isi 1 -> harus masuk incomplete
        $incomplete = $reminderService->findIncompleteAllocations();
        $this->assertCount(1, $incomplete);

        // Fase 2 pada H+6 (2026-12-07) -> belum masuk H+7
        $this->assertCount(0, $reminderService->findUncollectedSchedules(Carbon::parse('2026-12-07')));

        // Fase 2 pada H+7 (2026-12-08) -> harus masuk
        $due = $reminderService->findUncollectedSchedules(Carbon::parse('2026-12-08'));
        $this->assertCount(1, $due);

        // Otorisasi markCollected: pegawai biasa tidak boleh, PJ boleh
        $userBiasa = User::factory()->create(['email' => 'biasa@bps.go.id']);
        $userPj = User::factory()->create(['email' => $pj->email]);
        $this->assertFalse(TranslokScheduleService::canMarkCollected($userBiasa, $jadwal1));
        $this->assertTrue(TranslokScheduleService::canMarkCollected($userPj, $jadwal1));

        $this->assertTrue(app(TranslokScheduleService::class)->markCollected($jadwal1, $userPj, 'Berkas lengkap'));
        $this->assertCount(0, $reminderService->findUncollectedSchedules(Carbon::parse('2026-12-09')));
    }

    public function test_non_sppd_translok_auto_creates_non_sppd_surat_tugas(): void
    {
        Setting::updateOrCreate(['key' => 'st_non_sppd_mode'], ['value' => 'follow_global']);
        $pegawai = Pegawai::factory()->create(['nip' => '199401012020011001', 'nama' => 'Pegawai NonSppd Translok']);
        $kegiatan = Kegiatan::create([
            'id' => 'keg-non-sppd-auto-st',
            'nama' => 'Rapat Koordinasi Bertranslok',
            'has_translok' => true,
            'enforce_kuota_translok' => true,
            'jenis_surat_tugas_default' => Constants::NON_SPPD,
            'level_lokasi_pegawai' => Constants::LEVEL_PENUGASAN_NAMA_TEMPAT,
            'tgl_awal_perjadin' => '2027-04-01',
            'tgl_akhir_perjadin' => '2027-04-30',
        ]);

        $alokasi = AlokasiTranslok::create([
            'kegiatan_id' => $kegiatan->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_PEGAWAI,
            'nip' => $pegawai->nip,
            'peran' => 'PEGAWAI',
            'kuota_translok' => 1,
        ]);

        $res = app(TranslokScheduleService::class)->submitPegawaiSchedules($alokasi, [
            [
                'tanggal' => '2027-04-05',
                'lokasi_tujuan' => [['nama_tempat' => 'Aula Kantor Camat']],
                'transportasi' => Constants::TRANSPORTASI_KENDARAAN_PRIBADI,
            ],
        ], $pegawai->nip);

        $this->assertSame(1, $res['st_created']);
        /** @var Penugasan $st */
        $st = $res['penugasans'][0];
        $this->assertSame(Constants::NON_SPPD, $st->jenis_surat_tugas);
        $this->assertNull($st->surat_perjadin_id);
    }
}
