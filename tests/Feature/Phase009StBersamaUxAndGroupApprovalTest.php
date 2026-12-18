<?php

namespace Tests\Feature;

use App\Filament\Resources\KegiatanResource;
use App\Filament\Resources\KegiatanResource\RelationManagers\PenugasansRelationManager;
use App\Filament\Resources\PenugasanResource\Widgets\PenugasanTable;
use App\Models\AlokasiTranslok;
use App\Models\JadwalTranslok;
use App\Models\Kegiatan;
use App\Models\Mitra;
use App\Models\Pegawai;
use App\Models\Pengaturan;
use App\Models\Penugasan;
use App\Models\RiwayatPengajuan;
use App\Models\Setting;
use App\Models\User;
use App\Services\SuratTugas\SuratTugasService;
use App\Services\SuratTugas\TranslokMatrixImportService;
use App\Supports\Constants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class Phase009StBersamaUxAndGroupApprovalTest extends TestCase
{
    use RefreshDatabase;

    private Pegawai $plh;

    private Pegawai $pj;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::updateOrCreate(['key' => 'whatsapp_notification_enabled'], ['value' => '0']);
        Setting::updateOrCreate(['key' => 'st_approval_mode'], ['value' => 'ppspm_only']);
        Setting::updateOrCreate(['key' => 'st_non_sppd_mode'], ['value' => 'auto_approve_notify']);

        foreach (['super_admin', 'operator_umum', 'pegawai', 'ppspm'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        $this->plh = Pegawai::factory()->create([
            'nip' => '196908031992111001',
            'nama' => 'Kepala Satker P9',
            'email' => 'kepala.p9@bps.go.id',
        ]);
        Pengaturan::create([
            'key' => 'ID_PLH_DEFAULT',
            'nilai' => $this->plh->nip,
            'deskripsi' => 'PLH Default Test',
        ]);

        $this->pj = Pegawai::factory()->create([
            'nip' => '198801012015011001',
            'nama' => 'PJ P9',
            'email' => 'pj.p9@bps.go.id',
        ]);
    }

    public function test_resolve_mixed_participants_from_paste_handles_mixed_identifiers_headers_and_ambiguity(): void
    {
        $peg1 = Pegawai::factory()->create(['nip' => '199101012020011001', 'nama' => 'Andi Pegawai']);
        $peg2 = Pegawai::factory()->create(['nip' => '199101012020011002', 'nama' => 'Siti Pegawai']);

        Mitra::create(['id_sobat' => '61040001', 'nama_1' => 'Budi Santoso']);
        Mitra::create(['id_sobat' => '61040002', 'nama_1' => 'Dewi Kembar']);
        Mitra::create(['id_sobat' => '61040003', 'nama_1' => 'Dewi Kembar']);

        $raw = implode("\n", [
            "NIP\tNama",
            $peg1->nip,
            'Siti Pegawai',
            "1\t61040001\tBudi Santoso",
            "Budi Santoso\t61040001",
            'Dewi Kembar',
            "Dewi Kembar\t61040003",
            'Orang Tidak Terdaftar',
        ]);

        $res = app(TranslokMatrixImportService::class)->resolveMixedParticipantsFromPaste($raw);

        $this->assertSame([$peg1->nip, $peg2->nip], $res['nips']);
        $this->assertSame(['61040001', '61040003'], $res['mitras']);
        $this->assertSame(1, $res['skipped_headers']);
        $this->assertCount(1, $res['ambiguous']);
        $this->assertStringContainsString('Dewi Kembar', $res['ambiguous'][0]);
        $this->assertSame(['Orang Tidak Terdaftar'], $res['not_found']);
    }

    public function test_approve_group_approves_all_dikirim_atomically_and_rolls_back_on_conflict(): void
    {
        $peg1 = Pegawai::factory()->create(['nip' => '199201012020011001', 'nama' => 'Pegawai Grup 1']);
        $peg2 = Pegawai::factory()->create(['nip' => '199201012020011002', 'nama' => 'Pegawai Grup 2']);
        $mitra = Mitra::create(['id_sobat' => '61047701', 'nama_1' => 'Mitra Grup 1']);

        $kegiatan = Kegiatan::create([
            'id' => 'keg-pelatihan-grup',
            'nama' => 'Pelatihan Hotel Paket Meeting',
            'pj_kegiatan_id' => $this->pj->nip,
            'jenis_surat_tugas_default' => Constants::PERJALANAN_DINAS_PAKET_MEETING,
            'has_translok' => false,
            'tgl_awal_perjadin' => '2026-12-14',
            'tgl_akhir_perjadin' => '2026-12-16',
        ]);

        $service = app(SuratTugasService::class);
        $created = $service->create([
            'kegiatan_id' => $kegiatan->id,
            'nips' => [$peg1->nip, $peg2->nip],
            'mitras' => [$mitra->id_sobat],
            'tgl_mulai_tugas' => '2026-12-14',
            'tgl_akhir_tugas' => '2026-12-15',
            'level_tujuan_penugasan' => Constants::LEVEL_PENUGASAN_NAMA_TEMPAT,
            'nama_tempat_tujuan' => 'Hotel Wisata',
            'transportasi' => Constants::TRANSPORTASI_KENDARAAN_UMUM,
        ], $this->pj->nip);

        $grupId = (string) $created[0]->grup_id;

        // Without role when checkRole=true -> skipped
        $unauthUser = User::factory()->create(['email' => 'biasa@bps.go.id']);
        $unauthUser->assignRole('pegawai');
        $this->actingAs($unauthUser);

        $noPerm = $service->approveGroup($grupId, checkRole: true);
        $this->assertSame(0, $noPerm['approved']);
        $this->assertSame(3, $noPerm['skipped']);

        // Approve all with checkRole=false
        $ok = $service->approveGroup($grupId, checkRole: false, approverLabel: 'Kasubbag TU');
        $this->assertSame(3, $ok['approved']);
        $this->assertSame(0, $ok['skipped']);
        $this->assertNotNull($ok['nomor_st']);
        $this->assertNotNull($ok['nomor_spd']);

        $freshMembers = Penugasan::with('riwayatPengajuan')->where('grup_id', $grupId)->get();
        $this->assertSame(1, $freshMembers->pluck('surat_tugas_id')->unique()->count());
        $this->assertSame(1, $freshMembers->pluck('surat_perjadin_id')->unique()->count());
        foreach ($freshMembers as $m) {
            $this->assertSame(Constants::STATUS_PENGAJUAN_DISETUJUI, $m->riwayatPengajuan?->status);
        }

        // Now test rollback: create another group and simulate a conflicting ST on peg2 before approveGroup
        $kegOther = Kegiatan::create([
            'id' => 'keg-other-conflict',
            'nama' => 'Kegiatan Lain Bentrok',
            'pj_kegiatan_id' => $this->pj->nip,
            'jenis_surat_tugas_default' => Constants::PERJALAN_DINAS_DALAM_KOTA,
            'has_translok' => false,
        ]);

        $groupB = $service->create([
            'kegiatan_id' => $kegOther->id,
            'nips' => [$peg1->nip, $peg2->nip],
            'tgl_mulai_tugas' => '2026-12-21',
            'tgl_akhir_tugas' => '2026-12-21',
            'level_tujuan_penugasan' => Constants::LEVEL_PENUGASAN_TANPA_LOKASI,
        ], $this->pj->nip);
        $grupBId = (string) $groupB[0]->grup_id;

        // Insert a conflicting active penugasan directly for peg2 on 2026-12-21
        $conflictPen = Penugasan::create([
            'nip' => $peg2->nip,
            'kegiatan_id' => $kegOther->id,
            'nip_pengaju' => $this->pj->nip,
            'plh_id' => $this->plh->nip,
            'level_tujuan_penugasan' => Constants::LEVEL_PENUGASAN_TANPA_LOKASI,
            'tgl_pengajuan_tugas' => '2026-12-21',
            'tgl_mulai_tugas' => '2026-12-21',
            'tgl_akhir_tugas' => '2026-12-21',
            'jenis_surat_tugas' => Constants::PERJALAN_DINAS_DALAM_KOTA,
            'jenis_peserta' => Constants::JENIS_PESERTA_SURAT_TUGAS_PEGAWAI,
            'grup_id' => 'grup-conflict-direct',
        ]);
        RiwayatPengajuan::kirim([$conflictPen->id]);

        try {
            $service->approveGroup($grupBId, checkRole: false);
            $this->fail('Expected RuntimeException on group conflict rollback');
        } catch (\RuntimeException $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        // peg1 must also remain DIKIRIM with null surat_tugas_id (atomic rollback)
        $freshGroupB = Penugasan::with('riwayatPengajuan')->where('grup_id', $grupBId)->get();
        foreach ($freshGroupB as $member) {
            $this->assertNull($member->surat_tugas_id);
            $this->assertSame(Constants::STATUS_PENGAJUAN_DIKIRIM, $member->riwayatPengajuan?->status);
        }
    }

    public function test_reject_group_rejects_all_dikirim_and_cleans_jadwal_and_mitra_links(): void
    {
        $peg = Pegawai::factory()->create(['nip' => '199301012020011001', 'nama' => 'Pegawai Reject Grup']);
        $mitra = Mitra::create(['id_sobat' => '61047702', 'nama_1' => 'Mitra Reject Grup']);

        $kegiatan = Kegiatan::create([
            'id' => 'keg-reject-grup',
            'nama' => 'Kegiatan Reject Grup',
            'pj_kegiatan_id' => $this->pj->nip,
            'jenis_surat_tugas_default' => Constants::PERJALAN_DINAS_DALAM_KOTA,
            'has_translok' => true,
            'enforce_kuota_translok' => true,
        ]);

        $alPeg = AlokasiTranslok::create([
            'kegiatan_id' => $kegiatan->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_PEGAWAI,
            'nip' => $peg->nip,
            'peran' => 'PML',
            'kuota_translok' => 2,
        ]);
        $alMit = AlokasiTranslok::create([
            'kegiatan_id' => $kegiatan->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_MITRA,
            'id_sobat' => $mitra->id_sobat,
            'peran' => 'PPL',
            'kuota_translok' => 2,
        ]);

        $service = app(SuratTugasService::class);
        $created = $service->create([
            'kegiatan_id' => $kegiatan->id,
            'nips' => [$peg->nip],
            'mitras' => [$mitra->id_sobat],
            'tgl_mulai_tugas' => '2026-12-14',
            'tgl_akhir_tugas' => '2026-12-14',
            'level_tujuan_penugasan' => Constants::LEVEL_PENUGASAN_TANPA_LOKASI,
        ], $this->pj->nip);

        $alMit->refresh();
        $this->assertNotNull($alMit->penugasan_mitra_id);
        $this->assertSame(1, JadwalTranslok::where('alokasi_translok_id', $alPeg->id)->count());

        $res = $service->rejectGroup((string) $created[0]->grup_id, checkRole: false);
        $this->assertSame(2, $res['rejected']);
        $this->assertSame(0, $res['skipped']);

        $alMit->refresh();
        $this->assertNull($alMit->penugasan_mitra_id);
        $this->assertSame(0, JadwalTranslok::where('alokasi_translok_id', $alPeg->id)->count());
    }

    public function test_quick_approval_controller_uses_approve_group_successfully(): void
    {
        $kasubbag = Pegawai::factory()->create([
            'nip' => '198008112005021004',
            'nama' => 'Kasubbag Quick',
            'email' => 'kasubbag.quick@bps.go.id',
        ]);
        $kasubbagUser = User::factory()->create(['email' => $kasubbag->email]);
        $kasubbagUser->assignRole('ppspm');

        $peg = Pegawai::factory()->create(['nip' => '199401012020011001', 'nama' => 'Pegawai Quick']);
        $mitra = Mitra::create(['id_sobat' => '61047703', 'nama_1' => 'Mitra Quick']);

        $kegiatan = Kegiatan::create([
            'id' => 'keg-quick-approval',
            'nama' => 'Pelatihan Quick Approval',
            'pj_kegiatan_id' => $this->pj->nip,
            'jenis_surat_tugas_default' => Constants::PERJALAN_DINAS_DALAM_KOTA,
            'has_translok' => false,
        ]);

        $created = app(SuratTugasService::class)->create([
            'kegiatan_id' => $kegiatan->id,
            'nips' => [$peg->nip],
            'mitras' => [$mitra->id_sobat],
            'tgl_mulai_tugas' => '2026-12-14',
            'tgl_akhir_tugas' => '2026-12-14',
            'level_tujuan_penugasan' => Constants::LEVEL_PENUGASAN_TANPA_LOKASI,
        ], $this->pj->nip);

        $grupId = (string) $created[0]->grup_id;
        $signedUrl = URL::temporarySignedRoute('surat-tugas.quick-approve', now()->addMinutes(10), [
            'grup_id' => $grupId,
            'nip' => $kasubbag->nip,
        ]);

        $response = $this->get($signedUrl);
        $response->assertStatus(200);
        $response->assertSee('Surat Tugas Berhasil Disetujui');

        $this->assertSame(1, Penugasan::where('grup_id', $grupId)->pluck('surat_tugas_id')->filter()->unique()->count());
    }

    public function test_penugasan_table_renders_st_bersama_badge_and_kegiatan_resource_registers_relation_manager(): void
    {
        $admin = User::factory()->create(['email' => 'admin.p9@bps.go.id']);
        $admin->assignRole('super_admin');

        $peg = Pegawai::factory()->create(['nip' => '199501012020011001', 'nama' => 'Pegawai Table P9']);
        $mitra = Mitra::create(['id_sobat' => '61047704', 'nama_1' => 'Mitra Table P9']);

        $kegiatan = Kegiatan::create([
            'id' => 'keg-table-p9',
            'nama' => 'Kegiatan Table P9',
            'pj_kegiatan_id' => $this->pj->nip,
            'jenis_surat_tugas_default' => Constants::NON_SPPD,
            'has_translok' => false,
        ]);

        app(SuratTugasService::class)->create([
            'kegiatan_id' => $kegiatan->id,
            'nips' => [$peg->nip],
            'mitras' => [$mitra->id_sobat],
            'tgl_mulai_tugas' => '2026-12-14',
            'tgl_akhir_tugas' => '2026-12-14',
            'level_tujuan_penugasan' => Constants::LEVEL_PENUGASAN_TANPA_LOKASI,
        ], $this->pj->nip);

        $this->actingAs($admin);

        Livewire::test(PenugasanTable::class)
            ->assertSee('ST Bersama (2 org)');

        $this->assertContains(PenugasansRelationManager::class, KegiatanResource::getRelations());
    }
}
