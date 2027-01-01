<?php

namespace Tests\Unit;

use App\Models\AlokasiTranslok;
use App\Models\JadwalTranslok;
use App\Models\Kegiatan;
use App\Models\LaporanPerjadin;
use App\Models\Pegawai;
use App\Models\Penugasan;
use App\Models\Setting;
use App\Models\User;
use App\Services\LaporanPerjadinService;
use App\Services\SuratTugas\SuratTugasService;
use App\Services\SuratTugas\TranslokMatrixImportService;
use App\Services\SuratTugas\TranslokScheduleService;
use App\Services\TranslokReminderService;
use App\Supports\Constants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TranslokUxAndReminderMitigationTest extends TestCase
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
        Setting::updateOrCreate(['key' => 'whatsapp_notification_enabled'], ['value' => '1']);

        Role::findOrCreate('super_admin', 'web');
        Role::findOrCreate('bendahara', 'web');
        Role::findOrCreate('pegawai', 'web');

        $this->kepala = Pegawai::factory()->create([
            'nip' => '198001012005011001',
            'nama' => 'Kepala Satker Uji',
            'jabatan' => 'Kepala BPS',
        ]);

        $this->pegawai = Pegawai::factory()->create([
            'nip' => '199105052019021001',
            'nama' => 'Pegawai Lapangan Uji',
            'email' => 'lapangan@bps.go.id',
            'nomor_wa' => '081234567890',
        ]);
    }

    public function test_manual_st_syncs_jadwal_translok_and_batalkan_or_tolak_cleans_it_up(): void
    {
        $kegiatan = Kegiatan::create([
            'id' => 'keg-manual-sync',
            'nama' => 'Survei Sinkronisasi Manual',
            'has_translok' => true,
            'enforce_kuota_translok' => true,
            'jenis_surat_tugas_default' => Constants::PERJALAN_DINAS_DALAM_KOTA,
            'tgl_awal_perjadin' => '2027-05-01',
            'tgl_akhir_perjadin' => '2027-05-31',
        ]);

        $alokasi = AlokasiTranslok::create([
            'kegiatan_id' => $kegiatan->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_PEGAWAI,
            'nip' => $this->pegawai->nip,
            'kuota_translok' => 2,
        ]);

        $stService = app(SuratTugasService::class);

        $created = $stService->create([
            'kegiatan_id' => $kegiatan->id,
            'jenis_surat_tugas' => Constants::PERJALAN_DINAS_DALAM_KOTA,
            'jenis_peserta' => Constants::JENIS_PESERTA_SURAT_TUGAS_PEGAWAI,
            'nips' => [$this->pegawai->nip],
            'tgl_mulai_tugas' => '2027-05-10',
            'tgl_akhir_tugas' => '2027-05-10',
            'tgl_pengajuan_tugas' => '2027-05-10',
            'level_tujuan_penugasan' => Constants::LEVEL_PENUGASAN_NAMA_TEMPAT,
            'nama_tempat_tujuan' => 'Desa Sungai Purun',
            'transportasi' => Constants::TRANSPORTASI_KENDARAAN_PRIBADI,
        ], $this->pegawai->nip);

        $penugasan = $created[0];
        $this->assertSame(1, JadwalTranslok::where('alokasi_translok_id', $alokasi->id)->whereDate('tanggal', '2027-05-10')->count());

        // Batalkan ST -> JadwalTranslok terhapus, kuota & tanggal bebas kembali
        $penugasan->batalkan(checkRole: false);
        $this->assertSame(0, JadwalTranslok::where('alokasi_translok_id', $alokasi->id)->count());

        // Ajukan ulang tanggal sama harus berhasil, lalu tolak() juga harus membersihkan jadwal
        $recreated = $stService->create([
            'kegiatan_id' => $kegiatan->id,
            'jenis_surat_tugas' => Constants::PERJALAN_DINAS_DALAM_KOTA,
            'jenis_peserta' => Constants::JENIS_PESERTA_SURAT_TUGAS_PEGAWAI,
            'nips' => [$this->pegawai->nip],
            'tgl_mulai_tugas' => '2027-05-10',
            'tgl_akhir_tugas' => '2027-05-10',
            'tgl_pengajuan_tugas' => '2027-05-10',
            'level_tujuan_penugasan' => Constants::LEVEL_PENUGASAN_NAMA_TEMPAT,
            'nama_tempat_tujuan' => 'Desa Sungai Purun',
            'transportasi' => Constants::TRANSPORTASI_KENDARAAN_PRIBADI,
        ], $this->pegawai->nip)[0];

        $this->assertSame(1, JadwalTranslok::where('penugasan_id', $recreated->id)->count());
        $recreated->tolak(checkRole: false);
        $this->assertSame(0, JadwalTranslok::where('penugasan_id', $recreated->id)->count());
    }

    public function test_reschedule_and_cancel_schedule_permissions_and_constraints(): void
    {
        $kegiatan = Kegiatan::create([
            'id' => 'keg-resched',
            'nama' => 'Kegiatan Reschedule',
            'has_translok' => true,
            'enforce_kuota_translok' => true,
            'jenis_surat_tugas_default' => Constants::PERJALAN_DINAS_DALAM_KOTA,
            'level_lokasi_pegawai' => Constants::LEVEL_PENUGASAN_NAMA_TEMPAT,
            'tgl_awal_perjadin' => '2027-06-01',
            'tgl_akhir_perjadin' => '2027-06-30',
        ]);

        $alokasi = AlokasiTranslok::create([
            'kegiatan_id' => $kegiatan->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_PEGAWAI,
            'nip' => $this->pegawai->nip,
            'kuota_translok' => 4,
        ]);

        $scheduleService = app(TranslokScheduleService::class);
        $res = $scheduleService->submitPegawaiSchedules($alokasi, [
            ['tanggal' => '2027-06-07', 'lokasi_tujuan' => [['nama_tempat' => 'Desa Satu']]],
            ['tanggal' => '2027-06-10', 'lokasi_tujuan' => [['nama_tempat' => 'Desa Dua']]],
            ['tanggal' => '2027-06-11', 'lokasi_tujuan' => [['nama_tempat' => 'Desa Tiga']]],
        ], $this->pegawai->nip);

        /** @var JadwalTranslok $singleJadwal */
        $singleJadwal = JadwalTranslok::where('alokasi_translok_id', $alokasi->id)->whereDate('tanggal', '2027-06-07')->firstOrFail();
        /** @var JadwalTranslok $multiJadwal */
        $multiJadwal = JadwalTranslok::where('alokasi_translok_id', $alokasi->id)->whereDate('tanggal', '2027-06-10')->firstOrFail();

        $userOwner = User::factory()->create(['email' => $this->pegawai->email]);
        $userOther = User::factory()->create(['email' => 'lain@bps.go.id']);

        // User lain tidak berhak mengubah tanggal
        try {
            $scheduleService->rescheduleSchedule($singleJadwal, '2027-06-08', $userOther);
            $this->fail('Expected ValidationException for unauthorized user');
        } catch (ValidationException) {
            $this->addToAssertionCount(1);
        }

        // Pemilik berhak memindahkan jadwal ST 1 hari DIKIRIM
        $updated = $scheduleService->rescheduleSchedule($singleJadwal, '2027-06-08', $userOwner);
        $this->assertSame('2027-06-08', $updated->tanggal->toDateString());
        $this->assertSame('2027-06-08', Carbon::parse($updated->penugasan?->tgl_mulai_tugas)->toDateString());

        // ST multi-hari tidak bisa diubah lewat reschedule single-row
        try {
            $scheduleService->rescheduleSchedule($multiJadwal, '2027-06-14', $userOwner);
            $this->fail('Expected ValidationException for multi-day ST');
        } catch (ValidationException) {
            $this->addToAssertionCount(1);
        }

        // Pemilik dapat membatalkan jadwal ST 1 hari DIKIRIM
        $this->assertTrue($scheduleService->cancelSchedule($updated, $userOwner));
        $this->assertNull(JadwalTranslok::find($updated->id));
    }

    public function test_reminder_filters_ended_kegiatan_future_schedules_and_groups_fase2_with_cooldown(): void
    {
        config()->set('services.whatsapp.provider', 'aina');
        config()->set('services.whatsapp.aina.base_url', 'https://wa.example.test');
        config()->set('services.whatsapp.aina.api_key', 'test-key');
        Setting::updateOrCreate(['key' => 'whatsapp_notify_perjadin_deadline'], ['value' => '1']);

        Http::fake([
            '*' => Http::response(['status' => 'ok'], 200),
        ]);

        // Kegiatan sudah berakhir -> tidak boleh masuk Fase 1
        $kegSelesai = Kegiatan::create([
            'id' => 'keg-ended',
            'nama' => 'Kegiatan Lama Selesai',
            'has_translok' => true,
            'tgl_awal_perjadin' => now()->subDays(20)->toDateString(),
            'tgl_akhir_perjadin' => now()->subDays(2)->toDateString(),
        ]);
        AlokasiTranslok::create([
            'kegiatan_id' => $kegSelesai->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_PEGAWAI,
            'nip' => $this->pegawai->nip,
            'kuota_translok' => 3,
        ]);

        // Kegiatan masih aktif
        $kegAktif = Kegiatan::create([
            'id' => 'keg-active-rem',
            'nama' => 'Kegiatan Aktif Reminder',
            'has_translok' => true,
            'tgl_awal_perjadin' => now()->subDays(15)->toDateString(),
            'tgl_akhir_perjadin' => now()->addDays(15)->toDateString(),
        ]);
        $alokasiAktif = AlokasiTranslok::create([
            'kegiatan_id' => $kegAktif->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_PEGAWAI,
            'nip' => $this->pegawai->nip,
            'kuota_translok' => 5,
        ]);

        // 2 jadwal sudah jatuh tempo (>= H+7 dari pertama) + 1 jadwal masa depan
        $j1 = JadwalTranslok::create([
            'alokasi_translok_id' => $alokasiAktif->id,
            'kegiatan_id' => $kegAktif->id,
            'tanggal' => now()->subDays(10)->toDateString(),
            'sudah_dikumpulkan' => false,
        ]);
        $j2 = JadwalTranslok::create([
            'alokasi_translok_id' => $alokasiAktif->id,
            'kegiatan_id' => $kegAktif->id,
            'tanggal' => now()->subDays(3)->toDateString(),
            'sudah_dikumpulkan' => false,
        ]);
        $jFuture = JadwalTranslok::create([
            'alokasi_translok_id' => $alokasiAktif->id,
            'kegiatan_id' => $kegAktif->id,
            'tanggal' => now()->addDays(4)->toDateString(),
            'sudah_dikumpulkan' => false,
        ]);

        $reminderService = app(TranslokReminderService::class);
        $incomplete = $reminderService->findIncompleteAllocations();
        $this->assertCount(1, $incomplete);
        $this->assertSame($kegAktif->id, $incomplete->first()['alokasi']->kegiatan_id);

        $uncollected = $reminderService->findUncollectedSchedules();
        $this->assertCount(2, $uncollected);
        $this->assertFalse($uncollected->contains(fn ($i) => $i['jadwal']->id === $jFuture->id));

        // Dry-run tidak boleh mengirim WA atau mengisi timestamp cooldown
        $this->artisan('perjadin:remind-deadlines', ['--dry-run' => true, '--force-weekend' => true])
            ->assertExitCode(0);
        Http::assertNothingSent();
        $this->assertNull($alokasiAktif->fresh()->last_incomplete_reminded_at);

        // Eksekusi nyata: T2 + T6 digabung menjadi 1 digest pagi per pegawai
        $this->artisan('perjadin:remind-deadlines', ['--force-weekend' => true])
            ->assertExitCode(0);
        Http::assertSentCount(1);

        Http::assertSent(function ($request): bool {
            $body = json_encode($request->data()) ?: '';

            return str_contains($body, 'Kegiatan Aktif Reminder')
                && str_contains($body, now()->subDays(10)->toDateString())
                && str_contains($body, now()->subDays(3)->toDateString())
                && ! str_contains($body, now()->addDays(4)->toDateString());
        });

        $this->assertNotNull($alokasiAktif->fresh()->last_incomplete_reminded_at);
        $this->assertNotNull($j1->fresh()->last_uncollected_reminded_at);
        $this->assertNotNull($j2->fresh()->last_uncollected_reminded_at);
        $this->assertNull($jFuture->fresh()->last_uncollected_reminded_at);

        // Panggil ulang tanpa --force -> terlewati oleh cooldown 3 hari
        $this->artisan('perjadin:remind-deadlines', ['--force-weekend' => true])
            ->assertExitCode(0);
        Http::assertSentCount(1);

        // Dengan --force -> mengirim 1 digest lagi
        $this->artisan('perjadin:remind-deadlines', ['--force-weekend' => true, '--force' => true])
            ->assertExitCode(0);
        Http::assertSentCount(2);
    }

    public function test_excel_paste_rejects_ambiguous_duplicate_names_and_accepts_nip(): void
    {
        Pegawai::factory()->create(['nip' => '199501012020011001', 'nama' => 'Budi Santoso']);
        Pegawai::factory()->create(['nip' => '199601012020011002', 'nama' => 'Budi Santoso']);

        $kegiatan = Kegiatan::create([
            'id' => 'keg-dup-name',
            'nama' => 'Kegiatan Nama Ganda',
            'has_translok' => true,
        ]);

        $res = app(TranslokMatrixImportService::class)->importFromSpreadsheetPaste(
            kegiatan: $kegiatan,
            jenisPetugas: AlokasiTranslok::JENIS_PEGAWAI,
            rawText: "Budi Santoso\t2\n199601012020011002\t3"
        );

        $this->assertSame(1, $res['created']);
        $this->assertCount(1, $res['invalid_rows']);
        $this->assertStringContainsString('nama ganda', $res['invalid_rows'][0]);
        $this->assertSame(1, AlokasiTranslok::where('kegiatan_id', $kegiatan->id)->where('nip', '199601012020011002')->count());
    }

    public function test_laporan_perjadin_dispensasi_transitions_from_none_and_respects_override_guard(): void
    {
        $kegiatan = Kegiatan::create([
            'id' => 'keg-dispensasi',
            'nama' => 'Kegiatan Uji Dispensasi',
            'has_translok' => true,
        ]);

        $penugasan = Penugasan::create([
            'nip' => $this->pegawai->nip,
            'kegiatan_id' => $kegiatan->id,
            'nip_pengaju' => $this->pegawai->nip,
            'level_tujuan_penugasan' => Constants::LEVEL_PENUGASAN_NAMA_TEMPAT,
            'nama_tempat_tujuan' => 'Kantor Desa',
            'tgl_mulai_tugas' => '2026-01-05',
            'tgl_akhir_tugas' => '2026-01-05',
            'tgl_pengajuan_tugas' => '2026-01-05',
            'jenis_peserta' => Constants::JENIS_PESERTA_SURAT_TUGAS_PEGAWAI,
            'grup_id' => Penugasan::getGrupId(),
            'jenis_surat_tugas' => Constants::PERJALAN_DINAS_DALAM_KOTA,
            'plh_id' => $this->kepala->nip,
        ]);

        $service = app(LaporanPerjadinService::class);

        // 1. Simpan draft awal -> status_dispensasi = NONE, dan status_dispensasi palsu di payload diabaikan
        $service->upsert($penugasan, [
            'mode_laporan' => 'periodik',
            'uraian_kegiatan' => 'Draft awal',
            'status_dispensasi' => LaporanPerjadin::DISPENSASI_DISETUJUI,
        ]);
        $this->assertSame(LaporanPerjadin::DISPENSASI_NONE, $penugasan->fresh('laporanPerjadin')->laporanPerjadin->status_dispensasi);

        // 2. Ajukan pencairan terlambat -> harus otomatis naik dari NONE ke MENUNGGU_PPK
        $service->upsert($penugasan->fresh(), [
            'mode_laporan' => 'periodik',
            'uraian_kegiatan' => 'Final submit',
            'submit_pencairan' => true,
            'alasan_keterlambatan' => 'Menunggu kelengkapan visum desa',
        ]);
        $this->assertSame(LaporanPerjadin::DISPENSASI_MENUNGGU_PPK, $penugasan->fresh('laporanPerjadin')->laporanPerjadin->status_dispensasi);

        // 3. Cetak SPTJM membaca config('satker.nama') & config('satker.ibukota')
        config()->set('satker.nama', 'BPS Kabupaten Uji Coba');
        config()->set('satker.ibukota', 'Kota Uji');
        $response = $this->get("/cetak/laporan-perjadin/{$penugasan->id}/sptjm");
        $response->assertStatus(200);
        $response->assertSee('BPS KABUPATEN UJI COBA');
        $response->assertSee('Kota Uji');
    }

    public function test_monitoring_translok_visibility_scope_and_submit_ownership(): void
    {
        $pj = Pegawai::factory()->create(['nip' => '198801012015011001', 'email' => 'pj@bps.go.id', 'nama' => 'PJ Kegiatan']);
        $pegOther = Pegawai::factory()->create(['nip' => '199701012022011001', 'email' => 'other@bps.go.id', 'nama' => 'Pegawai Lain']);

        $keg = Kegiatan::create([
            'id' => 'keg-scope',
            'nama' => 'Kegiatan Scope',
            'has_translok' => true,
            'pj_kegiatan_id' => $pj->nip,
        ]);

        $alokasiOwn = AlokasiTranslok::create([
            'kegiatan_id' => $keg->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_PEGAWAI,
            'nip' => $this->pegawai->nip,
            'kuota_translok' => 2,
        ]);
        $alokasiOther = AlokasiTranslok::create([
            'kegiatan_id' => $keg->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_PEGAWAI,
            'nip' => $pegOther->nip,
            'kuota_translok' => 2,
        ]);

        JadwalTranslok::create(['alokasi_translok_id' => $alokasiOwn->id, 'kegiatan_id' => $keg->id, 'tanggal' => '2027-07-01']);
        JadwalTranslok::create(['alokasi_translok_id' => $alokasiOther->id, 'kegiatan_id' => $keg->id, 'tanggal' => '2027-07-02']);

        $userOwn = User::factory()->create(['email' => $this->pegawai->email]);
        $userPj = User::factory()->create(['email' => $pj->email]);
        $userBendahara = User::factory()->create(['email' => 'bendahara@bps.go.id']);
        $userBendahara->assignRole('bendahara');

        $this->assertSame(1, TranslokScheduleService::scopeVisibleForUser(JadwalTranslok::query(), $userOwn)->count());
        $this->assertSame(2, TranslokScheduleService::scopeVisibleForUser(JadwalTranslok::query(), $userPj)->count());
        $this->assertSame(2, TranslokScheduleService::scopeVisibleForUser(JadwalTranslok::query(), $userBendahara)->count());

        $this->assertTrue(TranslokScheduleService::canSubmitForAlokasi($userOwn, $alokasiOwn));
        $this->assertFalse(TranslokScheduleService::canSubmitForAlokasi($userOwn, $alokasiOther));
    }
}
