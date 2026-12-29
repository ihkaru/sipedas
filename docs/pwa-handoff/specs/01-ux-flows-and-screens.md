# Alur UX & Desain Layar PWA (`dokterv.dvlpid.my.id`)

Prinsip utama: **sesingkat mungkin di lapangan, sejelas mungkin pasca lapangan**. Pegawai BPS membuka PWA baik saat berdiri di lokasi tujuan (sinyal terbatas) maupun setelah kembali ke kantor untuk menyelesaikan laporan dan pengajuan pencairan.

---

## 1. Dua Ritme Penggunaan & Arsitektur Navigasi

| Konteks Penggunaan | Tujuan Utama | Prioritas UI di PWA |
| :--- | :--- | :--- |
| **Saat di Lapangan** | *Zero-friction*: cukup buka kamera, jepret foto ber-timestamp & GPS tanpa mencari ST dulu. | **FAB Foto (`1 tap` dari semua tab)** → `/kamera` (auto-GPS + watermark + antrean offline IndexedDB → S3), plus **1-Tap Visum Dicap** (`/jadwal-translok/:id`). |
| **Pasca Lapangan** | Menghubungkan foto ke ST yang sesuai, menyusun laporan resmi, & mengejar batas pencairan 1 bulan. | **Inbox Foto (`/foto-lapangan`)** (link foto S3 ke ST dengan saran otomatis), tab **Laporan (`/laporan`)**, **Form Laporan** (harian/periodik + AI *polish* + PDF F4), **SPTJM**, **PJ Collect**, & **PPK Dispensasi**. |

```text
Bottom Navigation (<Toolbar tabbar icons bottom> — 4 Tab Permanen + FAB Foto Cepat)
├── [Beranda]   (/)          -> Kartu aksi mendesak (termasuk "N Foto Belum Terkait") + Tugas Hari Ini
├── [Jadwal]    (/jadwal)    -> Filter: "Saya" | "Tim PJ" (is_pj_kegiatan) | "Semua" (is_global_monitor)
├── [Laporan]   (/laporan)   -> Daftar perjadin (default scope=mine&perjadin_only=true) + akses Galeri S3 & Dispensasi
└── [Profil]    (/profil)    -> Info NIP/unit/satker, switch ke Desktop Admin, Keluar (perangkat ini / semua)

Floating Action Button (QuickCameraFab — selalu 1 tap di atas tabbar pada 4 tab utama)
└── [Foto]      (/kamera)    -> Jepret foto GPS + waktu otomatis -> IndexedDB queue -> S3 bucket dokterv
```

---

## 2. *Tap-Count Budget* (Target Maksimal Interaksi)

| Tugas Lapangan | Target Tap | Alur Terpendek |
| :--- | :---: | :--- |
| **Login SSO BPS (rIDM)** | **1 tap** | Buka `/login` → tap **Masuk dengan SSO BPS** → callback otomatis. |
| **Foto Cepat Lapangan (Tanpa Pilih ST)** | **1–2 tap** | Dari tab mana pun tap FAB **Foto** → `/kamera` → **Jepret** *(GPS & waktu otomatis, langsung antre offline / kirim ke S3)*. |
| **Hubungkan Foto S3 ke ST (di Rumah)** | **2 tap** | Buka `/foto-lapangan` → pilih foto → tap saran ST yang cocok (**Hubungkan**). |
| **Tandai Visum Dicap (H-0)** | **1 tap** | Tap kartu hari ini di `/` atau buka `/jadwal-translok/:id` → langsung tap **Tandai Visum Sudah Dicap**. |
| **Upload Foto GPS di Lokasi** | **2 tap** | Tap link WA `/penugasan/:id/laporan?tab=foto` → tap **Ambil / Pilih Foto** → **Kirim** *(GPS otomatis)*. |
| **Isi Tanggal & Lokasi Translok** | **3 tap** | Tap `/alokasi-translok/:id` → pilih tanggal di kalender → pilih lokasi/transport → **Ajukan Jadwal**. |
| **PJ Ingatkan / Tandai Kumpul** | **1 tap** | Buka tab **Jadwal → Tim PJ** → tap **Ingatkan** atau **Dikumpulkan**. |
| **PPK Putuskan Dispensasi** | **2 tap** | Tap link WA `/dispensasi` → tinjau alasan + lihat SPTJM → tap **Setujui** / **Tolak**. |

---

## 3. Wireframe Ringkas Layar Utama

### A. `/login` (Adaptif dari `GET /api/pwa/auth/config`)
```text
+---------------------------------------+
|  [Logo Dokter V]  DOKTER V MOBILE     |
|  BPS Kabupaten Mempawah (6104)        |
+---------------------------------------+
|  [  Masuk dengan SSO BPS (SAML 2.0) ] |  <- Primer (jika sso_enabled=true)
|                                       |
|  ── atau login lokal (mode hybrid) ── |  <- Tampil hanya jika password_login_enabled=true
|  Email    : [ nama@bps.go.id        ] |
|  Password : [ ••••••••              ] |
|  [          Masuk dengan Akun       ] |
+---------------------------------------+
```

### B. `/` (Beranda)
- **Kartu Prioritas Atas** *(hanya render kartu yang jumlahnya `> 0`; sembunyikan jika `0`)*:
  - `translok_summary.incomplete_slots > 0` → CTA **Isi Sekarang** ke `/alokasi-translok/:id`.
  - `laporan_summary.terlambat > 0` / `mendekati_batas > 0` → CTA **Lihat** ke `/laporan`.
  - `approval_summary.pending_dispensasi_ppk > 0` → CTA ke `/dispensasi`.
  - `approval_summary.pending_collect_as_pj > 0` → CTA ke `/jadwal?scope=pj`.
- **Tugas Hari Ini & Mendatang** *(gabungan `upcoming_jadwals` untuk Matriks Translok + `upcoming_penugasans` untuk ST Non-Matriks seperti Pelatihan Hotel / Luar Kota / ST Bersama)*:
```text
+---------------------------------------+
| Halo, Budi Santoso             [6104] |
+---------------------------------------+
| [!] 2 Kuota Belum Diisi   [Isi Sekarang]
| [!] 1 Berkas Mendekati Batas [Lihat]  |
+---------------------------------------+
| Tugas Hari Ini & Mendatang            |
| ┌───────────────────────────────────┐ |
| │ Sen, 21 Des • SPKRT 2027          │ |
| │ Kec. Mempawah Hilir • DISETUJUI   │ |
| │ [Visum Dicap]     [Upload Foto]   │ |
| └───────────────────────────────────┘ |
| ┌───────────────────────────────────┐ |
| │ 22–23 Des • Pelatihan Hotel  [Tim]│ |
| │ ST Bersama · 38 org • Paket Meet  │ |
| │ [Upload Foto]     [Buka Laporan]  │ |
| └───────────────────────────────────┘ |
+---------------------------------------+
| Beranda | Jadwal | Laporan | Profil   |
+---------------------------------------+
```

### C. `/alokasi-translok/:id` (Pilih Tanggal & Lokasi)
- Jenis ST ditampilkan **read-only** (`kegiatan.jenis_surat_tugas_label`, plus subjudul `kegiatan.rangkaian_nama` bila terisi) karena mengikuti invarian `1 Kegiatan = 1 Jenis ST`.
- `LocationSelector` menyesuaikan `kegiatan.level_lokasi_pegawai` (default `LEVEL_PENUGASAN_KECAMATAN`; sembunyikan jika `LEVEL_PENUGASAN_TANPA_LOKASI`).
- Dropdown `Transportasi` hanya tampil bila `kegiatan.requires_transportasi === true` (isi nilai awal dari `kegiatan.default_transportasi`; kirim `null` bila `false`).
```text
+---------------------------------------+
| <- Kembali   Isi Jadwal Translok      |
+---------------------------------------+
| Rangkaian: Susenas Maret 2026         |
| Kegiatan : Pendataan Susenas  [PDK]   |
| Periode  : 01 Des s.d. 31 Des 2026    |
| Kuota    : Terisi 1 / 4 (Sisa 3 hari) |
+---------------------------------------+
| Pilih Tanggal (abu-abu = libur/bentrok|
|  [ Kalender Bulanan Multi-Select ]    |
|  Terpilih: 21, 22, 24 Des (3 dari 3)  |
|  Pratinjau: Akan dibuat 2 Surat Tugas |
+---------------------------------------+
| Lokasi (Kecamatan / Desa / Tempat)    |
| Transportasi: [ Kendaraan Pribadi v ] | <- Sembunyikan jika requires_transportasi=false
+---------------------------------------+
| [  Simpan & Ajukan Surat Tugas (3)  ] |
+---------------------------------------+
```
*Catatan*: Jika `enforce_kuota_translok === false`, tampilkan info *"Mode Monitoring: kuota bersifat estimasi"*.

### D. `/jadwal-translok/:id` (Detail Jadwal)
- **Progress Stepper Ringkas** di bagian atas kartu:
  - Bila `penugasan.requires_visum === true` (`SPPD` & `NON_SPPD` ber-translok): `Dijadwalkan` → `Disetujui` → `Visum Dicap` → `Dikumpulkan`.
  - Bila `penugasan.requires_visum === false` (`NON_SPPD` tanpa translok): `Dijadwalkan` → `Disetujui` → `Dikumpulkan` *(tanpa langkah atau teks visum)*.
- Header: Nama kegiatan, tanggal, badge `ST Bersama · N org` (jika `penugasan.is_surat_tugas_bersama === true`), nomor ST (dan `nomor_spd` hanya jika `penugasan.requires_spd === true`), status badge.
- Kartu aksi cepat (kondisional sesuai `permissions.*`, `requires_visum`, dan `requires_spd`):
  - **Tandai Visum Sudah Dicap**: tampil hanya jika `permissions.can_mark_visum_stamped === true`.
  - **Buka Laporan & Foto GPS**: menuju `/penugasan/:id/laporan`.
  - **Cetak ST / PDF Bersama**: buka `penugasan.url_cetak` (otomatis mengarah ke `/cetak/penugasan-bersama/{id}` jika ST Bersama) di tab baru dengan label **Cetak ST Bersama**, **Cetak ST/SPD** (`requires_spd === true`), atau **Cetak ST** (`requires_spd === false`).
  - **Ubah Tanggal (`Reschedule`)** & **Batalkan Jadwal**: tampil hanya jika `permissions.can_reschedule` / `can_cancel === true` *(ST 1 hari berstatus `DIKIRIM` / `PERLU_REVISI`)*.
  - **Aksi PJ/Bendahara**: **Tandai Sudah Dikumpulkan** (`permissions.can_mark_collected`) dan **Ingatkan via WA** (`permissions.can_remind`).

### E. `/laporan` (Daftar Tugas & Laporan Perjadin)
- Default memanggil `GET /api/pwa/penugasan?scope=mine&perjadin_only=true` (hanya tugas milik user sendiri untuk SPPD + `NON_SPPD` ber-translok).
- **Filter Chip Row** horizontal di atas daftar:
  - `Perlu Dikerjakan` *(status laporan `belum_dibuat` / `draft` atau tenggat aktif)*
  - `Semua Perjadin` *(termasuk yang sudah selesai/kumpul)*
  - `Tampilkan Non-SPPD` *(toggle `perjadin_only=false` bila ingin melihat/cetak ST rapat/Zoom)*
- Tiap kartu menampilkan nama kegiatan, rentang tanggal, `GroupBadge` (`ST Bersama · N org` bila `is_surat_tugas_bersama`), `StatusBadge` tenggat & status laporan, serta max 2 CTA (**Foto GPS** / **Isi Laporan**). Daftar memakai `<Page ptr onPtrRefresh={...}>` (*pull-to-refresh*).

### F. `/penugasan/:id/laporan` (Tabs: `Foto GPS` | `Isi Laporan` | `Pencairan & SPTJM`)
- **Step Progress Bar** 3 langkah di bawah header: `1. Foto GPS` → `2. Isi Laporan` → `3. Ajukan Pencairan`.
- Jika `is_surat_tugas_bersama === true`, tampilkan catatan info halus: *"ST Bersama (N orang) — laporan ini diisi terpisah untuk penugasan Anda pribadi."*
- Mendukung query `?tab=foto` agar tautan `T4a`/`T4b` langsung membuka kamera.
- **Tab `Foto GPS`**: tombol kamera/galeri + tombol **"Pilih dari Galeri Foto Lapangan (S3)"** *(memuat foto `UNLINKED` yang cocok rentang tanggal ST dari `/foto-lapangan`)* + koordinat GPS otomatis (`latitude`, `longitude`, `lokasi_label`, `tanggal`, `catatan`) + galeri foto terunggah lengkap dengan tombol lepas/hapus.
- **Tab `Isi Laporan`**:
  - Mode `Harian` (per tanggal atau hari kerja saja via `workdays_only=true`) atau `Periodik`.
  - **Sticky Action Bar** di bawah layar untuk **Simpan Draf** (`is_draft: true`), **Simpan & Rapikan AI** (`use_ai: true`), serta tautan **Cetak Laporan PDF F4** dan **Cetak ST (`dokumen.surat_tugas.url_cetak_efektif`)**.
  - **Klarifikasi Selektif 1-Sesi (`Mixed-Initiative` / MCP Form Mode — Opt-In)**:
    - **Kompatibilitas PWA lama:** Server memakai default **`off`** bila klien *tidak* mengirim `clarification_mode`, sehingga PWA lama tetap berjalan normal. **PWA baru wajib mengirim eksplisit `clarification_mode: "auto"`** (opsi lain: `"strict"` atau `"off"`). Bisa dipratinjau di `POST .../check` (`data.clarification`) maupun saat `use_ai: true` (`clarification_required: true`, `clarification`).
    - Jika server mendeteksi **1 baris rentang jam lebar** (mis. `07:00-18:00` pada perjalanan luar Kab. Mempawah) atau catatan sangat minim (`<15` karakter di mode `auto`, `<40` karakter di mode `strict`), **draf tetap tersimpan aman** (tidak memblokir/tidak hilang) dan PWA menampilkan sheet/kartu **Konfirmasi Singkat (1 dari 1 sesi)** berisi maks 4 pertanyaan terstruktur (`session_breakdown`, `jam_inti_siang`, `output_utama`, serta `kendala_lapangan` khusus `strict`).
    - Dua tombol aksi jelas: **Lanjutkan & Rapikan AI** (mengirim ulang `clarification_round: 1`, `clarification_answers: {...}`, `use_ai: true`) dan **Lewati & Tetap Simpan** (`skip_clarification: true`, `use_ai: true`). Server membatasi **`max_rounds = 1`** agar tidak pernah menanyakan ulang berantai.
    - **Kebijakan Non-Blocking Tanggal Foto**: Jika metadata/EXIF foto (`taken_at`/`tanggal`) berada di luar rentang ST, tampilkan **chip info non-blocking** (`code: "photo_date_mismatch"`, `severity: "info"`, `blocking: false`) di bagian atas tab — **tidak pernah** memblokir penyimpanan, pengiriman AI, atau pengajuan pencairan.
  - **Fallback Manual & Re-AI**: Jika `use_ai: true` mengembalikan `ai_used: false` (`ai_error != null`), tampilkan banner non-blocking agar pegawai tetap bisa melanjutkan/melengkapi isian tabel manual (draf sudah tersimpan di server). Saat pegawai sudah mengisi sebagian atau seluruh laporan secara manual, tetap sediakan tombol **Rapikan Ulang dengan AI** (`use_ai: true` ke endpoint yang sama) agar struktur tabel & narasi disesuaikan ke format baku BPS.
- **Tab `Pencairan & SPTJM`**:
  - Banner `DeadlineBanner` mengikuti `kepatuhan_tenggat.status_tenggat` (`AMAN`, `MENDEKATI_BATAS`, `TERLAMBAT`, `SELESAI_DIAJUKAN`).
  - Jika `is_terlambat === true` dan belum diajukan: wajib input `alasan_keterlambatan`, tampilkan tombol **Cetak Template SPTJM** (PDF F4), dan input upload scan `sptjm_file` (PDF/JPG/PNG max 5 MB), lalu **Ajukan Pencairan**.

### G. `/dispensasi` (Khusus `can_approve_dispensasi`)
- Filter pill: `Menunggu PPK` | `Disetujui` | `Ditolak`.
- Tiap kartu menampilkan nama pegawai, kegiatan, tanggal tugas, `alasan_keterlambatan`, link lihat `sptjm_file_url`, serta dua tombol aksi: **Setujui Dispensasi** dan **Tolak Dispensasi**.

---

### H. `/kamera` (*Foto Cepat Lapangan* — Tanpa Pilih ST)
Prinsip: **buka → jepret → selesai**. Tidak ada dropdown Surat Tugas, tidak ada form wajib.

```text
+---------------------------------------+
| <- Tutup     Foto Cepat  [Tersimpan]  |
+---------------------------------------+
| [       Pratinjau Kamera / Foto     ] |
| [                                   ] |
| [  (Overlay Cap Preview di Bawah)   ] |
| [  Lat 0.0663, Long 109.1992 (±8m)  ] |  <- Ketuk pill ini 7x (<=2.5s)
| [  Sel, 21 Des 2026 • 14:25 WIB     ] |     untuk buka/tutup penyesuaian manual
+---------------------------------------+
|  [Dari Galeri]   ( O JEPRET ) [Galeri]|
+---------------------------------------+
```
> *Catatan penamaan UI:* **Jangan** tampilkan istilah teknis `S3`, `IndexedDB`, `EXIF`, atau `Inbox` pada layar pengguna — lihat kamus bahasa sederhana di [06-ui-theme-caching-and-copy-standards.md](06-ui-theme-caching-and-copy-standards.md).

- **Default (`Manual Mode` terkunci/tersembunyi)**:
  - GPS dan jam berjalan otomatis (read-only). Jika memilih gambar dari galeri, baca metadata foto (**EXIF**) di balik layar untuk mengisi koordinat & waktu asli.
  - Setelah jepret, gambar dikompresi (`<1.5 MB`), diberi watermark kontras tinggi (opsional: simpan salinan bersih jika didukung backend), lalu masuk antrean lokal perangkat (**IndexedDB** secara teknis) dengan `client_uuid` dan langsung diunggah ke `POST /api/pwa/field-photos` bila online.
  - Tampilkan toast singkat: *"Foto tersimpan di galeri"* (atau *"Tersimpan di perangkat — otomatis terkirim saat sinyal kembali"*).
- **Hidden Manual Coordinate & Timestamp Override (`7-Tap Toggle`)**:
  - **Cara membuka**: ketuk pill/badge **GPS & Timestamp** sebanyak **`7` kali berturut-turut** (jeda antar ketukan `<= 2.5` detik total). Opsional: getaran haptic singkat + toast halus *"Mode penyesuaian lokasi/waktu aktif"*.
  - **Isi `ManualOverrideSheet`**:
    - Peta interaktif ringan / marker geser (*pinpoint* `latitude, longitude`) + input angka manual.
    - Pemilih tanggal & jam efektif (`effective_taken_at`).
    - Tombol **Kembalikan ke GPS/Jam Asli** (reset ke `GPS_DEVICE` / `DEVICE_CLOCK`).
  - **Cara menutup**: ketuk pill/badge yang sama **`7` kali lagi** (atau otomatis tertutup & reset saat pengguna meninggalkan halaman `/kamera`).
  - **Provenance Audit**: PWA tetap mengirim nilai asli perangkat (`captured_at`, `device_latitude`, `device_longitude`) berdampingan dengan nilai efektif (`effective_taken_at`, `effective_latitude`, `effective_longitude`), `coord_source`, `time_source`, dan `is_manual_override: true`.

### I. `/foto-lapangan` (Galeri Foto & Penghubung ke Surat Tugas)
Saat pulang ke rumah/kantor, pengguna membuka **Galeri Foto** (dari kartu tugas mendesak Beranda `"N Foto Belum Terkait"`, tombol `[Galeri]` di `/kamera`, atau tombol aksi di tab Laporan — **jangan** duplikasi ke bottom tabbar dan jangan pakai label `"Inbox"`).
```text
+---------------------------------------+
| <- Kembali    Foto Lapangan           |
| [ Belum Terkait (3) | Terkait | Semua ]
+---------------------------------------+
| [!] 1 foto menunggu sinyal  [Kirim Ulang]
+---------------------------------------+
| [Foto] 10 Des 2026 • 14:25 WIB        |
|        Sei Nipah, Jongkat  [Tersimpan]|
|        Saran: ST #6695 (SBR Pasca SE) |
|        [Hubungkan ke ST] [Hapus]      |
+---------------------------------------+
| [Pilih Banyak] -> Link sekaligus ke ST|
+---------------------------------------+
```
- **Smart Auto-Suggest**: urutkan kandidat `Surat Tugas` milik user yang rentang `[tgl_mulai_tugas, tgl_akhir_tugas]` mencakup `effective_taken_at` foto tersebut (dan cocok wilayah jika tersedia).
- **Multi-Select Batch Link**: pengguna bisa mencentang 3 foto (mis. 10, 11, 14 Des) lalu tap **Hubungkan ke ST `#6695` → Lanjut Buat Laporan** (langsung diarahkan ke `/penugasan/6695/laporan`).
- **7-Tap Override juga tersedia** pada sheet detail foto sebelum ditautkan (khusus jika perlu memperbaiki GPS indoor/EXIF sebelum masuk laporan), tetap mencatat provenance `MANUAL_ADJUSTED`.

---

## 4. State Machine UI Wajib per Layar

Setiap layar data wajib menangani 6 kondisi secara eksplisit:
1. `loading`: tampilkan `SkeletonList` / `<SkeletonBlock>` Framework7 (`skeleton-text skeleton-effect-wave`) — hindari spinner penuh yang menggeser layout.
2. `empty`: tampilkan `EmptyState` dengan ikon tenang + CTA yang relevan (mis. *"Belum ada jadwal translok aktif"*).
3. `success`: render konten + badge status.
4. `error-422`: highlight field invalid dan tampilkan pesan validasi persis dari `errors`.
5. `offline`: tampilkan banner non-blocking *"Sedang offline — data terakhir ditampilkan; aksi simpan butuh koneksi internet"*.
6. `maintenance-503`: layar penuh ramah pengguna dengan tombol **Buka Dokter V Desktop (`VITE_ADMIN_URL`)**.
