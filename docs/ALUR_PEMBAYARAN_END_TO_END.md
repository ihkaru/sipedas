# Alur End-to-End Pembayaran & Pemberkasan (AS-IS vs TO-BE): Honor Mitra, Translok, dan Perjalanan Dinas

> [!NOTE] **Dokumen Referensi & Audit Operasional (Pra-Implementasi 2027)**
> Dokumen ini memetakan alur **Existing (*AS-IS*)** dan rancangan **Usulan Minimal-Klik (*TO-BE*)** secara *end-to-end* (Pra-Kegiatan → Pelaksanaan → Pasca-Kegiatan & Pemberkasan → Verifikasi Sipancong & Pencairan) untuk tiga skema belanja utama di BPS Kabupaten/Kota.
>
> Seluruh urutan artefak dan titik rawan revisi pada dokumen ini disusun berdasarkan **audit empiris atas 676 data pengajuan Sipancong TA 2026**, **inspeksi berkas SPJ riil (16 s.d. 153 halaman per bundel)**, **regulasi Backoffice Selindo (BOS)**, **Perka BPS No. 1/2026 (Juklak)**, **Perka BPS No. 14/2026 (Perjadin)**, **Perka BPS No. 115/2024 (SBKS)**, **PMK No. 119/2023**, serta **POK TA 2027**.

---

## Daftar Isi

1. [Ringkasan Eksekutif & Beban Operasional TA 2027](#1-ringkasan-eksekutif--beban-operasional-ta-2027)
2. [Matriks Perbandingan Syarat Pembayaran (3 Kasus)](#2-matriks-perbandingan-syarat-pembayaran-3-kasus)
3. [Bagian 1 — Alur Existing (AS-IS) End-to-End per Kasus](#3-bagian-1--alur-existing-as-is-end-to-end-per-kasus)
   - [1.1 Kasus A (Existing): Pembayaran Honor Pendataan Mitra (`521213`)](#11-kasus-a-existing-pembayaran-honor-pendataan-mitra-521213)
   - [1.2 Kasus B (Existing): Pembayaran Transport Lokal / Translok (`524113` — `FORM - TRANSLOK [Biasa]`)](#12-kasus-b-existing-pembayaran-transport-lokal--translok-524113--form---translok-biasa)
   - [1.3 Kasus C (Existing): Pembayaran Perjalanan Dinas / Jalan (`JLN` — Supervisi `524113` >8 Jam & Luar Kota `524111`)](#13-kasus-c-existing-pembayaran-perjalanan-dinas--jalan-jln--supervisi-524113-8-jam--luar-kota-524111)
   - [1.4 Sintesis Bottleneck AS-IS (6 Akar Masalah Utama)](#14-sintesis-bottleneck-as-is-6-akar-masalah-utama)
4. [Bagian 2 — Alur Usulan (TO-BE Minimal-Klik & Pegawai-Baru-Proof) End-to-End per Kasus](#4-bagian-2--alur-usulan-to-be-minimal-klik--pegawai-baru-proof-end-to-end-per-kasus)
   - [2.1 Kasus A (To-Be): Honor Pendataan Mitra (`521213`)](#21-kasus-a-to-be-honor-pendataan-mitra-521213)
   - [2.2 Kasus B (To-Be): Transport Lokal / Translok (`524113`)](#22-kasus-b-to-be-transport-lokal--translok-524113)
   - [2.3 Kasus C (To-Be): Perjalanan Dinas / Jalan (`JLN`)](#23-kasus-c-to-be-perjalanan-dinas--jalan-jln)
5. [Bagian 3 — Matriks Inventarisasi Artefak (AS-IS vs TO-BE) & Peran `ai.dvlpid.my.id`](#5-bagian-3--matriks-inventarisasi-artefak-as-is-vs-to-be--peran-aidvlpidmyid)
6. [Bagian 4 — Mitigasi Regenerasi SDM 2027 & Pentahapan Implementasi](#6-bagian-4--mitigasi-regenerasi-sdm-2027--pentahapan-implementasi)

---

## 1. Ringkasan Eksekutif & Beban Operasional TA 2027

Pada Tahun Anggaran 2027, struktur kegiatan dan komposisi SDM menuntut penyederhanaan radikal pada alur administrasi keuangan:

| Indikator Beban TA 2027 | Volume / Nilai | Implikasi Operasional |
|---|---|---|
| **Pagu Program Teknis (`054.01.GG`)** | 32 Rincian Output (RO), didominasi **SPKRT 2027** | Frekuensi pengajuan pencairan naik tajam mulai Februari 2027 |
| **Belanja Perjalanan Dinas Dalam Kota (`524113`)** | 247 baris rincian (**4.394 OK** translok + **154 OP** supervisi/pengawasan) | Ribuan lembar ST, Visum, LPD, Kuitansi, dan Analisis Kebutuhan |
| **Belanja Honor Output Kegiatan (`521213`)** | 173 baris rincian (**39.312 satuan** DOK/OB/SLS/OJP) | Ratusan SK KPA, SPK, BAST, dan Daftar Nominatif bulanan |
| **Komposisi SDM Organik** | ~20–28 pegawai organik dengan proporsi pegawai baru meningkat | Ketergantungan pada ingatan pegawai senior harus diganti *guardrail* sistem |
| **Aturan Tenggat Perjadin 2027** | Maksimal **1 bulan** sejak tanggal perjadin (lewat batas wajib **SPTJM**) | Pengingat dan pembangkitan SPTJM otomatis wajib menyatu dengan pengajuan |

---

## 2. Matriks Perbandingan Syarat Pembayaran (3 Kasus)

| Dimensi | Kasus A: Honor Pendataan Mitra (`521213`) | Kasus B: Translok (`524113` Biasa) | Kasus C: Jalan / Supervisi (`JLN` `524113` >8 Jam / `524111`) |
|---|---|---|---|
| **Tipe Form BOS** | `FORM - HONOR` | `FORM - TRANSLOK` sub-tipe **`[Biasa] Translok Biasa`** *(hati-hati: default BOS adalah `[Lebih 8 Jam]`)* | `FORM - JLN` (`524111`) atau `FORM - TRANSLOK` sub-tipe `[Lebih 8 Jam]` / `FORM - JLN` (`524113`) |
| **Dasar Penetapan Hak** | **SK KPA + Lampiran**, **SPK Kontrak**, **BAST** (Perka 115/2024 Ps. 8(2)) | **Surat Tugas**, **Visum Translok** (min. 1 visum + nama responden), **SK KPA Tarif PP** | **Surat Tugas**, **SPD 2 Lembar (Visum)** atau *geotagging* 4 titik (PMK 119/2023 Ps. 36C) |
| **Komponen & Plafon** | Tarif SHKS per satuan; plafon bulanan **SBML**: Survei **Rp3.353.000/bln**, Sensus **Rp4.694.000/bln** | Tarif PP per kecamatan sesuai SK KPA (Rp110rb–Rp250rb); sisa pagu tetap di POK | **C1 Supervisi `524113`:** UH Rp150rb + Transport Rp150rb (Rp300rb). **C2 Luar Kota `524111`:** UH Lumpsum + Transport at-cost (tiket/BBM Pertamax 1:10) + Penginapan at-cost atau **30% Lumpsum** |
| **Dampak Presensi BPS** | Tidak memengaruhi presensi | **Tetap absen normal! DILARANG `Blok Presensi`** di BOS (cukup koordinasi rekap absen) | **WAJIB `Blok Presensi`** di `Keuangan -> Realisasi Permintaan` (pilih moda transportasi di detail peserta dulu); tidak berhak lembur |
| **Jalur Pencairan SAKTI** | Umumnya LS / SPBy (`bukti tf/` CMS) | Umumnya UP/TUP → **SPBy + Memo Perintah Bayar + Kuitansi SAKTI** + `bukti tf/` | Umumnya LS → **6 berkas SAKTI** (`SPP`, `SPP16SEG`, `SPM`, `SPM16SEG`, Monitoring SPP/SPM/SP2D, Monitoring SP2D-BANK) |
| **Catatan Audit Sipancong 2026** | Saat ini `ppk_instant_auto_approve = 1`, sehingga pemeriksaan substantif pertama terjadi di meja **PPSPM** (6 checklist: `KAK`, `Nominatif`, `FP`, `Bukti Pengeluaran`, `SK`, `Bukti Lainnya`). | | |

---

## 3. Bagian 1 — Alur Existing (*AS-IS*) End-to-End per Kasus

### 1.1 Kasus A (*Existing*): Pembayaran Honor Pendataan Mitra (`521213`)

#### Diagram Alur *AS-IS* (Honor Pendataan Mitra)

```mermaid
flowchart TD
    A1["Pra: PJ siapkan KAK & SK KPA di Word (Manual)"] --> A2["Pra: Operator input Alokasi Honor di Dokter V (Cek SBML)"]
    A2 --> A3["Pra: Dokter V cetak SPK & Lampiran 1"]
    A3 --> A4["Pelaksanaan: Mitra kerja di lapangan, TTD SPK basah"]
    A4 --> A5["Pasca: Dokter V cetak BAST, TTD basah"]
    A5 --> A6["Pasca: PJ buat Daftar Penerimaan/Nominatif & PPh 21 di Excel (Manual)"]
    A6 --> A7["BOS: Cek 4 syarat POK -> Input FORM - HONOR & Lampiran Peserta -> Cetak FP"]
    A7 --> A8["Pemberkasan: Cetak semua (16-153 hal.) -> TTD basah -> Scan ke PDF raksasa"]
    A8 --> A9["Upload PDF ke Google Drive Manual -> Copy Link"]
    A9 --> A10["Sipancong: Input ulang Uraian, No FP, Detail FA, Nominal, Link GDrive"]
    A10 --> A11["Verifikasi PPSPM (6 Checklist) -> Bendahara -> Transfer & Arsip"]
```

#### Rincian Langkah *AS-IS* & Sistem yang Digunakan

| Fase | Langkah Operasional | Pelaku | Kanal / Alat |
|---|---|---|---|
| **Pra-Kegiatan** | 1. Menyusun **KAK** (cover PA/KPA/PPK, dasar hukum, jadwal, RAB `521213`) secara manual.<br>2. Menyusun **SK KPA + Lampiran 1** penetapan petugas pendataan/pemeriksaan.<br>3. Menginput alokasi honor mitra di **Dokter V** (validasi batas SBML otomatis) berdasarkan `tanggal_akhir_kegiatan`.<br>4. Mencetak **SPK Kontrak** (gabungan bulanan untuk Survei, mandiri untuk Sensus) + Lampiran 1 dari Dokter V. | PJ Kegiatan / Operator Dokter V | Word + Dokter V |
| **Pelaksanaan** | 5. Mitra menandatangani SPK dan melaksanakan pendataan/pengolahan sesuai target dokumen. | Mitra / PPL / PML | Fisik / Lapangan |
| **Pasca-Kegiatan** | 6. Mencetak **BAST** dari Dokter V setelah pekerjaan selesai dan ditandatangani para pihak.<br>7. Menyusun **Daftar Penerimaan / Daftar Nominatif** (tarif SHKS, bruto, PPh 21, netto, nomor rekening) di Excel.<br>8. Di **BOS (`Anggaran -> Entri Pembiayaan`)**: memastikan Pagu Sisa cukup, `PPK` terisi, `Tipe Form` terisi (`HONOR`), dan tidak sedang revisi.<br>9. Di **BOS (`Permintaan -> Form Permintaan`)**: membuat `FORM - HONOR`, menginput peserta/volume ulang, submit PJ, lalu mencetak **Form Permintaan (FP)** + Lampiran Peserta.<br>10. Menggabungkan seluruh berkas fisik (FP, Daftar Nominatif, KAK, SK KPA + Lampiran, SPK + Lampiran, BAST), TTD basah, lalu **scan massal** (tercatat hingga **153 halaman / ~15 MB** pada kasus besar seperti SPDT NTP). | PJ Kegiatan / Operator BOS | Dokter V + Excel + BOS + Scanner |
| **Sipancong & Pencairan** | 11. Membuat folder **Google Drive** manual, mengunggah PDF hasil scan, menyalin tautan.<br>12. Membuka **Dokter V → Sipancong** (`/a/pembayaran/pengajuans`), mengetik ulang uraian, `No. FP`, `Detail FA`, nominal, PJ, dan link GDrive.<br>13. Karena mode `ppk_instant_auto_approve` aktif, berkas langsung ke **PPSPM** (cek 6 item) → **Bendahara** (verifikasi & proses bayar/CMS). | Pengaju → PPSPM → Bendahara | Google Drive + Dokter V (Sipancong) |

#### Urutan Artefak Riil (Hasil Inspeksi Berkas SPJ Honor)
1. `FORM - HONOR` + Lampiran Peserta (dari BOS)
2. `DAFTAR PENERIMAAN / NOMINATIF` (Excel manual)
3. `KERANGKA ACUAN KERJA (KAK)` (Word manual)
4. `KEPUTUSAN KPA (SK KPA)` + `LAMPIRAN 1 SK KPA` (Word manual)
5. `PERJANJIAN KERJA (SPK)` + `Lampiran 1 SPK` (dari Dokter V)
6. `BERITA ACARA SERAH TERIMA (BAST)` (dari Dokter V)
7. *(Pasca-bayar)*: Dokumen `SPBy/SPM/SP2D` + bukti transfer CMS.

#### Titik Rawan & Catatan Revisi Nyata (Dari Database Sipancong 2026)
- **Kesalahan Diktum SK KPA:** Ditemukan catatan penolakan PPSPM akibat ketidaksinkronan redaksi SK manual (*"DIKTUM ketiga di SK di lampiran DIKTUM KEDUA"*).
- **Beban Scan Raksasa:** Bundel honor besar mencapai 153 halaman PDF gambar tanpa teks (*searchable text*), menyulitkan pemeriksaan PPSPM/Bendahara.
- **Double-Entry Tinggi:** Daftar mitra dan nominal diinput 3 kali: di `AlokasiHonor` Dokter V, di `Daftar Nominatif` Excel, dan di `FORM - HONOR` BOS.

---

### 1.2 Kasus B (*Existing*): Pembayaran Transport Lokal / Translok (`524113` — `FORM - TRANSLOK [Biasa]`)

#### Diagram Alur *AS-IS* (Translok)

```mermaid
flowchart TD
    B1["Pra: PJ buat Kegiatan & Matriks Translok di Dokter V"] --> B2["Pra: Pegawai pilih tanggal & lokasi (PWA/Desktop) -> ST Terbit"]
    B2 --> B3["Pelaksanaan: Cetak ST & Lampiran Visum -> Turun lapangan + minta cap/TTD/Nama Responden"]
    B3 --> B4["Pelaksanaan/Pasca: Foto GPS & susun LPD AI di Dokter V -> Cetak F4"]
    B4 --> B5["Pasca: Buat KAK, Analisis Kebutuhan, Kuitansi, Nominatif, & Surat Pernyataan Non-Randis (Manual)"]
    B5 --> B6["BOS: Cek POK -> Set Tipe Form TRANSLOK -> Ubah Sub-Tipe ke Biasa -> Upload PDF Analisis Kebutuhan -> Cetak FP"]
    B6 --> B7["Koordinasi Rekap Absen (TANPA Blok Presensi di BOS)"]
    B7 --> B8["Scan seluruh berkas (16-110 hal.) -> Upload ke GDrive Manual"]
    B8 --> B9["Sipancong: Input ulang data & Link GDrive -> PPSPM -> Bendahara"]
    B9 --> B10["Pencairan UP: Terbit SPBy + Memo Bayar + Kuitansi SAKTI (5 hal.) + bukti tf/ CMS"]
```

#### Rincian Langkah *AS-IS* & Sistem yang Digunakan

| Fase | Langkah Operasional | Pelaku | Kanal / Alat |
|---|---|---|---|
| **Pra-Kegiatan** | 1. PJ membuat `Kegiatan` (`has_translok=true`) dan mengisi **Matriks Alokasi Translok** di Dokter V.<br>2. Pegawai menjadwalkan tanggal & kecamatan tujuan (PWA/Desktop) → sistem mengecek anti-dobel-translok dan menerbitkan **Surat Tugas (ST)** (otomatis gabung tanggal berurutan).<br>3. Mencetak ST & **Lembar Visum**. | PJ + Pegawai | Dokter V / PWA |
| **Pelaksanaan** | 4. Pegawai turun ke kecamatan/desa, mengambil foto ber-GPS (`dokterv-pwa` / kamera), dan meminta TTD + cap + nama + jabatan + **nama responden** pada lembar Visum. | Pegawai Pelaksana | Lapangan + PWA / Kertas Visum |
| **Pasca-Kegiatan** | 5. Pegawai menyusun **Laporan Perjalanan Dinas (LPD)** dibantu AI (`AIService`) di Dokter V, lalu mencetak PDF F4 + lampiran foto.<br>6. PJ/Pengaju menyusun **KAK**, **Analisis Kebutuhan Anggaran** (dokumen terpisah untuk diunggah ke BOS), **Kuitansi**, **Perincian/Nominatif**, dan **Surat Pernyataan Tidak Menggunakan Kendaraan Dinas** secara manual.<br>7. Di **BOS**: mengisi/memastikan `Tipe Form = TRANSLOK`, **mengganti sub-tipe default `[Lebih 8 Jam]` menjadi `[Biasa] Translok Biasa`**, mengunggah PDF Analisis Kebutuhan, menginput peserta/tanggal/kecamatan, submit PJ, dan mencetak **FP**.<br>8. Berkoordinasi dengan pengelola absen bahwa perjalanan bersifat `TRANSLOK [Biasa]` (tetap absen, **tidak boleh `Blok Presensi`**).<br>9. Scan seluruh berkas (tercatat 16 s.d. 110 halaman) → unggah ke folder **Google Drive** manual. | Pegawai / PJ / Operator BOS | Dokter V + Word/Excel + BOS + Scanner + GDrive |
| **Sipancong & Pencairan** | 10. Input ulang pengajuan ke **Sipancong** (terpisah dari status `DIKUMPULKAN` / `diajukan_pencairan_at` di Matriks Translok).<br>11. Pemeriksaan **PPSPM** → **Bendahara**.<br>12. Pencairan jalur **UP/TUP**: terbit 5 halaman **SPBy & Kuitansi SAKTI** (`SPBy`, `Memo Perintah Bayar`, `Lampiran SPBy [PEM005]`, `Kuitansi`, `Lampiran Kuitansi [BEN001]`) dan bukti transfer per pegawai di folder `bukti tf/`. | Pengaju → PPSPM → Bendahara | Dokter V (Sipancong) + SAKTI + CMS |

#### Urutan Artefak Riil (Hasil Inspeksi Berkas SPJ Translok)
1. `KERANGKA ACUAN KERJA (KAK)` (+ RAB `524113`)
2. `FORM - TRANSLOK [Biasa]` + Lampiran Peserta (dari BOS)
3. `ANALISIS KEBUTUHAN ANGGARAN PERJALANAN DINAS` (PDF terpisah untuk BOS)
4. `SURAT TUGAS (ST)` (dari Dokter V)
5. `LAMPIRAN ST / LEMBAR VISUM TRANSLOK` (dengan cap, TTD, jabatan, & nama responden)
6. `LAPORAN PERJALANAN DINAS (LPD)` + `DOKUMENTASI FOTO` (dari Dokter V)
7. `KUITANSI` & `PERINCIAN / DAFTAR NOMINATIF` (Word/Excel manual)
8. `SURAT PERNYATAAN TIDAK MENGGUNAKAN KENDARAAN DINAS` (Word manual)
9. *(Jika >1 bulan)*: `SPTJM Keterlambatan` (dari Dokter V)
10. *(Pasca-bayar)*: `SPBy & Kuitansi SAKTI` (5 hal.) + `bukti tf/`.

#### Titik Rawan & Catatan Revisi Nyata (Dari Database Sipancong 2026)
- **Nominal/Jumlah Nominatif Keliru:** Penjumlahan tarif kecamatan (Rp110rb–Rp250rb) di Excel manual sering tidak cocok dengan FP BOS (*"Nominatif: Nominal salah / Jumlah keliru"*).
- **Visum Kurang Lengkap:** Catatan PPSPM *"Tambahkan Nama Responden di Visum"* dan *"Lengkapi tanda tangan, Scan Upload ulang"*.
- **LPD Kolektif Terpisah:** Pada penugasan bersama, pegawai sering membuat LPD masing-masing padahal PPSPM mengarahkan *"jika perjalanan dilakukan bersama laporannya 1 saja yang ditandatangani beberapa orang"*.
- **Salah Pilih Sub-Tipe BOS:** Lupa mengganti default `[Lebih 8 Jam]` menjadi `[Biasa]`, atau keliru menanyakan ke bendahara antara `TRANSLOK` vs `JLN`.

---

### 1.3 Kasus C (*Existing*): Pembayaran Perjalanan Dinas / Jalan (`JLN` — Supervisi `524113` >8 Jam & Luar Kota `524111`)

Kasus ini memiliki dua varian di lapangan:
- **Varian C1 — Supervisi / Pengawasan Dalam Kota >8 Jam (`524113`):** misalnya supervisi ke kecamatan dengan komponen Uang Harian (Rp150rb) + Transport (Rp150rb) = Rp300rb/OP.
- **Varian C2 — Perjalanan Dinas Biasa / Luar Kota (`524111`):** misalnya konsultasi ke KPKNL/KPPN/BPS Provinsi dengan komponen Uang Harian Lumpsum + Transport at-cost (tiket travel/pesawat atau BBM Pertamax rasio 1:10) + Penginapan (at-cost atau 30% Lumpsum sesuai PMK 119/2023).

#### Diagram Alur *AS-IS* (Perjalanan Dinas / Jalan `JLN`)

```mermaid
flowchart TD
    C1["Pra: Konfirmasi Bendahara (TRANSLOK vs JLN) -> Buat ST & SPD 2 Lembar di Dokter V"] --> C2["Pra: Buat KAK & Analisis Kebutuhan Anggaran (Manual)"]
    C2 --> C3["BOS: Buat FORM - JLN / TRANSLOK >8 Jam + Upload Analisis Kebutuhan -> Cetak FP"]
    C3 --> C4["Pelaksanaan: Bawa ST + SPD Lembar 2 (Visum Berangkat/Tiba/Kembali) + Foto GPS + Simpan Struk/Tiket"]
    C4 --> C5["Pasca: Susun LPD AI di Dokter V -> Cetak F4"]
    C5 --> C6["Pasca: Buat Kuitansi, Perincian Biaya, DPR (C1) / Bukti Travel-Hotel (C2), & Surat Pernyataan Non-Randis (No. SPD)"]
    C6 --> C7["BOS Wajib: Keuangan -> Realisasi Permintaan -> Pilih Moda Transportasi -> Klik Blok Presensi"]
    C7 --> C8["Scan seluruh berkas (17-44 hal.) -> Upload ke GDrive Manual"]
    C8 --> C9["Sipancong: Input ulang data & Link GDrive -> PPSPM -> Bendahara"]
    C9 --> C10["Pencairan LS: Terbit 6 berkas SAKTI (SPP, SPP16SEG, SPM, SPM16SEG, Monitoring SP2D)"]
```

#### Rincian Langkah *AS-IS* & Sistem yang Digunakan

| Fase | Langkah Operasional | Pelaku | Kanal / Alat |
|---|---|---|---|
| **Pra-Kegiatan** | 1. Mengonfirmasi ke bendahara apakah akun `524113` memakai skema `JLN` (Rp300rb, blok presensi) atau `TRANSLOK` (Rp170rb, tetap absen).<br>2. Membuat **ST + SPD** (2 lembar) di Dokter V.<br>3. Menyusun **KAK** dan **Analisis Kebutuhan** secara manual. | Pegawai / PJ | Dokter V + Word + WA Bendahara |
| **Pelaksanaan** | 4. Berangkat membawa ST & SPD Lembar 2, meminta **cap + TTD + nama + jabatan** pejabat di tempat tujuan (Berangkat/Tiba/Kembali).<br>5. Mengambil foto dokumentasi (PWA/kamera) dan menyimpan kuitansi/tiket travel atau struk BBM/hotel (khusus C2 `524111`). | Pegawai Pelaksana | Lapangan + Kertas SPD + PWA |
| **Pasca-Kegiatan** | 6. Menyusun **LPD AI** di Dokter V.<br>7. Menyusun manual: **Kuitansi**, **Perincian Perhitungan Biaya Perjalanan Dinas**, **Daftar Pengeluaran Riil (DPR)** (untuk C1 tanpa tiket) atau menempelkan **Bukti Travel/Hotel** (untuk C2), serta **Surat Pernyataan Tidak Menggunakan Kendaraan Dinas** (merujuk **No. SPD**).<br>8. Di **BOS**: setelah FP disetujui PJ/PPK, masuk `Keuangan -> Realisasi Permintaan`, klik detail peserta untuk **memilih moda transportasi terlebih dahulu**, lalu klik **`Blok Presensi`** (mengacu FAQ BOS: tombol blok presensi tidak muncul jika moda transportasi belum dipilih).<br>9. Scan seluruh berkas (17 s.d. 44 halaman) → unggah ke folder **Google Drive** manual. | Pegawai / Operator BOS | Dokter V + Excel/Word + BOS + Scanner + GDrive |
| **Sipancong & Pencairan** | 10. Input ulang ke **Sipancong** → **PPSPM** → **Bendahara**.<br>11. Pencairan jalur **LS** menerbitkan **6 berkas SAKTI** di folder GDrive (`SPP`, `SPP16SEG`, `SPM`, `SPM16SEG`, `Monitoring SPP, SPM, dan SP2D`, `Monitoring SP2D - BANK`). | Pengaju → PPSPM → Bendahara | Dokter V (Sipancong) + SAKTI |

#### Urutan Artefak Riil (Hasil Inspeksi Berkas SPJ `JLN`)
1. `FORM - JLN` / `FORM - TRANSLOK [Lebih 8 Jam]` + Lampiran Peserta (dari BOS)
2. `ANALISIS KEBUTUHAN ANGGARAN` (PDF terpisah untuk BOS)
3. `KERANGKA ACUAN KERJA (KAK)` (+ RAB)
4. `KUITANSI` & `PERINCIAN PERHITUNGAN BIAYA PERJALANAN DINAS` (Excel/Word manual)
5. `DAFTAR PENGELUARAN RIIL (DPR)` *(Varian C1)* **atau** `TIKET TRAVEL / STRUK BBM / BILL HOTEL` *(Varian C2)*
6. `LAPORAN PERJALANAN DINAS (LPD)` + `DOKUMENTASI FOTO` (dari Dokter V)
7. `SURAT PERNYATAAN TIDAK MENGGUNAKAN KENDARAAN DINAS` (merujuk No. SPD)
8. `SURAT TUGAS (ST)` (+ Lampiran jika kolektif — dari Dokter V)
9. `SURAT PERJALANAN DINAS (SPD)` Lembar 1 & Lembar 2 Visum (dari Dokter V)
10. *(Jika >1 bulan)*: `SPTJM Keterlambatan` (dari Dokter V)
11. *(Pasca-bayar)*: 6 berkas LS SAKTI (`SPP`, `SPP16SEG`, `SPM`, `SPM16SEG`, Monitoring SPP/SPM/SP2D, Monitoring SP2D-BANK).

---

### 1.4 Sintesis Bottleneck *AS-IS* (6 Akar Masalah Utama)

1. **Terputusnya Hulu Dokter V ↔ Hilir Sipancong:** `sp_pengajuan` berdiri sendiri tanpa relasi ke `kegiatans`, `penugasans`, `alokasi_honors`, maupun `diajukan_pencairan_at`. Data diketik ulang dan status `DICAIRKAN` di Matriks/ST tidak otomatis sinkron saat Bendahara mencairkan di Sipancong.
2. **Terputusnya Dokter V ↔ Backoffice Selindo (BOS):** Operator BOS mengetik ulang peserta, tanggal, lokasi, deskripsi, dan nominal yang sebenarnya sudah lengkap di Dokter V; lalu setelah FP terbit, operator Sipancong mengetik ulang `No. FP` dan `Detail FA` ke Dokter V.
3. **5 Artefak Kunci Masih Dibuat Manual di Word/Excel:** `KAK`, `Analisis Kebutuhan`, `SK KPA + Lampiran`, `Daftar Nominatif`, `Kuitansi / Perincian Biaya / DPR`, dan `Surat Pernyataan Non-Randis` semuanya belum dihasilkan oleh Dokter V.
4. **Ketergantungan pada Memori Senior (`Tribal Knowledge`):** Pegawai baru sering tidak tahu apakah suatu baris POK memakai `TRANSLOK` vs `JLN`, apakah harus `Blok Presensi`, mana tarif PP kecamatan, dan dokumen apa saja yang wajib ada agar lolos PPSPM.
5. **Siklus Cetak → TTD Basah → Scan Raksasa → GDrive Manual:** Membengkakkan ukuran berkas (hingga >45 MB) menjadi PDF gambar tak terbaca mesin dan memicu revisi ulang hanya karena kurang satu tanda tangan/nama responden.
6. **Pemanfaatan `ai.dvlpid.my.id` Masih ~10%:** Hanya memoles narasi LPD teks, padahal gateway sudah menyediakan 23 model Gemini (`v4.37.0`) yang siap dipakai untuk *drafting* KAK/Analisis Kebutuhan, ekstraksi PDF FP BOS, dan verifikasi visual (*Vision*) kelengkapan Visum/SPJ.

---

## 4. Bagian 2 — Alur Usulan (*TO-BE* Minimal-Klik & Pegawai-Baru-Proof) End-to-End per Kasus

Prinsip desain *TO-BE*: **Single Entry at Source** — data yang sudah ada di **Master POK 2027**, **Matriks Translok**, **Alokasi Honor**, dan **Dokter V PWA** mengalir otomatis ke seluruh artefak, ke BOS (ekspor siap-tempel/impor), dan ke Sipancong, sementara `ai.dvlpid.my.id` bertindak sebagai **penulis draf otomatis**, **pembaca PDF FP BOS**, dan **auditor pra-kirim**.

### 2.1 Kasus A (*To-Be*): Honor Pendataan Mitra (`521213`)

#### Diagram Alur *TO-BE* (Honor Pendataan Mitra)

```mermaid
flowchart TD
    TA1["Pra: PJ pilih Item POK 2027 di Dokter V -> Guardrail otomatis kunci akun 521213 & syarat"] --> TA2["Pra: 1-Klik Generate KAK (AI) + SK KPA & Lampiran (sinkron AlokasiHonor)"]
    TA2 --> TA3["Pra: Input/Impor Alokasi Honor (Cek SBML) -> Auto-generate SPK & BAST"]
    TA3 --> TA4["Pasca: 1-Klik Export Nominatif (Excel siap-BOS & PDF + PPh 21)"]
    TA4 --> TA5["BOS: Operator cukup impor/salin paket -> Cetak PDF FP"]
    TA5 --> TA6["Dokter V: Drop PDF FP -> AI ekstrak No. FP, Detail FA, Nominal"]
    TA6 --> TA7["Dokter V: Auto-Bundle semua PDF ke S3 -> AI Pre-Flight Audit 6/6"]
    TA7 --> TA8["Sipancong: Auto-create pengajuan -> 1-Klik Approve PPSPM & Bendahara -> Auto-sync status"]
```

#### Rincian Langkah *TO-BE*
1. **Pra-Kegiatan:** PJ memilih item POK `521213` dari referensi Master POK di Dokter V → sistem menampilkan draf **KAK** (dihasilkan AI dari metadata kegiatan + POK) dan **SK KPA + Lampiran 1** (daftar petugas ditarik langsung dari `AlokasiHonor`, menghilangkan salah diktum/lampiran).
2. **Alokasi & Kontrak:** Alokasi honor + validasi SBML berjalan seperti saat ini, langsung menghasilkan **SPK** dan **BAST**.
3. **Pasca-Kegiatan:** Dengan **1 klik**, Dokter V menghasilkan **Daftar Penerimaan / Daftar Nominatif** (PDF siap cetak + Excel berisi NIP/NIK/ID Sobat, volume, tarif SHKS, PPh 21, rekening) sekaligus **Paket Siap-BOS**.
4. **Jembatan BOS → Sipancong:** Setelah operator BOS mencetak PDF `FORM - HONOR`, cukup **drag-and-drop PDF FP** ke halaman Kegiatan Manmit di Dokter V. `ai.dvlpid.my.id` mengekstrak `No. FP`, `Detail FA`, `Tanggal Surat`, dan `Nominal`, lalu mencocokkannya dengan Daftar Nominatif.
5. **Auto-Bundle & Pre-Flight Audit:** Dokter V menyatukan KAK, SK KPA + Lampiran, Nominatif, SPK, BAST, dan FP ke **1 tautan bundel `s3-core`**, menjalankan **AI Pre-Flight Audit (6/6)**, dan otomatis membuat entri **Sipancong** tertaut ke `alokasi_honors`.

#### Estimasi Pengurangan Klik (Kasus A — Honor Mitra)

| Aktor | *AS-IS* (Sekarang) | *TO-BE* (Usulan) |
|---|---|---|
| **PJ / Operator Dokter V** | Susun KAK & SK di Word + input Dokter V + susun Nominatif & PPh 21 di Excel + buat folder GDrive + input ulang Sipancong | **3 klik:** Pilih POK → klik **Generate Paket Honor** (KAK, SK KPA, Nominatif, SPK, BAST) → **Drop PDF FP** & klik **Kirim ke Sipancong** |
| **Operator BOS** | Cek POK manual + input peserta satu-satu di BOS + kirim PDF FP ke PJ | **2 klik:** Salin/impor peserta dari **Paket Siap-BOS** → cetak & drop PDF FP ke Dokter V |
| **PPSPM / Bendahara** | Buka GDrive, telusuri PDF 16–153 hal., koreksi manual diktum SK / hitung ulang Nominatif | **1 klik:** Cek badge **AI Audit 6/6 Hijau** → setujui atau *Bulk Approve* |

---

### 2.2 Kasus B (*To-Be*): Transport Lokal / Translok (`524113`)

#### Diagram Alur *TO-BE* (Translok)

```mermaid
flowchart TD
    TB1["Pra: PJ pilih POK 524113 di Dokter V -> Guardrail kunci FORM-TRANSLOK Biasa & DILARANG Blok Presensi"] --> TB2["Pra: Pegawai pilih tanggal di PWA/Desktop -> ST & Visum terbit"]
    TB2 --> TB3["Lapangan: Foto GPS + Foto Lembar Visum di PWA -> Vision AI cek TTD, Cap, Jabatan, Nama Responden"]
    TB3 --> TB4["Pasca: AI auto-draft LPD (otomatis 1 LPD kolektif jika ST Bersama) + 1-Klik Ajukan Pencairan"]
    TB4 --> TB5["Pasca: 1-Klik Generate Analisis Kebutuhan (AI), KAK, Kuitansi, Nominatif (Tarif SK KPA), Non-Randis, SPTJM"]
    TB5 --> TB6["BOS: Pakai Paket Siap-BOS (Sub-tipe Biasa) -> Cetak FP -> Drop PDF FP ke Dokter V"]
    TB6 --> TB7["Dokter V: AI ekstrak FP + Auto-Bundle S3 + AI Audit 6/6 -> Auto-create Sipancong"]
    TB7 --> TB8["PPSPM -> Bendahara Bayar -> Status ST & Matriks otomatis jadi DICAIRKAN"]
```

#### Rincian Langkah *TO-BE*
1. **Pra-Kegiatan (Anti-Bingung Pegawai Baru):** Saat PJ memilih POK `524113` non-supervisi, Dokter V mengunci aturan: Tipe Form BOS = **`FORM - TRANSLOK` `[Biasa]`**, tarif otomatis mengikuti SK KPA kecamatan (Rp110rb–Rp250rb), dan menampilkan banner tegas: **"Tetap Absen — JANGAN Blok Presensi di BOS"**.
2. **Lapangan (`dokterv-pwa`):** Pegawai mengambil foto kegiatan (auto-GPS) dan memfoto **lembar Visum** yang sudah ditandatangani/cap. **AI Vision** langsung memberi peringatan dini di HP jika nama responden, cap, atau tanda tangan penandatangan belum terlihat (mencegah penolakan PPSPM setelah pulang).
3. **Pasca-Kegiatan:** Pegawai cukup klik **Proses LPD AI** (untuk ST Bersama, sistem otomatis mengonsolidasikan menjadi **1 LPD kolektif** bertanda tangan seluruh peserta sesuai arahan PPSPM) lalu klik **Ajukan Pencairan** (jika >1 bulan, **SPTJM** langsung terlampir).
4. **1-Klik Generator Paket SPJ Translok:** PJ mengklik **Generate Paket Pencairan** untuk mencetak/mengemas otomatis: **KAK**, **Analisis Kebutuhan Anggaran** (AI-drafted siap upload ke BOS), **Kuitansi**, **Nominatif** (tarif SK KPA otomatis), dan **Surat Pernyataan Tidak Menggunakan Kendaraan Dinas** (berisi No. ST).
5. **Sinkronisasi BOS → S3 → Sipancong:** Operator BOS membuat FP memakai Paket Siap-BOS, mengunggah PDF Analisis Kebutuhan, lalu men-drop PDF FP ke Dokter V. `ai.dvlpid.my.id` mengisi data Sipancong secara otomatis; ketika Bendahara menandai cair, status `jadwal_transloks` dan `riwayat_pengajuans` otomatis menjadi `DICAIRKAN`.

#### Estimasi Pengurangan Klik (Kasus B — Translok)

| Aktor | *AS-IS* (Sekarang) | *TO-BE* (Usulan) |
|---|---|---|
| **Pegawai Pelaksana** | Pilih tanggal → foto → buka web lagi untuk LPD → buat kuitansi/non-randis manual → kumpul fisik | **3 klik:** Pilih tanggal & foto Visum/GPS di PWA → review LPD AI → klik **Ajukan Pencairan** |
| **PJ / Operator Dokter V** | Buat KAK, Analisis Kebutuhan, Nominatif, Kuitansi, Non-Randis manual + buat GDrive + ketik ulang Sipancong | **2 klik:** Pilih POK → **Generate Paket SPJ** → **Drop PDF FP** (Sipancong terisi otomatis) |
| **Operator BOS** | Tanya bendahara tipe form → ubah sub-tipe manual → ketik peserta/tanggal → konfirmasi absen | **2 klik:** Ikuti petunjuk guardrail Dokter V → upload PDF Analisis Kebutuhan & salin peserta → cetak FP |
| **PPSPM / Bendahara** | Cek manual kelengkapan Visum, tarif kecamatan, & cocokkan nominal | **1 klik:** Tinjau **AI Audit 6/6** (Visum & Nominatif terverifikasi) → 1-klik setujui |

---

### 2.3 Kasus C (*To-Be*): Perjalanan Dinas / Jalan (`JLN`)

#### Diagram Alur *TO-BE* (Perjalanan Dinas / Jalan `JLN`)

```mermaid
flowchart TD
    TC1["Pra: Wizard POK di Dokter V bedakan C1 Supervisi 524113 vs C2 Luar Kota 524111 -> Kunci Blok Presensi WAJIB"] --> TC2["Pra: Terbit ST + SPD 2 Lembar + 1-Klik Generate KAK & Analisis Kebutuhan (AI)"]
    TC2 --> TC3["BOS: Buat FORM-JLN / TRANSLOK >8 Jam + Upload Analisis Kebutuhan -> Cetak FP"]
    TC3 --> TC4["Lapangan: PWA rekam Geotagging 4 Titik (PMK 119/2023) + Foto Visum SPD + Foto Tiket/Struk BBM/Hotel"]
    TC4 --> TC5["Pasca: Vision AI OCR Tiket/Hotel (C2) atau auto-DPR (C1) + LPD AI"]
    TC5 --> TC6["Pasca: 1-Klik Generate Kuitansi, Perincian Biaya (UH + Transport/BBM 1:10 + 30% Hotel), & Non-Randis (No. SPD)"]
    TC6 --> TC7["BOS Guardrail: Checklist pengingat Pilih Moda Transportasi -> Klik Blok Presensi"]
    TC7 --> TC8["Dokter V: Drop PDF FP -> Auto-Bundle S3 + AI Audit 6/6 -> Auto-create Sipancong -> LS SAKTI"]
```

#### Rincian Langkah *TO-BE*
1. **Decision Wizard Anti-Salah:** Saat memilih POK `524113` kategori supervisi/pengawasan atau `524111`, Dokter V langsung menampilkan keputusan baku (tidak perlu tanya berulang ke bendahara): komponen biaya (UH + Transport/Penginapan), tipe form BOS (`FORM - JLN` / `TRANSLOK [Lebih 8 Jam]`), serta status **`WAJIB Blok Presensi`**.
2. **Lapangan (`dokterv-pwa` + PMK 119/2023):** PWA merekam 4 titik *geotagging* (berangkat, tiba tujuan, pulang, tiba kembali), foto Visum SPD Lembar 2 (divalidasi Vision AI untuk cap, TTD, nama, dan jabatan), serta foto tiket travel / struk BBM / bill hotel.
3. **Otomasi Hitung Biaya & Artefak:**
   - **Varian C1 (Supervisi `524113`):** Otomatis menghasilkan **Perincian Biaya** (UH + Transport), **Kuitansi**, **Daftar Pengeluaran Riil (DPR)**, dan **Surat Pernyataan Non-Randis** (berisi No. SPD).
   - **Varian C2 (Luar Kota `524111`):** **Vision AI** membaca nominal dari foto tiket/bill hotel (atau jarak km × Pertamax 1:10), lalu mengisi otomatis **Perincian Biaya** (termasuk opsi **30% Lumpsum** penginapan bila tidak menginap di hotel) dan **Kuitansi**.
4. **Pengingat Wajib BOS (`Blok Presensi`):** Status stepper di Dokter V menandai pengajuan belum lengkap sebelum operator BOS mencentang konfirmasi **"Moda Transportasi Dipilih & Blok Presensi Selesai"** di BOS, lalu men-drop PDF FP untuk pembuatan pengajuan Sipancong otomatis.

#### Estimasi Pengurangan Klik (Kasus C — Jalan / Supervisi)

| Aktor | *AS-IS* (Sekarang) | *TO-BE* (Usulan) |
|---|---|---|
| **Pegawai Pelaksana** | Bawa kertas fisik, hitung manual Perincian Biaya & DPR di Excel, ketik Non-Randis, susun LPD | **3 klik:** Foto Visum SPD + struk/tiket di PWA → review LPD AI & hasil hitung otomatis → **Ajukan Pencairan** |
| **PJ / Operator Dokter V** | Buat KAK & Analisis Kebutuhan manual + kumpul file + upload GDrive + input Sipancong | **2 klik:** Generate KAK/Analisis Kebutuhan → **Drop PDF FP** → kirim bundel S3 ke Sipancong |
| **Operator BOS** | Bingung `TRANSLOK` vs `JLN`, sering lupa pilih moda transportasi sebelum `Blok Presensi` | **2 klik:** Ikuti wizard tipe form & pengingat langkah *"Pilih Moda → Blok Presensi"* → cetak & drop FP |
| **PPSPM / Bendahara** | Cek manual kecocokan angka tiket/struk dengan Perincian Biaya, Kuitansi, SPD, dan FP | **1 klik:** Review **AI Audit 6/6** (kecocokan nominal lintas dokumen otomatis) → 1-klik setujui |

---

## 5. Bagian 3 — Matriks Inventarisasi Artefak (*AS-IS vs TO-BE*) & Peran `ai.dvlpid.my.id`

### 3.1 Inventarisasi 18 Artefak Lintas Kasus

| No | Nama Artefak | Kasus Terkait | Status *AS-IS* | Target *TO-BE* |
|---|---|---|---|---|
| 1 | **Surat Tugas (ST)** (+ Lampiran) | B, C | ✅ Sudah di Dokter V | Tetap di Dokter V (sinkron ke Paket BOS & Bundel S3) |
| 2 | **Lembar Visum Translok** | B | ✅ Sudah di Dokter V | Tambah kolom **Nama Responden** + validasi foto Vision AI |
| 3 | **SPD 2 Lembar (Depan & Visum)** | C | ✅ Sudah di Dokter V | Tetap di Dokter V + validasi foto Visum Vision AI |
| 4 | **Laporan Perjadin (LPD AI) + Foto GPS** | B, C | ✅ Sudah di Dokter V | Auto-mode **1 LPD Kolektif** untuk ST Bersama |
| 5 | **SPTJM Keterlambatan (>1 bulan)** | B, C | ✅ Sudah di Dokter V | Terlampir otomatis ke Bundel S3 saat lewat 1 bulan |
| 6 | **SPK Kontrak Mitra + Lampiran 1** | A | ✅ Sudah di Dokter V | Tetap di Dokter V |
| 7 | **BAST Mitra** | A | ✅ Sudah di Dokter V | Tetap di Dokter V |
| 8 | **Kerangka Acuan Kerja (KAK)** | A, B, C | ❌ Manual di Word | **Generator Baru (Template + `ai.dvlpid.my.id`)** dari POK & Kegiatan |
| 9 | **Analisis Kebutuhan Anggaran** | B, C | ❌ Manual di Word | **Generator Baru (Template + `ai.dvlpid.my.id`)** PDF siap upload BOS |
| 10 | **SK KPA + Lampiran 1 Petugas** | A | ❌ Manual di Word | **Generator Baru** di Dokter V (diktum & daftar petugas sinkron `AlokasiHonor`) |
| 11 | **Daftar Penerimaan / Nominatif** | A, B | ❌ Manual di Excel | **Generator Baru** (tarif SK KPA/SBKS, PPh 21, PDF + Excel siap-BOS) |
| 12 | **Kuitansi** | B, C | ❌ Manual di Word/Excel | **Generator Baru** (PDF F4 otomatis per ST/kolektif) |
| 13 | **Perincian Perhitungan Biaya Perjadin** | B, C | ❌ Manual di Excel | **Generator Baru** (hitung otomatis UH, Transport/BBM 1:10, 30% Hotel) |
| 14 | **Daftar Pengeluaran Riil (DPR)** | C1 | ❌ Manual di Word/Excel | **Generator Baru** (PDF F4 otomatis untuk Supervisi tanpa tiket) |
| 15 | **Surat Pernyataan Non-Randis** | B, C | ❌ Manual di Word | **Generator Baru** (auto-isi No. ST untuk B, No. SPD untuk C) |
| 16 | **Bundel Folder Bukti Dukung** | A, B, C | ❌ Buat GDrive & scan massal | **Auto-Bundle S3 (`s3-core`)** 1 tautan terstruktur tertaut ke Sipancong |
| 17 | **Form Permintaan (FP) & Lampiran** | A, B, C | 🔁 Cetak dari BOS | Tetap dari BOS → **Drop PDF FP** di-parse `ai.dvlpid.my.id` ke Sipancong |
| 18 | **Dokumen SAKTI (SPBy / SPP-SPM-SP2D) & Bukti TF** | A, B, C | 🔁 Dari SAKTI / CMS | Tetap dari SAKTI/CMS → diunggah ke Bundel S3 & otomatis update `DICAIRKAN` |

### 3.2 Pemanfaatan Gateway `ai.dvlpid.my.id` (`v4.37.0`, 23 Model Gemini)

| Fungsi AI | Status Sekarang | Peran di Arsitektur *TO-BE* | Rekomendasi Kelas Model |
|---|---|---|---|
| **Poles Narasi LPD Harian & Periodik** | ✅ Aktif ([AIService.php](../app/Services/AIService.php)) | Dipertahankan + dukungan **LPD Kolektif ST Bersama** | `gemini-3.8-flash` / `default-low` |
| **Generator Draf KAK & Analisis Kebutuhan** | ❌ Belum ada | Menyusun tujuan, sasaran, metodologi, & urgensi perjalanan dari uraian POK + Kegiatan | `gemini-3.8-flash` / `gemini-4-hydrogen` |
| **Drop-PDF Form Permintaan (FP) Parser** | ❌ Belum ada | Membaca PDF FP cetak dari BOS → JSON ketat (`no_fp`, `detail_fa`, `nominal`, `tgl_surat`, `peserta`) | `gemini-3.8-flash` (multimodal PDF) |
| **Vision Verifier Visum & Bukti Riil** | ❌ Belum ada | Mengecek foto Visum (TTD, cap, nama, jabatan, nama responden) & OCR nominal tiket/hotel/BBM | `gemini-4-hydrogen` / `gemini-3.8-flash` |
| **Pre-Flight SPJ Auditor (6 Checklist)** | ❌ Belum ada | Mencocokkan silang nominal FP vs Nominatif vs Kuitansi vs tanggal ST sebelum masuk PPSPM | `gemini-4-argon` / `gemini-4-neon` |
| **Copilot Pegawai Baru (`aina-wa`)** | ❌ Belum terintegrasi ke alur BOS | Menjawab pertanyaan langkah BOS/Sipancong berdasarkan KB Backoffice & POK 2027 | `aina` (`aina.dvlpid.my.id`) |

---

## 6. Bagian 4 — Mitigasi Regenerasi SDM 2027 & Pentahapan Implementasi

### 4.1 Mekanisme Pengaman Khusus Pegawai Baru

1. **POK-Driven Guardrail:** Pegawai baru tidak lagi menebak akun atau tipe form; memilih baris POK 2027 otomatis mengunci aturan `HONOR` vs `TRANSLOK [Biasa]` vs `JLN` serta aturan `Blok Presensi`.
2. **Stepper "Langkah Anda Berikutnya":** Setiap kegiatan/penugasan menampilkan posisi persis (mis. *"Langkah 3 dari 5: Upload PDF FP dari BOS untuk membuat pengajuan Sipancong otomatis"*).
3. **Pre-Flight Gatekeeper sebelum Meja PPSPM:** Kesalahan klasik (salah diktum SK, lupa nama responden di Visum, selisih nominal Nominatif vs FP) ditahan di pengaju sebelum dikirim ke PPSPM.
4. **Satu Sumber Nama & Tarif:** Nama, NIP/NIK/ID Sobat, rekening, dan tarif SK KPA/SBKS tidak pernah diketik ulang di Word/Excel terpisah.
5. **Audit Trail Terintegrasi:** Pencairan di Sipancong otomatis menutup siklus di Matriks Translok, Surat Tugas, dan Alokasi Honor.

### 4.2 Pentahapan Implementasi Menjelang Gelombang Kegiatan 2027

| Tahap | Target Waktu | Ruang Lingkup Prioritas | Dampak Langsung |
|---|---|---|---|
| **Tahap 1 — Quick Wins** | **Awal Januari 2027** *(sebelum puncak Februari)* | 1. Relasi Hulu (Matriks/Honor) → Hilir (Sipancong) + auto-sync status `DICAIRKAN`.<br>2. Generator **Daftar Nominatif**, **Kuitansi**, & **Surat Pernyataan Non-Randis**.<br>3. **Drop-PDF-FP Parser** (`ai.dvlpid.my.id`) untuk auto-isi `No. FP`, `Detail FA`, `Nominal`. | Menghapus *double-entry* Sipancong & kesalahan hitung Nominatif |
| **Tahap 2 — POK & Artefak Penuh** | **Akhir Januari 2027** | 1. Impor **Master POK 2027** + *Guardrail* `TRANSLOK vs JLN` & flag `Blok Presensi`.<br>2. Generator **KAK**, **Analisis Kebutuhan (AI)**, **SK KPA + Lampiran**, **Perincian Biaya**, & **DPR**.<br>3. **Auto-Bundle S3 (`s3-core`)** menggantikan pembuatan folder GDrive manual. | Seluruh 18 artefak siap pakai; pegawai baru tidak perlu tanya senior |
| **Tahap 3 — Vision Audit & BOS Helper** | **Februari 2027+** | 1. **AI Vision Verifier** untuk foto Visum & OCR tiket/struk di PWA/Desktop.<br>2. **AI Pre-Flight Audit 6/6** sebelum masuk tab PPSPM.<br>3. **Paket Siap-BOS** (ekspor Excel/autofill helper) & sinkronisasi Copilot Aina WA. | Mengurangi penolakan PPSPM mendekati nol saat volume SPKRT memuncak |
