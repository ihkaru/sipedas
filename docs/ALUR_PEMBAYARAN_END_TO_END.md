# Alur End-to-End Pembayaran & Pemberkasan (AS-IS vs TO-BE): Seluruh 12 Kasus Belanja, BOS, Sipancong, hingga SAKTI & Rekening Penerima

> [!NOTE] **Dokumen Referensi & Audit Operasional Komprehensif (Pra-Implementasi 2027)**
> Dokumen ini memetakan alur **Existing (*AS-IS*)**, alur resmi **Aplikasi SAKTI Kemenkeu → SPAN KPPN → Bank/CMS → Rekening Penerima Sah**, dan rancangan **Usulan Minimal-Klik (*TO-BE*)** secara *end-to-end* untuk **seluruh 12 kelompok kasus pembayaran** yang nyata berjalan di BPS Kabupaten/Kota.
>
> Disusun berdasarkan **audit 676 pengajuan Sipancong TA 2026**, **inspeksi berkas SPJ & SAKTI riil**, **Perka BPS No. 1/2026 (Juklak)**, **Perka BPS No. 14/2026 (Perjadin)**, **Perka BPS No. 115/2024 (SBKS)**, **PMK No. 119/2023**, **PMK No. 210/PMK.05/2022 jo. PMK No. 62/2023 & PMK No. 107/2024**, **SE Sestama Konsumsi Rapat 2019**, **Backoffice Selindo (BOS)**, serta **POK TA 2027**.

---

## Daftar Isi

1. [Ringkasan Eksekutif & Peta 12 Kasus Pembayaran Riil](#1-ringkasan-eksekutif--peta-12-kasus-pembayaran-riil)
2. [DFD Level 0 (Diagram Konteks) & Katalog Arus Data Antar-Sistem](#2-dfd-level-0-diagram-konteks--katalog-arus-data-antar-sistem)
   - [2.1 DFD Level 0 — Kondisi Existing (AS-IS)](#21-dfd-level-0--kondisi-existing-as-is)
   - [2.2 DFD Level 0 — Kondisi Usulan (TO-BE)](#22-dfd-level-0--kondisi-usulan-to-be)
   - [2.3 Katalog Input & Output Artefak per Sistem](#23-katalog-input--output-artefak-per-sistem)
3. [Matriks Perubahan Data, Sumber Kebenaran (SSOT), & Frekuensi Revisi](#3-matriks-perubahan-data-sumber-kebenaran-ssot--frekuensi-revisi)
   - [3.1 Siklus Perubahan Data (Tahunan → Real-Time)](#31-siklus-perubahan-data-tahunan--real-time)
   - [3.2 Matriks Volatilitas 16 Kelompok Data](#32-matriks-volatilitas-16-kelompok-data)
   - [3.3 Aturan Tata Kelola Data Dinamis (Snapshot, Diff, & Invalidasi)](#33-aturan-tata-kelola-data-dinamis-snapshot-diff--invalidasi)
4. [Bagian 1 — Alur Existing (AS-IS) End-to-End per Kasus](#4-bagian-1--alur-existing-as-is-end-to-end-per-kasus)
   - [1.1 Kasus 1A & 1B: Honor Pendataan & Pengolahan Mitra (`521213`)](#11-kasus-1a--1b-honor-pendataan--pengolahan-mitra-521213)
   - [1.2 Kasus 2: Transport Lokal / Translok (`524113` — `FORM - TRANSLOK [Biasa]`)](#12-kasus-2-transport-lokal--translok-524113--form---translok-biasa)
   - [1.3 Kasus 3: Perjalanan Dinas / Jalan (`JLN` — Supervisi `524113` >8 Jam & Luar Kota `524111`)](#13-kasus-3-perjalanan-dinas--jalan-jln--supervisi-524113-8-jam--luar-kota-524111)
   - [1.4 Kasus 4 s.d. 12: Kasus Pembayaran Lainnya yang Nyata Berjalan](#14-kasus-4-sd-12-kasus-pembayaran-lainnya-yang-nyata-berjalan)
   - [1.5 Sintesis Bottleneck AS-IS (6 Akar Masalah Utama)](#15-sintesis-bottleneck-as-is-6-akar-masalah-utama)
5. [Bagian 2 — Alur End-to-End Aplikasi SAKTI Kemenkeu → SPAN KPPN → Bank / CMS → Rekening Penerima](#5-bagian-2--alur-end-to-end-aplikasi-sakti-kemenkeu--span-kppn--bank--cms--rekening-penerima)
   - [2.1 Konsep "Ban Berjalan" Antar-Modul SAKTI & Prasyarat Komitmen](#21-konsep-ban-berjalan-antar-modul-sakti--prasyarat-komitmen)
   - [2.2 Diagram 3 Jalur Pencairan SAKTI hingga Uang Masuk Rekening Penerima](#22-diagram-3-jalur-pencairan-sakti-hingga-uang-masuk-rekening-penerima)
   - [2.3 Rincian 3 Jalur SAKTI, Kode SPP/Supplier, & COA 16 Segmen](#23-rincian-3-jalur-sakti-kode-sppsupplier--coa-16-segmen)
   - [2.4 Penanganan Pengecualian: Alur Retur SP2D → SP2D-R](#24-penanganan-pengecualian-alur-retur-sp2d--sp2d-r)
6. [Bagian 3 — Alur Usulan (TO-BE Minimal-Klik & Pegawai-Baru-Proof) per Kasus](#6-bagian-3--alur-usulan-to-be-minimal-klik--pegawai-baru-proof-per-kasus)
   - [3.1 Kasus 1 (To-Be): Honor Mitra (`521213`) s.d. Daftar Nominatif Bersih & Cair Massal](#31-kasus-1-to-be-honor-mitra-521213-sd-daftar-nominatif-bersih--cair-massal)
   - [3.2 Kasus 2 (To-Be): Translok (`524113`) s.d. Daftar Nominatif Bersih & Cair Massal](#32-kasus-2-to-be-translok-524113-sd-daftar-nominatif-bersih--cair-massal)
   - [3.3 Kasus 3 (To-Be): Perjalanan Dinas / Jalan (`JLN`) s.d. Daftar Nominatif Bersih & Cair Massal](#33-kasus-3-to-be-perjalanan-dinas--jalan-jln-sd-daftar-nominatif-bersih--cair-massal)
   - [3.4 Rancangan TO-BE untuk Kasus 4 s.d. 12](#34-rancangan-to-be-untuk-kasus-4-sd-12)
7. [Bagian 4 — Matriks Artefak Terpadu (AS-IS vs TO-BE) & Peran `ai.dvlpid.my.id`](#7-bagian-4--matriks-artefak-terpadu-as-is-vs-to-be--peran-aidvlpidmyid)
8. [Bagian 5 — Mitigasi Regenerasi SDM 2027 & Roadmap Implementasi](#8-bagian-5--mitigasi-regenerasi-sdm-2027--roadmap-implementasi)

---

## 1. Ringkasan Eksekutif & Peta 12 Kasus Pembayaran Riil

Audit terhadap seluruh **676 pengajuan Sipancong TA 2026** dan **POK TA 2027** (32 Rincian Output, 247 baris `524113` dengan **4.394 OK** translok + **154 OP** supervisi, 173 baris `521213` dengan **39.312 satuan** honor, serta lonjakan **Paket Meeting `524114`** menjadi Rp550,14 juta) menunjukkan bahwa ada **12 kelompok kasus pembayaran** yang nyata berjalan di satker:

| No | Kasus Pembayaran | Volume 2026 (Sipancong) & Sorotan 2027 | Akun & Tipe Form BOS | Jalur SAKTI Dominan | Artefak / Aturan Kritis |
|---|---|---|---|---|---|
| **1** | **Honor Pendataan & Pengolahan Mitra** | 164 pendataan + 23 pengolahan (Rp335,4 jt); 2027: 173 detail (Rp1,95 M) | `521213` — `FORM - HONOR` | **LS Banyak Penerima (`237` CSV)** / LS (`231`) / UP (`SPBy`) | SK KPA + Lampiran, KAK, SPK, BAST, Nominatif + PPh 21 *(pengolahan tanpa ST/Visum lapangan)* |
| **2** | **Translok (Pegawai, Mitra, & Pelatihan/Briefing)** | 110+ rows (Rp62+ jt); 2027: 192 detail / 4.394 OK | `524113` — `FORM - TRANSLOK [Biasa]` | **UP/TUP (`SPBy` → CMS → DRPP → GUP)** | KAK, Analisis Kebutuhan, ST, Visum (+ Nama Responden), LPD AI (1 LPD utk ST Bersama), Kuitansi, Nominatif, Non-Randis, **DILARANG Blok Presensi** |
| **3** | **Perjadin / Jalan (`JLN`: Supervisi `524113` >8 Jam & Luar Kota `524111`)** | 44 rows (Rp48,8 jt); 2027: 41 detail Supervisi (154 OP) + 4 Luar Kota | `524113` / `524111` — `FORM - JLN` / `TRANSLOK [>8 Jam]` | **LS (`SPP/SPM 237` / `231` → SP2D → Rekening)** | **WAJIB Blok Presensi** (pilih moda dulu), ST, SPD 2 Lembar, Analisis Kebutuhan, KAK, LPD AI, Kuitansi, Perincian Biaya, **DPR** (3A) / **Tiket-Hotel-BBM 1:10** (3B), Non-Randis |
| **4** | **Honor Pengajar (INNAS/INDA) & Narasumber** | 15 rows (Rp27,9 jt); 2027: 11 detail `522151` (Rp23,3 jt) + OJP `521213` | `521213` (`FORM - HONOR`) / `522151` (`FORM - JASA PROFESI`) | **LS Bendahara (`231` + `SSP` → SP2D → CMS)** atau `237` | ST/SK Mengajar, **Laporan INDA** (bahan ajar, jadwal, presensi, notulensi/Q&A, foto), Nominatif + PPh 21, SSP |
| **5** | **Honor Tim / Pengelola Anggaran, BMN, SAI, Pokja, & PPBJ** | 8+ rows rutin bulanan (Rp107,6 jt) + Pokja (Rp4,1 jt) | `521115` / `521213` — `FORM - HONOR` | **LS (`231` / `237` Supplier Tipe 3 Pegawai / Tipe 1)** | **SK KPA Tahunan** (dilampirkan tiap bulan), KAK, Daftar Nominatif Bulanan + PPh 21 |
| **6** | **Penggantian Biaya Responden (Ubinan) & Paket Data Petugas** | ~25 rows (10+ Ubinan + 15 Paket Data KSA/IMK/SKGB) | `521219` / `521211` — `FORM - BAHAN` / `NON-OPR` | **UP/TUP (`SPBy + Kuitansi` → CMS / Tunai responden)** | Perka 115/2024 Ps. 1(19) & 10(j); ST/SK, Tanda Terima/Nominatif Responden atau Petugas, Kuitansi |
| **7** | **Paket Meeting / Pelatihan Hotel (Fullboard/Fullday/Halfday)** | 1 row 2026 (Rp2,38 jt); **2027: 14 detail / Rp550,14 Juta** (SPKRT) | `524114` — `FORM - PELATIHAN` / `FULLBOARD` / `FULLDAY` | **Dual:** Hotel via **LS (`111`/`231` → Rek. Hotel)**; Peserta via **LS (`231`/`237` → CMS/Rek.)** | PBJ/E-Purchasing/SPK (>50jt)/Kontrak (>200jt) + SiManDaRu + Invoice Hotel + Undangan + Daftar Hadir + ST Bersama + Nominatif Uang Saku/Transport |
| **8** | **Persediaan (ATK, Computer Supplies, Perlengkapan) & Percetakan** | **128 rows** (109 ATK/CS + 19 Cetak/Banner = Rp102,6 jt) | `521811` (`FORM - PERSEDIAAN`) / `521211` (`FORM - BAHAN`) | **UP/TUP (`SPBy` + NTPN → CMS)** atau **LS (`111`/`231`)** | PBJ Perka 1/2026 (`≤10jt` Nota, `≤50jt` Kuitansi, `>50jt` SPK, E-Purchasing **Surat Pesanan**); **WAJIB Pendetailan Modul Persediaan SAKTI** (`521811`) |
| **9** | **Konsumsi Rapat & Pelatihan Non-Hotel** | 27 rows (Rp24,3 jt) | `521211` — `FORM - BAHAN` (+ Ruang Rapat) | **UP/TUP (`SPBy` → CMS → Setor PPh 23/NTPN → GUP)** | SE Sestama 2019 & catatan PPSPM: **Undangan**, **Daftar Hadir Asli**, **Notulensi**, **Foto Konsumsi**, Nota/Kuitansi Katering + NPWP/KTP + PPh 23 |
| **10** | **Pemeliharaan (BBM, Kendaraan, Laptop, Gedung) & Langganan/Jasa/Outsourcing** | **66 rows** (48 Pemeliharaan/BBM Rp66,9 jt + 18 Langganan Rp17,1 jt) | `523111`/`523121`/`523123` (`FORM - PEMELIHARAAN`); `522111`–`522191` (`BELANJA LANGGANAN`/`JASA LAINNYA`) | **UP/TUP (`SPBy` → CMS)** untuk BBM/servis/listrik; **LS (`111` + NRK + BAST)** untuk Outsourcing/Building | BBM: **Rekap Pembelian BBM + Struk SPBU**; Servis: **PPh 23/21 + KTP/NPWP Rekanan**; Listrik/Internet: Billing/Token; Outsourcing: Kontrak + BAST bulanan |
| **11** | **Belanja Modal (BMN) & Ekstrakomptabel** | Pengadaan TIK/Inventaris (`53xxxx` & `521111` kursi/harddisk/webcam) | `53xxxx` (`FORM - MODAL`) / `521111` (`FORM - PERKANTORAN`) | **LS Pihak Ketiga (`111` Kontraktual / `231`)** → SP2D ke Penyedia | Surat Pesanan/SPK + BAPP + BAST + Faktur Pajak; **WAJIB Pendetailan Modul Aset Tetap SAKTI** (`53xxxx`) |
| **12** | **Belanja Pegawai (Gaji, Tukin, Uang Makan, Uang Lembur)** | Rutin bulanan (**Rp3,96 Miliar / 51,5% pagu TA 2027**) | `51xxxx` — Gaji Web/GPP + BOS (`CKP`, `Uang Makan`, `FORM - LEMBUR` + SPKL + `WFOL`) | **LS Pegawai (`211`, `221`, `222`, `223`, Tukin) → Supplier Tipe 3 → SP2D → Rek. Pegawai** | Integrasi Gaji Web → Impor ADK GPP di Modul Komitmen SAKTI → Modul Pembayaran |

> **Catatan Audit Produksi Sipancong (2025: 575 baris · 2026: 676 baris):** Mode `ppk_instant_auto_approve` aktif (`574/576` catatan PPK = robot), dan `437/442` (`98,9%`) catatan Bendahara = klik massal — sehingga **1-satunya gerbang pemeriksaan substantif nyata** di Sipancong adalah meja **PPSPM** (`98` catatan manual di 2026). Sementara itu, **fitur mati ≥ 1 tahun** terbukti nyata: `jenis_dokumen_id` & `nomor_dokumen` (`SPM`/`SPBY`) = **`0/676`** di 2026 (terakhir dipakai **23 Jun 2025**), `status_pembayaran_id` kode `3/4/5/6` = **`0`** di 2026 (hanya **`Sudah CMS`**, **`Sudah LS`**, **`Sudah Tunai`** yang hidup — terisi 99–100% Mei–Okt 2026), `nominal_dibayarkan != nominal_pengajuan` & `nominal_dikembalikan > 0` = **`0`** selama 2 tahun, `tanggapan_pengaju_ke_ppk`/`bendahara` = **`0`–`1`**, dan `Spatie MediaLibrary` (`media`) = **`0` file**.

---

## 2. DFD Level 0 (Diagram Konteks) & Katalog Arus Data Antar-Sistem

Diagram Alir Data (*Data Flow Diagram* / DFD) Level 0 berikut membandingkan **batas sistem dan artefak yang keluar/masuk dari tiap aplikasi** pada kondisi *AS-IS* vs *TO-BE*. Pada arsitektur *AS-IS*, **operator manusia menjadi "lem manual"** yang menyalin data, mencetak, men-scan, dan mengunggah ulang berkas di antara sistem-sistem yang terputus.

### 2.1 DFD Level 0 — Kondisi Existing (*AS-IS*)

```mermaid
flowchart LR
    subgraph EXT_HULU["Sumber Data & Sistem Hulu"]
        SOBAT["Sobat BPS & GSheets"]
        REG["Regulasi: PMK SBM, SBKS, SK KPA, POK"]
        PBJ["SiRUP / SPSE / Inaproc"]
        GAJI["Gaji Web / GPP"]
        PRES["Presensi BPS & CKP"]
    end

    subgraph MANUAL["Jembatan Manual (Office, Kertas, Scanner)"]
        OFF["Word / Excel / PDF / Scan"]
        GDR["Google Drive Manual"]
    end

    subgraph INT["Sistem Internal & Keuangan BPS"]
        DOK["Dokter V (ST, SPD, SPK, BAST, LPD AI, Sipancong)"]
        BOS["Backoffice Selindo (BOS)"]
    end

    subgraph KEMENKEU["Sistem Perbendaharaan & Bank"]
        SAKTI["SAKTI Kemenkeu (Komitmen, Bendahara, Pembayaran, BMN, Persediaan)"]
        SPAN["SPAN / OMSPAN / KPPN & MPN DJP"]
        BANK["CMS Bank & Bank Operasional"]
    end

    PENERIMA(("Penerima Sah: Pegawai, Mitra, Penyedia"))

    SOBAT -->|"Daftar mitra & status aktif (Excel/Sheets)"| DOK
    SOBAT -->|"Data mitra baru (manual)"| BOS
    REG -->|"PDF POK, SBM, SBKS, SK KPA"| OFF
    PBJ -->|"RUP, E-Purchasing, Surat Pesanan, E-Kontrak"| OFF
    PBJ -.->|"API ISB (monitoring SiManDaRu)"| BOS
    PRES -->|"Status hadir, WFOL, CKP"| BOS
    GAJI -->|"ADK GPP & daftar gaji/makan/lembur"| SAKTI

    DOK -->|"PDF ST, SPD, Visum, LPD AI, SPK, BAST"| OFF
    OFF -->|"KAK, Analisis Kebutuhan, SK KPA, Nominatif, Kuitansi, DPR, Non-Randis"| BOS
    OFF -->|"Scan PDF 16-153 hal."| GDR
    GDR -->|"Copy-paste URL folder"| DOK

    BOS -->|"PDF Form Permintaan (FP), No. FP, Detail FA, Rekap Blok Presensi"| OFF
    OFF -->|"Ketik ulang No. FP, Detail FA, nominal, uraian"| DOK
    DOK -->|"Status disetujui PPSPM & Bendahara (manual)"| SAKTI
    OFF -->|"Ketik ulang CSV 237, rekening, SPBy, nominal, NTPN"| SAKTI
    BOS <-->|"Sinkronisasi & rekonsiliasi pagu/realisasi (Modul SAKTI)"| SAKTI

    SAKTI -->|"ADK SPP/SPM 16 Segmen & OTP PPK/PPSPM"| SPAN
    SPAN -->|"SP2D / Surat Retur SP2D & NTPN"| SAKTI
    SPAN -->|"Instruksi pencairan LS (RKUN)"| BANK
    SAKTI -->|"SPBy, Kuitansi, DRPP, & daftar bayar"| BANK
    BANK -->|"Dana masuk rekening & Transfer-Receipts"| PENERIMA
    BANK -.->|"PDF Transfer-Receipts / SP2D-BANK (upload manual)"| GDR
```

**Diagnosis singkat DFD *AS-IS*:**
- Terdapat **4 titik *double/triple entry* manual** (data mitra, data peserta/tanggal, nominal/rekening, dan status pencairan).
- Dokter V **tidak menerima umpan balik otomatis** dari BOS (`No. FP`, `Detail FA`, status `Blok Presensi`) maupun dari SAKTI/Bank (`No. SPBy/SP2D`, `tanggal_cair`, `Retur SP2D`), sehingga status *end-to-end* terhenti di tengah.

---

### 2.2 DFD Level 0 — Kondisi Usulan (*TO-BE*)

Pada kondisi *TO-BE*, **Dokter V** (didukung `dokterv-pwa`, `ai.dvlpid.my.id`, `s3-core` khusus foto PWA, `aina-wa` opsional, dan `rIDM SSO`) berperan sebagai **Hub Orkestrasi Ringkas**. Sistem resmi pemerintah (`BOS`, `SAKTI`, `SPAN/KPPN`, `CMS Bank`, `Gaji Web/GPP`, `SiRUP/SPSE`, `Sobat BPS`) dan arsip **Google Drive** (sesuai permintaan Bendahara) tetap menjadi tempat masing-masing data otoritatif — tanpa duplikasi POK, tanpa penyimpanan rekening/NPWP di Dokter V, dan tanpa *dual-storage* SPJ.

```mermaid
flowchart LR
    subgraph HULU["Sumber Data & Identitas"]
        RIDM["rIDM SSO BPS"]
        SOBAT["Sobat BPS & GSheets"]
        PBJ["SiRUP / SPSE / Inaproc"]
        GAJI["Gaji Web / GPP"]
        PRES["Presensi BPS & CKP"]
    end

    subgraph HUB["Hub Orkestrasi Internal (Minimal-Klik & Lean)"]
        PWA["Dokter V PWA (1 Foto GPS + Visum; 4-Titik Geo khusus JLN/524111)"]
        DV["Dokter V Core + Sipancong (Aturan 12 Jenis Belanja, 1 Gerbang PPSPM)"]
        AI["ai.dvlpid.my.id (1x KAK Induk, Parser 1 PDF FP BOS, Soft-Warning Visum)"]
        S3["s3-core RustFS (Hanya Foto Lapangan PWA Phase 012)"]
        WA["aina-wa (Notifikasi & Copilot Opsional)"]
    end

    subgraph ARSIP["Arsip SPJ Tunggal"]
        GDR["Google Drive (1 Link Folder SPJ - Permintaan Bendahara)"]
    end

    subgraph GOV["Sistem Resmi Pemerintah & Perbankan"]
        BOS["Backoffice Selindo (BOS)"]
        SAKTI["SAKTI Kemenkeu (Supplier 1/2/3/6, Komitmen, Bendahara, Pembayaran)"]
        SPAN["SPAN / OMSPAN / KPPN & MPN DJP"]
        BANK["CMS Bank & Bank Operasional"]
    end

    PENERIMA(("Penerima Sah: Pegawai, Mitra, Penyedia"))

    RIDM <-->|"SAML 2.0 SSO & One-Time Code"| DV
    SOBAT -->|"Impor/Sinkron mitra & status aktif (tanpa rekening/NPWP)"| DV
    PBJ -->|"PDF Surat Pesanan / E-Kontrak / RUP (upload manual)"| GDR
    PRES -->|"Validasi hadir/WFOL & aturan Blok Presensi"| BOS
    GAJI -->|"ADK GPP (211/221/222/223/Tukin)"| SAKTI

    PWA -->|"Foto GPS, Visum, 4-Titik Geo (khusus JLN), draf LPD, offline queue"| DV
    DV <-->|"Kirim draf/PDF FP BOS/Visum <-> Terima JSON, soft-warning & Audit 6/6"| AI
    DV <-->|"Simpan foto lapangan PWA & signed preview"| S3
    DV <-->|"Simpan tautan 1 folder SPJ (opsional auto-folder API)"| GDR
    DV -->|"Reminder & notif cair"| WA
    WA -->|"Pesan & tautan aksi"| PENERIMA

    DV -->|"Paket Siap-BOS (Peserta + Analisis Kebutuhan + Flag Blok Presensi)"| BOS
    BOS -->|"Drop PDF Form Permintaan (FP) -> No. FP/FA/Uraian/Nominal"| DV
    BOS <-->|"Rekonsiliasi pagu/realisasi (Modul SAKTI)"| SAKTI

    DV -->|"Export Daftar Nominatif Bersih (Bruto/PPh 21/Netto) + Reminder 521811/53xxxx"| SAKTI
    SAKTI -->|"ADK SPP/SPM 16 Segmen + OTP"| SPAN
    SPAN -->|"SP2D / SP2D-R & NTPN"| SAKTI
    SAKTI -.->|"Arsip PDF SPBy / Monitoring SP2D-BANK (tanpa parse AI)"| GDR
    SPAN -->|"Dana LS (RKUN)"| BANK
    BANK -->|"Dana masuk rekening & PDF Transfer-Receipts"| PENERIMA
    BANK -.->|"Arsip PDF Transfer-Receipts (tanpa parse AI)"| GDR
```

---

### 2.3 Katalog Input & Output Artefak per Sistem

| Sistem / Komponen | Data / Artefak Masuk (*Input*) | Data / Artefak Keluar (*Output*) | Format & Kanal Utama (*AS-IS* → *TO-BE*) | Pemilik / Aktor |
|---|---|---|---|---|
| **Sobat BPS & Master Pegawai (`GPP`)** | Pendaftaran mitra, Pakta Integritas, mutasi ASN | Master Mitra (`id_sobat`, NIK, status aktif, blacklist), Master Pegawai (NIP, pangkat/gol.). *(Rekening & NPWP tetap dikelola di GPP / SAKTI Supplier `Tipe 3/6`, bukan di Dokter V)* | Excel/Sheets manual → Impor tervalidasi & *audit log* di Dokter V | SDM / Admin Satker |
| **Dokter V Core + Sipancong** | Pegawai/Mitra, `Kegiatan`, kuota translok, alokasi honor, Aturan 12 Jenis Belanja (*tanpa tabel POK*), **Drop-PDF FP BOS** | **AS-IS:** ST, SPD, Visum, LPD AI, SPTJM, SPK, BAST, status Sipancong. **TO-BE (+):** **1× KAK Induk per Kegiatan**, Analisis Kebutuhan ringkas, SK KPA *(khusus Honor Mitra massal dinamis)*, **Daftar Nominatif bersih** (`Nama`, `NIP/ID Sobat`, `Bruto`, `PPh 21`, `Netto`), Kuitansi, Perincian Biaya, DPR, Non-Randis, *reminder* `521811`/`53xxxx`, **Klik Cair Massal Bendahara** (`CMS`/`LS`/`Tunai`) *(tanpa rekening/CSV 237/Batch CMS)* | PDF/Excel via Web UI Filament & REST API (`/api/v1/*`, `/api/pwa/*`); 1 gerbang substantif (PPSPM) | PJ, Operator, PPSPM, Bendahara |
| **Dokter V PWA (`dokterv-pwa`)** | Jadwal ST/Matriks dari Dokter V, input kamera & GPS lapangan | **1 foto GPS + foto Visum** untuk `TRANSLOK [Biasa]`; ***geotagging* 4 titik** khusus **`JLN`/`524111`**; draf LPD; pengajuan pencairan *(tanpa OCR struk SPBU)* | Offline IndexedDB → Upload REST + S3 relay (foto PWA) | Pegawai / Mitra Pelaksana |
| **AI Gateway (`ai.dvlpid.my.id`)** | Draf catatan harian, metadata Kegiatan/Jenis Belanja, **1 PDF saja (FP BOS)**, foto Visum | JSON terstruktur: LPD baku EYD, draf **1× KAK Induk** & Analisis Kebutuhan ringkas, hasil ekstraksi **FP BOS** (termasuk multi-FP), ***soft warning* Visum** *(bukan blokir keras)*, audit 6 checklist | HTTPS OpenAI-compatible JSON Schema (`v4.37.0`, 23 model Gemini) | Sistem otomatis (via `AIService`) |
| **Object Storage (`s3-core` RustFS)** | **Hanya foto lapangan PWA (Phase 012)** | *Signed preview* foto lapangan untuk LPD/verifikasi *(**bukan** tempat bundel SPJ pembayaran)* | S3 API privat + *signed URL* | Sistem otomatis |
| **Backoffice Selindo (`BOS`)** | POK dari SAKTI, peserta/nominal/deskripsi, PDF Analisis Kebutuhan, data presensi/CKP | **Form Permintaan (FP)** + Lampiran Peserta, `No. FP`, `Detail FA`, status `Blok Presensi`, rekap uang makan/lembur, status revisi POK | Web `backoffice.bps.go.id` (Cetak PDF FP → *Drop-PDF* di *TO-BE*) | Operator BOS, PJ, PPK, Admin Anggaran |
| **SiRUP / SPSE / Inaproc** | Rencana pengadaan dari DIPA/POK, spesifikasi/KAK, HPS | ID RUP, **Surat Pesanan** E-Purchasing, E-Kontrak, data monitoring **SiManDaRu** (API ISB ke BOS) | Web portal PBJ → PDF diunggah ke **folder Google Drive** | PPBJ, PPK, PJK |
| **Gaji Web / GPP** | SK kepegawaian, KGB, data absensi & SPKL lembur | ADK GPP, Daftar Gaji/Tukin/Uang Makan/Lembur *(di luar modul Dokter V)* | File ADK → Impor ke Modul Komitmen SAKTI | PPABP / Operator Gaji |
| **SAKTI Kemenkeu** | Data Supplier (`1/2/3/6`, termasuk rekening & NPWP), Kontrak/NRK, BAST, ADK GPP, Daftar Nominatif bersih, NTPN pajak | **SPBy + Kuitansi (5 hal.)**, **DRPP**, **SPP/SPM 16 Segmen**, status persediaan (`521811`) & BMN (`53xxxx`), LPJ Bendahara | Aplikasi web SAKTI → arsip PDF di **folder Google Drive** *(tanpa parse AI di Sipancong)* | Operator Komitmen/Bendahara/Pembayaran, PPK, PPSPM |
| **SPAN / OMSPAN / KPPN & MPN DJP** | ADK SPM (bertanda tangan OTP PPSPM), *billing* pajak | **SP2D**, `Monitoring SP2D - BANK`, **NTPN** pajak, atau **Surat Retur SP2D** | Host-to-host SAKTI–SPAN & MPN; PDF hasil unduh diarsipkan di **folder Google Drive** | KPPN & Bank Persepsi |
| **CMS Bank & Bank Operasional** | Instruksi SP2D (dari RKUN) atau transfer CMS (dari Bendahara) | Dana cair di rekening penerima sah & **PDF `Transfer-Receipts` / `IFT` / `Kliring`** | Web Corporate Banking (BRI/Mandiri) → arsip PDF di **folder Google Drive** | Bendahara & Bank |
| **Google Drive (Arsip SPJ Tunggal)** | PDF digital hasil generator Dokter V + slot upload PDF (`Surat Pesanan`, `Laporan INDA`, `Notulensi`, `Rekap BBM`, `Transfer-Receipts`, scan TTD basah bila ada) | **1 Link folder Google Drive** tertaut di Sipancong (**tetap dipakai di *TO-BE*** sesuai permintaan Bendahara; opsional auto-create folder via API di masa depan) | *AS-IS:* scan raksasa manual → *TO-BE:* PDF digital bersih & terstruktur dalam 1 link GDrive | PJ / Pengaju |

---

## 3. Matriks Perubahan Data, Sumber Kebenaran (SSOT), & Frekuensi Revisi

Agar integrasi *TO-BE* tidak rapuh ketika data berubah di tengah tahun anggaran (seperti revisi POK, pergantian PPK, atau mitra mundur), setiap kelompok data dipetakan berdasarkan **SSOT**, **frekuensi perubahan**, **pemicu (*trigger*)**, dan **dampak (*blast radius*)**.

### 3.1 Siklus Perubahan Data (Tahunan → Real-Time)

```mermaid
flowchart LR
    T1["Tahunan (Des-Jan): DIPA Awal, POK Awal, SBM/SBKS, SK KPA Tahunan, Rekrutmen Mitra, SiRUP"] --> T2["Semesteran: Evaluasi Revisi DIPA, Master SLS/MFD Wilkerstat"]
    T2 --> T3["Triwulanan: Pemutakhiran RPD Hal. III DIPA (HK ke-10), Evaluasi Mitra TW II, Penyerapan IKPA"]
    T3 --> T4["Bulanan: Tutup Gaji/Tukin/Makan/Lembur, Cut-off Presensi, SPK/BAST Mitra, Jadwal Revisi POK, SPT Pajak"]
    T4 --> T5["Ad-Hoc / Mingguan: Revisi POK, Blokir/Automatic Adjustment, Mutasi PPK/Plh, Retur SP2D, Perubahan Jadwal Kegiatan"]
    T5 --> T6["Harian / Real-Time: Pagu Sisa & Booked BOS, ST/Jadwal Translok, Foto GPS/Visum, Pengajuan Sipancong, SPBy/SP2D/CMS"]
```

---

### 3.2 Matriks Volatilitas 16 Kelompok Data

| No | Kelompok Data | SSOT (Otoritatif) | Seberapa Sering Berubah? | Pemicu Perubahan (*Trigger*) | Dampak ke Dokumen & Risiko jika Data Basi (*Stale*) | Strategi Sinkronisasi / Mitigasi *TO-BE* |
|---|---|---|---|---|---|---|
| **1** | **DIPA & Halaman III DIPA (RPD)** | DJA / DJPb / **SAKTI** | **Triwulanan** + ad-hoc (cut-off DJA `31 Okt`, DJPb/K/L `30 Nov`, Hal. III `27 Des`) | Tambah/kurang pagu, perubahan RPD (wajib s.d. **HK ke-10 awal triwulan** utk IKPA), atau blokir kode `9` (*automatic adjustment*) | Memengaruhi skor IKPA, batas revisi, dan pagu yang boleh ditarik per triwulan | **Opsi B (Anti-Redundan):** Tidak disalin ke Dokter V; pengecekan pagu/blokir tetap dilakukan di **BOS/SAKTI** |
| **2** | **POK (`Entri Pembiayaan` / Rincian Output)** | **BOS** ↔ **SAKTI** (sinkron Biro Perencanaan) | **Sangat sering / bulanan–ad-hoc** (jadwal surat Sestama; Admin Anggaran bisa revisi kapan saja) | Pergeseran volume/harga dalam 1 KRO (`balance = 0`), revisi SBK/eselon narsum, *Self Blocking*, PNBP tertentu | Baris POK yang **"Sedang direvisi" hilang dari pilihan FP BOS**; tarif/volume berubah; KAK & Analisis Kebutuhan ikut basi | **Opsi B (Zero POK Table):** Dokter V **sengaja tidak menyimpan tabel/saldo POK**; `detail_fa` & `uraian` ditarik otomatis dari **Drop-PDF FP BOS** |
| **3** | **Pagu Booked & Pagu Sisa** | **BOS** (booked) & **SAKTI** (realisasi) | **Real-time / per transaksi** | Submit FP, batal FP (butuh approval PPK), *Self Blocking*, realisasi SPJ/SP2D | Gagal submit FP jika pagu sisa kurang; dobel *booking* jika FP lama lupa dibatalkan | Tampilkan `last_synced_at` pada info pagu Dokter V; tidak menjadikan angka cache sebagai blokir keras final tanpa cek BOS |
| **4** | **Tarif Regulasi (`SBM`, `SBKS`, SK KPA Transport PP)** | PMK / Perka BPS / **SK KPA** | **Tahunan** (awal TA) atau **ad-hoc** saat terbit revisi PMK/Perka | Terbit PMK SBM baru, perubahan Perka SBKS (mis. `115/2024` → `165/2024`), Perka Perjadin baru (`14/2026`), revisi SK KPA PP | Salah hitung tarif Nominatif, melampaui plafon SBML bulanan, atau salah komponen UH/hotel | Simpan tarif di tabel berversi (`effective_from`, `effective_to`) per TA; **freeze tarif** saat pengajuan dibuat |
| **5** | **SK KPA Tim/Petugas & Pejabat (`KPA`, `PPK`, `PPSPM`, `Bendahara`, `Plh`)** | SK KPA & **`riwayat_ppks` / `plhs`** Dokter V | **Tahunan** (Jan) + **ad-hoc** saat mutasi/cuti/dinas | Pergantian pejabat definitif, penunjukan Plh/Plt, perubahan SK pengelola anggaran/petugas | Salah nama penandatangan SPK/BAST/SK; kolom `PPK` kosong di BOS membuat FP mandek di PJ | Cek dinamis berbasis tanggal dokumen (`getPpkByDate()`) + wajib lampirkan Master SK KPA Tahunan per bulan |
| **6** | **Data Pegawai (Pangkat/Gol., Jabatan, Kontak WA, Rekening, NPWP)** | **Gaji Web / GPP** & **SIMPEG** (`Supplier Tipe 3` SAKTI) | **Bulanan** (tutup gaji) + **ad-hoc** | Kenaikan pangkat, KGB, mutasi, ganti no. WA, ganti rekening/NPWP | Salah pangkat/gol. di ST/SPD/Nominatif; **Retur SP2D** bila rekening di SAKTI tidak cocok buku tabungan | Sinkron berkala pangkat/gol./jabatan dari GPP ke `pegawais`; **rekening & NPWP sengaja tidak disimpan di Dokter V** (tetap di GPP/SAKTI `Supplier Tipe 3`) |
| **7** | **Data Mitra Statistik & Kemitraan Tahunan** | **Sobat BPS** (`kemitraans` Dokter V, `Supplier Tipe 6` SAKTI) | **Tahunan** (rekrutmen Des, Pakta Integritas `16–29 Des`), evaluasi **TW II**, + **ad-hoc** | Mitra mengundurkan diri, *blacklist*, rekrutmen susulan, ganti no. HP/bank | Mitra non-aktif tidak boleh dikontrak; **Retur SP2D** jika rekening mitra di SAKTI pasif/salah | Status `kemitraans` ketat per tahun (`carry-over` terkendali); **rekening & NPWP sengaja tidak disimpan di Dokter V** (tetap di SAKTI `Supplier Tipe 6` / CMS Bank) |
| **8** | **Alokasi Honor & `tanggal_akhir_kegiatan`** | **Dokter V** (`honors`, `alokasi_honors`) | **Bulanan / ad-hoc** | Perpanjangan masa lapangan (mis. surat perpanjangan SPDT/Susenas), koreksi volume | ***Blast radius* tinggi:** mengubah bulan SPK, TTD SPK, tanggal BAST, PPK penandatangan, dan akumulasi SBML | Propagasi otomatis atomik via `HonorObserver -> HonorTanggalService::propagate()`; wajib re-generate PDF jika sudah dicetak |
| **9** | **Jadwal Penugasan & Surat Tugas (`penugasans`, `jadwal_transloks`)** | **Dokter V** (`penugasans`) | **Harian / per kegiatan** | *Backdate*, *reschedule*, pembatalan sebelum dikumpulkan, penolakan pimpinan | Memengaruhi kuota matriks, status anti-dobel-translok, dan kesesuaian tanggal FP BOS | State machine terkunci setelah `DIKUMPULKAN`; pembatalan otomatis mengembalikan kuota & melepas tautan |
| **10** | **Master Wilayah / SLS & Rute Lokal** | **MFD / FRS-MFDOnline** (`master_sls`, `preset_rute_perjadins`) | **Semesteran** (periode Wilkerstat) + **ad-hoc** | Pemekaran/penggabungan SLS/desa, perubahan nama wilayah atau estimasi waktu tempuh | Nama desa/kecamatan di ST, Visum, dan LPD tidak sesuai peta mutakhir | Sinkronisasi *import* per rilis semester (`2026_1`, `2027_1`); ST lama tetap menyimpan teks snapshot |
| **11** | **Presensi BPS & `CKP` (`WFO`, `WFOL`, `WFA`, `Blok Presensi`)** | **Presensi BPS / BOS** | **Harian** + **cut-off hari kerja terakhir tiap bulan** | Dinas luar (`JLN`), lembur (`WFOL`), cuti/sakit, WFA resmi, lupa absen (`TK/TL`) | Memengaruhi Tukin, Uang Makan, Uang Lembur; **salah `Blok Presensi` pada `TRANSLOK [Biasa]` memotong/merusak rekap absen** | Guardrail tegas di Dokter V (`DILARANG Blok Presensi` vs `WAJIB Blok Presensi`) + pengingat akhir bulan |
| **12** | **Nomor Surat & Dokumen Keuangan** | **Dokter V** (`nomor_surats`), **BOS** (`No. FP`), **SAKTI** (`NRK`, `SPBy`, `SPP/SPM/SP2D`) | **Per transaksi** (reset tahunan tiap `1 Jan`) | Penerbitan ST/SPD/SPK/BAST/SK, submit FP BOS, perekaman kontrak/tagihan SAKTI | Inkonsistensi tanggal surat FP vs ST/pelaksanaan; bentrok nomor surat manual | *Auto-numbering* sekuensial + tarik `No. FP` (termasuk multi-FP, mis. `1458, 1464`) dari **Drop-PDF FP BOS** + validasi silang `tanggal_surat >= tgl_ST` |
| **13** | **Data Pengadaan / Kontrak (`SiRUP`, `SPSE`, `SiManDaRu`, `NRK`)** | **SiRUP / SPSE / SAKTI Komitmen** | **Awal tahun** (RUP) + **ad-hoc** (revisi DIPA / *addendum*) + **per paket** | Perubahan pagu DIPA, ganti penyedia, *addendum* jangka waktu/nilai kontrak | Kontrak tanpa NRK/Surat Pesanan gagal bayar atau menjadi temuan PPSPM/BPK | Simpan PDF Surat Pesanan/E-Kontrak/NRK di **folder Google Drive** sebagai prasyarat checklist PBJ sebelum PPSPM |
| **14** | **Tarif & Bukti Pajak (`PPh 21/22/23`, `PPN`, `SSP`, `NTPN`)** | **DJP / MPN / SAKTI Bendahara** | **Per transaksi** (pungut/setor) + **bulanan** (masa) + **ad-hoc** (UU/PMK pajak) | Perubahan tarif TER/PPh 21/PPN, perubahan status NPWP penyedia (tarif beda bila non-NPWP) | SPP/GUP tertahan jika **NTPN** belum direkam di SAKTI; kurang/lebih potong pajak | Parameter tarif pajak di `settings` berversi; checklist **SSP/NTPN** wajib untuk akun kena pajak *(NPWP rekanan tetap di SAKTI)* |
| **15** | **Aturan Operasional & Kebijakan Internal** | **Pengaturan Dokter V** & Surat Menkeu/Sestama | **Ad-hoc / per periode** (terutama TW IV akhir tahun) | Perubahan `ppk_instant_auto_approve`, aturan batas **1 bulan + SPTJM**, *cut-off* langkah strategis akhir tahun | Mengubah alur approval, memicu `T8`/dispensasi, atau mengaktifkan blokir akhir tahun | Kelola lewat menu `Pengaturan` & `config/dokter_v.php` (bukan *hardcode*); catat riwayat perubahan |
| **16** | **Status Pencairan, `SP2D`, & Retur SP2D** | **SPAN / KPPN** & **CMS Bank** | **Harian / per gelombang**; Retur **ad-hoc** | Transfer CMS sukses, KPPN terbitkan SP2D, atau bank menolak rekening (Retur SP2D → **SP2D-R**) | Berkas tetap menggantung "Belum Cair" di Dokter V; salah ketik tahun pada `tanggal_pembayaran` (terjadi 1× di 2025: `2027-04-02`) | **Klik Cair Massal Bendahara** (`Sudah CMS`/`Sudah LS`/`Sudah Tunai` + validasi tanggal ≤ hari ini) yang sudah **99–100% hidup**, otomatis sinkron ke Matriks/ST; PDF `SPBy`/`SP2D-BANK`/`Transfer-Receipts` cukup diarsipkan di GDrive *(tanpa parser nomor `SPBy`/`SP2D`)* |

---

### 3.3 Aturan Tata Kelola Data Dinamis (*Snapshot*, *Diff*, & Invalidasi)

Karena 16 kelompok data di atas bergerak dengan kecepatan berbeda (dari tahunan hingga *real-time*), arsitektur *TO-BE* menerapkan **3 aturan wajib** dengan keputusan desain **Opsi B (*Zero POK Table*, Nol Redundansi)**:

1. ***Zero Budget Ledger Duplication* (Opsi B):** Dokter V **sengaja tidak menduplikasi tabel POK, `pagu_sisa`, `pagu_booked`, maupun alur revisi POK** agar tidak terjadi *split-brain* dengan BOS/SAKTI dan bebas beban sinkronisasi tiap kali ada revisi anggaran. Sebagai gantinya, Dokter V hanya menyimpan **~12–15 baris aturan jenis belanja** (akun, tipe form BOS, `Blok Presensi`, checklist SPJ, cabang SAKTI), sedangkan `nomor_detail_fa`, `uraian`, dan `nominal` resmi diambil langsung dari **Drop-PDF Form Permintaan (FP) BOS**.
2. ***Freeze-on-Submit* (Snapshot Imutabel per Pengajuan):** Begitu pengajuan pembayaran masuk ke Sipancong, sistem menyimpan *snapshot* nilai `jenis_belanja_id`, `nomor_form_pembayaran`, `nomor_detail_fa` (hasil Drop-PDF FP), `tarif_sbm_sbks`, `nama_ppk`, `pangkat_golongan`, `link_gdrive`, dan `aturan_presensi`. *(Rekening & NPWP sengaja **tidak** disimpan di Dokter V.)* Perubahan master di bulan depan **tidak pernah mengubah riwayat audit** pengajuan yang sudah selesai.
3. **Propagasi Terkendali vs Terisolasi:**
   - **Terpropagasikan otomatis:** Perubahan `honors.tanggal_akhir_kegiatan` (sebelum BAST/pencairan) otomatis memperbarui SPK, BAST, dan PPK (sesuai [BUSINESS_RULES.md](BUSINESS_RULES.md)).
   - **Terkunci (*Hard Lock*):** Setelah `Penugasan` aktif, `jenis_surat_tugas_default` dan `has_translok` terkunci; setelah `sp_pengajuan` disetujui/cair, perubahan hanya boleh melalui mekanisme **pembatalan resmi / revisi / Retur SP2D-R**.
   - **1× Artefak Induk & 1 Arsip Tunggal:** **KAK Induk** dibuat 1× per `Kegiatan` (dipakai ulang lintas pengajuan) dan seluruh berkas SPJ menginduk pada **1 Link Google Drive** (tanpa duplikasi ke `s3-core`).

---

## 4. Bagian 1 — Alur Existing (*AS-IS*) End-to-End per Kasus

### 1.1 Kasus 1A & 1B: Honor Pendataan & Pengolahan Mitra (`521213`)

- **1A (Honor Pendataan Lapangan — PPL/PML):** Contoh riil SHPI (16 hal.) dan SPDT NTP (153 hal.).
- **1B (Honor Pengolahan / Entri — 23 pengajuan di 2026):** Contoh riil SHPB, SHPed, SHKK, Susenas/Seruti Entri. Alurnya identik dengan 1A, namun **tanpa Surat Tugas lapangan dan tanpa Lembar Visum**; tolok ukurnya adalah target dokumen olahan dan **BAST**.

```mermaid
flowchart TD
    A1["Pra: PJ buat KAK & SK KPA + Lampiran 1 di Word (Manual)"] --> A2["Pra: Operator input Alokasi Honor di Dokter V (Cek batas SBML)"]
    A2 --> A3["Pra: Dokter V cetak SPK Kontrak & Lampiran 1"]
    A3 --> A4["Pelaksanaan: Mitra kerja (lapangan/entri), TTD SPK basah"]
    A4 --> A5["Pasca: Dokter V cetak BAST per kegiatan, TTD basah"]
    A5 --> A6["Pasca: PJ buat Daftar Penerimaan/Nominatif & PPh 21 di Excel (Manual)"]
    A6 --> A7["BOS: Cek 4 syarat POK -> Input FORM - HONOR & Lampiran Peserta -> Cetak FP"]
    A7 --> A8["Pemberkasan: Cetak semua (16-153 hal.) -> TTD basah -> Scan PDF raksasa"]
    A8 --> A9["Upload PDF ke Google Drive Manual -> Copy Link"]
    A9 --> A10["Sipancong: Input ulang Uraian, No FP, Detail FA, Nominal, Link GDrive"]
    A10 --> A11["PPSPM (6 Checklist) -> Bendahara -> Proses di SAKTI & Bank/CMS"]
```

- **Urutan Artefak Riil:** (1) `FORM - HONOR` + Lampiran Peserta (BOS), (2) `DAFTAR PENERIMAAN / NOMINATIF` (Excel), (3) `KAK` (Word), (4) `SK KPA` + `LAMPIRAN 1 SK KPA` (Word), (5) `SPK` + `Lampiran 1 SPK` (Dokter V — gabungan bulanan Survei vs mandiri Sensus), (6) `BAST` (Dokter V), (7) *(Pasca-bayar)*: `SPBy/SPP/SPM/SP2D` + bukti transfer CMS.
- **Titik Rawan Nyata (Catatan PPSPM):** Salah diktum SK KPA vs Lampiran (*"DIKTUM ketiga di SK di lampiran DIKTUM KEDUA"*), scan PDF 153 halaman tanpa teks (*non-searchable*), dan *triple-entry* daftar mitra (Dokter V → Excel Nominatif → BOS).

---

### 1.2 Kasus 2: Transport Lokal / Translok (`524113` — `FORM - TRANSLOK [Biasa]`)

Mencakup **2A Translok Pegawai**, **2B Translok Mitra**, dan **2C Transport Pelatihan/Briefing** (110+ pengajuan di 2026; contoh riil Translok PML SKP 16 hal., Pembinaan Desa Cantik 71 hal., Susenas September 110 hal. + `spby kw` 5 hal. + `bukti tf/`).

```mermaid
flowchart TD
    B1["Pra: PJ buat Kegiatan & Matriks Translok di Dokter V"] --> B2["Pra: Pegawai pilih tanggal & lokasi (PWA/Desktop) -> ST Terbit"]
    B2 --> B3["Pelaksanaan: Cetak ST & Lampiran Visum -> Turun lapangan + cap/TTD/Nama Responden"]
    B3 --> B4["Pelaksanaan/Pasca: Foto GPS & susun LPD AI di Dokter V -> Cetak F4"]
    B4 --> B5["Pasca: Buat KAK, Analisis Kebutuhan, Kuitansi, Nominatif, & Surat Pernyataan Non-Randis (Manual)"]
    B5 --> B6["BOS: Cek POK -> Set Tipe Form TRANSLOK -> Ubah Sub-Tipe ke Biasa -> Upload Analisis Kebutuhan -> Cetak FP"]
    B6 --> B7["Koordinasi Rekap Absen (DILARANG Blok Presensi di BOS)"]
    B7 --> B8["Scan berkas (16-110 hal.) -> Upload ke GDrive Manual"]
    B8 --> B9["Sipancong: Input ulang data & Link GDrive -> PPSPM -> Bendahara"]
    B9 --> B10["SAKTI UP/TUP: SPBy + Kuitansi SAKTI (5 hal.) -> CMS Bank (bukti tf/) -> DRPP -> GUP"]
```

- **Urutan Artefak Riil:** (1) `KAK` (+ RAB `524113`), (2) `FORM - TRANSLOK [Biasa]` + Lampiran Peserta (BOS), (3) `ANALISIS KEBUTUHAN ANGGARAN` (PDF terpisah wajib upload BOS), (4) `SURAT TUGAS` (Dokter V), (5) `LAMPIRAN ST / VISUM` (TTD, cap, nama, jabatan, **nama responden**), (6) `LPD AI` + `FOTO` (Dokter V), (7) `KUITANSI` & `PERINCIAN/NOMINATIF` (Excel/Word), (8) `SURAT PERNYATAAN TIDAK MENGGUNAKAN KENDARAAN DINAS` (Word manual, No. ST), (9) *(Jika >1 bulan)* `SPTJM Keterlambatan` (Dokter V), (10) *(Pasca-bayar UP)* `SPBy & Kuitansi SAKTI` (5 hal.) + `bukti tf/`.
- **Titik Rawan Nyata:** Nominal Nominatif keliru, Visum lupa mencantumkan Nama Responden, perjalanan bersama membuat LPD terpisah-pisah (PPSPM: *"1 laporan saja ditandatangani beberapa orang"*), lupa mengganti default BOS `[Lebih 8 Jam]` ke `[Biasa]`, dan *disconnect* antara `diajukan_pencairan_at` Matriks dengan Sipancong.

---

### 1.3 Kasus 3: Perjalanan Dinas / Jalan (`JLN` — Supervisi `524113` >8 Jam & Luar Kota `524111`)

- **3A Supervisi Dalam Kota >8 Jam (`524113`):** Contoh riil Supervisi Sakernas (19 hal.) & SPDT NTP (44 hal.), komponen UH Rp150rb + Transport Rp150rb = Rp300rb/OP.
- **3B Perjalanan Dinas Luar Kota (`524111`):** Contoh riil Konsultasi KPKNL (17 hal.), komponen UH Lumpsum + Transport at-cost (tiket/BBM Pertamax 1:10) + Penginapan at-cost atau **30% Lumpsum** (PMK 119/2023 Ps. 8(5)).

```mermaid
flowchart TD
    C1["Pra: Konfirmasi Bendahara (TRANSLOK vs JLN) -> Buat ST & SPD 2 Lembar di Dokter V"] --> C2["Pra: Buat KAK & Analisis Kebutuhan Anggaran (Manual)"]
    C2 --> C3["BOS: Buat FORM - JLN / TRANSLOK >8 Jam + Upload Analisis Kebutuhan -> Cetak FP"]
    C3 --> C4["Pelaksanaan: Bawa ST + SPD Lembar 2 (Visum Berangkat/Tiba/Kembali) + Foto GPS + Simpan Struk/Tiket"]
    C4 --> C5["Pasca: Susun LPD AI di Dokter V -> Cetak F4"]
    C5 --> C6["Pasca: Buat Kuitansi, Perincian Biaya, DPR (3A) / Tiket-Hotel (3B), & Non-Randis (No. SPD)"]
    C6 --> C7["BOS Wajib: Keuangan -> Realisasi Permintaan -> Pilih Moda Transportasi -> Klik Blok Presensi"]
    C7 --> C8["Scan berkas (17-44 hal.) -> Upload GDrive Manual -> Input Sipancong -> PPSPM -> Bendahara"]
    C8 --> C9["SAKTI LS: SPP/SPM (231/237) + 16 Segmen -> KPPN SP2D -> Transfer ke Rekening Penerima"]
```

- **Urutan Artefak Riil:** (1) `FORM - JLN` / `TRANSLOK [>8 Jam]`, (2) `ANALISIS KEBUTUHAN`, (3) `KAK`, (4) `KUITANSI` & `PERINCIAN BIAYA`, (5) `DPR` *(3A)* atau `TIKET TRAVEL / STRUK BBM / BILL HOTEL` *(3B)*, (6) `LPD AI` + `FOTO`, (7) `SURAT PERNYATAAN NON-RANDIS` (No. SPD), (8) `ST`, (9) `SPD` Lembar 1 & 2 (Visum), (10) *(Jika >1 bln)* `SPTJM`, (11) *(Pasca-bayar LS)* 6 berkas SAKTI (`SPP`, `SPP16SEG`, `SPM`, `SPM16SEG`, `Monitoring SPP/SPM/SP2D`, `Monitoring SP2D-BANK`).

---

### 1.4 Kasus 4 s.d. 12: Kasus Pembayaran Lainnya yang Nyata Berjalan

| Kasus | Alur Existing (*AS-IS*) Ringkas | Artefak Wajib & Catatan Audit Riil |
|---|---|---|
| **4. Honor Pengajar (INNAS/INDA) & Narasumber (`521213` / `522151`)** | Pengajar ditugaskan via ST/SK → mengajar & menyusun Laporan INDA → buat Nominatif + hitung PPh 21 → BOS `FORM - HONOR` / `JASA PROFESI` → Sipancong → **LS Bendahara (`231`) + SSP** → SP2D → CMS ke rekening pengajar. | ST/SK Mengajar, **Laporan INDA** (bahan ajar, jadwal, presensi harian mengajar, notulensi/Q&A, foto), Nominatif, **SSP Pajak**, 6 berkas SAKTI (`231`) + `Transfer-Receipts`. Jika narsum beda eselon dari rencana POK, rate ikut jabatan hadir (Perka 1/2026). |
| **5. Honor Tim / Pengelola Anggaran, BMN, SAI, Pokja (`521115` / `521213`)** | Awal tahun KPA terbitkan SK KPA Tahunan → tiap bulan operator buat Nominatif bulanan + PPh 21 → BOS `FORM - HONOR` → Sipancong → LS (`231`/`237` Supplier Tipe 3 Pegawai). | **SK KPA Tahunan** (wajib dilampirkan ulang setiap bulan), KAK Tahunan, Daftar Nominatif Bulanan + PPh 21, FP BOS. |
| **6. Penggantian Biaya Responden (Ubinan) & Paket Data (`521219` / `521211`)** | Petugas serahkan kompensasi/uang penggantian ke responden petani (atau terima paket data) → tanda tangan daftar penerima/tanda terima → Kuitansi → BOS `FORM - BAHAN`/`NON-OPR` → Sipancong → **UP (`SPBy`)** → CMS/Tunai. | Dasar: Perka 115/2024 Ps. 1(19) & 10(j). ST/SK Petugas, Tanda Terima / Nominatif Responden (atau Petugas untuk paket data), Kuitansi, FP BOS, `SPBy`. |
| **7. Paket Meeting / Pelatihan Hotel (`524114`)** | PJK + PPBJ siapkan spesifikasi/E-Purchasing/SPK (>50jt) & catat di **SiManDaRu** → BOS `FORM - PELATIHAN`/`FULLBOARD`/`FULLDAY` → pelaksanaan di hotel → tagihan hotel via **LS (`111`/`231` → Rek. Hotel)** & uang saku/transport peserta via **LS (`231`/`237` → CMS/Rek.)**. | KAK, Surat Pesanan / SPK / Kontrak Hotel + BAST, Invoice & Faktur Hotel, Undangan, Daftar Hadir, ST Bersama Peserta, Nominatif Uang Saku/Transport, 6 berkas SAKTI (`111`/`231`) + `Transfer-Receipts`. |
| **8. Persediaan ATK, Computer Supplies, Perlengkapan & Percetakan (`521811` / `521211`)** | PJK/PPBJ belanja ke rekanan (`≤10jt` Nota, `≤50jt` Kuitansi, `>50jt` SPK, E-Purchasing **Surat Pesanan**) → BOS `FORM - PERSEDIAAN`/`BAHAN` → Sipancong → **UP (`SPBy` + NTPN Pajak)** (atau LS utk cetak besar) → **Pendetailan Modul Persediaan SAKTI**. | Nota/Faktur/Kuitansi Rekanan, **Surat Pesanan ke Rekanan** *(catatan PPSPM: wajib ada untuk cetak/rekanan)*, KAK, Bukti Pajak (PPN/PPh 22/23 + SSP/NTPN), `SPBy`. |
| **9. Konsumsi Rapat & Pelatihan Non-Hotel (`521211`)** | SM/PJ pesan ruang rapat di BOS (jika berlaku) & pesan katering → rapat berjalan → kumpulkan bukti rapat + nota katering + KTP/NPWP → potong **PPh 23 (2%)** → BOS `FORM - BAHAN` → Sipancong → **UP (`SPBy` → CMS → Setor PPh 23/NTPN → GUP)**. | Merujuk SE Sestama 2019 & catatan PPSPM: **Surat Undangan**, **Daftar Hadir Asli**, **Notulensi**, **Foto Konsumsi**, Nota/Kuitansi Katering + KTP/NPWP Penyedia. |
| **10. Pemeliharaan (`523xxx`) & Langganan Daya/Jasa/Outsourcing (`522xxx`)** | **BBM:** isi di SPBU, buat rekap bulanan. **Servis/Laptop/AC:** servis di bengkel/toko, potong pajak. **Listrik/Air/Internet:** bayar token/tagihan bulanan. **Outsourcing/Building:** kontrak tahunan + BAST bulanan (`LS 111`). | BBM: **Rekap Pembelian BBM + Struk SPBU** *(catatan PPSPM)*. Servis: **Kuitansi + KTP/NPWP Rekanan + Potong PPh 23/21**. Listrik/Internet: Billing/Token + Bukti Bayar. Outsourcing: Kontrak + BAST bulanan. |
| **11. Belanja Modal BMN (`53xxxx`) & Ekstrakomptabel (`521111`)** | Pengadaan TIK/meubel via E-Purchasing/SPK → pemeriksaan barang (**BAPP** & **BAST**) → **LS Pihak Ketiga (`111`/`231`)** → SP2D ke penyedia → **Pendetailan Modul Aset Tetap SAKTI** (catat NUP/BMN). | Surat Pesanan/SPK, BAPP, BAST, Faktur Pajak + SSP, `SPP/SPM 111/231` + SP2D. |
| **12. Belanja Pegawai (`51xxxx`: Gaji, Tukin, Uang Makan, Lembur)** | Presensi & `CKP` (`WFOL` untuk lembur + **SPKL**) direkap di BOS & **Gaji Web/GPP** → Impor ADK GPP ke Modul Komitmen SAKTI → Modul Pembayaran (`211` Gaji Induk, `221` Makan/Lembur, `222` Kekurangan, `223` Susulan, Tukin) → SP2D langsung ke rekening pegawai. | Daftar Gaji/Tukin/Makan/Lembur dari Gaji Web, SPKL (untuk lembur), ADK GPP, `SPP/SPM 211/221/222/223`, SP2D. |

---

### 1.5 Sintesis Bottleneck *AS-IS* (6 Akar Masalah Utama)

1. **Hulu Dokter V ↔ Hilir Sipancong Terputus:** `sp_pengajuan` belum terhubung ke `kegiatans`, `penugasans`, `alokasi_honors`, maupun `diajukan_pencairan_at`.
2. **Dokter V ↔ BOS ↔ SAKTI Terputus:** Data peserta, nominal, dan rekening diketik ulang berkali-kali (Dokter V → Excel → BOS → Sipancong → SAKTI).
3. **Artefak Kunci Masih Manual:** KAK, Analisis Kebutuhan, SK KPA + Lampiran, Nominatif, Kuitansi, Perincian Biaya, DPR, Surat Pesanan, Rekap BBM, dan Surat Pernyataan Non-Randis semuanya diketik di Word/Excel terpisah.
4. **Ketergantungan pada Memori Senior:** Pegawai baru kebingungan menentukan `TRANSLOK` vs `JLN`, `Blok Presensi`, aturan PBJ Surat Pesanan, dan pendetailan Persediaan/BMN di SAKTI.
5. **Siklus Cetak → TTD Basah → Scan Raksasa (s.d. 153 hal.) → GDrive Manual:** Menghabiskan waktu, menghasilkan PDF gambar berat, dan memicu revisi berulang.
6. **`ai.dvlpid.my.id` Baru Dipakai ~10%:** Hanya memoles teks LPD, belum dipakai untuk *drafting* KAK/Analisis Kebutuhan, parsing PDF FP/SP2D, maupun *Vision Audit* kelengkapan Visum/SPJ.

---

## 5. Bagian 2 — Alur End-to-End Aplikasi SAKTI Kemenkeu → SPAN KPPN → Bank / CMS → Rekening Penerima

### 2.1 Konsep "Ban Berjalan" Antar-Modul SAKTI & Prasyarat Komitmen

Sesuai **PMK No. 210/PMK.05/2022 jo. PMK No. 62/2023 & PMK No. 107/2024**, Aplikasi **SAKTI** bekerja secara berantai (*ban berjalan*). Setiap tagihan melewati gerbang **Modul Komitmen** sebelum dapat dibayar:

1. **Perekaman Supplier (RUH Supplier):**
   - **Tipe 1 (Satker/Internal):** Rekening Bendahara Pengeluaran (untuk UP/TUP/GUP dan LS Bendahara).
   - **Tipe 2 (Pihak Ketiga/Rekanan):** Penyedia barang/jasa/hotel/percetakan.
   - **Tipe 3 (Pegawai):** PNS, PPPK, PPNPN (bersumber dari Gaji Web/GPP).
   - **Tipe 6 (Lainnya/Banyak Penerima):** Mitra statistik/responden/banyak penerima melalui lampiran CSV.
2. **Perekaman Kontrak (Khusus `SPP 111` Kontraktual):** Menghasilkan Nomor Register Kontrak (**NRK**) dari SPAN.
3. **Perekaman BAST / Penerimaan Barang & Jasa:** Pemicu sah timbulnya hak tagih (batas pengajuan tagihan maksimal **5 hari kerja** setelah BAST ditandatangani).
4. **Cabang Wajib Aset & Persediaan (Tidak Boleh Terlewat!):**
   - **Akun `521811` (Persediaan):** Setelah BAST, operator **wajib melakukan pendetailan di Modul Persediaan → Pembelian** agar tidak tersangkut di akun *Persediaan yang Belum Diregister (`117911`)*.
   - **Akun `53xxxx` (Belanja Modal):** Setelah BAST, operator **wajib melakukan pendetailan di Modul Aset Tetap → Pencatatan Perolehan → Pembelian** untuk registrasi BMN/NUP.

---

### 2.2 Diagram 3 Jalur Pencairan SAKTI hingga Uang Masuk Rekening Penerima

```mermaid
flowchart TD
    S0["Hulu: Berkas Sipancong Disetujui PPSPM & Bendahara"] --> S1["SAKTI Modul Komitmen: Cek Supplier (Tipe 1/2/3/6) + Kontrak (jika 111) + BAST / ADK GPP"]
    S1 --> S_OPT{"Cabang Akun 521811 / 53xxxx?"}
    S_OPT -- "Ya" --> S_INV["Wajib Pendetailan di Modul Persediaan (521811) / Modul Aset Tetap (53xxxx)"]
    S_OPT -- "Tidak" --> S_JALUR{"Pilih Jalur Pencairan"}
    S_INV --> S_JALUR

    S_JALUR -- "Jalur 1: UP / TUP" --> U1["Modul Bendahara: PPK terbitkan SPBy -> Catat SPBy, Kuitansi & Pungutan Pajak"]
    U1 --> U2["CMS Bank (BRI/Mandiri): Transfer Non-Tunai (IFT/Kliring/BI-FAST) ke Penerima"]
    U2 --> U3["UANG MASUK REKENING PENERIMA SAH (Terbit Transfer-Receipts)"]
    U3 --> U4["Setor Pajak MPN -> Rekam NTPN di SAKTI -> Susun DRPP -> SPP/SPM GUP (OTP PPK & PPSPM) -> SP2D GUP Pulihkan Kas UP"]

    S_JALUR -- "Jalur 2: LS Bendahara (231)" --> L1["Modul Pembayaran: RUH SPP 231 (Supplier Tipe 1) + SSP Pajak -> OTP PPK -> SPM 231 + OTP PPSPM -> SPAN KPPN"]
    L1 --> L2["KPPN terbitkan SP2D -> Dana RKUN masuk Rekening Bendahara"]
    L2 --> L3["CMS Bank: Bendahara salurkan ke masing-masing penerima -> UANG MASUK REKENING PENERIMA SAH"]

    S_JALUR -- "Jalur 3: LS Langsung (237 / 111 / 211-223)" --> D1["Modul Pembayaran: RUH SPP 237 (+ Upload CSV Rekening) / SPP 111 / SPP 211-223 (GPP)"]
    D1 --> D2["COA 16 Segmen (SPP16SEG/SPM16SEG) -> Validasi & OTP PPK -> Validasi & OTP PPSPM -> Kirim ADK ke SPAN KPPN"]
    D2 --> D3{"KPPN Uji & Terbitkan SP2D"}
    D3 -- "Sukses (Name-to-Account)" --> D4["Bank Operasional transfer langsung dari RKUN -> UANG MASUK REKENING PENERIMA SAH"]
    D3 -- "Retur SP2D (Rekening Salah/Pasif)" --> R1["Dana balik ke Kas Negara -> KPPN kirim Surat Retur -> Perbaiki Supplier di Komitmen + SPTJM -> Terbit SP2D-R -> Transfer Ulang"]
```

---

### 2.3 Rincian 3 Jalur SAKTI, Kode SPP/Supplier, & COA 16 Segmen

1. **Jalur 1 — Mekanisme UP / TUP → CMS → GUP** *(Dominan untuk Translok, Konsumsi, ATK, BBM/Servis, Paket Data, Penggantian Responden)*:
   - PPK menerbitkan **SPBy** → Operator Bendahara merekam SPBy, Kuitansi, dan pungutan pajak di **Modul Bendahara** (mencetak 5 hal.: SPBy, Memo Perintah Bayar, Lampiran `[PEM005]`, Kuitansi, Lampiran `[BEN001]`).
   - Bendahara mengeksekusi transfer melalui **CMS Bank** (`IFT`/`Kliring`/`BI-FAST`) → **uang langsung masuk ke rekening penerima sah** (terbit `Transfer-Receipts`).
   - Jika ada pajak, dibuat *billing* MPN → dibayar → kode **NTPN** direkam kembali ke Modul Bendahara SAKTI.
   - Kuitansi direkap menjadi **DRPP** → ditarik ke Modul Pembayaran sebagai **SPP GUP** → OTP PPK → **SPM GUP** + OTP PPSPM → ADK ke SPAN KPPN → terbit **SP2D GUP** untuk memulihkan kas Bendahara.
2. **Jalur 2 — Mekanisme LS Bendahara (`SPP 231` Supplier Tipe 1)** *(Sering dipakai untuk Honor Pengajar/INDA, sebagian Honor/Supervisi)*:
   - Operator Pembayaran merekam **SPP 231** (Supplier Tipe 1 Bendahara) + potongan pajak (**SSP**) + rincian **COA 16 Segmen** (`SPP16SEG`) → OTP PPK → cetak **SPM 231** & `SPM16SEG` → OTP PPSPM → kirim ADK ke SPAN KPPN → KPPN terbitkan **SP2D** (`Monitoring SPP, SPM, dan SP2D` & `Monitoring SP2D - BANK`) → dana masuk ke rekening Bendahara → Bendahara menyalurkan via CMS Bank ke penerima akhir.
3. **Jalur 3 — Mekanisme LS Langsung ke Penerima (`SPP 237` Banyak Penerima, `111` Kontraktual, `211–223` Belanja Pegawai)**:
   - **`SPP 237` (LS Banyak Penerima):** Operator menyiapkan **file CSV lampiran rekening** (Nama, No. Rekening, Bank, NPWP, Nominal Netto) dengan *Supplier Header* yang cocok → unggah CSV di RUH SPP `237` → OTP PPK → OTP PPSPM → SP2D KPPN → **Bank Operasional mentransfer langsung dari RKUN ke seluruh rekening penerima** (*name-to-account*).
   - **`SPP 111` (LS Kontraktual):** Merujuk NRK Kontrak & BAST (`Supplier Tipe 2` Rekanan/Hotel/Percetakan) → SP2D langsung ke rekening penyedia.
   - **`SPP 211/221/222/223` (Belanja Pegawai):** Mengimpor ADK dari **Gaji Web/GPP** ke Modul Komitmen (`Supplier Tipe 3` Pegawai) → SPP/SPM → SP2D langsung ke rekening pegawai.
   - **Kode OTP SAKTI:** Dikirim berjenjang melalui SMS/WhatsApp (percobaan 1–3) atau Email terdaftar saat PPK menyetujui SPP dan PPSPM menyetujui SPM.

---

### 2.4 Penanganan Pengecualian: Alur Retur SP2D → SP2D-R

Jika transfer SP2D gagal masuk ke rekening penerima (salah nomor rekening, nama tidak sesuai buku tabungan, atau rekening pasif/tutup):
1. Dana dikembalikan oleh Bank Operasional ke Kas Negara dan KPPN mengirim **Surat Pemberitahuan Retur SP2D** ke Satker.
2. Operator Komitmen memperbaiki data rekening pada **RUH Supplier** di Modul Komitmen SAKTI dan mengunggah ADK perbaikan.
3. Satker mengirim **Surat Ralat/Perbaikan Rekening**, **Daftar Ralat**, **SPTJM bermeterai**, dan **fotokopi buku tabungan/rekening koran aktif** ke KPPN.
4. KPPN menerbitkan **SP2D-R (Retur)** dan dana ditransfer ulang ke rekening penerima sah *(wajib memperhatikan cut-off akhir tahun anggaran)*.

---

## 6. Bagian 3 — Alur Usulan (*TO-BE* Minimal-Klik & Pegawai-Baru-Proof) per Kasus

Prinsip desain *TO-BE*: **Single Entry at Source + Anti-Redundansi (*Sweet Spot* 5–6 Fitur Inti, berbasis bukti DB 2025–2026)** — pegawai cukup memilih **1 dari 12 Jenis Belanja** (tanpa tabel POK di Dokter V). Data mengalir ringkas dari **Dokter V (Aturan 12 Jenis Belanja / Matriks / Honor) → BOS (Cek Saldo & Cetak FP) → Sipancong (Drop-PDF FP BOS, 1 Link Google Drive, 1 Gerbang PPSPM) → SAKTI (menggunakan Daftar Nominatif bersih, tanpa duplikasi rekening) → Klik Cair Massal Bendahara (`CMS`/`LS`/`Tunai`) yang sudah terbukti 99–100% jalan**.

> [!IMPORTANT] **Keputusan Arsitektur Terkunci (*Anti-Redundansi* — Opsi B + 9 Pemangkasan)**
> Agar tidak menimbun *integration debt* dan *input debt*, item berikut **sengaja dipangkas/dibatasi** dari ruang lingkup *TO-BE*:
>
> | Kode | Keputusan Terkunci | Alasan & Alternatif Ringkas |
> |---|---|---|
> | **Opsi B** | **Zero POK Table** di Dokter V | Menghindari *split-brain* saat revisi POK; cukup ~12–15 baris aturan jenis belanja + Drop-PDF FP BOS. |
> | **K1** | **Tanpa rekening/NPWP, tanpa `CSV SPP 237`, tanpa `Batch CMS`** | Rekening tetap hanya di SAKTI Supplier (`Tipe 3/6`) & CMS Bank sampai ada kebutuhan eksplisit; Dokter V cukup ekspor **Daftar Nominatif bersih** (`Nama`, `NIP/ID Sobat`, `Bruto`, `PPh 21`, `Netto`). |
> | **K2** | **1 Arsip SPJ = Link Google Drive** | Sesuai permintaan Bendahara (hindari *dual-storage*). `s3-core` **khusus** foto lapangan PWA (Phase 012); opsional auto-create folder GDrive via API di masa depan. |
> | **K3** | **Pangkas generator volume rendah** (`Surat Pesanan`, `Laporan INDA`, `Notulensi Rapat`) | `Surat Pesanan` sudah terbit dari Katalog Elektronik/INAPROC; `Laporan INDA` ~15×/thn (format Pusdiklat); `Notulensi Rapat` di luar *core scope* → cukup slot upload PDF di folder GDrive. |
> | **K4** | **Deduplikasi `KAK` vs `Analisis Kebutuhan` & batasi `SK KPA`** | **1× KAK Induk per `Kegiatan`** (AI, dipakai ulang lintas pengajuan); `Analisis Kebutuhan` 1 hal. ringkas per FP BOS (atau gabung KAK jika disetujui Bendahara/PPSPM); generator **`SK KPA + Lampiran 1`** **khusus** Honor Mitra massal dinamis (SK rutin/tahunan cukup upload PDF 1×/thn). |
> | **K5** | **Vision Verifier = *soft warning* saja; hapus OCR Struk SPBU** | Kondisi foto Visum lapangan (cahaya/sudut/blur) tidak boleh memblokir *submit*; `Rekap BBM` tetap tabel manual/upload PDF. |
> | **K6** | **Geotagging 4 titik (PMK 119/2023) khusus `JLN` / `524111`** | Untuk `TRANSLOK [Biasa]` (`524113`), cukup **1 foto lapangan ber-GPS** (+ foto Visum). |
> | **K7** | **Tanpa modul/integrasi khusus `BMN (53xxxx)`, `Gaji/Lembur (51xxxx)`, & `Outsourcing (522191)`** | Cukup checklist/banner pengingat di Sipancong (`521811` Persediaan, `53xxxx` Aset Tetap SAKTI). |
> | **K8** | **Drop-PDF AI dibatasi hanya 1 PDF (`FP BOS`) — hapus parser bukti cair (`SPBy`/`SP2D-BANK`)** | Audit DB 2025–2026 (1.251 baris): `No. FP` & `Detail FA` dipakai **100%**, sedangkan `jenis_dokumen_id` & `nomor_dokumen` (`SPM`/`SPBY`) **`0/676` (mati 1,5 tahun sejak 23 Jun 2025)**. **Klik Cair Massal Bendahara** sudah **99–100% hidup** (Mei–Okt 2026). File `SPBy`/`SP2D-BANK`/`Transfer-Receipts` cukup disimpan di folder GDrive. |
> | **K9** | **Pangkas *dead fields* & *role* redundan di Sipancong (berbasis audit DB 2025–2026)** | Hapus/opsionalkan `jenis_dokumen_id` & `nomor_dokumen` (`0%` 2026), **`nominal_dibayarkan`/`nominal_dikembalikan`** (`0` selisih di 654 baris cair 2025–2026 — otomatis `= nominal_pengajuan`), `tanggapan_pengaju_ke_ppk`/`bendahara` (`0`–`1` baris), & **`Spatie MediaLibrary`** (`0` file). Pangkas 7 opsi `status_pembayaran_id` → **3 opsi nyata** (`Sudah CMS`, `Sudah LS`, `Sudah Tunai`; kode `3/4/5/6` = `0` di 2026). Pertahankan **1 gerbang substantif (PPSPM)** + **tombol Cair Massal Bendahara** (98,9% klik massal; validasi `tanggal_pembayaran <= hari ini` + opsional default `kirim_wa = true`). |

### 3.1 Kasus 1 (*To-Be*): Honor Mitra (`521213`) s.d. Daftar Nominatif Bersih & Cair Massal

```mermaid
flowchart TD
    TA1["Pra: Pilih Jenis Belanja Honor Mitra (521213) -> Guardrail kunci aturan (Lapangan vs Pengolahan)"] --> TA2["Pra: 1x KAK Induk per Kegiatan (AI) + SK KPA & Lampiran (khusus Honor Mitra massal dinamis)"]
    TA2 --> TA3["Pra/Pasca: Input Alokasi (Cek SBML) -> Auto SPK & BAST -> Export Daftar Nominatif Bersih (Bruto/PPh 21/Netto)"]
    TA3 --> TA4["BOS: Cek saldo POK & pakai Paket Siap-BOS -> Cetak PDF FP -> Drop PDF FP BOS ke Dokter V"]
    TA4 --> TA5["Dokter V: AI ekstrak No. FP (multi-FP)/Detail FA/Uraian/Nominal + Tautan 1 Link GDrive + AI Audit 6/6 -> Auto-Sipancong"]
    TA5 --> TA6["PPSPM (1 Gerbang Substantif): 1-Klik Setujui -> Berkas diserahkan ke Bendahara/SAKTI"]
    TA6 --> TA7["SAKTI/KPPN: Proses bayar (rekening di Supplier Tipe 6 / CMS) -> Arsip SPBy/SP2D di GDrive -> Bendahara Klik Cair Massal (CMS/LS) + Auto-WA"]
```

- **Reduksi Klik:** Operator Dokter V **3 klik** (pilih Jenis Belanja → Generate Paket Honor & Nominatif bersih → Drop PDF FP); Operator BOS **2 klik**; **1 link Google Drive** sebagai arsip tunggal; Bendahara tetap memakai **Klik Cair Massal** (`Sudah CMS` / `Sudah LS` + tanggal tervalidasi, yang otomatis menutup status di Sipancong & hulu serta mengirim WA bila aktif). *(Tidak perlu meng-drop ratusan PDF bukti cair ke Sipancong.)*

---

### 3.2 Kasus 2 (*To-Be*): Translok (`524113`) s.d. Daftar Nominatif Bersih & Cair Massal

```mermaid
flowchart TD
    TB1["Pra: Pilih Jenis Belanja Translok Biasa (524113) -> Guardrail kunci FORM-TRANSLOK Biasa & DILARANG Blok Presensi"] --> TB2["Pra: Pegawai pilih tanggal di PWA/Desktop -> ST & Visum terbit"]
    TB2 --> TB3["Lapangan: 1 Foto GPS + Foto Visum di PWA (ke s3-core) -> Vision AI beri soft-warning bila kurang jelas"]
    TB3 --> TB4["Pasca: AI auto-draft LPD (1 LPD Kolektif jika ST Bersama) + 1-Klik Ajukan Pencairan"]
    TB4 --> TB5["Pasca: Gunakan 1x KAK Induk + Analisis Kebutuhan ringkas 1 hal. + Kuitansi, Nominatif bersih, Non-Randis, SPTJM"]
    TB5 --> TB6["BOS: Cek saldo POK & salin Paket Siap-BOS -> Upload Analisis Kebutuhan -> Cetak FP -> Drop PDF FP BOS"]
    TB6 --> TB7["Dokter V: AI ekstrak No. FP/Detail FA/Uraian/Nominal + 1 Link GDrive + AI Audit 6/6 -> Auto-Sipancong -> PPSPM (1 Gerbang)"]
    TB7 --> TB8["Bendahara/SAKTI: Bayar UP/SPBy & CMS -> Arsip SPBy/bukti tf di GDrive -> Klik Cair Massal (CMS/Tunai) -> Status ST & Matriks otomatis Dicairkan"]
```

- **Reduksi Klik:** Pegawai cukup **3 klik** di PWA (1 foto GPS + Visum + draf LPD, *tanpa* 4-titik geo dan *tanpa* blokir keras Vision AI); PJ **2 klik** (Generate Paket SPJ + Drop PDF FP); PPSPM **1 klik**; Bendahara memakai **Klik Cair Massal** (`Sudah CMS`/`Sudah Tunai` + tanggal) sehingga status Matriks Translok, ST, dan Sipancong serentak menjadi `Dicairkan`. *(Foto lapangan PWA tetap disimpan di `s3-core` Phase 012, sedangkan bundel SPJ tetap di **1 link Google Drive**.)*

---

### 3.3 Kasus 3 (*To-Be*): Perjalanan Dinas / Jalan (`JLN`) s.d. Daftar Nominatif Bersih & Cair Massal

```mermaid
flowchart TD
    TC1["Pra: Wizard Jenis Belanja bedakan C1 Supervisi (524113 >8 Jam) vs C2 Luar Kota (524111) -> Kunci Blok Presensi WAJIB"] --> TC2["Pra: Terbit ST + SPD 2 Lembar + 1x KAK Induk & Analisis Kebutuhan ringkas (AI)"]
    TC2 --> TC3["BOS: Buat FORM-JLN / TRANSLOK >8 Jam + Upload Analisis Kebutuhan -> Cetak FP"]
    TC3 --> TC4["Lapangan: PWA rekam Geotagging 4 Titik (khusus JLN/524111, PMK 119/2023) + Foto Visum SPD (soft-warning AI)"]
    TC4 --> TC5["Pasca: Bukti Tiket/Hotel/BBM diunggah ke GDrive (C2) atau auto-DPR (C1) + LPD AI"]
    TC5 --> TC6["Pasca: 1-Klik Generate Kuitansi, Perincian Biaya (UH + Transport/BBM 1:10 + 30% Hotel), DPR, Non-Randis (No. SPD)"]
    TC6 --> TC7["BOS Guardrail: Checklist Pilih Moda Transportasi -> Blok Presensi -> Drop PDF FP BOS -> 1 Link GDrive"]
    TC7 --> TC8["Sipancong: AI Audit 6/6 -> PPSPM (1 Gerbang) -> SAKTI/KPPN (LS) -> Arsip SP2D di GDrive -> Klik Cair Massal (Sudah LS) -> Status ST otomatis Dicairkan"]
```

---

### 3.4 Rancangan *TO-BE* untuk Kasus 4 s.d. 12

| Kasus | Fitur *TO-BE* di Dokter V + `ai.dvlpid.my.id` + Google Drive | Integrasi / Batas Scope ke BOS & SAKTI |
|---|---|---|
| **4. Pengajar (INNAS/INDA) & Narasumber** | **Drop generator Laporan INDA** (~15×/thn, format Pusdiklat) → cukup slot upload PDF di **folder Google Drive** (+ tautan template opsional). Tetap pakai Nominatif bersih PPh 21 & 1× KAK Induk. | Checklist **SSP Pajak** sebelum masuk PPSPM; rekening tetap di SAKTI. |
| **5. Honor Tim / Pengelola Anggaran & Pokja** | **SK KPA Tahunan** diunggah **1×/tahun sebagai PDF referensi** (tidak digenerate dinamis); generator **Daftar Nominatif bersih** bulanan cukup 1 klik *Clone Bulan Lalu*. | Tanpa rekening & tanpa ekspor `CSV SPP 237` (dikelola langsung di SAKTI `Supplier Tipe 3`). |
| **6. Penggantian Responden & Paket Data** | Generator **Daftar Penerima / Tanda Terima Responden** & **Nominatif Paket Data** + Kuitansi F4 dari daftar sampel/petugas kegiatan. | Tanpa ekspor `Batch CMS`; pencairan lewat UP/`SPBy` SAKTI, arsip GDrive, & **Klik Cair Massal** (`Sudah CMS`/`Sudah Tunai`). |
| **7. Paket Meeting / Pelatihan Hotel (`524114`)** | 1 kegiatan Pelatihan Hotel menghasilkan **ST Bersama Peserta**, **Daftar Hadir**, **Nominatif bersih Uang Saku/Transport**, & **1× KAK Induk**. `Surat Pesanan`/SPK dari INAPROC cukup diunggah ke GDrive. | Pemisahan 2 pengajuan Sipancong: **Tagihan Hotel (`SPP 111`)** vs **Hak Peserta (`231`/`237`)**. |
| **8. Persediaan ATK/CS & Percetakan (`521811`/`521211`)** | **Drop generator `Surat Pesanan`** (sudah terbit dari Katalog Elektronik/INAPROC → slot upload PDF di GDrive). Tetap ada **PBJ Guardrail** nilai (`≤10jt` Nota, `≤50jt` Kuitansi, `>50jt` SPK). | Banner pengingat keras di Sipancong: **"Akun `521811`: WAJIB Pendetailan Modul Persediaan SAKTI setelah BAST!"** |
| **9. Konsumsi Rapat (`521211`)** | **Drop generator `Notulensi Rapat`** (di luar *core scope* → slot upload PDF di GDrive). Pertahankan checklist **Undangan**, **Daftar Hadir Asli**, **Foto Konsumsi**, KTP/NPWP katering, & auto-hitung PPh 23 (2%). | Paket `SPBy` + pengingat rekam **NTPN PPh 23** di Modul Bendahara SAKTI. |
| **10. Pemeliharaan, BBM & Langganan (`523xxx`/`522xxx`)** | **Drop OCR Struk SPBU** → `Rekap BBM` tetap tabel manual/upload PDF di GDrive. **Tanpa modul khusus `Outsourcing 522191`** (cukup checklist Kontrak + BAST bulanan). | Checklist PPh 23/21 & NTPN untuk servis; pembayaran tetap di SAKTI/CMS. |
| **11. Belanja Modal BMN (`53xxxx`)** | **Tanpa modul/integrasi khusus** — hanya checklist berkas (Surat Pesanan/SPK, BAPP, BAST, Faktur Pajak) di folder Google Drive. | Banner pengingat keras: **"Akun `53xxxx`: WAJIB Pendetailan Modul Aset Tetap SAKTI (Registrasi BMN/NUP)!"** |
| **12. Belanja Pegawai (`51xxxx`)** | **Tanpa modul/integrasi khusus** di Dokter V (proses tetap di Gaji Web/GPP, BOS, & SAKTI). | Cukup checklist/referensi pencatatan di Sipancong bila diperlukan. |

---

## 7. Bagian 4 — Matriks Artefak Terpadu (*AS-IS vs TO-BE*) & Peran `ai.dvlpid.my.id`

### 4.1 Inventarisasi 22 Artefak Lintas 12 Kasus + SAKTI

| No | Nama Artefak | Kasus Terkait | Status *AS-IS* | Target *TO-BE* |
|---|---|---|---|---|
| 1 | **Surat Tugas (ST)** (+ Lampiran) | 2, 3, 4, 6, 7 | ✅ Sudah di Dokter V | Tetap di Dokter V → sinkron Paket BOS & 1 Link GDrive |
| 2 | **Lembar Visum Translok** | 2 | ✅ Sudah di Dokter V | Tambah **Nama Responden** + ***soft warning*** foto Vision AI *(bukan blokir)* |
| 3 | **SPD 2 Lembar (Depan & Visum)** | 3 | ✅ Sudah di Dokter V | Tetap di Dokter V + ***soft warning*** foto Visum Vision AI |
| 4 | **Laporan Perjadin (LPD AI) + Foto GPS** | 2, 3 | ✅ Sudah di Dokter V | Auto-mode **1 LPD Kolektif** untuk ST Bersama; foto disimpan di `s3-core` (Phase 012) |
| 5 | **SPTJM Keterlambatan (>1 bulan)** | 2, 3 | ✅ Sudah di Dokter V | Dihasilkan otomatis jika >1 bulan (diunggah ke folder GDrive) |
| 6 | **SPK Kontrak Mitra + Lampiran 1** | 1 | ✅ Sudah di Dokter V | Tetap di Dokter V |
| 7 | **BAST Mitra** | 1 | ✅ Sudah di Dokter V | Tetap di Dokter V |
| 8 | **Kerangka Acuan Kerja (KAK Induk)** | 1–11 | ❌ Manual di Word | **1× KAK Induk per `Kegiatan`** (AI-drafted sekali, dipakai ulang lintas pengajuan) |
| 9 | **Analisis Kebutuhan Anggaran** | 2, 3 | ❌ Manual di Word | **Ringkas 1 hal. per FP BOS** (atau digabung dgn KAK bila disetujui Bendahara/PPSPM) |
| 10 | **SK KPA + Lampiran 1 Petugas** | 1, 5 | ❌ Manual di Word | **Generator khusus Honor Mitra massal dinamis** (SK rutin/tahunan cukup upload PDF 1×/thn) |
| 11 | **Daftar Penerimaan / Nominatif + PPh 21** | 1, 2, 4, 5, 6, 7 | ❌ Manual di Excel | **Generator Daftar Nominatif bersih** (`Nama`, `NIP/ID Sobat`, `Bruto`, `PPh 21`, `Netto` — *tanpa rekening/NPWP*) |
| 12 | **Kuitansi & Perincian Biaya Perjadin** | 2, 3, 6, 8–10 | ❌ Manual di Word/Excel | **Generator Baru** (auto UH, BBM 1:10, 30% Hotel) |
| 13 | **Daftar Pengeluaran Riil (DPR)** | 3A | ❌ Manual di Word/Excel | **Generator Baru** (PDF F4 otomatis Supervisi) |
| 14 | **Surat Pernyataan Non-Randis** | 2, 3 | ❌ Manual di Word | **Generator Baru** (auto No. ST / No. SPD) |
| 15 | **Surat Pesanan / Rekap BBM / Laporan INDA / Notulensi** | 4, 7, 8, 9, 10 | ❌ Manual | **Dipangkas dari generator** → **slot upload PDF di folder GDrive** (`Rekap BBM` manual, `Surat Pesanan` dari INAPROC, template opsional) |
| 16 | **Bundel Folder Bukti Dukung** | 1–11 | ❌ GDrive manual + scan raksasa | **Tetap 1 Link Google Drive** (permintaan Bendahara; opsional auto-folder API di masa depan) — *bukan* `s3-core` |
| 17 | **Form Permintaan (FP) & Lampiran** | 1–11 | 🔁 Cetak dari BOS | **Drop PDF FP BOS (Parser tunggal)** → ekstrak `No. FP` (multi-FP), `Detail FA`, `Uraian`, `Nominal`, `Tgl Surat` |
| 18 | **CSV Lampiran Rekening `SPP 237` SAKTI** | 1, 3, 4, 5, 7 | ❌ Susun manual di Excel | **Di luar scope *TO-BE*** (rekening tidak disimpan di Dokter V; tetap di SAKTI `Supplier Tipe 3/6`) |
| 19 | **Batch Transfer CMS Bank** | 1, 2, 4, 6, 8–10 | ❌ Input manual di CMS | **Di luar scope *TO-BE*** (tetap dikelola langsung di CMS Bank) |
| 20 | **SPBy + Kuitansi SAKTI & NTPN Pajak** | 2, 6, 8–10 | 🔁 Cetak dari SAKTI | **Arsip PDF di folder Google Drive** *(tanpa parse AI; status cair lewat Klik Cair Massal Bendahara)* |
| 21 | **SPP/SPM 16 Segmen & Monitoring SP2D** | 1, 3, 4, 5, 7, 11, 12 | 🔁 Cetak dari SAKTI/OMSPAN | **Arsip PDF di folder Google Drive** *(tanpa parse AI — `jenis_dokumen_id`/`nomor_dokumen` terbukti mati 1,5 tahun di DB)* |
| 22 | **Transfer-Receipts (Bukti TF CMS/Bank)** | 1–11 | 🔁 Unduh dari CMS Bank | **Arsip PDF di folder Google Drive** *(tidak diparse AI)* |

### 4.2 Pemanfaatan Gateway `ai.dvlpid.my.id` (`v4.37.0`, 23 Model Gemini)

| Kapabilitas AI | Status | Fungsi Konkret di Alur *TO-BE* | Rekomendasi Model |
|---|---|---|---|
| **LPD Polish (Harian & Periodik)** | ✅ Aktif ([AIService.php](../app/Services/AIService.php)) | Dipertahankan + mode **LPD Kolektif ST Bersama** | `gemini-3.8-flash` / `default-low` |
| **Generator 1× KAK Induk & Analisis Kebutuhan ringkas** | ❌ Baru | Menyusun 1× KAK Induk per `Kegiatan` & Analisis Kebutuhan 1 hal. *(tanpa Notulensi Rapat / Laporan INDA)* | `gemini-3.8-flash` / `gemini-4-hydrogen` |
| **Drop-PDF Parser (Hanya 1 PDF: FP BOS!)** | ❌ Baru | **FP BOS** (`no_fp` incl. multi-FP, `detail_fa`, `uraian`, `nominal`, `tgl_surat`) — *tanpa parser `SPBy`/`SP2D` maupun 6 varian PDF SAKTI* | `gemini-3.8-flash` (multimodal PDF) |
| **Vision Verifier (*Soft Warning* Visum saja)** | ❌ Baru | Cek kelengkapan TTD/cap/jabatan/nama responden pada foto Visum sebagai **peringatan lunak** *(tidak memblokir submit; tanpa OCR struk SPBU)* | `gemini-4-hydrogen` / `gemini-3.8-flash` |
| **Pre-Flight SPJ Auditor (6 Checklist Sipancong)** | ❌ Baru | Cross-check nominal FP vs Nominatif vs Kuitansi vs tanggal ST sebelum PPSPM | `gemini-4-argon` / `gemini-4-neon` |
| **Copilot Pegawai Baru (`aina-wa`)** | Opsional | Panduan langkah BOS/Sipancong/SAKTI berbasis KB Backoffice Selindo & aturan 12 kasus | `aina` (`aina.dvlpid.my.id`) |

---

## 8. Bagian 5 — Mitigasi Regenerasi SDM 2027 & Roadmap Implementasi

### 5.1 Pengaman Khusus Pegawai Baru (Menggantikan *Tribal Knowledge*)

1. **Rule-Driven Guardrail (12 Jenis Belanja — *Zero POK Table*):** Pegawai baru cukup memilih 1 dari 12 jenis belanja (tanpa risiko saldo POK basi di Dokter V). Sistem otomatis mengunci Tipe Form BOS, status `Blok Presensi`, aturan PBJ (`≤10jt`/`≤50jt`/`>50jt`), dan banner pengingat pendetailan Modul Persediaan (`521811`) / Aset Tetap (`53xxxx`) di SAKTI.
2. **Status Stepper "Langkah Anda Berikutnya":** Setiap pengajuan menampilkan posisi persis hingga cair (termasuk pengingat batas 5 hari kerja pasca-BAST dan batas 1 bulan perjadin), sementara **geotagging 4 titik** hanya diwajibkan pada `JLN` / `524111`.
3. **Pre-Flight Gatekeeper (*Soft Warning*) sebelum PPSPM:** Kesalahan klasik (diktum SK, nama responden Visum, selisih Nominatif, kurang Rekap BBM/Surat Pesanan) diperingatkan secara lunak sebelum dikirim ke PPSPM — tanpa menghalangi unggahan foto lapangan pedesaan.
4. **Sipancong Ramping & 1 Gerbang Substantif (PPSPM):** Pangkas seluruh *dead fields* berbasis audit DB 2025–2026 (`jenis_dokumen_id` & `nomor_dokumen` yang `0%` di 2026, `nominal_dibayarkan`/`nominal_dikembalikan` yang `0` selisih selama 2 tahun, `tanggapan_pengaju_ke_ppk`/`bendahara`, dan `MediaLibrary` yang `0` file); pangkas 7 opsi `status_pembayaran_id` menjadi **3 opsi nyata (`Sudah CMS`, `Sudah LS`, `Sudah Tunai`)**; pertahankan **1 gerbang substantif (PPSPM)** + **tombol Cair Massal Bendahara** (dengan validasi `tanggal_pembayaran <= hari ini` & opsional default `kirim_wa = true`). *(Pencegahan Retur SP2D tetap di SAKTI Supplier `Tipe 3/6` & CMS Bank.)*

### 5.2 Roadmap Implementasi Bertahap (*Sweet Spot* Berbasis Bukti DB 2025–2026)

| Tahap | Target Waktu | Ruang Lingkup Prioritas | Dampak Langsung |
|---|---|---|---|
| **Tahap 1 — Quick Wins** | **Awal Januari 2027** *(sebelum puncak Februari)* | 1. Relasi Hulu (Matriks/Honor/ST) → Hilir (Sipancong) + pembersihan Sipancong (hapus/opsionalkan `jenis_dokumen_id`, `nomor_dokumen`, `nominal_dibayarkan`/`dikembalikan`, `tanggapan_ppk`/`bendahara`; `status_pembayaran_id` → **3 opsi: `Sudah CMS`/`Sudah LS`/`Sudah Tunai`**; validasi `tanggal_pembayaran <= hari ini`; sinkron Klik Cair Massal ke hulu + opsional default `kirim_wa = true`).<br>2. Generator **Daftar Nominatif bersih** (`Nama`, `NIP/ID Sobat`, `Bruto`, `PPh 21`, `Netto` — *tanpa rekening/NPWP*), **Kuitansi**, & **Non-Randis**.<br>3. **Drop-PDF Parser (`ai.dvlpid.my.id`) khusus 1 PDF: FP BOS** (termasuk multi-FP). | Menghapus *double-entry* Sipancong & memangkas seluruh fitur mati ≥ 1 tahun |
| **Tahap 2 — Aturan 12 Kasus & Artefak Inti** | **Akhir Januari 2027** | 1. **Tabel Aturan 12 Jenis Belanja** (*Zero POK Table*) + *Guardrail* `TRANSLOK vs JLN`, `Blok Presensi`, & banner `521811` / `53xxxx` *(tanpa modul khusus BMN/Gaji/Outsourcing)*.<br>2. **1× KAK Induk per `Kegiatan`** (AI), **Analisis Kebutuhan ringkas 1 hal.**, **SK KPA + Lampiran 1** *(khusus Honor Mitra massal dinamis)*, **Perincian Biaya**, & **DPR**.<br>3. **Tetap 1 Link Google Drive** (permintaan Bendahara; opsional auto-folder API) + slot upload PDF untuk `Surat Pesanan`, `Laporan INDA`, `Notulensi Rapat`, & `Rekap BBM`. | Seluruh 12 kasus terkelola rapi tanpa duplikasi POK, tanpa *dual-storage*, dan tanpa generator volume rendah |
| **Tahap 3 — Field Capture & Soft Guardrails** | **Februari 2027+** | 1. **Geotagging 4 titik (PMK 119/2023) khusus `JLN`/`524111`** (`TRANSLOK [Biasa]` cukup 1 foto GPS + Visum; foto PWA di `s3-core` Phase 012).<br>2. **AI Vision Verifier (*soft warning*)** foto Visum *(tanpa blokir keras & tanpa OCR struk SPBU)*.<br>3. **AI Pre-Flight Audit 6/6** sebelum PPSPM & Copilot Aina WA *(opsional)*. | Penolakan PPSPM turun tajam saat puncak SPKRT & Susenas 2027 tanpa menghambat kerja lapangan |

---

## Rujukan Dokumen Terkait

- [Alur Kerja End-to-End Translok, Surat Tugas, & PWA](WORKFLOW_TRANSLOK_PERJADIN.md)
- [Aturan Bisnis & Kontrak Keuangan](BUSINESS_RULES.md)
- [SOP Penggunaan Aplikasi Dokter-V](SOP_DOKTER-V.md)
- [Spesifikasi Modul LPD AI](SPESIFIKASI_LPD_AI.md)
- [Roadmap Pengembangan Dokter-V](ROADMAP.md)
