# Alur Kerja End-to-End: Matriks Translok, Surat Tugas, Laporan Perjadin, & PWA

> [!NOTE] **Dokumen Sumber Kebenaran Tunggal (*Single Source of Truth*)**
> Dokumen ini menjelaskan alur operasional lengkap dari pembuatan kegiatan oleh PJ sampai pengumpulan berkas dan pengajuan pencairan di **Dokter V** (konsol desktop Filament) dan **PWA Mobile** (`/api/pwa/*`), selaras dengan [Fase 005](roadmap/phase-005/README.md) dan rencana pengingat pintar di [Fase 006](roadmap/phase-006/README.md).

---

## 1. Pembagian Kanal & Model *Single Source of Truth*

| Komponen / Tabel | Peran & Sumber Kebenaran | Kanal Utama |
|:---|:---|:---|
| `kegiatans` | Konfigurasi `has_translok`, `enforce_kuota_translok`, `jenis_surat_tugas_default`, `level_lokasi_pegawai`. | Desktop Filament (PJ) |
| `alokasi_transloks` | Kuota jatah translok per petugas (Pegawai & Mitra). | Desktop Filament (PJ) |
| `jadwal_transloks` | **Pointer jadwal ringan** (`alokasi_translok_id`, `penugasan_id`, `tanggal`, lokasi, transportasi, status pengumpulan). Tidak menyimpan foto/GPS. | PWA Mobile & Desktop (Pegawai/PJ) |
| `penugasans` & `riwayat_pengajuans` | Siklus hidup Surat Tugas & SPPD (`DIKIRIM` → `DISETUJUI`/`DICETAK`/`DIKUMPULKAN`/`DICAIRKAN`). | Otomatis / Pimpinan |
| `laporan_perjadins` | **Satu-satunya penyimpanan** foto dokumentasi, GPS aktual, catatan, isi laporan, tenggat 1 bulan, SPTJM keterlambatan, dan status dispensasi PPK. | PWA Mobile & Desktop (Pegawai/PPK) |

---

## 2. Diagram Alur End-to-End

```mermaid
flowchart TD
    S1["1. PJ Buat Kegiatan & Matriks Kuota (Desktop Filament)"] --> S2{"Jenis Petugas?"}
    S2 -- "Mitra" --> M1["2A. PJ Ajukan ST Mitra (Full Periode Kegiatan)"]
    S2 -- "Pegawai" --> P1["2B. Pegawai Pilih Tanggal & Lokasi (PWA / Desktop)"]
    P1 --> V1["Validasi Kuota & Anti-Dobel-Translok per Tanggal"]
    V1 --> ST["3. ST Otomatis Terbentuk (Berurutan Gabung, Terpisah Pecah)"]
    M1 --> APP["4. Approval Pimpinan / PPSPM / Non-SPPD"]
    ST --> APP
    APP --> LAP["5. Turun Lapangan: Upload Foto GPS & Laporan Perjadin"]
    LAP --> PEN["6. Ajukan Pencairan (Cek Batas 1 Bulan & SPTJM/PPK)"]
    PEN --> COL["7. PJ/Bendahara Tandai Sudah Dikumpulkan -> Sinkron Status ST"]
```

---

## 3. Rincian Tahapan Operasional

### Tahap 1 — PJ Membuat Kegiatan *(Desktop Filament)*
- **Aktor**: PJ Kegiatan / Operator Umum / Super Admin.
- **Lokasi**: **Surat Tugas → Kegiatan → Create** ([KegiatanResource.php](../app/Filament/Resources/KegiatanResource.php)).
- **Langkah**:
  1. Isi nama kegiatan, tanggal awal & akhir perjadin, PJ Kegiatan, dan pilih/buat **Rangkaian** (`kegiatan_manmits`) secara opsional agar sub-kegiatan terkait (mis. Pelatihan Zoom `NON_SPPD` dan Pelatihan Hotel `PAKET_MEETING`) terkelompok rapi.
  2. Pilih **Jenis Surat Tugas Kegiatan** (SPPD Dalam/Luar Kota/Paket Meeting, atau `NON_SPPD`). Setiap `Kegiatan` memiliki tepat 1 jenis ST (*invarian 1 Kegiatan = 1 Jenis ST*; gunakan aksi **Duplikat** bila butuh jenis ST berbeda dalam Rangkaian yang sama).
  3. Set **Apakah kegiatan ini memiliki alokasi uang translok?** ke **Ya** *(tetap berlaku meski jenis ST-nya `NON_SPPD` jika kegiatan memiliki anggaran translok)*.
  4. Pilih **Level Lokasi Penugasan Pegawai** (default `Level Kecamatan`; tersedia pula `Tanpa Lokasi Tujuan`) dan aktifkan **Enforce Kuota Matriks Translok**.
  5. *Guardrail*: `jenis_surat_tugas_default` dan `has_translok` otomatis dikunci bila `Kegiatan` sudah memiliki `Penugasan` aktif. Jika saat edit `has_translok` diubah ke **Tidak** (sebelum ada ST aktif), seluruh field konfigurasi translok otomatis di-reset.

### Tahap 2 — PJ Menyusun Matriks Alokasi *(Desktop Filament)*
- **Lokasi**: Tab **Matriks Alokasi Translok** pada detail kegiatan ([AlokasiTranslokRelationManager.php](../app/Filament/Resources/KegiatanResource/RelationManagers/AlokasiTranslokRelationManager.php)).
- **Cara pengisian**:
  - **Tambah Petugas** (satuan),
  - **Isi Cepat Pegawai (Tabel Excel)**,
  - **Paste dari Excel** (TSV/CSV; nama ganda otomatis ditolak dan diarahkan memakai NIP/ID Sobat),
  - **Tarik Petugas dari Manmit** (idempoten).
- **Proteksi**: kuota tidak dapat diturunkan di bawah jumlah jadwal aktif yang sudah terisi, dan baris dengan jadwal aktif atau ST Mitra tidak dapat dihapus.

### Tahap 3 — Penjadwalan & Penerbitan ST
- **Jalur ST Bersama Kontekstual *(Desktop — Edit Kegiatan / Matriks Translok)***: untuk pelatihan, rapat, atau briefing berskala tim (`Pegawai + Mitra`, khusus Pegawai, atau khusus Mitra dalam 1 ST), klik **Ajukan ST Bersama** langsung di header **Edit Kegiatan**, tab **Surat Tugas**, atau tab **Matriks Alokasi Translok** (termasuk *bulk action* **Ajukan ST Bersama (Terpilih)** dari baris Matriks). Peserta dapat diambil langsung dari Matriks, ditarik dari Rangkaian/Manmit + Pegawai tambahan, ditempel via **Paste dari Excel (campuran NIP/ID Sobat/Nama)**, atau dipilih manual, lalu diterbitkan menjadi **1 ST Bersama** (`1 grup_id`) beserta tombol cetak **PDF Bersama** langsung bila otomatis disetujui.
- **Jalur Mitra *(Desktop — PJ)***: klik **Ajukan ST Mitra** dengan pilihan mode **Terpisah per Mitra** (`per_mitra`, 1 ST per Mitra) atau **Gabung ST Bersama per Lokasi** (`bersama_per_lokasi`, 1 `grup_id` & 1 nomor ST per lokasi yang sama) serta moda transportasi (otomatis `null` untuk `NON_SPPD`). ST Mitra maupun ST Bersama campuran (`PEGAWAI_MITRA`) yang dibuat manual melalui menu **Penugasan** juga otomatis ditautkan ke `alokasi_transloks.penugasan_mitra_id`. *(Bentrok antar-kegiatan Mitra sengaja belum diblokir.)*
- **Pengajuan Manual (`PenugasanResource`)**: pilih **Kegiatan** terlebih dahulu; field **Jenis Surat Tugas** otomatis terisi dan terkunci mengikuti pengaturan kegiatan (kecuali kegiatan legacy dengan `jenis_surat_tugas_default = null`).
- **Jalur Pegawai *(PWA Mobile atau Desktop)***:
  - **PWA**: `GET /api/pwa/alokasi-translok`, `GET /api/pwa/alokasi-translok/{id}` (memuat `disabled_dates`), dan `POST /api/pwa/alokasi-translok/{id}/jadwal`.
  - **Desktop**: **Surat Tugas → Monitoring Translok → Isi Jadwal & Ajukan Translok**.
  - Tanggal boleh *backdate* maupun ke depan dalam rentang kegiatan.
  - Tanggal **berurutan** otomatis digabung menjadi **1 ST**; tanggal **terpisah** dipecah menjadi **ST tersendiri**.
  - ST Pegawai yang dibuat manual di menu **Penugasan** otomatis disinkronkan ke `jadwal_transloks`.
  - **Ubah Tanggal / Batalkan**: tersedia di PWA (`PATCH .../reschedule`, `DELETE .../jadwal-translok/{id}`) dan desktop untuk ST 1 hari yang masih berstatus `DIKIRIM` atau `PERLU_REVISI` dan belum dikumpulkan.

### Tahap 4 — Persetujuan Surat Tugas
- Mengikuti `st_approval_mode` (dan `st_non_sppd_mode` untuk `NON_SPPD`).
- Untuk pengajuan tim/kelompok (`grup_id` > 1 anggota), penyetuju di web Filament dapat meninjau seluruh anggota tim lewat modal **Lihat** dan menyetujui atau menolak seluruh grup sekaligus dalam 1 klik lewat aksi **Setujui Grup** / **Tolak Grup** (berbagi logika atomik dengan tautan *Quick Approval* WhatsApp).
- Saat disetujui, direvisi, atau *quick-approve*, sistem mengunci baris Pegawai (`lockForUpdate`) dan mengecek ulang bentrok tanggal.
- Penolakan (`tolak()`) atau pembatalan (`batalkan()`) otomatis menghapus baris `jadwal_transloks` terkait dan mengembalikan kuota, serta melepas tautan `penugasan_mitra_id` pada `alokasi_transloks` agar ST Mitra yang ditolak/dibatalkan dapat diajukan ulang.

### Tahap 5 — Turun Lapangan, Foto GPS, & Laporan Perjadin *(PWA / Desktop)*
Berlaku seragam untuk **SPPD** maupun **`NON_SPPD`** (template `NON_SPPD` otomatis tanpa teks visum SPPD):
- **Unggah foto cepat di lapangan (PWA)**: `POST /api/pwa/penugasan/{id}/laporan-perjadin/photos` (`foto`, `latitude`, `longitude`, `taken_at`, `lokasi_label`, `tanggal`, `catatan`) otomatis membuat/memperbarui draf `laporan_perjadins` dan menyimpan metadata GPS aktual ke `isi_kegiatan.foto_metadata`.
- **Menyusun & menyelesaikan laporan**:
  - **PWA**: simpan draf (`is_draft=true`) atau kirim final via `POST|PUT|PATCH /api/pwa/penugasan/{id}/laporan-perjadin` (mendukung `Idempotency-Key`, AI *polish*, dan `workdays_only`).
  - **Desktop**: buka **Laporan & Foto** dari Monitoring Translok ([LaporanPerjadinPage.php](../app/Filament/Pages/LaporanPerjadinPage.php)).
- **Cetak PDF F4**: `/cetak/laporan-perjadin/{penugasan_id}?format=pdf`.

### Tahap 6 — Tenggat 1 Bulan, Pengajuan Pencairan, & SPTJM *(Pegawai & PPK)*
- Batas pengajuan pencairan dihitung **1 bulan tanpa overflow** sejak `tgl_akhir_tugas`.
- Pegawai menekan **Ajukan Pencairan** (`POST /api/pwa/penugasan/{id}/laporan-perjadin/submit`):
  - **Tepat waktu**: mencatat `diajukan_pencairan_at` dan menutup *countdown* tenggat.
  - **Terlambat (>1 bulan)**: wajib mengisi `alasan_keterlambatan`, mencetak SPTJM PDF F4 (`/cetak/laporan-perjadin/{penugasan_id}/sptjm`), dan mengunggah scan bertanda tangan (`sptjm_file`). Status dispensasi otomatis menjadi `MENUNGGU_PPK`.
- **PPK / Super Admin** meninjau daftar `GET /api/pwa/dispensasi` dan memutuskan `DISETUJUI` atau `DITOLAK` (`POST .../dispensasi` atau kartu tenggat di `LaporanPerjadinPage`). Otorisasi mendukung role `ppk`, `super_admin`, serta fallback `Pegawai::getPpkByDate()`.

### Tahap 7 — Penerimaan Berkas & Sinkronisasi Status *(PJ / Bendahara)*
- PJ Kegiatan / Bendahara / Super Admin menandai jadwal **Sudah Dikumpulkan** (desktop atau `POST /api/pwa/jadwal-translok/{id}/collect`).
- Begitu **seluruh** jadwal aktif pada suatu `penugasan_id` telah dikumpulkan, `TranslokScheduleService::markCollected()` secara atomik:
  1. Mengisi `laporan_perjadins.diajukan_pencairan_at` (bila masih kosong) agar pengingat tenggat 1 bulan berhenti.
  2. Memajukan `riwayat_pengajuans.status` menjadi `STATUS_PENGAJUAN_DIKUMPULKAN` (jika sebelumnya `DISETUJUI` atau `DICETAK`).

---

## 4. Matriks Status & Sinkronisasi

| Entitas | Status / Kolom Kunci | Makna |
|:---|:---|:---|
| `riwayat_pengajuans` | `DIKIRIM` → `PERLU_REVISI` / `DITOLAK` / `DISETUJUI` → `DICETAK` → `DIKUMPULKAN` → `DICAIRKAN` | Status resmi dokumen Surat Tugas & berkas. |
| `jadwal_transloks` | `sudah_dikumpulkan` (`false` / `true`) | Status penerimaan berkas per tanggal translok oleh PJ/Bendahara. |
| `laporan_perjadins` | `status` (`belum_dibuat` / `draft` / `selesai`) | Kesiapan dokumen laporan & foto dokumentasi. |
| `laporan_perjadins` | `diajukan_pencairan_at` | Penanda pengajuan pencairan; menghentikan reminder tenggat 1 bulan. |
| `laporan_perjadins` | `status_dispensasi` (`NONE` / `MENUNGGU_PPK` / `DISETUJUI` / `DITOLAK`) | Status persetujuan PPK untuk pengajuan yang melewati batas 1 bulan. |

---

## 5. Peta Pengingat WhatsApp (*Smart Reminders* — Fase 005 & Fase 006)

Seluruh pengingat otomatis dijalankan melalui Laravel Scheduler pada hari kerja ([routes/console.php](../routes/console.php)) dengan jam kirim yang dapat dikonfigurasi di `config/dokter_v.php` dan toggle per kategori di **Pengaturan**:

- **`T1` (Notifikasi Batch Matriks Awal)**: tombol **"Kirim Notifikasi Matriks"** oleh PJ di tab Matriks Alokasi Translok (mendukung opsi hanya petugas yang belum pernah dinotifikasi).
- **`T3` (`H-1 15:30`), `T4a` (`H-0 07:00`), `T4b` (`H-0 14:00`)** — `perjadin:remind-field-check`:
  - `T3` mengingatkan pada hari kerja terakhir sebelum berangkat (Senin diingatkan Jumat sore, atau Kamis sore jika Jumat libur) untuk mencetak ST & membawa lembar visum.
  - `T4a` ceklist pagi sebelum berangkat; `T4b` pengingat siang sebelum kantor desa/camat tutup untuk minta cap/TTD visum & mengambil foto GPS (otomatis dilewati jika `visum_dicap_at` sudah ditandai).
  - `requires_visum` bernilai `true` untuk seluruh **SPPD** dan **`NON_SPPD` ber-translok (`has_translok=true`)**, serta `false` hanya untuk `NON_SPPD` tanpa translok; sementara `requires_spd` bernilai `true` hanya untuk **SPPD** (tugas `NON_SPPD` tidak pernah menyebut `"SPD"`).
- **`T2` + `T5` (`H+1`) + `T6` (`H+3+` / lewat `target_pengumpulan_at`) + `T8` (`H-7/H-3/H-1` batas 1 bulan)** — `perjadin:remind-deadlines` (`08:00` hari kerja):
  - Digabung menjadi **1 *digest* pagi per Pegawai** dengan ritme adaptif (1 hari kerja saat `<= 3` hari menjelang `target_pengumpulan_at`/`tgl_akhir_perjadin`, normal 3 hari) dan pesan spesifik sesuai status `laporan_perjadins` (`belum ada` vs `draf` vs `selesai`).
- **`T7` (`08:30` Senin/Kamis & H-3/H-1 target PJ)** — `perjadin:remind-pj-summary`:
  - Mengirim 1 rekap tunggakan per PJ Kegiatan + menyediakan tombol manual **"Ingatkan"** (*cooldown* 24 jam) di Filament maupun `/api/pwa/*/remind`.
- **`T9` (*Event-Driven* Dispensasi PPK)**:
  - Mengirim notifikasi WA ke PPK saat pengajuan terlambat masuk status `MENUNGGU_PPK`, dan mengirim hasil (`DISETUJUI` / `DITOLAK`) ke Pegawai saat diputuskan PPK.

---

## 6. Penanganan Kasus Lapangan (*Edge Cases*)

1. **Anti-dobel-translok Pegawai**: memblokir per tanggal kalender lintas semua jenis SPPD dan `NON_SPPD` pada kegiatan dengan `has_translok = true && jenis_surat_tugas_default = NON_SPPD`. `NON_SPPD` tanpa translok tetap diperbolehkan.
2. **Turun lapangan duluan (*backdate*)**: diizinkan selama berada dalam rentang tanggal kegiatan dan tidak bentrok di tanggal tersebut.
3. **ST multi-hari dikumpulkan sebagian**: mengumpulkan 1 hari tidak memajukan status ST sampai seluruh hari aktif pada ST tersebut selesai dikumpulkan.
4. **Visum tertinggal / lupa cap**: dicegah melalui pengingat `T3`, `T4a`, `T4b`, dan percepatan `T5`/`T6` pada [Fase 006](roadmap/phase-006/README.md).
5. **Mitra**: tetap memakai ST penuh periode kegiatan dan tidak diblokir bentrok tanggal antar-kegiatan.
6. **Pengajuan & Verifikasi Pembayaran**: modul pengujian & verifikasi tagihan keuangan (`/a/pembayaran`) saat ini masih berjalan terpisah dari `diajukan_pencairan_at`.
7. **Transisi Aman & Rollout Bertahap Pra-PWA** ([Fase 007](roadmap/phase-007/README.md)):
   - Sistem dapat langsung dipakai lewat **Filament Desktop** saat PWA belum selesai (`PWA_ENABLED=false`, `PWA_URL=` kosong — *deep link* WA otomatis memakai URL Dokter V, sedangkan endpoint login/SSO PWA mengembalikan `503`).
   - Ketiga kategori pengingat WA baru bersifat *opt-in* (default mati) agar bisa diaktifkan bertahap di **Pengaturan**, dan `REMINDER_DEADLINE_CUTOFF_DATE` mencegah ST lama `main` terpicu `T8` atau tampil `TERLAMBAT` jika sudah `DICAIRKAN`/`DIKUMPULKAN` sebelum *cut-off*.

---

## 7. Rujukan Dokumen Terkait

- [Dokumentasi REST API PWA](PWA_API.md)
- [Alur End-to-End Pembayaran (AS-IS vs TO-BE): Honor Mitra, Translok, & Perjadin](ALUR_PEMBAYARAN_END_TO_END.md)
- [Fase 005: Matriks Translok, SSOT Laporan Perjadin, & API PWA](roadmap/phase-005/README.md)
- [Fase 006: Smart WhatsApp Reminder & Akselerasi PJ](roadmap/phase-006/README.md)
- [Fase 007: Pengaman Transisi & Default Aman Pra-PWA](roadmap/phase-007/README.md)
- [Aturan Bisnis & Kontrak Keuangan](BUSINESS_RULES.md)
- [SOP Operasional Harian Dokter-V](SOP_DOKTER-V.md)
