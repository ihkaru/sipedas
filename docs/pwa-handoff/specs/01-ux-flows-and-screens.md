# Alur UX & Desain Layar PWA (`dokterv.dvlpid.my.id`)

Prinsip utama: **sesingkat mungkin di lapangan**. Pegawai BPS sering membuka PWA dari tautan WhatsApp sambil berdiri di kantor desa atau di perjalanan dengan sinyal terbatas.

---

## 1. Arsitektur Navigasi (4 Tab Bawah + Rute Kontekstual)

```text
Bottom Navigation (4 Tab Permanen — Selalu Terjangkau Ibu Jari)
├── [Beranda]   (/)          -> Kartu tugas mendesak, sisa kuota perlu diisi, jadwal terdekat, & antrean PJ/PPK
├── [Jadwal]    (/jadwal)    -> Filter: "Saya" | "Tim PJ" (jika is_pj_kegiatan) | "Semua" (jika is_global_monitor)
├── [Laporan]   (/laporan)   -> Daftar penugasan perjadin + status laporan + tenggat 1 bulan + akses Dispensasi PPK
└── [Profil]    (/profil)    -> Info NIP/unit/satker, switch ke Desktop Admin, Keluar (perangkat ini / semua)
```

---

## 2. *Tap-Count Budget* (Target Maksimal Interaksi)

| Tugas Lapangan | Target Tap | Alur Terpendek |
|:---|:---:|:---|
| **Login SSO BPS (rIDM)** | **1 tap** | Buka `/login` → tap **Masuk dengan SSO BPS** → callback otomatis. |
| **Tandai Visum Dicap (H-0)** | **1 tap** | Tap link WA `/jadwal-translok/:id` → langsung tap **Tandai Visum Sudah Dicap**. |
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
```text
+---------------------------------------+
| Halo, Budi Santoso             [6104] |
+---------------------------------------+
| [!] 2 Kuota Belum Diisi   [Isi Sekarang]
| [!] 1 Berkas Mendekati Batas [Lihat]  |
| [PPK] 3 Menunggu Dispensasi -> /dispensasi
| [PJ]  4 Berkas Belum Kumpul -> /jadwal?scope=pj
+---------------------------------------+
| Jadwal Terdekat                       |
| ┌───────────────────────────────────┐ |
| │ Sen, 21 Des • SPKRT 2027          │ |
| │ Kec. Mempawah Hilir • DISETUJUI   │ |
| │ [Visum Dicap]     [Upload Foto]   │ |
| └───────────────────────────────────┘ |
+---------------------------------------+
| Beranda | Jadwal | Laporan | Profil   |
+---------------------------------------+
```

### C. `/alokasi-translok/:id` (Pilih Tanggal & Lokasi)
```text
+---------------------------------------+
| <- Kembali   Isi Jadwal Translok      |
+---------------------------------------+
| Kegiatan: Survei SPKRT 2027           |
| Periode : 01 Des s.d. 31 Des 2026     |
| Kuota   : Terisi 1 / 4  (Sisa 3 hari) |
+---------------------------------------+
| Pilih Tanggal (abu-abu = libur/bentrok|
|  [ Kalender Bulanan Multi-Select ]    |
|  Terpilih: 21, 22, 24 Des (3 dari 3)  |
|  Pratinjau: Akan dibuat 2 Surat Tugas |
|  (21-22 Des digabung; 24 Des terpisah)|
+---------------------------------------+
| Lokasi (sesuai level_lokasi_pegawai)  |
|  [ Select Kecamatan / Desa / Tempat ] |
| Transportasi: [ Kendaraan Pribadi v ] |
+---------------------------------------+
| [  Simpan & Ajukan Surat Tugas (3)  ] |
+---------------------------------------+
```
*Catatan*: Jika `enforce_kuota_translok === false`, tampilkan info *"Mode Monitoring: kuota bersifat estimasi"*.

### D. `/jadwal-translok/:id` (Detail Jadwal)
- Header: Nama kegiatan, tanggal, nomor ST & SPD (`nomor_st`, `nomor_spd` — sembunyikan SPD jika `NON_SPPD`), status badge.
- Kartu aksi cepat (kondisional sesuai `permissions.*` dan `NON_SPPD`):
  - **Tandai Visum Sudah Dicap**: tampil hanya jika `permissions.can_mark_visum_stamped === true` *(backend otomatis bernilai `false` untuk `NON_SPPD` atau jika sudah dicap)*.
  - **Buka Laporan & Foto GPS**: menuju `/penugasan/:id/laporan`.
  - **Cetak ST/SPD**: buka `${API_BASE}/cetak/penugasan/{penugasan_id}` di tab baru.
  - **Ubah Tanggal (`Reschedule`)** & **Batalkan Jadwal**: tampil hanya jika `permissions.can_reschedule` / `can_cancel === true` *(ST 1 hari berstatus `DIKIRIM` / `PERLU_REVISI`)*.
  - **Aksi PJ/Bendahara**: **Tandai Sudah Dikumpulkan** (`permissions.can_mark_collected`) dan **Ingatkan via WA** (`permissions.can_remind`).

### E. `/penugasan/:id/laporan` (Tabs: `Foto GPS` | `Isi Laporan` | `Pencairan & SPTJM`)
- Mendukung query `?tab=foto` agar tautan `T4b` langsung membuka kamera.
- **Tab `Foto GPS`**: tombol kamera/galeri + koordinat GPS otomatis (`latitude`, `longitude`, `lokasi_label`, `tanggal`, `catatan`) + galeri foto terunggah lengkap dengan tombol hapus.
- **Tab `Isi Laporan`**:
  - Mode `Harian` (per tanggal atau hari kerja saja via `workdays_only=true`) atau `Periodik`.
  - Tombol **Simpan Draf** (`is_draft: true`), **Simpan & Rapikan dengan AI** (`use_ai: true`, opsional `preset_rute`), serta tautan **Cetak Laporan PDF F4**.
- **Tab `Pencairan & SPTJM`**:
  - Banner `DeadlineBanner` mengikuti `kepatuhan_tenggat.status_tenggat` (`AMAN`, `MENDEKATI_BATAS`, `TERLAMBAT`, `SELESAI_DIAJUKAN`).
  - Jika `is_terlambat === true` dan belum diajukan: wajib input `alasan_keterlambatan`, tampilkan tombol **Cetak Template SPTJM** (PDF F4), dan input upload scan `sptjm_file` (PDF/JPG/PNG max 5 MB), lalu **Ajukan Pencairan**.

### F. `/dispensasi` (Khusus `can_approve_dispensasi`)
- Filter pill: `Menunggu PPK` | `Disetujui` | `Ditolak`.
- Tiap kartu menampilkan nama pegawai, kegiatan, tanggal tugas, `alasan_keterlambatan`, link lihat `sptjm_file_url`, serta dua tombol aksi: **Setujui Dispensasi** dan **Tolak Dispensasi**.

---

## 4. State Machine UI Wajib per Layar

Setiap layar data wajib menangani 6 kondisi secara eksplisit:
1. `loading`: tampilkan `SkeletonCard` (hindari spinner penuh yang menggeser layout).
2. `empty`: tampilkan `EmptyState` dengan ikon tenang + CTA yang relevan (mis. *"Belum ada jadwal translok aktif"*).
3. `success`: render konten + badge status.
4. `error-422`: highlight field invalid dan tampilkan pesan validasi persis dari `errors`.
5. `offline`: tampilkan banner non-blocking *"Sedang offline — data terakhir ditampilkan; aksi simpan butuh koneksi internet"*.
6. `maintenance-503`: layar penuh ramah pengguna dengan tombol **Buka Dokter V Desktop (`VITE_ADMIN_URL`)**.
