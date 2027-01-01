<?php

namespace Tests\Feature;

use App\Models\AlokasiTranslok;
use App\Models\Kegiatan;
use App\Models\KegiatanManmit;
use App\Models\Mitra;
use App\Models\NomorSurat;
use App\Models\Pegawai;
use App\Services\Surat\UndanganDocumentService;
use App\Supports\Constants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UndanganDocumentTest extends TestCase
{
    use RefreshDatabase;

    public function test_category_detection_and_klasifikasi_defaults_match_2026_patterns(): void
    {
        $svc = app(UndanganDocumentService::class);

        $pel = new Kegiatan(['nama' => 'Pelatihan Pendataan Survei IMK 2026']);
        $peng = new Kegiatan(['nama' => 'Pelatihan Pengolahan SPKRT 2027']);
        $rap = new Kegiatan(['nama' => 'Rapat Evaluasi Triwulan IV 2026']);
        $sos = new Kegiatan(['nama' => 'Pembinaan Statistik Sektoral Desa Cantik 2026']);

        $this->assertSame('pelatihan', $svc->detectDefaultKategori($pel));
        $this->assertSame('VS.220', $svc->defaultKlasifikasiFor('pelatihan', $pel->nama));
        $this->assertSame('VS.230', $svc->defaultKlasifikasiFor('pelatihan', $peng->nama));
        $this->assertSame('rapat', $svc->detectDefaultKategori($rap));
        $this->assertSame('SS.330', $svc->defaultKlasifikasiFor('rapat', $rap->nama));
        $this->assertSame('sosialisasi', $svc->detectDefaultKategori($sos));
        $this->assertSame('HM.310', $svc->defaultKlasifikasiFor('sosialisasi', $sos->nama));
    }

    public function test_issue_and_render_undangan_pdf_with_daftar_peserta_and_daftar_hadir(): void
    {
        $kepala = Pegawai::create([
            'nip' => '196908031992111001',
            'nip9' => '196908001',
            'nama' => 'Kepala Uji',
            'panggilan' => 'Kepala',
            'golongan' => 'b',
            'pangkat' => 'IV',
            'jabatan' => 'Kepala BPS Kabupaten Mempawah',
            'email' => 'kepala@example.test',
            'unit_kerja' => 'BPS Kabupaten Mempawah',
        ]);
        $pj = Pegawai::create([
            'nip' => '199306062016021001',
            'nip9' => '199306001',
            'nama' => 'Ketua Tim Uji',
            'panggilan' => 'PJ',
            'golongan' => 'a',
            'pangkat' => 'III',
            'jabatan' => 'Statistisi',
            'email' => 'pj@example.test',
            'unit_kerja' => 'BPS Kabupaten Mempawah',
        ]);
        $mitra = Mitra::create([
            'id_sobat' => '6104998',
            'nama_1' => 'Mitra Undangan Uji',
            'nik' => '1234567890123498',
            'email' => 'mitra-u@example.test',
        ]);

        $manmit = KegiatanManmit::create([
            'id' => 'IMK26-UND',
            'nama' => 'Survei IMK 2026 Uji',
            'jenis_kegiatan' => 'SURVEI',
            'frekuensi_kegiatan' => 'TAHUNAN',
            'tgl_mulai_pelaksanaan' => '2026-01-01',
            'tgl_akhir_pelaksanaan' => '2026-12-31',
        ]);
        $kegiatan = Kegiatan::create([
            'id' => 'pelatihan-imk-und',
            'nama' => 'Pelatihan Pendataan IMK 2026',
            'kegiatan_manmit_id' => $manmit->id,
            'pj_kegiatan_id' => $pj->nip,
            'jenis_surat_tugas_default' => Constants::PERJALAN_DINAS_DALAM_KOTA,
            'has_translok' => true,
            'tgl_awal_perjadin' => '2026-12-28',
            'tgl_akhir_perjadin' => '2026-12-28',
        ]);

        AlokasiTranslok::create([
            'kegiatan_id' => $kegiatan->id,
            'nip' => $pj->nip,
            'jenis_petugas' => AlokasiTranslok::JENIS_PEGAWAI,
            'peran' => 'PENGAWAS',
            'kuota_translok' => 1,
        ]);
        AlokasiTranslok::create([
            'kegiatan_id' => $kegiatan->id,
            'id_sobat' => $mitra->id_sobat,
            'jenis_petugas' => AlokasiTranslok::JENIS_MITRA,
            'peran' => 'PPL',
            'kuota_translok' => 1,
        ]);

        $svc = app(UndanganDocumentService::class);
        $surat = $svc->issueUndangan($kegiatan, [
            'kategori' => 'pelatihan',
            'perihal' => 'Undangan Pelatihan Pendataan IMK 2026',
            'tujuan' => 'Daftar Peserta Terlampir',
            'tanggal_surat' => now()->toDateString(),
            'kode_unit' => '61043',
            'waktu' => '08.30 s.d. 16.00 WIB',
            'tempat' => 'Aula BPS Kabupaten Mempawah',
            'agenda' => 'Pendalaman kuesioner VIMK26',
            'sertakan_daftar_peserta' => true,
            'sertakan_daftar_hadir' => true,
        ]);

        $this->assertInstanceOf(NomorSurat::class, $surat);
        $this->assertSame('VS.220', $surat->kode_klasifikasi);
        $this->assertSame('undangan', $surat->meta_json['doc_type'] ?? null);
        $this->assertSame($kegiatan->id, $surat->meta_json['kegiatan_id'] ?? null);
        $this->assertSame($surat->id, $svc->findLatestUndangan($kegiatan)?->id);

        $payload = $svc->buildPayload($kegiatan, $surat);
        $this->assertCount(2, $payload['peserta']);
        $this->assertTrue($payload['sertakan_daftar_peserta']);
        $this->assertTrue($payload['sertakan_daftar_hadir']);
        $this->assertSame($kepala->nama, $payload['ttd_nama']);

        $html = view('pdf.surat.undangan', $payload)->render();
        $this->assertStringContainsString($surat->display_nomor, $html);
        $this->assertStringContainsString('DAFTAR PESERTA TERUNDANG', $html);
        $this->assertStringContainsString('DAFTAR HADIR PESERTA', $html);
        $this->assertStringContainsString('#0a2540', $html);
        $this->assertStringNotContainsString('00:00:00', $html);

        $pdf = $svc->renderPdf($kegiatan, $surat);
        $bytes = (string) $pdf->getContent();
        $this->assertStringStartsWith('%PDF', $bytes);
        $this->assertStringContainsString('no-store', (string) $pdf->headers->get('Cache-Control'));
    }

    public function test_blended_mooc_synchronous_offline_schedule_renders_and_scopes_attendance_to_offline(): void
    {
        Pegawai::create([
            'nip' => '196908031992111001',
            'nip9' => '196908001',
            'nama' => 'Kepala Uji',
            'panggilan' => 'Kepala',
            'golongan' => 'b',
            'pangkat' => 'IV',
            'jabatan' => 'Kepala BPS Kabupaten Mempawah',
            'email' => 'kepala@example.test',
            'unit_kerja' => 'BPS Kabupaten Mempawah',
        ]);
        $pj = Pegawai::create([
            'nip' => '199306062016021001',
            'nip9' => '199306001',
            'nama' => 'Ketua Tim Uji',
            'panggilan' => 'PJ',
            'golongan' => 'a',
            'pangkat' => 'III',
            'jabatan' => 'Statistisi',
            'email' => 'pj@example.test',
            'unit_kerja' => 'BPS Kabupaten Mempawah',
        ]);
        $kegiatan = Kegiatan::create([
            'id' => 'pelatihan-blended-test',
            'nama' => 'Pelatihan Petugas SPKRT 2027',
            'pj_kegiatan_id' => $pj->nip,
            'jenis_surat_tugas_default' => Constants::PERJALAN_DINAS_DALAM_KOTA,
            'has_translok' => true,
            'tgl_awal_perjadin' => '2026-11-09',
            'tgl_akhir_perjadin' => '2026-11-13',
        ]);

        $svc = app(UndanganDocumentService::class);
        $surat = $svc->issueUndangan($kegiatan, [
            'kategori' => 'pelatihan',
            'perihal' => 'Undangan Pelatihan Hybrid SPKRT 2027',
            'tanggal_surat' => now()->toDateString(),
            'sesi_jadwal' => [
                [
                    'nama_sesi' => 'Tahap 1: Mandiri MOOC',
                    'metode' => 'mooc',
                    'tgl_mulai' => '2026-11-09',
                    'tgl_akhir' => '2026-11-10',
                    'waktu' => 'Mandiri',
                    'tempat_media' => 'GOJAGS / LMS BPS',
                    'jp_catatan' => '6 JP',
                ],
                [
                    'nama_sesi' => 'Tahap 2: Pembelajaran Daring',
                    'metode' => 'synchronous',
                    'tgl_mulai' => '2026-11-11',
                    'tgl_akhir' => '2026-11-11',
                    'waktu' => '08.00 s.d. 12.00 WIB',
                    'tempat_media' => 'Zoom Meeting',
                    'jp_catatan' => '4 JP',
                ],
                [
                    'nama_sesi' => 'Tahap 3: Tatap Muka',
                    'metode' => 'offline',
                    'tgl_mulai' => '2026-11-13',
                    'tgl_akhir' => '2026-11-13',
                    'waktu' => '08.30 s.d. 16.00 WIB',
                    'tempat_media' => 'Ruang Rapat BPS Mempawah',
                    'jp_catatan' => 'Ada Translok',
                ],
            ],
            'sertakan_daftar_hadir' => true,
        ]);

        $payload = $svc->buildPayload($kegiatan, $surat);
        $this->assertCount(3, $payload['sesi_jadwal']);
        $this->assertStringContainsString('13 November 2026', $payload['hadir_hari_tanggal']);
        $this->assertStringNotContainsString('09 November 2026', $payload['hadir_hari_tanggal']);
        $this->assertSame('Ruang Rapat BPS Mempawah', $payload['hadir_tempat']);

        $html = view('pdf.surat.undangan', $payload)->render();
        $this->assertStringContainsString('MOOC / Mandiri (Asinkronus)', $html);
        $this->assertStringContainsString('Synchronous / Daring (Zoom)', $html);
        $this->assertStringContainsString('Offline / Tatap Muka (Luring)', $html);
        $this->assertStringContainsString('GOJAGS / LMS BPS', $html);
        $this->assertStringContainsString('Ruang Rapat BPS Mempawah', $html);
        $this->assertStringStartsWith('%PDF', (string) $svc->renderPdf($kegiatan, $surat)->getContent());
    }
}
