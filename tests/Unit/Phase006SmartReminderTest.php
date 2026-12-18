<?php

namespace Tests\Unit;

use App\Models\AlokasiTranslok;
use App\Models\JadwalTranslok;
use App\Models\Kegiatan;
use App\Models\LaporanPerjadin;
use App\Models\NomorSurat;
use App\Models\Pegawai;
use App\Models\Penugasan;
use App\Models\RiwayatPengajuan;
use App\Models\Setting;
use App\Models\User;
use App\Services\LaporanPerjadinService;
use App\Services\SuratTugas\TranslokDeepLinkService;
use App\Services\SuratTugas\TranslokScheduleService;
use App\Services\TranslokReminderService;
use App\Supports\Constants;
use App\Supports\TanggalMerah;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class Phase006SmartReminderTest extends TestCase
{
    use RefreshDatabase;

    protected Pegawai $pj;

    protected Pegawai $pegawai;

    protected Pegawai $ppk;

    protected User $userPj;

    protected User $userPegawai;

    protected User $userPpk;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::updateOrCreate(['key' => 'whatsapp_notification_enabled'], ['value' => '1']);
        Setting::updateOrCreate(['key' => 'whatsapp_notify_perjadin_deadline'], ['value' => '1']);
        Setting::updateOrCreate(['key' => 'whatsapp_notify_perjadin_visum'], ['value' => '1']);
        Setting::updateOrCreate(['key' => 'whatsapp_notify_perjadin_pj_digest'], ['value' => '1']);

        config()->set('services.whatsapp.provider', 'aina');
        config()->set('services.whatsapp.aina.base_url', 'https://wa.example.test');
        config()->set('services.whatsapp.aina.api_key', 'test-key');
        config()->set('pwa.enabled', true);
        config()->set('pwa.url', 'https://pwa.example.test');

        $this->pj = Pegawai::factory()->create([
            'nip' => '198801012015011001',
            'nama' => 'PJ Pengingat',
            'email' => 'pj.remind@bps.go.id',
            'nomor_wa' => '081200000001',
        ]);

        $this->pegawai = Pegawai::factory()->create([
            'nip' => '199301012020011002',
            'nama' => 'Petugas Lapangan',
            'email' => 'petugas.remind@bps.go.id',
            'nomor_wa' => '081200000002',
        ]);

        $this->ppk = Pegawai::factory()->create([
            'nip' => '198501012010011003',
            'nama' => 'PPK Pengingat',
            'email' => 'ppk.remind@bps.go.id',
            'nomor_wa' => '081200000003',
        ]);

        $this->userPj = User::factory()->create(['email' => $this->pj->email]);
        $this->userPegawai = User::factory()->create(['email' => $this->pegawai->email]);
        $this->userPpk = User::factory()->create(['email' => $this->ppk->email]);
        $ppkRole = Role::firstOrCreate(['name' => 'ppk', 'guard_name' => 'web']);
        $this->userPpk->assignRole($ppkRole);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        TanggalMerah::$tanggalMerahDates = null;
        parent::tearDown();
    }

    public function test_t3_friday_and_holiday_lookback_and_non_sppd_omits_visum(): void
    {
        Http::fake(['*' => Http::response(['status' => 'ok'], 200)]);

        // Kamis 2027-07-01 sebelum Jumat 2027-07-02 (libur nasional buatan) -> tugas Senin 2027-07-05
        TanggalMerah::$tanggalMerahDates = ['2027-07-02'];
        Carbon::setTestNow(Carbon::parse('2027-07-01 15:30:00'));

        $kegSppd = Kegiatan::create([
            'id' => 'keg-t3-sppd',
            'nama' => 'Survei SPPD',
            'has_translok' => true,
            'jenis_surat_tugas_default' => Constants::PERJALAN_DINAS_DALAM_KOTA,
        ]);
        $alokasiSppd = AlokasiTranslok::create([
            'kegiatan_id' => $kegSppd->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_PEGAWAI,
            'nip' => $this->pegawai->nip,
            'kuota_translok' => 2,
        ]);
        $penugasanMulti = Penugasan::create([
            'nip' => $this->pegawai->nip,
            'kegiatan_id' => $kegSppd->id,
            'tgl_pengajuan_tugas' => '2027-07-01',
            'tgl_mulai_tugas' => '2027-07-05',
            'tgl_akhir_tugas' => '2027-07-06',
            'jenis_surat_tugas' => Constants::PERJALAN_DINAS_DALAM_KOTA,
            'jenis_peserta' => Constants::JENIS_PESERTA_SURAT_TUGAS_PEGAWAI,
            'nip_pengaju' => $this->pegawai->nip,
            'plh_id' => $this->pj->nip,
        ]);
        RiwayatPengajuan::create([
            'penugasan_id' => $penugasanMulti->id,
            'status' => Constants::STATUS_PENGAJUAN_DISETUJUI,
            'last_status_timestamp' => now(),
        ]);

        // 2 hari berurutan pada 1 ST -> hanya hari pertama (07-05) yang diingatkan
        $jMonday = JadwalTranslok::create([
            'alokasi_translok_id' => $alokasiSppd->id,
            'kegiatan_id' => $kegSppd->id,
            'penugasan_id' => $penugasanMulti->id,
            'tanggal' => '2027-07-05',
        ]);
        $jTuesday = JadwalTranslok::create([
            'alokasi_translok_id' => $alokasiSppd->id,
            'kegiatan_id' => $kegSppd->id,
            'penugasan_id' => $penugasanMulti->id,
            'tanggal' => '2027-07-06',
        ]);

        $kegNonSppdTanpaTranslok = Kegiatan::create([
            'id' => 'keg-t3-non-sppd-tanpa-translok',
            'nama' => 'Rapat Non-SPPD',
            'has_translok' => false,
            'jenis_surat_tugas_default' => Constants::NON_SPPD,
        ]);
        $alokasiNon = AlokasiTranslok::create([
            'kegiatan_id' => $kegNonSppdTanpaTranslok->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_PEGAWAI,
            'nip' => $this->pegawai->nip,
            'kuota_translok' => 1,
        ]);
        $jNon = JadwalTranslok::create([
            'alokasi_translok_id' => $alokasiNon->id,
            'kegiatan_id' => $kegNonSppdTanpaTranslok->id,
            'tanggal' => '2027-07-05',
        ]);

        $kegNonSppdTranslok = Kegiatan::create([
            'id' => 'keg-t3-non-sppd-translok',
            'nama' => 'Lapangan Non-SPPD Translok',
            'has_translok' => true,
            'jenis_surat_tugas_default' => Constants::NON_SPPD,
        ]);
        $alokasiNonTranslok = AlokasiTranslok::create([
            'kegiatan_id' => $kegNonSppdTranslok->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_PEGAWAI,
            'nip' => $this->pegawai->nip,
            'kuota_translok' => 1,
        ]);
        $jNonTranslok = JadwalTranslok::create([
            'alokasi_translok_id' => $alokasiNonTranslok->id,
            'kegiatan_id' => $kegNonSppdTranslok->id,
            'tanggal' => '2027-07-05',
        ]);

        $this->artisan('perjadin:remind-field-check', ['--window' => 'h1'])
            ->assertExitCode(0);

        Http::assertSentCount(3);
        Http::assertSent(function ($req): bool {
            $msg = (string) ($req->data()['message'] ?? '');

            return str_contains($msg, 'Survei SPPD')
                && str_contains(strtolower($msg), 'visum')
                && str_contains($msg, 'Surat Tugas / SPD');
        });
        Http::assertSent(function ($req): bool {
            $msg = (string) ($req->data()['message'] ?? '');

            return str_contains($msg, 'Rapat Non-SPPD')
                && ! str_contains(strtolower($msg), 'visum')
                && ! str_contains($msg, 'SPD');
        });
        Http::assertSent(function ($req): bool {
            $msg = (string) ($req->data()['message'] ?? '');

            return str_contains($msg, 'Lapangan Non-SPPD Translok')
                && str_contains(strtolower($msg), 'visum')
                && ! str_contains($msg, 'SPD');
        });

        $this->assertNotNull($jMonday->fresh()->reminded_h1_at);
        $this->assertNull($jTuesday->fresh()->reminded_h1_at);
        $this->assertNotNull($jNon->fresh()->reminded_h1_at);
        $this->assertNotNull($jNonTranslok->fresh()->reminded_h1_at);

        // Pemanggilan ulang di hari yang sama terdedup
        $this->artisan('perjadin:remind-field-check', ['--window' => 'h1'])
            ->assertExitCode(0);
        Http::assertSentCount(3);
    }

    public function test_t4a_t4b_visum_stamped_and_http_failure_guard(): void
    {
        TanggalMerah::$tanggalMerahDates = [];
        Carbon::setTestNow(Carbon::parse('2027-07-07 14:00:00')); // Rabu

        $keg = Kegiatan::create([
            'id' => 'keg-h0',
            'nama' => 'Pencacahan H0',
            'has_translok' => true,
            'jenis_surat_tugas_default' => Constants::PERJALAN_DINAS_DALAM_KOTA,
        ]);
        $alokasi = AlokasiTranslok::create([
            'kegiatan_id' => $keg->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_PEGAWAI,
            'nip' => $this->pegawai->nip,
            'kuota_translok' => 2,
        ]);
        $jadwal = JadwalTranslok::create([
            'alokasi_translok_id' => $alokasi->id,
            'kegiatan_id' => $keg->id,
            'tanggal' => '2027-07-07',
        ]);

        // HTTP 500 tidak boleh menandai reminded_h0_pagi_at
        Http::fake(['*' => Http::response(['error' => 'gateway down'], 500)]);
        $this->artisan('perjadin:remind-field-check', ['--window' => 'h0_pagi'])
            ->assertExitCode(0);
        $this->assertNull($jadwal->fresh()->reminded_h0_pagi_at);

        // Tandai visum dicap -> T4b (h0_siang) harus melewati jadwal SPPD ini
        app(TranslokScheduleService::class)->markVisumStamped($jadwal, $this->userPegawai);
        $this->assertNotNull($jadwal->fresh()->visum_dicap_at);

        Http::fake(['*' => Http::response(['status' => 'ok'], 200)]);
        $this->artisan('perjadin:remind-field-check', ['--window' => 'h0_siang'])
            ->assertExitCode(0);
        Http::assertNothingSent();

        // Toggle nonaktif memblokir h0_pagi
        Setting::updateOrCreate(['key' => 'whatsapp_notify_perjadin_visum'], ['value' => '0']);
        $this->artisan('perjadin:remind-field-check', ['--window' => 'h0_pagi'])
            ->assertExitCode(0);
        Http::assertNothingSent();

        // Non-SPPD ber-translok mengizinkan markVisumStamped, sedangkan Non-SPPD tanpa translok menolak
        $kegNonTranslok = Kegiatan::create([
            'id' => 'keg-non-visum-translok',
            'nama' => 'Non SPPD Ber-Translok',
            'has_translok' => true,
            'jenis_surat_tugas_default' => Constants::NON_SPPD,
        ]);
        $alokasiNonTranslok = AlokasiTranslok::create([
            'kegiatan_id' => $kegNonTranslok->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_PEGAWAI,
            'nip' => $this->pegawai->nip,
            'kuota_translok' => 1,
        ]);
        $jadwalNonTranslok = JadwalTranslok::create([
            'alokasi_translok_id' => $alokasiNonTranslok->id,
            'kegiatan_id' => $kegNonTranslok->id,
            'tanggal' => '2027-07-07',
        ]);
        app(TranslokScheduleService::class)->markVisumStamped($jadwalNonTranslok, $this->userPegawai);
        $this->assertNotNull($jadwalNonTranslok->fresh()->visum_dicap_at);

        $kegNon = Kegiatan::create([
            'id' => 'keg-non-visum',
            'nama' => 'Non SPPD Tanpa Translok',
            'has_translok' => false,
            'jenis_surat_tugas_default' => Constants::NON_SPPD,
        ]);
        $alokasiNon = AlokasiTranslok::create([
            'kegiatan_id' => $kegNon->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_PEGAWAI,
            'nip' => $this->pegawai->nip,
            'kuota_translok' => 1,
        ]);
        $jadwalNon = JadwalTranslok::create([
            'alokasi_translok_id' => $alokasiNon->id,
            'kegiatan_id' => $kegNon->id,
            'tanggal' => '2027-07-07',
        ]);

        $this->expectException(ValidationException::class);
        app(TranslokScheduleService::class)->markVisumStamped($jadwalNon, $this->userPegawai);
    }

    public function test_consolidated_morning_digest_adaptive_cadence_and_status_aware_copy(): void
    {
        TanggalMerah::$tanggalMerahDates = [];
        Carbon::setTestNow(Carbon::parse('2027-07-14 08:00:00')); // Rabu

        Http::fake(['*' => Http::response(['status' => 'ok'], 200)]);

        // 1. Kegiatan T2 (belum isi tanggal) dengan target_pengumpulan_at H+2 (ritme adaptif 1 hari)
        $kegT2 = Kegiatan::create([
            'id' => 'keg-digest-t2',
            'nama' => 'Kegiatan Digest T2',
            'has_translok' => true,
            'tgl_awal_perjadin' => '2027-07-01',
            'tgl_akhir_perjadin' => '2027-07-30',
            'target_pengumpulan_at' => '2027-07-16',
        ]);
        $alokasiT2 = AlokasiTranslok::create([
            'kegiatan_id' => $kegT2->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_PEGAWAI,
            'nip' => $this->pegawai->nip,
            'kuota_translok' => 3,
            'last_incomplete_reminded_at' => now()->subDays(2), // > 1 hari (urgent), tetap lolos
        ]);

        // 2. Kegiatan T5 (baru turun kemarin 2027-07-13) dengan laporan selesai
        $kegT5 = Kegiatan::create([
            'id' => 'keg-digest-t5',
            'nama' => 'Kegiatan Digest T5',
            'has_translok' => true,
            'jenis_surat_tugas_default' => Constants::PERJALAN_DINAS_DALAM_KOTA,
            'tgl_awal_perjadin' => '2027-07-01',
            'tgl_akhir_perjadin' => '2027-07-30',
        ]);
        $alokasiT5 = AlokasiTranslok::create([
            'kegiatan_id' => $kegT5->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_PEGAWAI,
            'nip' => $this->pegawai->nip,
            'kuota_translok' => 1,
        ]);
        $noStT5 = NomorSurat::create([
            'nomor' => 7001,
            'jenis' => Constants::JENIS_NOMOR_SURAT_TUGAS,
            'tanggal_nomor' => '2027-07-12',
            'tahun' => 2027,
        ]);
        $penT5 = Penugasan::create([
            'nip' => $this->pegawai->nip,
            'kegiatan_id' => $kegT5->id,
            'tgl_pengajuan_tugas' => '2027-07-12',
            'tgl_mulai_tugas' => '2027-07-13',
            'tgl_akhir_tugas' => '2027-07-13',
            'jenis_surat_tugas' => Constants::PERJALAN_DINAS_DALAM_KOTA,
            'jenis_peserta' => Constants::JENIS_PESERTA_SURAT_TUGAS_PEGAWAI,
            'surat_tugas_id' => $noStT5->id,
            'nip_pengaju' => $this->pegawai->nip,
            'plh_id' => $this->pj->nip,
        ]);
        RiwayatPengajuan::create([
            'penugasan_id' => $penT5->id,
            'status' => Constants::STATUS_PENGAJUAN_DISETUJUI,
            'last_status_timestamp' => now(),
        ]);
        LaporanPerjadin::create([
            'penugasan_id' => $penT5->id,
            'tanggal_laporan' => '2027-07-13',
            'hasil_kegiatan' => ['tabel_kegiatan' => [['uraian_kegiatan' => 'Sudah selesai']]],
        ]);
        $jadwalT5 = JadwalTranslok::create([
            'alokasi_translok_id' => $alokasiT5->id,
            'kegiatan_id' => $kegT5->id,
            'penugasan_id' => $penT5->id,
            'tanggal' => '2027-07-13',
        ]);

        // 3. Kegiatan T6 (H+4, belum ada laporan) & T8 (batas 1 bulan H-3 -> 2027-06-17 + 1 bulan = 2027-07-17)
        $kegT6 = Kegiatan::create([
            'id' => 'keg-digest-t6',
            'nama' => 'Kegiatan Digest T6',
            'has_translok' => true,
            'jenis_surat_tugas_default' => Constants::PERJALAN_DINAS_DALAM_KOTA,
            'tgl_awal_perjadin' => '2027-06-01',
            'tgl_akhir_perjadin' => '2027-07-30',
        ]);
        $alokasiT6 = AlokasiTranslok::create([
            'kegiatan_id' => $kegT6->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_PEGAWAI,
            'nip' => $this->pegawai->nip,
            'kuota_translok' => 1,
        ]);
        $noStT6 = NomorSurat::create([
            'nomor' => 7002,
            'jenis' => Constants::JENIS_NOMOR_SURAT_TUGAS,
            'tanggal_nomor' => '2027-06-16',
            'tahun' => 2027,
        ]);
        $penT6 = Penugasan::create([
            'nip' => $this->pegawai->nip,
            'kegiatan_id' => $kegT6->id,
            'tgl_pengajuan_tugas' => '2027-06-16',
            'tgl_mulai_tugas' => '2027-06-17',
            'tgl_akhir_tugas' => '2027-06-17',
            'jenis_surat_tugas' => Constants::PERJALAN_DINAS_DALAM_KOTA,
            'jenis_peserta' => Constants::JENIS_PESERTA_SURAT_TUGAS_PEGAWAI,
            'surat_tugas_id' => $noStT6->id,
            'nip_pengaju' => $this->pegawai->nip,
            'plh_id' => $this->pj->nip,
        ]);
        RiwayatPengajuan::create([
            'penugasan_id' => $penT6->id,
            'status' => Constants::STATUS_PENGAJUAN_DISETUJUI,
            'last_status_timestamp' => now(),
        ]);
        $jadwalT6 = JadwalTranslok::create([
            'alokasi_translok_id' => $alokasiT6->id,
            'kegiatan_id' => $kegT6->id,
            'penugasan_id' => $penT6->id,
            'tanggal' => '2027-06-17',
        ]);

        // Jalankan digest pagi -> tepat 1 pesan berisi T2, T5, T6, dan T8!
        $this->artisan('perjadin:remind-deadlines')->assertExitCode(0);

        Http::assertSentCount(1);
        Http::assertSent(function ($req): bool {
            $msg = (string) ($req->data()['message'] ?? '');

            return str_contains($msg, '1. Jadwal Translok Belum Lengkap')
                && str_contains($msg, '2. Tindak Lanjut Baru Turun Lapangan (H+1)')
                && str_contains($msg, '3. Berkas Translok Belum Dikumpulkan')
                && str_contains($msg, '4. Mendekati Batas Pengajuan 1 Bulan (SPTJM)')
                && str_contains($msg, 'Laporan selesai')
                && str_contains($msg, 'Laporan belum dibuat');
        });

        $this->assertNotNull($alokasiT2->fresh()->last_incomplete_reminded_at);
        $this->assertNotNull($jadwalT5->fresh()->reminded_h1_post_at);
        $this->assertNotNull($jadwalT6->fresh()->last_uncollected_reminded_at);
    }

    public function test_t1_batch_matrix_t7_pj_summary_nudge_and_t9_dispensasi_alerts(): void
    {
        TanggalMerah::$tanggalMerahDates = [];
        Carbon::setTestNow(Carbon::parse('2027-07-15 08:30:00')); // Kamis

        Http::fake(['*' => Http::response(['status' => 'ok'], 200)]);

        $keg = Kegiatan::create([
            'id' => 'keg-pj-full',
            'nama' => 'Kegiatan Rekap PJ',
            'pj_kegiatan_id' => $this->pj->nip,
            'has_translok' => true,
            'tgl_awal_perjadin' => '2027-07-01',
            'tgl_akhir_perjadin' => '2027-07-30',
            'target_pengumpulan_at' => '2027-07-20',
        ]);
        $alokasi = AlokasiTranslok::create([
            'kegiatan_id' => $keg->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_PEGAWAI,
            'nip' => $this->pegawai->nip,
            'kuota_translok' => 2,
        ]);
        $jadwal = JadwalTranslok::create([
            'alokasi_translok_id' => $alokasi->id,
            'kegiatan_id' => $keg->id,
            'tanggal' => '2027-07-10',
        ]);

        // T1 batch: kirim pertama -> 1 sent; kirim kedua onlyUnnotified=true -> 0 sent, 1 skipped
        $reminderService = app(TranslokReminderService::class);
        $res1 = $reminderService->notifyMatrixAllocations($keg, true);
        $this->assertSame(1, $res1['sent']);
        $this->assertNotNull($alokasi->fresh()->last_notified_at);

        $res2 = $reminderService->notifyMatrixAllocations($keg, true);
        $this->assertSame(0, $res2['sent']);
        $this->assertSame(1, $res2['skipped']);

        // T7 rekap PJ terjadwal (Kamis)
        $this->artisan('perjadin:remind-pj-summary')->assertExitCode(0);
        $this->assertNotNull($keg->fresh()->last_pj_digest_at);
        Http::assertSentCount(2);

        // T7 manual nudge + cooldown 24 jam
        $this->assertTrue($reminderService->nudgeJadwal($jadwal, $this->userPj));
        $this->assertNotNull($jadwal->fresh()->last_nudged_at);

        try {
            $reminderService->nudgeJadwal($jadwal->fresh(), $this->userPj);
            $this->fail('Expected ValidationException on 24h nudge cooldown');
        } catch (ValidationException) {
            $this->addToAssertionCount(1);
        }

        // T9 dispensasi PPK: submit terlambat -> notif PPK; putuskan -> notif Pegawai
        $lateNoSt = NomorSurat::create([
            'nomor' => 7099,
            'jenis' => Constants::JENIS_NOMOR_SURAT_TUGAS,
            'tanggal_nomor' => '2027-05-01',
            'tahun' => 2027,
        ]);
        $latePen = Penugasan::create([
            'nip' => $this->pegawai->nip,
            'kegiatan_id' => $keg->id,
            'tgl_pengajuan_tugas' => '2027-05-01',
            'tgl_mulai_tugas' => '2027-05-02',
            'tgl_akhir_tugas' => '2027-05-02',
            'jenis_surat_tugas' => Constants::PERJALAN_DINAS_DALAM_KOTA,
            'jenis_peserta' => Constants::JENIS_PESERTA_SURAT_TUGAS_PEGAWAI,
            'surat_tugas_id' => $lateNoSt->id,
            'nip_pengaju' => $this->pegawai->nip,
            'plh_id' => $this->pj->nip,
        ]);

        $laporanService = app(LaporanPerjadinService::class);
        $laporanService->submitPencairan($latePen, 'Menunggu visum desa');
        Http::assertSent(fn ($req): bool => str_contains((string) ($req->data()['message'] ?? ''), 'Permohonan Dispensasi'));

        $laporanService->decideDispensasi($latePen, LaporanPerjadin::DISPENSASI_DISETUJUI);
        Http::assertSent(fn ($req): bool => str_contains((string) ($req->data()['message'] ?? ''), 'DISETUJUI PPK'));

        $this->assertTrue(TranslokDeepLinkService::requiresVisum(Constants::PERJALAN_DINAS_DALAM_KOTA));
        $this->assertFalse(TranslokDeepLinkService::requiresVisum(Constants::NON_SPPD));
        $this->assertTrue(TranslokDeepLinkService::requiresVisum(Constants::NON_SPPD, true));
        $this->assertFalse(TranslokDeepLinkService::requiresVisum(Constants::NON_SPPD, false));
        $this->assertTrue(TranslokDeepLinkService::requiresVisum(Constants::PERJALAN_DINAS_DALAM_KOTA, false));
        $this->assertTrue(TranslokDeepLinkService::requiresSpd(Constants::PERJALAN_DINAS_DALAM_KOTA));
        $this->assertFalse(TranslokDeepLinkService::requiresSpd(Constants::NON_SPPD));
    }
}
