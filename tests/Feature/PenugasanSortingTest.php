<?php

namespace Tests\Feature;

use App\Filament\Resources\PenugasanResource\Pages\ListPenugasans;
use App\Filament\Resources\PenugasanResource\Widgets\PenugasanDisetujuiTable;
use App\Models\Kegiatan;
use App\Models\Pegawai;
use App\Models\Penugasan;
use App\Models\RiwayatPengajuan;
use App\Models\User;
use App\Supports\Constants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PenugasanSortingTest extends TestCase
{
    use RefreshDatabase;

    private User $operator;

    private Kegiatan $kegiatan;

    private Pegawai $pegawai;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('operator_umum', 'web');

        $this->pegawai = Pegawai::factory()->create();
        $this->operator = User::factory()->create([
            'email' => $this->pegawai->email,
        ]);
        $this->operator->assignRole('operator_umum');

        $this->kegiatan = Kegiatan::factory()->create([
            'id' => 777101,
            'nama' => 'Survei Uji Sort Tanggal Perjadin',
        ]);
    }

    private function createPenugasan(string $mulai, string $akhir, string $status = Constants::STATUS_PENGAJUAN_DISETUJUI): Penugasan
    {
        $penugasan = Penugasan::create([
            'nip' => $this->pegawai->nip,
            'kegiatan_id' => $this->kegiatan->id,
            'nip_pengaju' => $this->pegawai->nip,
            'level_tujuan_penugasan' => Constants::LEVEL_PENUGASAN_TANPA_LOKASI,
            'nama_tempat_tujuan' => 'Kantor',
            'tgl_mulai_tugas' => $mulai,
            'tgl_akhir_tugas' => $akhir,
            'tgl_pengajuan_tugas' => '2026-06-01',
            'jenis_peserta' => Constants::JENIS_PESERTA_SURAT_TUGAS_PEGAWAI,
            'grup_id' => random_int(100000, 999999),
            'jenis_surat_tugas' => Constants::NON_SPPD,
            'plh_id' => $this->pegawai->nip,
        ]);

        RiwayatPengajuan::create([
            'penugasan_id' => $penugasan->id,
            'status' => $status,
        ]);

        return $penugasan;
    }

    public function test_list_penugasans_can_sort_by_tgl_perjadin_without_sql_error(): void
    {
        $pLate = $this->createPenugasan('2026-08-10', '2026-08-12');
        $pEarlySameStart = $this->createPenugasan('2026-06-05', '2026-06-06');
        $pEarlyLaterEnd = $this->createPenugasan('2026-06-05', '2026-06-10');

        $this->actingAs($this->operator);

        Livewire::test(ListPenugasans::class)
            ->sortTable('tgl_perjadin')
            ->assertCanSeeTableRecords([$pEarlySameStart, $pEarlyLaterEnd, $pLate], inOrder: true)
            ->sortTable('tgl_perjadin', 'desc')
            ->assertCanSeeTableRecords([$pLate, $pEarlyLaterEnd, $pEarlySameStart], inOrder: true);
    }

    public function test_penugasan_disetujui_widget_can_sort_by_tgl_perjadin_without_sql_error(): void
    {
        $pLate = $this->createPenugasan('2026-09-15', '2026-09-18');
        $pEarlySameStart = $this->createPenugasan('2026-07-02', '2026-07-03');
        $pEarlyLaterEnd = $this->createPenugasan('2026-07-02', '2026-07-08');

        $this->actingAs($this->operator);

        Livewire::test(PenugasanDisetujuiTable::class)
            ->sortTable('tgl_perjadin')
            ->assertCanSeeTableRecords([$pEarlySameStart, $pEarlyLaterEnd, $pLate], inOrder: true)
            ->sortTable('tgl_perjadin', 'desc')
            ->assertCanSeeTableRecords([$pLate, $pEarlyLaterEnd, $pEarlySameStart], inOrder: true);
    }
}
