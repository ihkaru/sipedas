<?php

namespace Tests\Unit;

use App\Models\AlokasiTranslok;
use App\Models\JadwalTranslok;
use App\Models\Kegiatan;
use App\Models\Mitra;
use App\Models\Pegawai;
use App\Services\SuratTugas\TranslokMatrixImportService;
use App\Supports\Constants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TranslokMatrixImportServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_build_pegawai_matrix_rows_includes_all_pegawai_and_merges_existing_allocations(): void
    {
        $pegBudi = Pegawai::factory()->create(['nip' => '199001012020011001', 'nama' => 'Budi Santoso']);
        $pegAni = Pegawai::factory()->create(['nip' => '199001012020011002', 'nama' => 'Ani Wijaya']);

        $kegiatan = Kegiatan::create([
            'id' => 'keg-matrix-build',
            'nama' => 'Survei Matriks Build',
            'has_translok' => true,
        ]);

        $alokasiBudi = AlokasiTranslok::create([
            'kegiatan_id' => $kegiatan->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_PEGAWAI,
            'nip' => $pegBudi->nip,
            'peran' => 'PML',
            'kuota_translok' => 4,
            'catatan' => 'Wilayah Utara',
        ]);

        JadwalTranslok::create([
            'alokasi_translok_id' => $alokasiBudi->id,
            'kegiatan_id' => $kegiatan->id,
            'tanggal' => '2027-02-05',
        ]);

        $rows = app(TranslokMatrixImportService::class)->buildPegawaiMatrixRows($kegiatan);

        $this->assertCount(2, $rows);
        // Sorted by nama: Ani Wijaya first, then Budi Santoso
        $this->assertSame($pegAni->nip, $rows[0]['nip']);
        $this->assertSame('Ani Wijaya', $rows[0]['nama']);
        $this->assertSame(0, $rows[0]['kuota_translok']);
        $this->assertSame('PEGAWAI', $rows[0]['peran']);
        $this->assertNull($rows[0]['catatan']);

        $this->assertSame($pegBudi->nip, $rows[1]['nip']);
        $this->assertSame('Budi Santoso (sudah jadwal: 1)', $rows[1]['nama']);
        $this->assertSame(4, $rows[1]['kuota_translok']);
        $this->assertSame('PML', $rows[1]['peran']);
        $this->assertSame('Wilayah Utara', $rows[1]['catatan']);
    }

    public function test_sync_pegawai_matrix_creates_updates_deletes_unscheduled_and_protects_scheduled(): void
    {
        $pegCreate = Pegawai::factory()->create(['nip' => '199101012020011001', 'nama' => 'Pegawai Baru']);
        $pegUpdate = Pegawai::factory()->create(['nip' => '199101012020011002', 'nama' => 'Pegawai Update']);
        $pegDelete = Pegawai::factory()->create(['nip' => '199101012020011003', 'nama' => 'Pegawai Hapus']);
        $pegProtect = Pegawai::factory()->create(['nip' => '199101012020011004', 'nama' => 'Pegawai Terjadwal']);

        $kegiatan = Kegiatan::create([
            'id' => 'keg-matrix-sync',
            'nama' => 'Survei Matriks Sync',
            'has_translok' => true,
        ]);

        AlokasiTranslok::create([
            'kegiatan_id' => $kegiatan->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_PEGAWAI,
            'nip' => $pegUpdate->nip,
            'peran' => 'PEGAWAI',
            'kuota_translok' => 2,
        ]);

        AlokasiTranslok::create([
            'kegiatan_id' => $kegiatan->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_PEGAWAI,
            'nip' => $pegDelete->nip,
            'peran' => 'PEGAWAI',
            'kuota_translok' => 1,
        ]);

        $alokasiProtect = AlokasiTranslok::create([
            'kegiatan_id' => $kegiatan->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_PEGAWAI,
            'nip' => $pegProtect->nip,
            'peran' => 'PEGAWAI',
            'kuota_translok' => 2,
        ]);

        JadwalTranslok::create([
            'alokasi_translok_id' => $alokasiProtect->id,
            'kegiatan_id' => $kegiatan->id,
            'tanggal' => '2027-02-10',
        ]);
        JadwalTranslok::create([
            'alokasi_translok_id' => $alokasiProtect->id,
            'kegiatan_id' => $kegiatan->id,
            'tanggal' => '2027-02-11',
        ]);

        $res = app(TranslokMatrixImportService::class)->syncPegawaiMatrix($kegiatan, [
            ['nip' => $pegCreate->nip, 'kuota_translok' => 3, 'peran' => 'PML', 'catatan' => 'Baru'],
            ['nip' => $pegUpdate->nip, 'kuota_translok' => 5, 'peran' => 'PEGAWAI', 'catatan' => 'Naik kuota'],
            ['nip' => $pegDelete->nip, 'kuota_translok' => 0, 'peran' => 'PEGAWAI', 'catatan' => null],
            ['nip' => $pegProtect->nip, 'kuota_translok' => 1, 'peran' => 'PEGAWAI', 'catatan' => null],
        ]);

        $this->assertSame(1, $res['created']);
        $this->assertSame(1, $res['updated']);
        $this->assertSame(1, $res['deleted']);
        $this->assertSame(1, $res['skipped_protected']);
        $this->assertCount(1, $res['protected_names']);
        $this->assertStringContainsString('Pegawai Terjadwal', $res['protected_names'][0]);

        $this->assertDatabaseHas('alokasi_transloks', [
            'kegiatan_id' => $kegiatan->id,
            'nip' => $pegCreate->nip,
            'kuota_translok' => 3,
            'peran' => 'PML',
        ]);
        $this->assertDatabaseHas('alokasi_transloks', [
            'kegiatan_id' => $kegiatan->id,
            'nip' => $pegUpdate->nip,
            'kuota_translok' => 5,
            'catatan' => 'Naik kuota',
        ]);
        $this->assertDatabaseMissing('alokasi_transloks', [
            'kegiatan_id' => $kegiatan->id,
            'nip' => $pegDelete->nip,
        ]);
        $this->assertDatabaseHas('alokasi_transloks', [
            'kegiatan_id' => $kegiatan->id,
            'nip' => $pegProtect->nip,
            'kuota_translok' => 2,
        ]);
    }

    public function test_import_from_spreadsheet_paste_handles_pegawai_tsv_spaced_nip_name_and_header_skip(): void
    {
        $peg1 = Pegawai::factory()->create(['nip' => '199001012020011001', 'nama' => 'Siti Rahmawati']);
        $peg2 = Pegawai::factory()->create(['nip' => '199202022021011002', 'nama' => 'Ahmad Fauzi']);

        $kegiatan = Kegiatan::create([
            'id' => 'keg-paste-pegawai',
            'nama' => 'Survei Paste Pegawai',
            'has_translok' => true,
        ]);

        $raw = "\xEF\xBB\xBFNIP\tKuota\tPeran\tCatatan\n"
            . "19900101 202001 1 001\t3 kali\tPML\tKecamatan Mempawah Hilir\n"
            . "ahmad   fauzi\t2\t\tCatatan Ahmad\n"
            . "Nama Tidak Ada\t4\n";

        $res = app(TranslokMatrixImportService::class)->importFromSpreadsheetPaste(
            $kegiatan,
            AlokasiTranslok::JENIS_PEGAWAI,
            $raw,
            1
        );

        $this->assertSame(2, $res['created']);
        $this->assertSame(0, $res['updated']);
        $this->assertSame(1, $res['skipped_headers']);
        $this->assertSame(['Nama Tidak Ada'], $res['not_found']);
        $this->assertEmpty($res['invalid_rows']);

        $this->assertDatabaseHas('alokasi_transloks', [
            'kegiatan_id' => $kegiatan->id,
            'nip' => $peg1->nip,
            'kuota_translok' => 3,
            'peran' => 'PML',
            'catatan' => 'Kecamatan Mempawah Hilir',
        ]);
        $this->assertDatabaseHas('alokasi_transloks', [
            'kegiatan_id' => $kegiatan->id,
            'nip' => $peg2->nip,
            'kuota_translok' => 2,
            'peran' => 'PEGAWAI',
            'catatan' => 'Catatan Ahmad',
        ]);
    }

    public function test_import_from_spreadsheet_paste_handles_mitra_csv_and_default_location(): void
    {
        Mitra::create(['id_sobat' => '61040011', 'nama_1' => 'Mitra Satu']);
        Mitra::create(['id_sobat' => '61040022', 'nama_1' => 'Mitra Dua']);

        $kegiatan = Kegiatan::create([
            'id' => 'keg-paste-mitra',
            'nama' => 'Survei Paste Mitra',
            'has_translok' => true,
        ]);

        $lokasiDefault = [
            ['kecamatan_ids' => ['6104010']],
        ];

        $raw = "ID Sobat;Jatah;Peran;Catatan\n"
            . "61040011;4;Pengawas;Blok 1\n"
            . "mitra dua;2;;\n";

        $res = app(TranslokMatrixImportService::class)->importFromSpreadsheetPaste(
            $kegiatan,
            AlokasiTranslok::JENIS_MITRA,
            $raw,
            1,
            Constants::LEVEL_PENUGASAN_KECAMATAN,
            $lokasiDefault
        );

        $this->assertSame(2, $res['created']);
        $this->assertSame(1, $res['skipped_headers']);
        $this->assertEmpty($res['not_found']);
        $this->assertEmpty($res['invalid_rows']);

        $alokasiSatu = AlokasiTranslok::where('kegiatan_id', $kegiatan->id)->where('id_sobat', '61040011')->firstOrFail();
        $this->assertSame('PML', $alokasiSatu->peran);
        $this->assertSame(4, $alokasiSatu->kuota_translok);
        $this->assertSame(Constants::LEVEL_PENUGASAN_KECAMATAN, $alokasiSatu->level_lokasi_mitra);
        $this->assertSame($lokasiDefault, $alokasiSatu->lokasi_penugasan);

        $alokasiDua = AlokasiTranslok::where('kegiatan_id', $kegiatan->id)->where('id_sobat', '61040022')->firstOrFail();
        $this->assertSame('PPL', $alokasiDua->peran);
        $this->assertSame(2, $alokasiDua->kuota_translok);
    }

    public function test_import_from_spreadsheet_paste_handles_duplicate_rows_and_protects_scheduled_quota(): void
    {
        $pegNew = Pegawai::factory()->create(['nip' => '199303032022011001', 'nama' => 'Pegawai Duplikat']);
        $pegScheduled = Pegawai::factory()->create(['nip' => '199303032022011002', 'nama' => 'Pegawai Terkunci']);

        $kegiatan = Kegiatan::create([
            'id' => 'keg-paste-guard',
            'nama' => 'Survei Paste Guard',
            'has_translok' => true,
        ]);

        $alokasi = AlokasiTranslok::create([
            'kegiatan_id' => $kegiatan->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_PEGAWAI,
            'nip' => $pegScheduled->nip,
            'peran' => 'PEGAWAI',
            'kuota_translok' => 3,
        ]);

        JadwalTranslok::create(['alokasi_translok_id' => $alokasi->id, 'kegiatan_id' => $kegiatan->id, 'tanggal' => '2027-03-01']);
        JadwalTranslok::create(['alokasi_translok_id' => $alokasi->id, 'kegiatan_id' => $kegiatan->id, 'tanggal' => '2027-03-02']);

        $raw = "{$pegNew->nip}\t2\tPEGAWAI\tAwal\n"
            . "{$pegNew->nip}\t5\tPML\tRevisi\n"
            . "{$pegScheduled->nip}\t1\tPEGAWAI\n";

        $res = app(TranslokMatrixImportService::class)->importFromSpreadsheetPaste(
            $kegiatan,
            AlokasiTranslok::JENIS_PEGAWAI,
            $raw
        );

        $this->assertSame(1, $res['created']);
        $this->assertSame(1, $res['updated']);
        $this->assertCount(1, $res['invalid_rows']);
        $this->assertStringContainsString('sudah terisi 2 jadwal', $res['invalid_rows'][0]);

        $this->assertDatabaseHas('alokasi_transloks', [
            'kegiatan_id' => $kegiatan->id,
            'nip' => $pegNew->nip,
            'kuota_translok' => 5,
            'peran' => 'PML',
            'catatan' => 'Revisi',
        ]);
        $this->assertDatabaseHas('alokasi_transloks', [
            'kegiatan_id' => $kegiatan->id,
            'nip' => $pegScheduled->nip,
            'kuota_translok' => 3,
        ]);
    }
}
