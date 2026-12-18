<?php

namespace Database\Seeders;

use App\Models\AlokasiTranslok;
use App\Models\JadwalTranslok;
use App\Models\Kegiatan;
use App\Models\LaporanPerjadin;
use App\Models\MasterSls;
use App\Models\Mitra;
use App\Models\NomorSurat;
use App\Models\Pegawai;
use App\Models\Pengaturan;
use App\Models\Penugasan;
use App\Models\PresetRutePerjadin;
use App\Models\RiwayatPengajuan;
use App\Models\TujuanSuratTugas;
use App\Models\User;
use App\Services\SuratTugas\TranslokScheduleService;
use App\Services\WhatsappNotifier;
use App\Supports\Constants;
use App\Supports\TanggalMerah;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Spatie\Permission\Models\Role;

class StagingTranslokQaSeeder extends Seeder
{
    public const KEGIATAN_IDS = [
        'qa-translok-spkrt-2027',
        'qa-translok-ubinan-palawija-2027',
        'qa-translok-simoppel-nonsppd-2026',
        'qa-translok-sklnp-overdue-2026',
    ];

    public const QA_PEGAWAI_NIP = '999901012026011001';

    public const QA_PJ_NIP = '999902022026012002';

    public const QA_PPK_NIP = '999903032026011003';

    public const QA_NIPS = [
        self::QA_PEGAWAI_NIP,
        self::QA_PJ_NIP,
        self::QA_PPK_NIP,
    ];

    public const QA_PEGAWAI_EMAIL = 'qa.pegawai@stg.dokterv.local';

    public const QA_PJ_EMAIL = 'qa.pj@stg.dokterv.local';

    public const QA_PPK_EMAIL = 'qa.ppk@stg.dokterv.local';

    public const QA_EMAILS = [
        self::QA_PEGAWAI_EMAIL,
        self::QA_PJ_EMAIL,
        self::QA_PPK_EMAIL,
    ];

    public const QA_MITRA_ID_SOBAT = '999900000001';

    public const FIXTURE_FOTO_PATH = 'qa-fixtures/foto-qa-sample.jpg';

    public const FIXTURE_SPTJM_PATH = 'qa-fixtures/sptjm-qa-sample.pdf';

    /**
     * Jalankan seeder fixture QA khusus staging secara idempoten dengan guard anti-produksi.
     */
    public function run(): void
    {
        self::assertSafeEnvironment();

        $passwords = [
            'pegawai' => self::requirePasswordEnv('STAGING_QA_PASSWORD_PEGAWAI'),
            'pj' => self::requirePasswordEnv('STAGING_QA_PASSWORD_PJ'),
            'ppk' => self::requirePasswordEnv('STAGING_QA_PASSWORD_PPK'),
        ];

        self::purge(includeAccounts: false);
        $this->ensureStaticFixtures();

        $accounts = $this->upsertQaAccounts($passwords);
        $pjUser = $accounts['pj'];

        $wilayah = $this->resolveWilayahAndCoords();
        $dates = $this->computeWorkdayDates();

        /** @var TranslokScheduleService $scheduleService */
        $scheduleService = app(TranslokScheduleService::class);

        // 1. Kegiatan SPPD Dalam Kota (SPKRT): menguji status DIKIRIM, DISETUJUI, DICETAK, draft laporan, PJ & Mitra
        $kegSpkrt = Kegiatan::updateOrCreate(
            ['id' => 'qa-translok-spkrt-2027'],
            [
                'nama' => '[QA] Identifikasi Rumah Tangga Sampel SPKRT 2027 Triwulan I',
                'nomor_surat_referensi' => 'B-991/61040/VS.000/12/2026',
                'tgl_awal_perjadin' => $dates['dMinus2']->copy()->subDays(14)->startOfDay()->toDateTimeString(),
                'tgl_akhir_perjadin' => $dates['dPlus1']->copy()->addDays(20)->startOfDay()->toDateTimeString(),
                'target_pengumpulan_at' => $dates['targetSpkrt']->toDateString(),
                'pj_kegiatan_id' => self::QA_PJ_NIP,
                'kegiatan_manmit_id' => null,
                'has_translok' => true,
                'enforce_kuota_translok' => true,
                'jenis_surat_tugas_default' => Constants::PERJALAN_DINAS_DALAM_KOTA,
                'level_lokasi_pegawai' => Constants::LEVEL_PENUGASAN_DESA_KELURAHAN,
            ]
        );

        $alokasiSpkrtPegawai = AlokasiTranslok::create([
            'kegiatan_id' => $kegSpkrt->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_PEGAWAI,
            'nip' => self::QA_PEGAWAI_NIP,
            'peran' => 'PML',
            'kuota_translok' => 5,
            'catatan' => '[QA] Skenario DIKIRIM (reschedule/batal), DISETUJUI (1-tap visum & foto), dan DICETAK (draft laporan).',
        ]);

        // Skenario A: dPlus1 -> tetap DIKIRIM (reschedule / batal)
        $scheduleService->submitPegawaiSchedules($alokasiSpkrtPegawai, [[
            'tanggal' => $dates['dPlus1']->toDateString(),
            'lokasi_tujuan' => [['desa_kel_ids' => [$wilayah['desaTanjung']]]],
            'transportasi' => Constants::TRANSPORTASI_KENDARAAN_PRIBADI,
        ]], self::QA_PEGAWAI_NIP);

        // Skenario B: dToday -> DISETUJUI, visum belum dicap, laporan belum_dibuat
        $resB = $scheduleService->submitPegawaiSchedules($alokasiSpkrtPegawai, [[
            'tanggal' => $dates['dToday']->toDateString(),
            'lokasi_tujuan' => [['desa_kel_ids' => [$wilayah['desaKualaSecapah']]]],
            'transportasi' => Constants::TRANSPORTASI_KENDARAAN_PRIBADI,
        ]], self::QA_PEGAWAI_NIP);
        $penB = $resB['penugasans'][0];
        if ($penB->riwayatPengajuan?->status !== Constants::STATUS_PENGAJUAN_DISETUJUI) {
            $penB->setujui(checkRole: false);
        }

        // Skenario C: dMinus2 -> DICETAK, visum sudah dicap, laporan draft dengan foto GPS
        $resC = $scheduleService->submitPegawaiSchedules($alokasiSpkrtPegawai, [[
            'tanggal' => $dates['dMinus2']->toDateString(),
            'lokasi_tujuan' => [['desa_kel_ids' => [$wilayah['desaSungaiPurunKecil']]]],
            'transportasi' => Constants::TRANSPORTASI_KENDARAAN_DINAS,
        ]], self::QA_PEGAWAI_NIP);
        $penC = $resC['penugasans'][0];
        if ($penC->riwayatPengajuan?->status !== Constants::STATUS_PENGAJUAN_DISETUJUI) {
            $penC->setujui(checkRole: false);
        }
        $penC->refresh()->riwayatPengajuan?->updateStatus(
            Constants::STATUS_PENGAJUAN_DICETAK,
            'tgl_dibuat',
            $dates['dMinus2']->copy()->setTime(9, 0)
        );
        JadwalTranslok::where('penugasan_id', $penC->id)->update([
            'visum_dicap_at' => $dates['dMinus2']->copy()->setTime(11, 30),
        ]);
        LaporanPerjadin::create([
            'penugasan_id' => $penC->id,
            'tanggal_laporan' => $dates['dMinus2']->toDateString(),
            'batas_pengajuan_at' => $dates['dMinus2']->copy()->addMonthNoOverflow()->toDateString(),
            'diajukan_pencairan_at' => null,
            'is_terlambat' => false,
            'status_dispensasi' => LaporanPerjadin::DISPENSASI_NONE,
            'isi_kegiatan' => $this->buildSampleIsiKegiatan(
                $dates['dMinus2']->toDateString(),
                'Kantor Camat Sungai Pinyuh (Visum SPPD)',
                $wilayah['coordSungaiPinyuh'],
                'Desa Sungai Purun Kecil',
                '[QA] Identifikasi rumah tangga sampel SPKRT 2027 di Desa Sungai Purun Kecil.',
                true,
                [self::FIXTURE_FOTO_PATH]
            ),
            'hasil_kegiatan' => null,
            'foto_dokumentasi' => [self::FIXTURE_FOTO_PATH],
        ]);

        // Alokasi PJ pada SPKRT (0 jadwal) untuk uji switch scope=mine vs scope=pj
        AlokasiTranslok::create([
            'kegiatan_id' => $kegSpkrt->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_PEGAWAI,
            'nip' => self::QA_PJ_NIP,
            'peran' => 'PML',
            'kuota_translok' => 2,
            'catatan' => '[QA] Alokasi milik akun PJ untuk menguji perpindahan scope=mine vs scope=pj.',
        ]);

        // Alokasi Mitra pada SPKRT
        AlokasiTranslok::create([
            'kegiatan_id' => $kegSpkrt->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_MITRA,
            'id_sobat' => self::QA_MITRA_ID_SOBAT,
            'peran' => 'PPL',
            'kuota_translok' => 4,
            'level_lokasi_mitra' => Constants::LEVEL_PENUGASAN_DESA_KELURAHAN,
            'lokasi_penugasan' => [['desa_kel_ids' => [$wilayah['desaTanjung']]]],
            'penugasan_mitra_id' => null,
            'catatan' => '[QA] Contoh baris alokasi mitra di matriks desktop.',
        ]);

        // 2. Kegiatan Mode Monitoring (enforce_kuota_translok = false, level kecamatan, 0 jadwal)
        $kegUbinan = Kegiatan::updateOrCreate(
            ['id' => 'qa-translok-ubinan-palawija-2027'],
            [
                'nama' => '[QA] Pengawasan Updating Ubinan Palawija SR 1 - 2027',
                'nomor_surat_referensi' => 'B-992/61040/VS.000/12/2026',
                'tgl_awal_perjadin' => $dates['dMinus5']->copy()->startOfDay()->toDateTimeString(),
                'tgl_akhir_perjadin' => $dates['dPlus1']->copy()->addDays(24)->startOfDay()->toDateTimeString(),
                'target_pengumpulan_at' => $dates['targetUbinan']->toDateString(),
                'pj_kegiatan_id' => self::QA_PJ_NIP,
                'kegiatan_manmit_id' => null,
                'has_translok' => true,
                'enforce_kuota_translok' => false,
                'jenis_surat_tugas_default' => Constants::PERJALAN_DINAS_DALAM_KOTA,
                'level_lokasi_pegawai' => Constants::LEVEL_PENUGASAN_KECAMATAN,
            ]
        );

        AlokasiTranslok::create([
            'kegiatan_id' => $kegUbinan->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_PEGAWAI,
            'nip' => self::QA_PEGAWAI_NIP,
            'peran' => 'PEGAWAI',
            'kuota_translok' => 3,
            'catatan' => '[QA] Skenario mode monitoring (kuota tidak dikunci), level kecamatan, dan uji occupied_dates lintas kegiatan.',
        ]);

        // 3. Kegiatan NON_SPPD (Simoppel): uji NON_SPPD ber-translok (visum aktif, tanpa SPD/transportasi), MENDEKATI_BATAS, dan SELESAI_DIAJUKAN
        $kegSimoppel = Kegiatan::updateOrCreate(
            ['id' => 'qa-translok-simoppel-nonsppd-2026'],
            [
                'nama' => '[QA] Pemeriksaan Lapangan Angkutan Laut Simoppel 2026 (Non-SPPD)',
                'nomor_surat_referensi' => 'B-993/61040/VS.000/12/2026',
                'tgl_awal_perjadin' => $dates['dApproaching']->copy()->subDays(2)->startOfDay()->toDateTimeString(),
                'tgl_akhir_perjadin' => $dates['dPlus1']->copy()->addDays(14)->startOfDay()->toDateTimeString(),
                'target_pengumpulan_at' => $dates['targetSimoppel']->toDateString(),
                'pj_kegiatan_id' => self::QA_PJ_NIP,
                'kegiatan_manmit_id' => null,
                'has_translok' => true,
                'enforce_kuota_translok' => true,
                'jenis_surat_tugas_default' => Constants::NON_SPPD,
                'level_lokasi_pegawai' => Constants::LEVEL_PENUGASAN_NAMA_TEMPAT,
            ]
        );

        $alokasiSimoppel = AlokasiTranslok::create([
            'kegiatan_id' => $kegSimoppel->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_PEGAWAI,
            'nip' => self::QA_PEGAWAI_NIP,
            'peran' => 'PEGAWAI',
            'kuota_translok' => 3,
            'catatan' => '[QA] Skenario Non-SPPD: 1 mendekati batas belum kumpul, 1 sudah dikumpulkan PJ.',
        ]);

        // Skenario D: dApproaching -> NON_SPPD DISETUJUI, MENDEKATI_BATAS, laporan selesai
        $resD = $scheduleService->submitPegawaiSchedules($alokasiSimoppel, [[
            'tanggal' => $dates['dApproaching']->toDateString(),
            'lokasi_tujuan' => [['nama_tempat' => 'Pelabuhan Kuala Mempawah']],
            'transportasi' => Constants::TRANSPORTASI_KENDARAAN_PRIBADI,
        ]], self::QA_PEGAWAI_NIP);
        $penD = $resD['penugasans'][0];
        if ($penD->riwayatPengajuan?->status !== Constants::STATUS_PENGAJUAN_DISETUJUI) {
            $penD->setujui(checkRole: false);
        }
        LaporanPerjadin::create([
            'penugasan_id' => $penD->id,
            'tanggal_laporan' => $dates['dApproaching']->toDateString(),
            'batas_pengajuan_at' => $dates['dApproaching']->copy()->addMonthNoOverflow()->toDateString(),
            'diajukan_pencairan_at' => null,
            'is_terlambat' => false,
            'status_dispensasi' => LaporanPerjadin::DISPENSASI_NONE,
            'isi_kegiatan' => $this->buildSampleIsiKegiatan(
                $dates['dApproaching']->toDateString(),
                null,
                $wilayah['coordMempawahHilir'],
                'Pelabuhan Kuala Mempawah',
                '[QA] Pemeriksaan lapangan dan konfirmasi data angkutan laut Simoppel di Pelabuhan Kuala Mempawah.',
                false,
                []
            ),
            'hasil_kegiatan' => [
                'uraian_kegiatan_polished' => '[QA] Telah dilaksanakan pemeriksaan lapangan kegiatan Simoppel di Pelabuhan Kuala Mempawah dengan hasil dokumen manifes lengkap dan terverifikasi.',
                'tabel_kegiatan' => [[
                    'tanggal' => $dates['dApproaching']->toDateString(),
                    'lokasi' => 'Pelabuhan Kuala Mempawah',
                    'uraian' => 'Verifikasi data manifest angkutan laut Simoppel 2026.',
                ]],
            ],
            'foto_dokumentasi' => [],
        ]);

        // Skenario E: dMinus5 -> NON_SPPD sudah dikumpulkan PJ -> DIKUMPULKAN & SELESAI_DIAJUKAN
        $resE = $scheduleService->submitPegawaiSchedules($alokasiSimoppel, [[
            'tanggal' => $dates['dMinus5']->toDateString(),
            'lokasi_tujuan' => [['nama_tempat' => 'UPP Kelas III Mempawah']],
            'transportasi' => Constants::TRANSPORTASI_KENDARAAN_PRIBADI,
        ]], self::QA_PEGAWAI_NIP);
        $penE = $resE['penugasans'][0];
        if ($penE->riwayatPengajuan?->status !== Constants::STATUS_PENGAJUAN_DISETUJUI) {
            $penE->setujui(checkRole: false);
        }
        LaporanPerjadin::create([
            'penugasan_id' => $penE->id,
            'tanggal_laporan' => $dates['dMinus5']->toDateString(),
            'batas_pengajuan_at' => $dates['dMinus5']->copy()->addMonthNoOverflow()->toDateString(),
            'diajukan_pencairan_at' => null,
            'is_terlambat' => false,
            'status_dispensasi' => LaporanPerjadin::DISPENSASI_NONE,
            'isi_kegiatan' => $this->buildSampleIsiKegiatan(
                $dates['dMinus5']->toDateString(),
                null,
                $wilayah['coordMempawahHilir'],
                'UPP Kelas III Mempawah',
                '[QA] Koordinasi data operasional kapal bersama UPP Kelas III Mempawah.',
                false,
                []
            ),
            'hasil_kegiatan' => [
                'uraian_kegiatan_polished' => '[QA] Koordinasi pengumpulan data angkutan laut di UPP Kelas III Mempawah telah selesai dilaksanakan.',
                'tabel_kegiatan' => [[
                    'tanggal' => $dates['dMinus5']->toDateString(),
                    'lokasi' => 'UPP Kelas III Mempawah',
                    'uraian' => 'Koordinasi rekap kedatangan dan keberangkatan kapal.',
                ]],
            ],
            'foto_dokumentasi' => [],
        ]);
        $jadwalE = JadwalTranslok::where('penugasan_id', $penE->id)->first();
        if ($jadwalE) {
            $scheduleService->markCollected($jadwalE, $pjUser, '[QA] Berkas fisik telah diterima PJ.');
        }

        // 4. Kegiatan Overdue >1 Bulan (SKLNP): uji wajib SPTJM dan antrean dispensasi PPK
        $kegSklmp = Kegiatan::updateOrCreate(
            ['id' => 'qa-translok-sklnp-overdue-2026'],
            [
                'nama' => '[QA] Pendataan Survei Khusus Lembaga Non Profit (SKLNP) 2026',
                'nomor_surat_referensi' => 'B-994/61040/VS.000/11/2026',
                'tgl_awal_perjadin' => $dates['dOverduePendingPpk']->copy()->subDays(5)->startOfDay()->toDateTimeString(),
                'tgl_akhir_perjadin' => $dates['dOverdueOpen']->copy()->addDays(2)->startOfDay()->toDateTimeString(),
                'target_pengumpulan_at' => $dates['dOverdueOpen']->copy()->addDays(5)->toDateString(),
                'pj_kegiatan_id' => self::QA_PJ_NIP,
                'kegiatan_manmit_id' => null,
                'has_translok' => true,
                'enforce_kuota_translok' => true,
                'jenis_surat_tugas_default' => Constants::PERJALAN_DINAS_DALAM_KOTA,
                'level_lokasi_pegawai' => Constants::LEVEL_PENUGASAN_DESA_KELURAHAN,
            ]
        );

        $alokasiSklmp = AlokasiTranslok::create([
            'kegiatan_id' => $kegSklmp->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_PEGAWAI,
            'nip' => self::QA_PEGAWAI_NIP,
            'peran' => 'PML',
            'kuota_translok' => 2,
            'catatan' => '[QA] Skenario keterlambatan >1 bulan: 1 siap upload SPTJM, 1 MENUNGGU_PPK.',
        ]);

        // Skenario F: dOverdueOpen -> TERLAMBAT, belum diajukan (uji cetak & upload SPTJM)
        $resF = $scheduleService->submitPegawaiSchedules($alokasiSklmp, [[
            'tanggal' => $dates['dOverdueOpen']->toDateString(),
            'lokasi_tujuan' => [['desa_kel_ids' => [$wilayah['desaSungaiNipah']]]],
            'transportasi' => Constants::TRANSPORTASI_KENDARAAN_PRIBADI,
        ]], self::QA_PEGAWAI_NIP);
        $penF = $resF['penugasans'][0];
        if ($penF->riwayatPengajuan?->status !== Constants::STATUS_PENGAJUAN_DISETUJUI) {
            $penF->setujui(checkRole: false);
        }
        $penF->refresh()->riwayatPengajuan?->updateStatus(
            Constants::STATUS_PENGAJUAN_DICETAK,
            'tgl_dibuat',
            $dates['dOverdueOpen']->copy()->setTime(9, 30)
        );
        JadwalTranslok::where('penugasan_id', $penF->id)->update([
            'visum_dicap_at' => $dates['dOverdueOpen']->copy()->setTime(13, 0),
        ]);
        LaporanPerjadin::create([
            'penugasan_id' => $penF->id,
            'tanggal_laporan' => $dates['dOverdueOpen']->toDateString(),
            'batas_pengajuan_at' => $dates['dOverdueOpen']->copy()->addMonthNoOverflow()->toDateString(),
            'diajukan_pencairan_at' => null,
            'is_terlambat' => true,
            'status_dispensasi' => LaporanPerjadin::DISPENSASI_NONE,
            'isi_kegiatan' => $this->buildSampleIsiKegiatan(
                $dates['dOverdueOpen']->toDateString(),
                'Kantor Camat Jongkat (Visum SPPD)',
                $wilayah['coordJongkat'],
                'Desa Sungai Nipah',
                '[QA] Pendataan SKLNP 2026 di Desa Sungai Nipah bersama pengurus lembaga non-profit.',
                true,
                [self::FIXTURE_FOTO_PATH]
            ),
            'hasil_kegiatan' => [
                'uraian_kegiatan_polished' => '[QA] Pendataan SKLNP 2026 di Desa Sungai Nipah telah dilaksanakan terhadap responden lembaga non-profit sasaran.',
                'tabel_kegiatan' => [[
                    'tanggal' => $dates['dOverdueOpen']->toDateString(),
                    'lokasi' => 'Desa Sungai Nipah',
                    'uraian' => 'Wawancara dan verifikasi dokumen SKLNP 2026.',
                ]],
            ],
            'foto_dokumentasi' => [self::FIXTURE_FOTO_PATH],
        ]);

        // Skenario G: dOverduePendingPpk -> TERLAMBAT, SPTJM terunggah, status MENUNGGU_PPK
        $resG = $scheduleService->submitPegawaiSchedules($alokasiSklmp, [[
            'tanggal' => $dates['dOverduePendingPpk']->toDateString(),
            'lokasi_tujuan' => [['desa_kel_ids' => [$wilayah['desaJungkat']]]],
            'transportasi' => Constants::TRANSPORTASI_KENDARAAN_PRIBADI,
        ]], self::QA_PEGAWAI_NIP);
        $penG = $resG['penugasans'][0];
        if ($penG->riwayatPengajuan?->status !== Constants::STATUS_PENGAJUAN_DISETUJUI) {
            $penG->setujui(checkRole: false);
        }
        JadwalTranslok::where('penugasan_id', $penG->id)->update([
            'visum_dicap_at' => $dates['dOverduePendingPpk']->copy()->setTime(14, 0),
        ]);
        LaporanPerjadin::create([
            'penugasan_id' => $penG->id,
            'tanggal_laporan' => $dates['dOverduePendingPpk']->toDateString(),
            'batas_pengajuan_at' => $dates['dOverduePendingPpk']->copy()->addMonthNoOverflow()->toDateString(),
            'diajukan_pencairan_at' => now()->subDay(),
            'is_terlambat' => true,
            'alasan_keterlambatan' => '[QA] Keterlambatan pengajuan karena menunggu penandatanganan visum pejabat desa yang sedang dinas luar.',
            'sptjm_file_path' => self::FIXTURE_SPTJM_PATH,
            'status_dispensasi' => LaporanPerjadin::DISPENSASI_MENUNGGU_PPK,
            'isi_kegiatan' => $this->buildSampleIsiKegiatan(
                $dates['dOverduePendingPpk']->toDateString(),
                'Kantor Camat Jongkat (Visum SPPD)',
                $wilayah['coordJongkat'],
                'Desa Jungkat',
                '[QA] Pencacahan SKLNP 2026 di Desa Jungkat.',
                true,
                [self::FIXTURE_FOTO_PATH]
            ),
            'hasil_kegiatan' => [
                'uraian_kegiatan_polished' => '[QA] Pencacahan dan pemeriksaan SKLNP 2026 di Desa Jungkat telah selesai dilaksanakan.',
                'tabel_kegiatan' => [[
                    'tanggal' => $dates['dOverduePendingPpk']->toDateString(),
                    'lokasi' => 'Desa Jungkat',
                    'uraian' => 'Pendataan kuesioner SKLNP 2026 Desa Jungkat.',
                ]],
            ],
            'foto_dokumentasi' => [self::FIXTURE_FOTO_PATH],
        ]);

        $this->command?->info('StagingTranslokQaSeeder selesai: 4 kegiatan [QA], 6 alokasi, 7 jadwal/ST, 5 laporan, 3 akun QA, 1 mitra QA.');
    }

    /**
     * Hapus seluruh data QA terisolasi (opsional termasuk akun QA & berkas fixture).
     */
    public static function purge(bool $includeAccounts = false): void
    {
        self::assertSafeEnvironment();

        DB::transaction(function () use ($includeAccounts): void {
            $alokasiIds = AlokasiTranslok::query()
                ->whereIn('kegiatan_id', self::KEGIATAN_IDS)
                ->orWhereIn('nip', self::QA_NIPS)
                ->orWhere('id_sobat', self::QA_MITRA_ID_SOBAT)
                ->pluck('id')
                ->all();

            $penugasanRows = Penugasan::query()
                ->whereIn('kegiatan_id', self::KEGIATAN_IDS)
                ->orWhereIn('nip', self::QA_NIPS)
                ->orWhere('id_sobat', self::QA_MITRA_ID_SOBAT)
                ->get(['id', 'surat_tugas_id', 'surat_perjadin_id']);

            $penugasanIds = $penugasanRows->pluck('id')->all();
            $nomorSuratIds = $penugasanRows
                ->flatMap(fn (Penugasan $p): array => [$p->surat_tugas_id, $p->surat_perjadin_id])
                ->filter()
                ->unique()
                ->values()
                ->all();

            $jadwalQuery = JadwalTranslok::query()->whereIn('kegiatan_id', self::KEGIATAN_IDS);
            if (! empty($alokasiIds)) {
                $jadwalQuery->orWhereIn('alokasi_translok_id', $alokasiIds);
            }
            if (! empty($penugasanIds)) {
                $jadwalQuery->orWhereIn('penugasan_id', $penugasanIds);
            }
            $jadwalQuery->delete();

            if (! empty($alokasiIds)) {
                AlokasiTranslok::whereIn('id', $alokasiIds)->update(['penugasan_mitra_id' => null]);
                AlokasiTranslok::whereIn('id', $alokasiIds)->delete();
            }

            if (! empty($penugasanIds)) {
                LaporanPerjadin::whereIn('penugasan_id', $penugasanIds)->delete();
                RiwayatPengajuan::whereIn('penugasan_id', $penugasanIds)->delete();
                TujuanSuratTugas::whereIn('penugasan_id', $penugasanIds)->delete();
                Penugasan::whereIn('id', $penugasanIds)->delete();
            }

            if (! empty($nomorSuratIds)) {
                $stillReferenced = Penugasan::query()
                    ->whereIn('surat_tugas_id', $nomorSuratIds)
                    ->orWhereIn('surat_perjadin_id', $nomorSuratIds)
                    ->get(['surat_tugas_id', 'surat_perjadin_id'])
                    ->flatMap(fn (Penugasan $p): array => [$p->surat_tugas_id, $p->surat_perjadin_id])
                    ->filter()
                    ->unique()
                    ->all();

                $orphanNomorIds = array_values(array_diff($nomorSuratIds, $stillReferenced));
                if (! empty($orphanNomorIds)) {
                    NomorSurat::whereIn('id', $orphanNomorIds)->delete();
                }
            }

            Kegiatan::whereIn('id', self::KEGIATAN_IDS)->delete();

            if ($includeAccounts) {
                Mitra::where('id_sobat', self::QA_MITRA_ID_SOBAT)->delete();

                User::whereIn('email', self::QA_EMAILS)->get()->each(function (User $user): void {
                    $user->tokens()->delete();
                    $user->syncRoles([]);
                    $user->delete();
                });

                Pegawai::whereIn('nip', self::QA_NIPS)->delete();
                Storage::disk('public')->delete([self::FIXTURE_FOTO_PATH, self::FIXTURE_SPTJM_PATH]);
            }
        });
    }

    /**
     * Pastikan seeder hanya berjalan pada environment non-produksi yang secara eksplisit diizinkan.
     */
    public static function assertSafeEnvironment(): void
    {
        $allowFlag = strtolower(self::readProcessEnv('ALLOW_STAGING_QA_SEED'));
        if (! in_array($allowFlag, ['true', '1', 'yes'], true)) {
            throw new RuntimeException('Ditolak: set ALLOW_STAGING_QA_SEED=true untuk menjalankan seeder QA staging.');
        }

        $appHost = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
        if ($appHost === 'admin.dvlpid.my.id') {
            throw new RuntimeException('Ditolak: StagingTranslokQaSeeder dilarang berjalan pada domain produksi.');
        }

        if (app()->isProduction() && DB::getDatabaseName() === 'sikendis') {
            throw new RuntimeException('Ditolak: StagingTranslokQaSeeder dilarang menyentuh database produksi sikendis.');
        }

        if (WhatsappNotifier::isNotificationEnabled()) {
            throw new RuntimeException('Ditolak: nonaktifkan whatsapp_notification_enabled (0) sebelum menjalankan seeder QA.');
        }
    }

    private static function readProcessEnv(string $key): string
    {
        $raw = $_SERVER[$key] ?? $_ENV[$key] ?? getenv($key);

        return is_string($raw) ? trim($raw) : '';
    }

    private static function requirePasswordEnv(string $key): string
    {
        $value = self::readProcessEnv($key);
        if (strlen($value) < 12) {
            throw new RuntimeException("Environment {$key} wajib diisi minimal 12 karakter (tidak boleh hardcoded).");
        }

        return $value;
    }

    /**
     * @param  array{pegawai: string, pj: string, ppk: string}  $passwords
     * @return array{pegawai: User, pj: User, ppk: User}
     */
    private function upsertQaAccounts(array $passwords): array
    {
        $plhCandidate = Pengaturan::key('ID_PLH_DEFAULT')?->nilai;
        $atasanNip = (! empty($plhCandidate) && Pegawai::where('nip', $plhCandidate)->exists())
            ? $plhCandidate
            : null;

        $specs = [
            'pegawai' => [
                'nip' => self::QA_PEGAWAI_NIP,
                'nip9' => '999900001',
                'nama' => 'Raka Pratama [QA Pegawai]',
                'panggilan' => 'Raka [QA]',
                'pangkat' => 'III',
                'golongan' => 'a',
                'jabatan' => 'Statistisi Ahli Pertama',
                'email' => self::QA_PEGAWAI_EMAIL,
                'roles' => ['pegawai'],
                'password' => $passwords['pegawai'],
            ],
            'pj' => [
                'nip' => self::QA_PJ_NIP,
                'nip9' => '999900002',
                'nama' => 'Nadia Kusuma [QA PJ]',
                'panggilan' => 'Nadia [QA]',
                'pangkat' => 'III',
                'golongan' => 'c',
                'jabatan' => 'Statistisi Ahli Muda',
                'email' => self::QA_PJ_EMAIL,
                'roles' => ['pegawai'],
                'password' => $passwords['pj'],
            ],
            'ppk' => [
                'nip' => self::QA_PPK_NIP,
                'nip9' => '999900003',
                'nama' => 'Hendra Wijaya [QA PPK]',
                'panggilan' => 'Hendra [QA]',
                'pangkat' => 'III',
                'golongan' => 'd',
                'jabatan' => 'Pejabat Pembuat Komitmen',
                'email' => self::QA_PPK_EMAIL,
                'roles' => ['ppk'],
                'password' => $passwords['ppk'],
            ],
        ];

        $users = [];

        foreach ($specs as $key => $spec) {
            Pegawai::updateOrCreate(
                ['nip' => $spec['nip']],
                [
                    'nip9' => $spec['nip9'],
                    'nama' => $spec['nama'],
                    'panggilan' => $spec['panggilan'],
                    'pangkat' => $spec['pangkat'],
                    'golongan' => $spec['golongan'],
                    'jabatan' => $spec['jabatan'],
                    'email' => $spec['email'],
                    'atasan_langsung_id' => $atasanNip,
                    'unit_kerja' => 'BPS Kabupaten Mempawah',
                    'nomor_wa' => null,
                ]
            );

            $existingUser = User::where('email', $spec['email'])->first();
            if ($existingUser && ! Hash::check($spec['password'], (string) $existingUser->password)) {
                $existingUser->tokens()->delete();
            }

            $user = User::updateOrCreate(
                ['email' => $spec['email']],
                [
                    'name' => $spec['nama'],
                    'password' => Hash::make($spec['password']),
                    'email_verified_at' => now(),
                ]
            );

            foreach ($spec['roles'] as $roleName) {
                Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
            }
            $user->syncRoles($spec['roles']);
            $users[$key] = $user;
        }

        Mitra::updateOrCreate(
            ['id_sobat' => self::QA_MITRA_ID_SOBAT],
            [
                'nama_1' => 'Siti Rahma [QA Mitra]',
                'kabupaten_domisili' => 'MEMPAWAH',
                'kecamatan_domisili' => 'MEMPAWAH HILIR',
                'desa_domisili' => 'TANJUNG',
                'posisi' => 'PPL',
                'status_seleksi_1_terpilih_2_tidak_terpilih' => '1',
                'email' => 'qa.mitra@stg.dokterv.local',
                'no_telp' => null,
                'nomor_wa' => null,
            ]
        );

        return $users;
    }

    private function ensureStaticFixtures(): void
    {
        $disk = Storage::disk('public');

        $jpgBytes = $this->createSampleJpegBytes();
        $disk->put(self::FIXTURE_FOTO_PATH, $jpgBytes);

        $pdfBytes = $this->createSamplePdfBytes();
        $disk->put(self::FIXTURE_SPTJM_PATH, $pdfBytes);
    }

    private function createSampleJpegBytes(): string
    {
        if (function_exists('imagecreatetruecolor') && function_exists('imagejpeg')) {
            $img = imagecreatetruecolor(320, 240);
            if ($img !== false) {
                $teal = imagecolorallocate($img, 13, 148, 136);
                $white = imagecolorallocate($img, 248, 250, 252);
                if ($teal !== false) {
                    imagefilledrectangle($img, 0, 0, 320, 240, $teal);
                }
                if ($white !== false) {
                    imagestring($img, 4, 28, 108, 'DOKTER V STAGING QA FOTO', $white);
                }
                ob_start();
                imagejpeg($img, null, 85);
                $raw = (string) ob_get_clean();
                imagedestroy($img);
                if ($raw !== '') {
                    return $raw;
                }
            }
        }

        // Fallback JPEG 1x1 valid apabila ekstensi GD tidak tersedia
        return (string) base64_decode(
            '/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA='
        );
    }

    private function createSamplePdfBytes(): string
    {
        $stream = "BT\n/F1 12 Tf\n72 740 Td\n(SPTJM QA SAMPLE - DOKTER V STAGING) Tj\nET\n";
        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            3 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            4 => '<< /Length '.strlen($stream)." >>\nstream\n{$stream}endstream",
            5 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $num => $body) {
            $offsets[$num] = strlen($pdf);
            $pdf .= "{$num} 0 obj\n{$body}\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objects) + 1)."\n";
        $pdf .= "0000000000 65535 f \n";
        foreach ($objects as $num => $_) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$num]);
        }
        $pdf .= "trailer\n<< /Size ".(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF\n";

        return $pdf;
    }

    /**
     * @return array{
     *     desaTanjung: string,
     *     desaKualaSecapah: string,
     *     desaSungaiPurunKecil: string,
     *     desaSungaiNipah: string,
     *     desaJungkat: string,
     *     coordMempawahHilir: string,
     *     coordSungaiPinyuh: string,
     *     coordJongkat: string
     * }
     */
    private function resolveWilayahAndCoords(): array
    {
        $pickDesa = static function (string $fallbackId, string $kecId): string {
            if (MasterSls::where('desa_kel_id', $fallbackId)->exists()) {
                return $fallbackId;
            }

            return (string) (MasterSls::where('kec_id', $kecId)->value('desa_kel_id')
                ?? MasterSls::query()->value('desa_kel_id')
                ?? $fallbackId);
        };

        $pickCoord = static fn (string $kecId, string $fallback): string => (string) (PresetRutePerjadin::where('kec_id', $kecId)->value('kantor_camat_koordinat') ?? $fallback);

        return [
            'desaTanjung' => $pickDesa('6104100001', '6104100'),
            'desaKualaSecapah' => $pickDesa('6104100002', '6104100'),
            'desaSungaiPurunKecil' => $pickDesa('6104090001', '6104090'),
            'desaSungaiNipah' => $pickDesa('6104080001', '6104080'),
            'desaJungkat' => $pickDesa('6104080002', '6104080'),
            'coordMempawahHilir' => $pickCoord('6104100', '0.354167, 108.961111'),
            'coordSungaiPinyuh' => $pickCoord('6104090', '0.279861, 109.139722'),
            'coordJongkat' => $pickCoord('6104080', '0.082500, 109.213611'),
        ];
    }

    /**
     * Hitung tanggal kerja aktif relatif terhadap hari ini (melewati akhir pekan dan hari libur nasional).
     *
     * @return array<string, Carbon>
     */
    private function computeWorkdayDates(): array
    {
        $holidays = array_flip(array_map('strval', TanggalMerah::getLiburDates()));
        $isWorkday = static fn (Carbon $d): bool => ! $d->isWeekend() && ! isset($holidays[$d->toDateString()]);

        $previousOrSameWorkday = static function (Carbon $d) use ($isWorkday): Carbon {
            $cursor = $d->copy()->startOfDay();
            while (! $isWorkday($cursor)) {
                $cursor->subDay();
            }

            return $cursor;
        };

        $stepWorkdays = static function (Carbon $base, int $offset) use ($isWorkday, $previousOrSameWorkday): Carbon {
            $cursor = $previousOrSameWorkday($base);
            $dir = $offset >= 0 ? 1 : -1;
            $remaining = abs($offset);

            while ($remaining > 0) {
                $cursor->addDays($dir);
                if ($isWorkday($cursor)) {
                    $remaining--;
                }
            }

            return $cursor;
        };

        $today = Carbon::today();
        $dPlus1 = $stepWorkdays($today, 1);
        $dToday = $stepWorkdays($today, 0);
        $dMinus2 = $stepWorkdays($today, -2);
        $dMinus5 = $stepWorkdays($today, -5);

        $used = array_flip([
            $dPlus1->toDateString(),
            $dToday->toDateString(),
            $dMinus2->toDateString(),
            $dMinus5->toDateString(),
        ]);

        $pickUniqueBackward = static function (Carbon $candidate) use (&$used, $previousOrSameWorkday): Carbon {
            $d = $previousOrSameWorkday($candidate);
            while (isset($used[$d->toDateString()])) {
                $d = $previousOrSameWorkday($d->copy()->subDay());
            }
            $used[$d->toDateString()] = true;

            return $d;
        };

        $dApproaching = $pickUniqueBackward($today->copy()->subMonthNoOverflow()->addDays(5));
        $dOverdueOpen = $pickUniqueBackward($today->copy()->subMonthNoOverflow()->subDays(10));
        $dOverduePendingPpk = $pickUniqueBackward($today->copy()->subMonthNoOverflow()->subDays(15));

        return [
            'dPlus1' => $dPlus1,
            'dToday' => $dToday,
            'dMinus2' => $dMinus2,
            'dMinus5' => $dMinus5,
            'dApproaching' => $dApproaching,
            'dOverdueOpen' => $dOverdueOpen,
            'dOverduePendingPpk' => $dOverduePendingPpk,
            'targetSpkrt' => $stepWorkdays($today, 3),
            'targetUbinan' => $stepWorkdays($today, 5),
            'targetSimoppel' => $stepWorkdays($today, 2),
        ];
    }

    /**
     * @param  list<string>  $fotos
     * @return array<string, mixed>
     */
    private function buildSampleIsiKegiatan(
        string $tanggal,
        ?string $kantorCamatNama,
        string $koordinat,
        string $namaTitikLapangan,
        string $uraian,
        bool $includeVisumPoint,
        array $fotos
    ): array {
        $titik = [];

        if ($includeVisumPoint && $kantorCamatNama !== null) {
            $titik[] = [
                'kategori' => 'kantor_camat',
                'nama_titik' => $kantorCamatNama,
                'koordinat' => $koordinat,
                'uraian' => "Perjalanan menuju {$kantorCamatNama} untuk koordinasi pelaksanaan tugas dan cap visum SPPD.",
                'kendala' => '',
                'foto' => [],
            ];
        }

        $titik[] = [
            'kategori' => 'lapangan',
            'nama_titik' => $namaTitikLapangan,
            'koordinat' => $koordinat,
            'uraian' => $uraian,
            'kendala' => '',
            'foto' => $fotos,
        ];

        return [
            'mode_laporan' => 'harian',
            'items' => [[
                'tanggal' => $tanggal,
                'waktu_mulai' => '08.00',
                'waktu_selesai' => '15.30',
                'titik_kegiatan' => $titik,
                'gunakan_timestamp' => true,
            ]],
        ];
    }
}
