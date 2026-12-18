<?php

namespace Tests\Feature\Api;

use App\Models\AlokasiTranslok;
use App\Models\JadwalTranslok;
use App\Models\Kegiatan;
use App\Models\KegiatanManmit;
use App\Models\Mitra;
use App\Models\Pegawai;
use App\Models\Pengaturan;
use App\Models\Setting;
use App\Models\User;
use App\Services\SuratTugas\SuratTugasService;
use App\Services\SuratTugas\TranslokDeepLinkService;
use App\Supports\Constants;
use App\Supports\TanggalMerah;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class Phase010PwaApiSyncTest extends TestCase
{
    use RefreshDatabase;

    private Pegawai $pj;

    private Pegawai $pegawaiB;

    private User $pjUser;

    private User $pegawaiBUser;

    protected function setUp(): void
    {
        parent::setUp();

        config(['pwa.enabled' => true]);

        Setting::updateOrCreate(['key' => 'whatsapp_notification_enabled'], ['value' => '0']);
        Setting::updateOrCreate(['key' => 'st_approval_mode'], ['value' => 'auto_approve']);
        Setting::updateOrCreate(['key' => 'st_non_sppd_mode'], ['value' => 'auto_approve_silent']);

        foreach (['pegawai', 'operator_umum'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        $plh = Pegawai::factory()->create([
            'nip' => '196908031992111001',
            'nama' => 'Kepala Satker P10',
            'email' => 'kepala.p10@bps.go.id',
        ]);
        Pengaturan::create([
            'key' => 'ID_PLH_DEFAULT',
            'nilai' => $plh->nip,
            'deskripsi' => 'PLH Default',
        ]);

        $this->pj = Pegawai::factory()->create([
            'nip' => '198801012015011001',
            'nama' => 'PJ Phase10',
            'email' => 'pj.p10@bps.go.id',
        ]);
        $this->pjUser = User::factory()->create(['email' => $this->pj->email]);
        $this->pjUser->assignRole('pegawai');

        $this->pegawaiB = Pegawai::factory()->create([
            'nip' => '199201012020011002',
            'nama' => 'Pegawai B Phase10',
            'email' => 'pegb.p10@bps.go.id',
        ]);
        $this->pegawaiBUser = User::factory()->create(['email' => $this->pegawaiB->email]);
        $this->pegawaiBUser->assignRole('pegawai');
    }

    public function test_scope_mine_isolates_own_penugasan_and_exposes_st_bersama_metadata(): void
    {
        $rangkaian = KegiatanManmit::create([
            'id' => 'PELATIHAN26',
            'nama' => '(PELATIHAN26) Rangkaian Pelatihan 2026',
        ]);
        $mitra = Mitra::create(['id_sobat' => '61048801', 'nama_1' => 'Mitra Pelatihan']);

        $monday = Carbon::today()->next(Carbon::MONDAY);
        $tuesday = $monday->copy()->addDay();

        $kegHotel = Kegiatan::create([
            'id' => 'keg-hotel-p10',
            'nama' => 'Pelatihan Hotel Paket Meeting',
            'kegiatan_manmit_id' => $rangkaian->id,
            'pj_kegiatan_id' => $this->pj->nip,
            'jenis_surat_tugas_default' => Constants::PERJALANAN_DINAS_PAKET_MEETING,
            'has_translok' => false,
            'tgl_awal_perjadin' => $monday->toDateString(),
            'tgl_akhir_perjadin' => $tuesday->toDateString(),
        ]);

        // PJ mengajukan ST Bersama campuran (PJ + Pegawai B + Mitra)
        $created = app(SuratTugasService::class)->create([
            'kegiatan_id' => $kegHotel->id,
            'nips' => [$this->pj->nip, $this->pegawaiB->nip],
            'mitras' => [$mitra->id_sobat],
            'tgl_mulai_tugas' => $monday->toDateString(),
            'tgl_akhir_tugas' => $tuesday->toDateString(),
            'level_tujuan_penugasan' => Constants::LEVEL_PENUGASAN_NAMA_TEMPAT,
            'nama_tempat_tujuan' => 'Hotel Wisata Nusantara',
            'transportasi' => Constants::TRANSPORTASI_KENDARAAN_UMUM,
        ], $this->pj->nip);

        $this->assertCount(3, $created);
        $pjPenugasan = collect($created)->firstWhere('nip', $this->pj->nip);

        $tokenPj = $this->pjUser->createToken('pwa', ['pwa'])->plainTextToken;

        // Default scope=mine -> hanya milik PJ (1 baris, bukan 3)
        $resMine = $this->withToken($tokenPj)->getJson('/api/pwa/penugasan?scope=mine')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $pjPenugasan->id)
            ->assertJsonPath('data.0.grup_member_count', 3)
            ->assertJsonPath('data.0.is_surat_tugas_bersama', true)
            ->assertJsonPath('data.0.is_non_sppd', false)
            ->assertJsonPath('data.0.requires_visum', true)
            ->assertJsonPath('data.0.kegiatan.has_translok', false)
            ->assertJsonPath('data.0.kegiatan.rangkaian_nama', '(PELATIHAN26) Rangkaian Pelatihan 2026');

        $urlEfektif = (string) $resMine->json('data.0.dokumen.surat_tugas.url_cetak_efektif');
        $this->assertStringContainsString("/cetak/penugasan-bersama/{$pjPenugasan->id}", $urlEfektif);

        // include_submitted=true -> menyertakan semua yang diajukan PJ (3 baris)
        $this->withToken($tokenPj)->getJson('/api/pwa/penugasan?scope=mine&include_submitted=true')
            ->assertOk()
            ->assertJsonCount(3, 'data');

        // scope=pj -> melihat semua 3 anggota
        $this->withToken($tokenPj)->getJson('/api/pwa/penugasan?scope=pj')
            ->assertOk()
            ->assertJsonCount(3, 'data');
    }

    public function test_dashboard_returns_upcoming_penugasans_for_non_matrix_without_duplicating_jadwals(): void
    {
        $kegNonMatrix = Kegiatan::create([
            'id' => 'keg-luar-kota-p10',
            'nama' => 'Rakor Luar Kota Pontianak',
            'pj_kegiatan_id' => $this->pj->nip,
            'jenis_surat_tugas_default' => Constants::PERJALANAN_DINAS_LUAR_KOTA,
            'has_translok' => false,
        ]);

        $kegZoom = Kegiatan::create([
            'id' => 'keg-zoom-p10',
            'nama' => 'Rapat Zoom Internal',
            'pj_kegiatan_id' => $this->pj->nip,
            'jenis_surat_tugas_default' => Constants::NON_SPPD,
            'has_translok' => false,
        ]);

        $kegMatrix = Kegiatan::create([
            'id' => 'keg-matriks-p10',
            'nama' => 'Pendataan Lapangan Matriks',
            'pj_kegiatan_id' => $this->pj->nip,
            'jenis_surat_tugas_default' => Constants::PERJALAN_DINAS_DALAM_KOTA,
            'has_translok' => true,
            'level_lokasi_pegawai' => Constants::LEVEL_PENUGASAN_KECAMATAN,
        ]);

        $monday = Carbon::today()->next(Carbon::MONDAY);
        $tuesday = $monday->copy()->addDay();
        $wednesday = $monday->copy()->addDays(2);
        $matrixDay = $wednesday->copy()->addDay();
        while (TanggalMerah::isLibur($matrixDay)) {
            $matrixDay->addDay();
        }

        $service = app(SuratTugasService::class);
        $stLuarKota = $service->create([
            'kegiatan_id' => $kegNonMatrix->id,
            'nips' => [$this->pegawaiB->nip],
            'tgl_mulai_tugas' => $monday->toDateString(),
            'tgl_akhir_tugas' => $tuesday->toDateString(),
            'level_tujuan_penugasan' => Constants::LEVEL_PENUGASAN_NAMA_TEMPAT,
            'nama_tempat_tujuan' => 'BPS Provinsi Kalbar',
            'transportasi' => Constants::TRANSPORTASI_KENDARAAN_UMUM,
        ], $this->pj->nip)[0];

        // NON_SPPD tanpa translok tidak boleh masuk upcoming_penugasans
        $service->create([
            'kegiatan_id' => $kegZoom->id,
            'nips' => [$this->pegawaiB->nip],
            'tgl_mulai_tugas' => $wednesday->toDateString(),
            'tgl_akhir_tugas' => $wednesday->toDateString(),
            'level_tujuan_penugasan' => Constants::LEVEL_PENUGASAN_TANPA_LOKASI,
        ], $this->pj->nip);

        // Matriks item -> masuk upcoming_jadwals, tidak diduplikasi di upcoming_penugasans
        $alokasi = AlokasiTranslok::create([
            'kegiatan_id' => $kegMatrix->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_PEGAWAI,
            'nip' => $this->pegawaiB->nip,
            'peran' => 'PEGAWAI',
            'kuota_translok' => 2,
        ]);
        $stMatrix = $service->create([
            'kegiatan_id' => $kegMatrix->id,
            'nips' => [$this->pegawaiB->nip],
            'tgl_mulai_tugas' => $matrixDay->toDateString(),
            'tgl_akhir_tugas' => $matrixDay->toDateString(),
            'level_tujuan_penugasan' => Constants::LEVEL_PENUGASAN_NAMA_TEMPAT,
            'nama_tempat_tujuan' => 'Kantor Camat',
            'transportasi' => Constants::TRANSPORTASI_KENDARAAN_PRIBADI,
        ], $this->pegawaiB->nip)[0];

        $this->assertSame(1, JadwalTranslok::where('alokasi_translok_id', $alokasi->id)->where('penugasan_id', $stMatrix->id)->count());

        $tokenB = $this->pegawaiBUser->createToken('pwa', ['pwa'])->plainTextToken;
        $dash = $this->withToken($tokenB)->getJson('/api/pwa/dashboard')->assertOk();

        $dash->assertJsonCount(1, 'data.upcoming_jadwals')
            ->assertJsonPath('data.upcoming_jadwals.0.penugasan.id', $stMatrix->id)
            ->assertJsonPath('data.upcoming_jadwals.0.penugasan.is_surat_tugas_bersama', false)
            ->assertJsonCount(1, 'data.upcoming_penugasans')
            ->assertJsonPath('data.upcoming_penugasans.0.id', $stLuarKota->id)
            ->assertJsonPath('data.upcoming_penugasans.0.is_surat_tugas_bersama', false);
    }

    public function test_alokasi_resource_and_schedule_submit_use_kecamatan_default_and_null_transport_when_not_required(): void
    {
        $monday = Carbon::today()->next(Carbon::MONDAY);

        $kegNonSppd = Kegiatan::create([
            'id' => 'keg-ns-translok-p10',
            'nama' => 'Evaluasi Lapangan Non-SPPD',
            'pj_kegiatan_id' => $this->pj->nip,
            'jenis_surat_tugas_default' => Constants::NON_SPPD,
            'has_translok' => true,
            'level_lokasi_pegawai' => null,
            'tgl_awal_perjadin' => $monday->toDateString(),
            'tgl_akhir_perjadin' => $monday->copy()->addDays(4)->toDateString(),
        ]);

        $alokasi = AlokasiTranslok::create([
            'kegiatan_id' => $kegNonSppd->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_PEGAWAI,
            'nip' => $this->pegawaiB->nip,
            'peran' => 'PEGAWAI',
            'kuota_translok' => 2,
        ]);

        $tokenB = $this->pegawaiBUser->createToken('pwa', ['pwa'])->plainTextToken;

        $this->withToken($tokenB)->getJson("/api/pwa/alokasi-translok/{$alokasi->id}")
            ->assertOk()
            ->assertJsonPath('data.alokasi.kegiatan.level_lokasi_pegawai', Constants::LEVEL_PENUGASAN_KECAMATAN)
            ->assertJsonPath('data.alokasi.kegiatan.requires_visum', true)
            ->assertJsonPath('data.alokasi.kegiatan.requires_spd', false)
            ->assertJsonPath('data.alokasi.kegiatan.requires_transportasi', false)
            ->assertJsonPath('data.alokasi.kegiatan.default_transportasi', null);

        $submit = $this->withToken($tokenB)->postJson("/api/pwa/alokasi-translok/{$alokasi->id}/jadwal", [
            'items' => [
                [
                    'tanggal' => $monday->copy()->addDay()->toDateString(),
                    'lokasi_tujuan' => [['kecamatan_ids' => ['6104010']]],
                ],
            ],
        ])->assertCreated();

        $penugasanNonSppdId = $submit->json('data.penugasans.0.id');
        $this->assertNotNull($penugasanNonSppdId);

        $this->withToken($tokenB)->getJson("/api/pwa/penugasan/{$penugasanNonSppdId}")
            ->assertOk()
            ->assertJsonPath('data.requires_visum', true)
            ->assertJsonPath('data.requires_spd', false)
            ->assertJsonPath('data.is_non_sppd', true);

        // Kontrol: NON_SPPD tanpa translok -> requires_visum=false, requires_spd=false
        $kegNonTanpaTranslok = Kegiatan::create([
            'id' => 'keg-ns-no-translok-p10',
            'nama' => 'Rapat Internal Non-SPPD',
            'pj_kegiatan_id' => $this->pj->nip,
            'jenis_surat_tugas_default' => Constants::NON_SPPD,
            'has_translok' => false,
            'tgl_awal_perjadin' => $monday->toDateString(),
            'tgl_akhir_perjadin' => $monday->copy()->addDays(4)->toDateString(),
        ]);
        $stTanpaTranslok = app(SuratTugasService::class)->create([
            'kegiatan_id' => $kegNonTanpaTranslok->id,
            'nips' => [$this->pegawaiB->nip],
            'tgl_mulai_tugas' => $monday->copy()->addDays(2)->toDateString(),
            'tgl_akhir_tugas' => $monday->copy()->addDays(2)->toDateString(),
            'level_tujuan_penugasan' => Constants::LEVEL_PENUGASAN_TANPA_LOKASI,
        ], $this->pj->nip)[0];

        $this->withToken($tokenB)->getJson("/api/pwa/penugasan/{$stTanpaTranslok->id}")
            ->assertOk()
            ->assertJsonPath('data.requires_visum', false)
            ->assertJsonPath('data.requires_spd', false)
            ->assertJsonPath('data.is_non_sppd', true);

        // Verifikasi cetakStUrl untuk ST tunggal vs ST Bersama
        $stSolo = $stTanpaTranslok->fresh();
        $this->assertStringContainsString("/cetak/penugasan/{$stSolo->id}", TranslokDeepLinkService::cetakStUrl($stSolo));

        $stBersama = app(SuratTugasService::class)->create([
            'kegiatan_id' => $kegNonTanpaTranslok->id,
            'nips' => [$this->pj->nip, $this->pegawaiB->nip],
            'tgl_mulai_tugas' => $monday->copy()->addDays(3)->toDateString(),
            'tgl_akhir_tugas' => $monday->copy()->addDays(3)->toDateString(),
            'level_tujuan_penugasan' => Constants::LEVEL_PENUGASAN_TANPA_LOKASI,
        ], $this->pj->nip)[0]->fresh();
        $this->assertStringContainsString("/cetak/penugasan-bersama/{$stBersama->id}", TranslokDeepLinkService::cetakStUrl($stBersama));

        $this->assertNull($submit->json('data.penugasans.0.transportasi'));
    }
}
