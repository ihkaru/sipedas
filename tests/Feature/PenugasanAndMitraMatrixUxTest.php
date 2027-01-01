<?php

namespace Tests\Feature;

use App\Filament\Resources\PenugasanResource\Widgets\PenugasanTable;
use App\Models\AlokasiTranslok;
use App\Models\Kegiatan;
use App\Models\Mitra;
use App\Models\Pegawai;
use App\Models\Pengaturan;
use App\Models\Penugasan;
use App\Models\RiwayatPengajuan;
use App\Models\Setting;
use App\Models\User;
use App\Services\SuratTugas\TranslokScheduleService;
use App\Supports\Constants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PenugasanAndMitraMatrixUxTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::updateOrCreate(['key' => 'whatsapp_notification_enabled'], ['value' => '0']);
        Setting::updateOrCreate(['key' => 'st_approval_mode'], ['value' => 'ppspm_only']);
        Setting::updateOrCreate(['key' => 'st_non_sppd_mode'], ['value' => 'auto_approve_notify']);

        foreach (['super_admin', 'operator_umum', 'pegawai', 'ppk', 'ppspm'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
    }

    public function test_penugasan_tolak_and_batalkan_release_mitra_alokasi_and_record_submitter_nip(): void
    {
        $plh = Pegawai::factory()->create([
            'nip' => '196908031992111001',
            'nama' => 'Kepala Satker Test',
            'email' => 'kepala.test@bps.go.id',
        ]);
        Pengaturan::create([
            'key' => 'ID_PLH_DEFAULT',
            'nilai' => $plh->nip,
            'deskripsi' => 'PLH Default Test',
        ]);

        $pj = Pegawai::factory()->create([
            'nip' => '198801012015011001',
            'nama' => 'PJ Kegiatan Test',
            'email' => 'pj.test@bps.go.id',
        ]);
        $operator = Pegawai::factory()->create([
            'nip' => '199505052020012002',
            'nama' => 'Operator Pengaju Test',
            'email' => 'operator.test@bps.go.id',
        ]);

        $mitra = Mitra::create([
            'id_sobat' => '610499990001',
            'nama_1' => 'Mitra Uji Satu',
            'email' => 'mitra.uji@example.test',
        ]);

        $kegiatan = Kegiatan::create([
            'id' => 'keg-mitra-lifecycle-test',
            'nama' => 'Kegiatan Mitra Lifecycle Test',
            'tgl_awal_perjadin' => now()->subDays(10)->toDateString(),
            'tgl_akhir_perjadin' => now()->subDays(5)->toDateString(),
            'pj_kegiatan_id' => $pj->nip,
            'has_translok' => true,
            'enforce_kuota_translok' => true,
            'jenis_surat_tugas_default' => Constants::PERJALAN_DINAS_DALAM_KOTA,
            'level_lokasi_pegawai' => Constants::LEVEL_PENUGASAN_NAMA_TEMPAT,
        ]);

        $alokasi = AlokasiTranslok::create([
            'kegiatan_id' => $kegiatan->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_MITRA,
            'id_sobat' => $mitra->id_sobat,
            'peran' => 'PPL',
            'kuota_translok' => 3,
            'level_lokasi_mitra' => Constants::LEVEL_PENUGASAN_NAMA_TEMPAT,
            'lokasi_penugasan' => [['nama_tempat' => 'Desa Tanjung']],
        ]);

        /** @var TranslokScheduleService $scheduleService */
        $scheduleService = app(TranslokScheduleService::class);
        $res1 = $scheduleService->submitMitraSuratTugas($kegiatan, $operator->nip);

        $this->assertSame(1, $res1['created']);
        $alokasi->refresh();
        $this->assertNotNull($alokasi->penugasan_mitra_id);

        $pen1 = Penugasan::with('riwayatPengajuan')->findOrFail($alokasi->penugasan_mitra_id);
        $this->assertSame($operator->nip, $pen1->nip_pengaju);
        $this->assertSame(Constants::STATUS_PENGAJUAN_DIKIRIM, $pen1->riwayatPengajuan?->status);

        // Tolak ST Mitra -> harus melepas tautan penugasan_mitra_id
        $pen1->tolak(checkRole: false);
        $alokasi->refresh();
        $this->assertNull($alokasi->penugasan_mitra_id);
        $this->assertSame(Constants::STATUS_PENGAJUAN_DITOLAK, $pen1->riwayatPengajuan->fresh()?->status);

        // Ajukan ulang setelah ditolak
        $res2 = $scheduleService->submitMitraSuratTugas($kegiatan, $operator->nip);
        $this->assertSame(1, $res2['created']);
        $alokasi->refresh();
        $this->assertNotNull($alokasi->penugasan_mitra_id);
        $this->assertNotSame($pen1->id, $alokasi->penugasan_mitra_id);

        // Batalkan ST Mitra -> harus melepas tautan penugasan_mitra_id
        $pen2 = Penugasan::findOrFail($alokasi->penugasan_mitra_id);
        $pen2->batalkan(checkRole: false);
        $alokasi->refresh();
        $this->assertNull($alokasi->penugasan_mitra_id);
    }

    public function test_penugasan_table_orders_newest_created_first_even_when_backdated(): void
    {
        $adminUser = User::factory()->create([
            'email' => 'superadmin.test@bps.go.id',
        ]);
        $adminUser->assignRole('super_admin');

        $pegawai = Pegawai::factory()->create([
            'nip' => '199101012019011001',
            'nama' => 'Pegawai Urutan Test',
            'email' => 'pegawai.urutan@bps.go.id',
        ]);
        $plh = Pegawai::factory()->create([
            'nip' => '196908031992111002',
            'nama' => 'PLH Urutan Test',
            'email' => 'plh.urutan@bps.go.id',
        ]);

        $kegiatan = Kegiatan::create([
            'id' => 'keg-urutan-test',
            'nama' => 'Kegiatan Urutan Test',
            'has_translok' => false,
        ]);

        $penFuture = Penugasan::create([
            'nip' => $pegawai->nip,
            'kegiatan_id' => $kegiatan->id,
            'nip_pengaju' => $pegawai->nip,
            'plh_id' => $plh->nip,
            'level_tujuan_penugasan' => Constants::LEVEL_PENUGASAN_TANPA_LOKASI,
            'tgl_pengajuan_tugas' => now()->toDateTimeString(),
            'tgl_mulai_tugas' => now()->addDays(5)->toDateTimeString(),
            'tgl_akhir_tugas' => now()->addDays(5)->toDateTimeString(),
            'jenis_surat_tugas' => Constants::PERJALAN_DINAS_DALAM_KOTA,
            'jenis_peserta' => Constants::JENIS_PESERTA_SURAT_TUGAS_PEGAWAI,
            'grup_id' => 'grup-future',
        ]);
        Penugasan::whereKey($penFuture->id)->update(['created_at' => now()->subHour()]);
        RiwayatPengajuan::kirim([$penFuture->id]);

        $penBackdated = Penugasan::create([
            'nip' => $pegawai->nip,
            'kegiatan_id' => $kegiatan->id,
            'nip_pengaju' => $pegawai->nip,
            'plh_id' => $plh->nip,
            'level_tujuan_penugasan' => Constants::LEVEL_PENUGASAN_TANPA_LOKASI,
            'tgl_pengajuan_tugas' => now()->subDays(45)->toDateTimeString(),
            'tgl_mulai_tugas' => now()->subDays(45)->toDateTimeString(),
            'tgl_akhir_tugas' => now()->subDays(40)->toDateTimeString(),
            'jenis_surat_tugas' => Constants::PERJALAN_DINAS_DALAM_KOTA,
            'jenis_peserta' => Constants::JENIS_PESERTA_SURAT_TUGAS_PEGAWAI,
            'grup_id' => 'grup-backdated',
        ]);
        Penugasan::whereKey($penBackdated->id)->update(['created_at' => now()]);
        RiwayatPengajuan::kirim([$penBackdated->id]);

        $this->actingAs($adminUser);

        Livewire::test(PenugasanTable::class)
            ->assertCanSeeTableRecords([$penBackdated->fresh(), $penFuture->fresh()], inOrder: true);
    }
}
