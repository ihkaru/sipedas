<?php

namespace Tests\Feature;

use App\Models\Kegiatan;
use App\Models\LaporanPerjadin;
use App\Models\Pegawai;
use App\Models\Penugasan;
use App\Models\RiwayatPengajuan;
use App\Models\Setting;
use App\Models\User;
use App\Services\PerjadinDeadlineService;
use App\Services\SuratTugas\TranslokDeepLinkService;
use App\Services\WhatsappNotifier;
use App\Supports\Constants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Phase007TransitionGuardrailTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_pwa_defaults_are_disabled_and_empty_and_auth_endpoints_return_503(): void
    {
        $this->assertFalse(config('pwa.enabled'));
        $this->assertSame('', config('pwa.url'));
        $this->assertSame([], config('pwa.allowed_redirect_urls'));

        $this->assertFalse(TranslokDeepLinkService::isPwaActive());
        $this->assertStringNotContainsString('localhost:5173', TranslokDeepLinkService::baseAppUrl());
        $this->assertSame(rtrim((string) config('app.url'), '/'), TranslokDeepLinkService::baseAppUrl());

        $this->getJson('/api/pwa/auth/config')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.pwa_enabled', false);

        config()->set('satker.auth.mode', 'hybrid');

        $user = User::factory()->create();
        $pwaToken = $user->createToken('test-pwa', [(string) config('pwa.token_ability', 'pwa')])->plainTextToken;

        $this->postJson('/api/pwa/auth/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertStatus(503)->assertJsonPath('success', false);

        $this->postJson('/api/pwa/auth/exchange', [
            'code' => 'dummy',
        ])->assertStatus(503)->assertJsonPath('success', false);

        $this->get('/pwa/sso/start')->assertStatus(503);
        $this->actingAs($user)->get('/pwa/sso/complete')->assertStatus(503);
        $this->withToken($pwaToken)->getJson('/api/pwa/auth/me')->assertStatus(503);

        // Even when PWA is enabled without PWA_URL / allowed_redirect_urls, /pwa/sso/start rejects empty redirect (400)
        config()->set('pwa.enabled', true);
        config()->set('pwa.url', '');
        config()->set('pwa.allowed_redirect_urls', []);

        $this->get('/pwa/sso/start')->assertStatus(400);
    }

    public function test_perjadin_wa_reminder_toggles_default_to_opt_in_false(): void
    {
        foreach (WhatsappNotifier::DEFAULT_DISABLED_EVENTS as $eventKey) {
            $this->assertFalse(WhatsappNotifier::isEventEnabled($eventKey));
            $this->assertFalse((bool) Setting::get($eventKey));
        }

        $this->assertTrue(WhatsappNotifier::isEventEnabled('whatsapp_notify_st_baru'));
        $this->assertTrue(WhatsappNotifier::isEventEnabled('whatsapp_notify_pengajuan_baru'));

        Setting::updateOrCreate(['key' => 'whatsapp_notification_enabled'], ['value' => '1']);
        config()->set('services.whatsapp.provider', 'aina');
        config()->set('services.whatsapp.aina.base_url', 'https://wa.example.test');
        config()->set('services.whatsapp.aina.api_key', 'test-key');
        Http::fake(['*' => Http::response(['status' => 'ok'], 200)]);

        $suppressed = WhatsappNotifier::send('081234567890', 'Uji', 'whatsapp_notify_perjadin_deadline');
        $this->assertNull($suppressed);
        Http::assertNothingSent();

        Setting::updateOrCreate(['key' => 'whatsapp_notify_perjadin_deadline'], ['value' => '1']);
        $sent = WhatsappNotifier::send('081234567890', 'Uji', 'whatsapp_notify_perjadin_deadline');
        $this->assertNotNull($sent);
        Http::assertSentCount(1);
    }

    public function test_deadline_cutoff_excludes_legacy_penugasan_from_t8_reminders(): void
    {
        $pegawai = Pegawai::factory()->create(['nip' => '199101012020011001', 'nama' => 'Pegawai Cutoff']);
        $plh = Pegawai::factory()->create(['nip' => '198101012010011001', 'nama' => 'PPK Cutoff']);
        $kegiatan = Kegiatan::create(['id' => 'keg-cutoff-test', 'nama' => 'Kegiatan Uji Cutoff']);

        $makeSt = function (string $tglAkhir, string $status) use ($pegawai, $plh, $kegiatan): Penugasan {
            $penugasan = Penugasan::create([
                'nip' => $pegawai->nip,
                'kegiatan_id' => $kegiatan->id,
                'tgl_mulai_tugas' => $tglAkhir,
                'tgl_akhir_tugas' => $tglAkhir,
                'nip_pengaju' => $pegawai->nip,
                'jenis_surat_tugas' => Constants::PERJALAN_DINAS_DALAM_KOTA,
                'jenis_peserta' => Constants::JENIS_PESERTA_SURAT_TUGAS_PEGAWAI,
                'plh_id' => $plh->nip,
            ]);

            RiwayatPengajuan::create([
                'penugasan_id' => $penugasan->id,
                'status' => $status,
                'last_status_timestamp' => now(),
            ]);

            return $penugasan;
        };

        $makeSt('2026-12-23', Constants::STATUS_PENGAJUAN_DISETUJUI);
        $makeSt('2026-12-23', Constants::STATUS_PENGAJUAN_DIKUMPULKAN);
        $penugasanC = $makeSt('2027-01-05', Constants::STATUS_PENGAJUAN_DISETUJUI);

        $service = app(PerjadinDeadlineService::class);

        config()->set('dokter_v.reminders.deadline_cutoff_date', null);
        $withoutCutoff = $service->findDueForReminder(Carbon::parse('2027-01-20 08:00:00'), [3], false);
        $this->assertCount(2, $withoutCutoff);

        config()->set('dokter_v.reminders.deadline_cutoff_date', '2027-01-01');
        $withCutoff = $service->findDueForReminder(Carbon::parse('2027-01-20 08:00:00'), [3], false);
        $this->assertCount(0, $withCutoff);

        config()->set('dokter_v.reminders.deadline_cutoff_date', '2027-01-05');
        $exactBoundary = $service->findDueForReminder(Carbon::parse('2027-02-02 08:00:00'), [3], false);
        $this->assertCount(1, $exactBoundary);
        $this->assertSame($penugasanC->id, $exactBoundary->first()['penugasan']->id);
    }

    public function test_evaluate_and_blade_treat_legacy_dicairkan_and_pre_cutoff_dikumpulkan_as_settled(): void
    {
        $pegawai = Pegawai::factory()->create(['nip' => '199202022020011002', 'nama' => 'Pegawai Eval']);
        $plh = Pegawai::factory()->create(['nip' => '198202022010011002', 'nama' => 'PPK Eval']);
        $kegiatan = Kegiatan::create(['id' => 'keg-eval-test', 'nama' => 'Kegiatan Uji Evaluasi']);

        $makeSt = function (string $tglAkhir, string $status) use ($pegawai, $plh, $kegiatan): Penugasan {
            $penugasan = Penugasan::create([
                'nip' => $pegawai->nip,
                'kegiatan_id' => $kegiatan->id,
                'tgl_mulai_tugas' => $tglAkhir,
                'tgl_akhir_tugas' => $tglAkhir,
                'nip_pengaju' => $pegawai->nip,
                'jenis_surat_tugas' => Constants::PERJALAN_DINAS_DALAM_KOTA,
                'jenis_peserta' => Constants::JENIS_PESERTA_SURAT_TUGAS_PEGAWAI,
                'plh_id' => $plh->nip,
            ]);

            RiwayatPengajuan::create([
                'penugasan_id' => $penugasan->id,
                'status' => $status,
                'last_status_timestamp' => now(),
            ]);

            return $penugasan->fresh(['riwayatPengajuan', 'laporanPerjadin']);
        };

        $service = app(PerjadinDeadlineService::class);
        $asOf = Carbon::parse('2027-03-01 10:00:00');

        // 1. Old DICAIRKAN without diajukan_pencairan_at -> settled even with cutoff = null
        config()->set('dokter_v.reminders.deadline_cutoff_date', null);
        $oldDicairkan = $makeSt('2025-06-10', Constants::STATUS_PENGAJUAN_DICAIRKAN);
        $dicairkanEval = $service->evaluate($oldDicairkan, null, $asOf);
        $this->assertSame('SELESAI_DIAJUKAN', $dicairkanEval['status_tenggat']);
        $this->assertFalse($dicairkanEval['is_terlambat']);
        $this->assertFalse($dicairkanEval['wajib_sptjm']);

        // 2. Old DIKUMPULKAN (2026-11-10) without diajukan_pencairan_at: TERLAMBAT without cutoff, settled with 2027-01-01 cutoff
        $oldDikumpulkan = $makeSt('2026-11-10', Constants::STATUS_PENGAJUAN_DIKUMPULKAN);
        $noCutoffEval = $service->evaluate($oldDikumpulkan, null, $asOf);
        $this->assertSame('TERLAMBAT', $noCutoffEval['status_tenggat']);
        $this->assertTrue($noCutoffEval['wajib_sptjm']);

        config()->set('dokter_v.reminders.deadline_cutoff_date', '2027-01-01');
        $withCutoffEval = $service->evaluate($oldDikumpulkan, null, $asOf);
        $this->assertSame('SELESAI_DIAJUKAN', $withCutoffEval['status_tenggat']);
        $this->assertFalse($withCutoffEval['is_terlambat']);
        $this->assertFalse($withCutoffEval['wajib_sptjm']);

        // 3. Post-cutoff DIKUMPULKAN (2027-01-10) without diajukan_pencairan_at -> TERLAMBAT
        $postDikumpulkan = $makeSt('2027-01-10', Constants::STATUS_PENGAJUAN_DIKUMPULKAN);
        $postEval = $service->evaluate($postDikumpulkan, null, $asOf);
        $this->assertSame('TERLAMBAT', $postEval['status_tenggat']);
        $this->assertTrue($postEval['wajib_sptjm']);

        // 4. Pre-cutoff DISETUJUI (2026-11-10) -> TERLAMBAT (not yet collected/disbursed)
        $preDisetujui = $makeSt('2026-11-10', Constants::STATUS_PENGAJUAN_DISETUJUI);
        $preDisetujuiEval = $service->evaluate($preDisetujui, null, $asOf);
        $this->assertSame('TERLAMBAT', $preDisetujuiEval['status_tenggat']);

        // 5. DICAIRKAN with explicit late diajukan_pencairan_at -> preserves historical is_terlambat = true
        $laporanLate = new LaporanPerjadin([
            'batas_pengajuan_at' => '2025-07-10',
            'diajukan_pencairan_at' => Carbon::parse('2025-08-01 10:00:00'),
        ]);
        $lateSubmittedEval = $service->evaluate($oldDicairkan, $laporanLate, $asOf);
        $this->assertSame('SELESAI_DIAJUKAN', $lateSubmittedEval['status_tenggat']);
        $this->assertTrue($lateSubmittedEval['is_terlambat']);

        // 6. Blade partial renders settled legacy copy without overdue/submit button
        $rendered = view('filament.pages.partials.laporan-perjadin-tenggat', [
            'deadlineEval' => $dicairkanEval,
            'alasanKeterlambatan' => '',
            'sptjmFilePath' => null,
            'canApproveDispensasi' => false,
        ])->render();

        $this->assertStringContainsString('SELESAI DIAJUKAN', $rendered);
        $this->assertStringContainsString('riwayat sebelum transisi', $rendered);
        $this->assertStringNotContainsString('Ajukan Pencairan', $rendered);
        $this->assertStringNotContainsString('wajib mengisi alasan', $rendered);
    }
}
