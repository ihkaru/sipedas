<?php

namespace Database\Seeders;

use App\Models\Sipancong\AturanJenisBelanja;
use Illuminate\Database\Seeder;

class AturanJenisBelanjaSeeder extends Seeder
{
    public function run(): void
    {
        $rules = [
            [
                'kode' => '1A_HONOR_PENDATAAN',
                'nama' => '1A. Honor Pendataan Mitra',
                'akun_prefix' => '521213',
                'tipe_form_bos' => 'FORM - HONOR',
                'blok_presensi' => AturanJenisBelanja::BLOK_TIDAK_BERLAKU,
                'jalur_sakti_default' => 'LS Banyak Penerima (237) / LS (231) / UP (SPBy)',
                'banner_warning_sakti' => null,
                'urutan' => 10,
                'checklist_json' => [
                    ['dokumen' => 'Form Permintaan (FP) & Lampiran Peserta', 'sumber' => 'BOS (Unggah PDF ke Pengajuan Pembayaran)', 'wajib' => true],
                    ['dokumen' => 'Daftar Nominatif Bersih + PPh 21', 'sumber' => 'Dokter-V', 'wajib' => true],
                    ['dokumen' => 'KAK Induk (1× per Rangkaian)', 'sumber' => 'Dokter-V', 'wajib' => true],
                    ['dokumen' => 'SK KPA + Lampiran 1 (Honor Mitra massal dinamis)', 'sumber' => 'Dokter-V', 'wajib' => true],
                    ['dokumen' => 'SPK & BAST Mitra', 'sumber' => 'Dokter-V', 'wajib' => true],
                ],
            ],
            [
                'kode' => '1B_HONOR_PENGOLAHAN',
                'nama' => '1B. Honor Pengolahan / Entri Mitra',
                'akun_prefix' => '521213',
                'tipe_form_bos' => 'FORM - HONOR',
                'blok_presensi' => AturanJenisBelanja::BLOK_TIDAK_BERLAKU,
                'jalur_sakti_default' => 'LS Banyak Penerima (237) / LS (231) / UP (SPBy)',
                'banner_warning_sakti' => 'Tanpa ST lapangan & tanpa Lembar Visum — tolok ukur adalah BAST olahan.',
                'urutan' => 15,
                'checklist_json' => [
                    ['dokumen' => 'Form Permintaan (FP) & Lampiran Peserta', 'sumber' => 'BOS (Unggah PDF ke Pengajuan Pembayaran)', 'wajib' => true],
                    ['dokumen' => 'Daftar Nominatif Bersih + PPh 21', 'sumber' => 'Dokter-V', 'wajib' => true],
                    ['dokumen' => 'KAK Induk (1× per Rangkaian)', 'sumber' => 'Dokter-V', 'wajib' => true],
                    ['dokumen' => 'SK KPA + Lampiran 1', 'sumber' => 'Dokter-V', 'wajib' => true],
                    ['dokumen' => 'SPK & BAST Pengolahan', 'sumber' => 'Dokter-V', 'wajib' => true],
                ],
            ],
            [
                'kode' => '2_TRANSLOK',
                'nama' => '2. Transport Lokal / Translok [Biasa]',
                'akun_prefix' => '524113',
                'tipe_form_bos' => 'FORM - TRANSLOK [Biasa]',
                'blok_presensi' => AturanJenisBelanja::BLOK_DILARANG,
                'jalur_sakti_default' => 'UP/TUP (SPBy → CMS → DRPP → GUP)',
                'banner_warning_sakti' => 'DILARANG mengklik Blok Presensi di BOS untuk TRANSLOK [Biasa]. Ubah default sub-tipe dari [Lebih 8 Jam] ke [Biasa].',
                'urutan' => 20,
                'checklist_json' => [
                    ['dokumen' => 'Form Permintaan (FP) & Lampiran', 'sumber' => 'BOS (Unggah PDF ke Pengajuan Pembayaran)', 'wajib' => true],
                    ['dokumen' => 'Analisis Kebutuhan Anggaran (1 hal.)', 'sumber' => 'Dokter-V (upload ke BOS)', 'wajib' => true],
                    ['dokumen' => 'KAK Induk (1× per Rangkaian)', 'sumber' => 'Dokter-V', 'wajib' => true],
                    ['dokumen' => 'Surat Tugas + Lembar Visum (ada Nama Responden)', 'sumber' => 'Dokter-V', 'wajib' => true],
                    ['dokumen' => 'LPD AI (1 LPD Kolektif utk ST Bersama) + 1 Foto GPS', 'sumber' => 'Dokter-V / PWA (s3-core)', 'wajib' => true],
                    ['dokumen' => 'Kuitansi, Daftar Nominatif Bersih & Non-Randis (No. ST)', 'sumber' => 'Dokter-V', 'wajib' => true],
                ],
            ],
            [
                'kode' => '3A_JLN_SUPERVISI',
                'nama' => '3A. Perjadin Supervisi >8 Jam (Dalam Kota)',
                'akun_prefix' => '524113',
                'tipe_form_bos' => 'FORM - TRANSLOK [Lebih 8 Jam]',
                'blok_presensi' => AturanJenisBelanja::BLOK_WAJIB,
                'jalur_sakti_default' => 'LS (SPP/SPM 231/237 → SP2D)',
                'banner_warning_sakti' => 'WAJIB Blok Presensi di BOS (pilih Moda Transportasi dahulu). Geotagging 4 titik aktif bila memakai SPD.',
                'urutan' => 30,
                'checklist_json' => [
                    ['dokumen' => 'Form Permintaan (FP) & Analisis Kebutuhan (1 hal.)', 'sumber' => 'BOS & Dokter-V', 'wajib' => true],
                    ['dokumen' => 'ST & SPD 2 Lembar (Visum Berangkat/Tiba/Kembali)', 'sumber' => 'Dokter-V', 'wajib' => true],
                    ['dokumen' => 'LPD AI + Foto Lapangan', 'sumber' => 'Dokter-V / PWA', 'wajib' => true],
                    ['dokumen' => 'Kuitansi, Perincian Biaya, DPR & Non-Randis (No. SPD)', 'sumber' => 'Dokter-V', 'wajib' => true],
                ],
            ],
            [
                'kode' => '3B_JLN_LUAR_KOTA',
                'nama' => '3B. Perjadin Luar Kota (JLN)',
                'akun_prefix' => '524111',
                'tipe_form_bos' => 'FORM - JLN',
                'blok_presensi' => AturanJenisBelanja::BLOK_WAJIB,
                'jalur_sakti_default' => 'LS (SPP/SPM 231/237 → SP2D)',
                'banner_warning_sakti' => 'WAJIB Blok Presensi di BOS (pilih Moda Transportasi dahulu) & WAJIB Geotagging 4 Titik (PMK 119/2023).',
                'urutan' => 35,
                'checklist_json' => [
                    ['dokumen' => 'Form Permintaan (FP) & Analisis Kebutuhan (1 hal.)', 'sumber' => 'BOS & Dokter-V', 'wajib' => true],
                    ['dokumen' => 'ST & SPD 2 Lembar (Visum)', 'sumber' => 'Dokter-V', 'wajib' => true],
                    ['dokumen' => 'LPD AI + 4 Titik Geotagging PWA', 'sumber' => 'Dokter-V / PWA (s3-core)', 'wajib' => true],
                    ['dokumen' => 'Kuitansi, Perincian Biaya (UH + BBM 1:10 + 30% Hotel), Non-Randis (No. SPD)', 'sumber' => 'Dokter-V', 'wajib' => true],
                    ['dokumen' => 'Tiket / Struk BBM / Bill Hotel', 'sumber' => 'Upload PDF ke GDrive', 'wajib' => true],
                ],
            ],
            [
                'kode' => '4_HONOR_INDA_NARSUM',
                'nama' => '4. Honor Pengajar (INNAS/INDA) & Narasumber',
                'akun_prefix' => '521213/522151',
                'tipe_form_bos' => 'FORM - HONOR / JASA PROFESI',
                'blok_presensi' => AturanJenisBelanja::BLOK_TIDAK_BERLAKU,
                'jalur_sakti_default' => 'LS Bendahara (231 + SSP)',
                'banner_warning_sakti' => 'Pastikan SSP Pajak terlampir; jika eselon narsum berbeda dari rencana POK, gunakan tarif jabatan yang hadir.',
                'urutan' => 40,
                'checklist_json' => [
                    ['dokumen' => 'Form Permintaan (FP) & Daftar Nominatif Bersih + PPh 21', 'sumber' => 'BOS & Dokter-V', 'wajib' => true],
                    ['dokumen' => 'ST / SK Mengajar & SSP Pajak', 'sumber' => 'Dokter-V / SAKTI (upload GDrive)', 'wajib' => true],
                    ['dokumen' => 'Laporan INDA (format Pusdiklat)', 'sumber' => 'Upload PDF ke GDrive', 'wajib' => true],
                ],
            ],
            [
                'kode' => '5_HONOR_PENGELOLA',
                'nama' => '5. Honor Tim / Pengelola Anggaran / BMN / Pokja',
                'akun_prefix' => '521115/521213',
                'tipe_form_bos' => 'FORM - HONOR',
                'blok_presensi' => AturanJenisBelanja::BLOK_TIDAK_BERLAKU,
                'jalur_sakti_default' => 'LS (231/237 Supplier Tipe 3 Pegawai)',
                'banner_warning_sakti' => 'SK KPA Tahunan cukup diunggah 1×/tahun sebagai PDF referensi di Google Drive.',
                'urutan' => 50,
                'checklist_json' => [
                    ['dokumen' => 'Form Permintaan (FP) & Daftar Nominatif Bulanan + PPh 21', 'sumber' => 'BOS & Dokter-V', 'wajib' => true],
                    ['dokumen' => 'SK KPA Tahunan (PDF referensi)', 'sumber' => 'Upload PDF ke GDrive', 'wajib' => true],
                ],
            ],
            [
                'kode' => '6A_RESPONDEN',
                'nama' => '6A. Penggantian Biaya Responden (Ubinan, dll.)',
                'akun_prefix' => '521219',
                'tipe_form_bos' => 'FORM - BAHAN / NON-OPR',
                'blok_presensi' => AturanJenisBelanja::BLOK_TIDAK_BERLAKU,
                'jalur_sakti_default' => 'UP/TUP (SPBy → CMS / Tunai)',
                'banner_warning_sakti' => 'Dasar: Perka BPS 115/2024 Ps. 1(19) & 10(j). Pastikan tanda terima responden asli lengkap.',
                'urutan' => 60,
                'checklist_json' => [
                    ['dokumen' => 'Form Permintaan (FP) & Kuitansi', 'sumber' => 'BOS & Dokter-V', 'wajib' => true],
                    ['dokumen' => 'ST/SK Petugas & Tanda Terima / Daftar Responden', 'sumber' => 'Dokter-V / Upload GDrive', 'wajib' => true],
                ],
            ],
            [
                'kode' => '6B_PAKET_DATA',
                'nama' => '6B. Paket Data Petugas',
                'akun_prefix' => '521211',
                'tipe_form_bos' => 'FORM - BAHAN / NON-OPR',
                'blok_presensi' => AturanJenisBelanja::BLOK_TIDAK_BERLAKU,
                'jalur_sakti_default' => 'UP/TUP (SPBy → CMS)',
                'banner_warning_sakti' => null,
                'urutan' => 65,
                'checklist_json' => [
                    ['dokumen' => 'Form Permintaan (FP) & Kuitansi', 'sumber' => 'BOS & Dokter-V', 'wajib' => true],
                    ['dokumen' => 'Daftar Nominatif / Tanda Terima Petugas', 'sumber' => 'Dokter-V', 'wajib' => true],
                ],
            ],
            [
                'kode' => '7_PAKET_MEETING',
                'nama' => '7. Paket Meeting / Pelatihan Hotel',
                'akun_prefix' => '524114',
                'tipe_form_bos' => 'FORM - PELATIHAN / FULLBOARD / FULLDAY',
                'blok_presensi' => AturanJenisBelanja::BLOK_WAJIB,
                'jalur_sakti_default' => 'Dual: Hotel LS (111) + Peserta LS (231/237)',
                'banner_warning_sakti' => 'Pisahkan pengajuan Tagihan Hotel (LS 111) dan Hak Peserta (231/237). Surat Pesanan/SPK diambil dari INAPROC.',
                'urutan' => 70,
                'checklist_json' => [
                    ['dokumen' => 'Form Permintaan (FP) & KAK Induk', 'sumber' => 'BOS & Dokter-V', 'wajib' => true],
                    ['dokumen' => 'Invoice/Faktur Hotel, Undangan & Daftar Hadir', 'sumber' => 'Upload PDF ke GDrive', 'wajib' => true],
                    ['dokumen' => 'ST Bersama Peserta & Nominatif Uang Saku/Transport', 'sumber' => 'Dokter-V', 'wajib' => true],
                ],
            ],
            [
                'kode' => '8A_PERSEDIAAN',
                'nama' => '8A. Persediaan (ATK, Computer Supplies, Perlengkapan)',
                'akun_prefix' => '521811',
                'tipe_form_bos' => 'FORM - PERSEDIAAN',
                'blok_presensi' => AturanJenisBelanja::BLOK_TIDAK_BERLAKU,
                'jalur_sakti_default' => 'UP/TUP (SPBy + NTPN) / LS (111/231)',
                'banner_warning_sakti' => 'Akun 521811: WAJIB Pendetailan Modul Persediaan SAKTI setelah BAST agar tidak tersangkut di akun 117911!',
                'urutan' => 80,
                'checklist_json' => [
                    ['dokumen' => 'Form Permintaan (FP) & Kuitansi / Nota Rekanan', 'sumber' => 'BOS & Upload GDrive', 'wajib' => true],
                    ['dokumen' => 'Bukti Pajak (PPN/PPh 22/23 + SSP/NTPN bila kena)', 'sumber' => 'SAKTI / MPN (upload GDrive)', 'wajib' => true],
                ],
            ],
            [
                'kode' => '8B_PERCETAKAN',
                'nama' => '8B. Percetakan & Banner / Spanduk',
                'akun_prefix' => '521211',
                'tipe_form_bos' => 'FORM - BAHAN',
                'blok_presensi' => AturanJenisBelanja::BLOK_TIDAK_BERLAKU,
                'jalur_sakti_default' => 'UP/TUP (SPBy + NTPN) / LS (111/231)',
                'banner_warning_sakti' => 'Lampirkan Surat Pesanan ke rekanan (dari INAPROC/PO) dan bukti pajak bila memenuhi ambang.',
                'urutan' => 85,
                'checklist_json' => [
                    ['dokumen' => 'Form Permintaan (FP) & Nota/Faktur/Kuitansi Rekanan', 'sumber' => 'BOS & Upload GDrive', 'wajib' => true],
                    ['dokumen' => 'Bukti Pajak (SSP/NTPN bila kena)', 'sumber' => 'Upload PDF ke GDrive', 'wajib' => false],
                ],
            ],
            [
                'kode' => '9_KONSUMSI',
                'nama' => '9. Konsumsi Rapat & Pelatihan Non-Hotel',
                'akun_prefix' => '521211',
                'tipe_form_bos' => 'FORM - BAHAN',
                'blok_presensi' => AturanJenisBelanja::BLOK_TIDAK_BERLAKU,
                'jalur_sakti_default' => 'UP/TUP (SPBy → CMS → Setor PPh 23/NTPN)',
                'banner_warning_sakti' => 'SE Sestama 2019: Wajib Undangan, Daftar Hadir Asli, Notulensi (upload GDrive), Foto Konsumsi, & PPh 23 (2%).',
                'urutan' => 90,
                'checklist_json' => [
                    ['dokumen' => 'Form Permintaan (FP) & Nota/Kuitansi Katering + KTP/NPWP', 'sumber' => 'BOS & Upload GDrive', 'wajib' => true],
                    ['dokumen' => 'Surat Undangan, Daftar Hadir Asli, Notulensi & Foto Konsumsi', 'sumber' => 'Upload PDF ke GDrive', 'wajib' => true],
                    ['dokumen' => 'Bukti Setor PPh 23 / NTPN', 'sumber' => 'SAKTI / MPN (upload GDrive)', 'wajib' => true],
                ],
            ],
            [
                'kode' => '10_PEMELIHARAAN_LANGGANAN',
                'nama' => '10. Pemeliharaan (BBM/Servis) & Langganan / Outsourcing',
                'akun_prefix' => '523xxx/522xxx',
                'tipe_form_bos' => 'FORM - PEMELIHARAAN / LANGGANAN',
                'blok_presensi' => AturanJenisBelanja::BLOK_TIDAK_BERLAKU,
                'jalur_sakti_default' => 'UP/TUP (SPBy) / LS (111 Outsourcing)',
                'banner_warning_sakti' => 'BBM: Rekap manual + struk SPBU. Servis: KTP/NPWP & PPh 23/21. Outsourcing (522191): Kontrak + BAST bulanan (tanpa modul khusus).',
                'urutan' => 100,
                'checklist_json' => [
                    ['dokumen' => 'Form Permintaan (FP) & Kuitansi / Billing / Token', 'sumber' => 'BOS & Upload GDrive', 'wajib' => true],
                    ['dokumen' => 'Rekap BBM + Struk SPBU / KTP-NPWP Servis / BAST Outsourcing', 'sumber' => 'Upload PDF ke GDrive', 'wajib' => true],
                ],
            ],
            [
                'kode' => '11_MODAL_BMN',
                'nama' => '11. Belanja Modal (BMN) & Ekstrakomptabel',
                'akun_prefix' => '53xxxx/521111',
                'tipe_form_bos' => 'FORM - MODAL / PERKANTORAN',
                'blok_presensi' => AturanJenisBelanja::BLOK_TIDAK_BERLAKU,
                'jalur_sakti_default' => 'LS Pihak Ketiga (111 Kontraktual / 231)',
                'banner_warning_sakti' => 'WAJIB Pendetailan Modul Aset Tetap SAKTI (Registrasi BMN/NUP) setelah BAST! (Tanpa modul khusus di Dokter-V).',
                'urutan' => 110,
                'checklist_json' => [
                    ['dokumen' => 'Form Permintaan (FP), BAPP, BAST & Faktur Pajak', 'sumber' => 'BOS & Upload GDrive', 'wajib' => true],
                ],
            ],
            [
                'kode' => '12_PEGAWAI',
                'nama' => '12. Belanja Pegawai (Gaji, Tukin, Uang Makan, Lembur)',
                'akun_prefix' => '51xxxx',
                'tipe_form_bos' => 'Gaji Web/GPP + FORM - LEMBUR',
                'blok_presensi' => AturanJenisBelanja::BLOK_TIDAK_BERLAKU,
                'jalur_sakti_default' => 'LS Pegawai (211/221/222/223 via ADK GPP)',
                'banner_warning_sakti' => 'Proses tetap di Gaji Web/GPP, BOS, & SAKTI (tanpa modul/integrasi khusus di Dokter-V).',
                'urutan' => 120,
                'checklist_json' => [
                    ['dokumen' => 'Daftar Gaji / Tukin / Makan / Lembur & SPKL', 'sumber' => 'Gaji Web / BOS (upload GDrive)', 'wajib' => true],
                ],
            ],
        ];

        foreach ($rules as $rule) {
            AturanJenisBelanja::updateOrCreate(
                ['kode' => $rule['kode']],
                $rule
            );
        }
    }
}
