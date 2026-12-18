# Alur UX & Desain Layar PWA (`dokterv.dvlpid.my.id`)

Prinsip utama: **sesingkat mungkin di lapangan, sejelas mungkin pasca lapangan**. Pegawai BPS membuka PWA baik saat berdiri di lokasi tujuan (sinyal terbatas) maupun setelah kembali ke kantor untuk menyelesaikan laporan dan pengajuan pencairan.

---

## 1. Dua Ritme Penggunaan & Arsitektur Navigasi

| Konteks Penggunaan | Tujuan Utama | Prioritas UI di PWA |
| :--- | :--- | :--- |
| **Saat di Lapangan** | Mencatat bukti kehadiran fisik agar tidak tertinggal. | Kartu tugas hari ini di Beranda (`/`), **1-Tap Visum Dicap** (`/jadwal-translok/:id`), dan **Kamera Foto GPS** (`/penugasan/:id/laporan?tab=foto`) dengan kompresi `<1.5 MB`. |
| **Pasca Lapangan** | Menyusun laporan resmi & mengejar batas pencairan 1 bulan. | Tab **Laporan (`/laporan`)** (`perjadin_only=true`), **Form Laporan** (harian/periodik + AI *polish* + PDF F4), unggah **SPTJM**, **PJ Collect**, dan **PPK Dispensasi**. |

```text
Bottom Navigation (<Toolbar tabbar icons bottom> — 4 Tab Permanen, Selalu Terjangkau Ibu Jari)
├── [Beranda]   (/)          -> Kartu aksi mendesak + Tugas Hari Ini & Mendatang (Matriks & ST Bersama)
├── [Jadwal]    (/jadwal)    -> Filter: "Saya" | "Tim PJ" (is_pj_kegiatan) | "Semua" (is_global_monitor)
├── [Laporan]   (/laporan)   -> Daftar perjadin (default scope=mine&perjadin_only=true) + akses Dispensasi PPK
└── [Profil]    (/profil)    -> Info NIP/unit/satker, switch ke Desktop Admin, Keluar (perangkat ini / semua)
```

---

## 2. *Tap-Count Budget* (Target Maksimal Interaksi)

| Tugas Lapangan | Target Tap | Alur Terpendek |
| :--- | :---: | :--- |
| **Login SSO BPS (rIDM)** | **1 tap** | Buka `/login` → tap **Masuk dengan SSO BPS** → callback otomatis. |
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
- **Tab `Foto GPS`**: tombol kamera/galeri + koordinat GPS otomatis (`latitude`, `longitude`, `lokasi_label`, `tanggal`, `catatan`) + galeri foto terunggah lengkap dengan tombol hapus.
- **Tab `Isi Laporan`**:
  - Mode `Harian` (per tanggal atau hari kerja saja via `workdays_only=true`) atau `Periodik`.
  - **Sticky Action Bar** di bawah layar untuk **Simpan Draf** (`is_draft: true`), **Simpan & Rapikan AI** (`use_ai: true`), serta tautan **Cetak Laporan PDF F4** dan **Cetak ST (`dokumen.surat_tugas.url_cetak_efektif`)**.
- **Tab `Pencairan & SPTJM`**:
  - Banner `DeadlineBanner` mengikuti `kepatuhan_tenggat.status_tenggat` (`AMAN`, `MENDEKATI_BATAS`, `TERLAMBAT`, `SELESAI_DIAJUKAN`).
  - Jika `is_terlambat === true` dan belum diajukan: wajib input `alasan_keterlambatan`, tampilkan tombol **Cetak Template SPTJM** (PDF F4), dan input upload scan `sptjm_file` (PDF/JPG/PNG max 5 MB), lalu **Ajukan Pencairan**.

### G. `/dispensasi` (Khusus `can_approve_dispensasi`)
- Filter pill: `Menunggu PPK` | `Disetujui` | `Ditolak`.
- Tiap kartu menampilkan nama pegawai, kegiatan, tanggal tugas, `alasan_keterlambatan`, link lihat `sptjm_file_url`, serta dua tombol aksi: **Setujui Dispensasi** dan **Tolak Dispensasi**.

---

## 4. State Machine UI Wajib per Layar

Setiap layar data wajib menangani 6 kondisi secara eksplisit:
1. `loading`: tampilkan `SkeletonList` / `<SkeletonBlock>` Framework7 (`skeleton-text skeleton-effect-wave`) — hindari spinner penuh yang menggeser layout.
2. `empty`: tampilkan `EmptyState` dengan ikon tenang + CTA yang relevan (mis. *"Belum ada jadwal translok aktif"*).
3. `success`: render konten + badge status.
4. `error-422`: highlight field invalid dan tampilkan pesan validasi persis dari `errors`.
5. `offline`: tampilkan banner non-blocking *"Sedang offline — data terakhir ditampilkan; aksi simpan butuh koneksi internet"*.
6. `maintenance-503`: layar penuh ramah pengguna dengan tombol **Buka Dokter V Desktop (`VITE_ADMIN_URL`)**.
