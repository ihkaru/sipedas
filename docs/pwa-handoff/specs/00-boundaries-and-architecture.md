# Batas Peran Sistem & Arsitektur PWA (`dokterv.dvlpid.my.id`)

---

## 1. Pembagian Peran: Dokter V Backend vs PWA Mobile

**Dokter V (Filament Desktop)** tetap menjadi *Single Source of Truth* untuk perencanaan kegiatan, matriks kuota, verifikasi keuangan, dan pencairan. **PWA (`dokterv.dvlpid.my.id`)** adalah pendamping lapangan yang ringkas dan cepat untuk eksekusi harian di HP.

| Domain / Tugas | Dokter V (Filament Desktop) | PWA (`dokterv.dvlpid.my.id`) |
|:---|:---:|:---:|
| Buat & edit `Kegiatan`, `Rangkaian` (`kegiatan_manmits`), `Duplikat Kegiatan` (`1 Kegiatan = 1 Jenis ST`) | **Ya (Utama)** | Tidak (baca daftar via `/master/kegiatan`) |
| Susun Matriks Alokasi Translok (Excel paste, impor Manmit, atur kuota) | **Ya (Utama)** | Tidak |
| Ajukan **ST Bersama** campuran (`Matriks` / `Manmit` / `Paste Excel`), ST **Mitra**, & **Setujui/Tolak Grup** | **Ya (Utama)** | Tidak |
| Lihat sisa kuota & **Isi Tanggal Turun Lapangan** (Pegawai Matriks) | Ya (cadangan) | **Ya (Utama — Mobile)** |
| Pantau ST Non-Matriks / **ST Bersama** / Luar Kota di Beranda & **Lengkapi Laporan/Foto GPS** | Ya | **Ya (Utama — Mobile)** |
| **Ubah Tanggal (`reschedule`) / Batalkan** ST 1 hari (`DIKIRIM`/`PERLU_REVISI`) | Ya | **Ya (Utama — Mobile)** |
| Tandai **Visum Dicap** saat di desa/kecamatan | Ya | **Ya (Utama — 1 Tap)** |
| **Foto Cepat Lapangan** (tanpa pilih ST dulu → antrean offline → S3) | Tidak | **Ya (Utama — 1-Tap FAB `/kamera`)** |
| **Inbox Foto & Link ke Surat Tugas** (*Capture First, Organize Later*) | Ya (tampil otomatis di laporan setelah di-link) | **Ya (Utama — `/foto-lapangan`)** |
| **Ambil Foto GPS Lapangan**, susun & AI polish **Laporan Perjadin** | Ya | **Ya (Utama — Kamera + GPS)** |
| **Ajukan Pencairan**, isi alasan & unggah **SPTJM** jika terlambat >1 bulan | Ya | **Ya (Utama)** |
| **PJ Kegiatan**: pantau tunggakan, **Ingatkan WA**, tandai **Sudah Dikumpulkan** | Ya | **Ya (Mobile-friendly)** |
| **PPK**: setujui / tolak **Dispensasi Keterlambatan** | Ya | **Ya (Mobile-friendly)** |
| Verifikasi pembayaran **Sipancong** (`/a/pembayaran`), Master Wilayah, Pengaturan WA | **Ya (Utama)** | Tidak |
| Cetak PDF resmi (ST, SPD, Laporan Perjadin F4, SPTJM F4) | **Ya (Server PDF)** | Buka URL `/cetak/...` di tab baru |

---

## 2. Peran Pengguna & `capabilities`

Jangan menebak hak akses hanya dari nama role; gunakan `user.capabilities` dari `/api/pwa/auth/me` (dan `/login`, `/exchange`) serta objek `permissions` pada setiap item resource:

| Capability / Role | Hak Akses di PWA |
|:---|:---|
| **Pegawai** *(semua user ber-NIP)* | Lihat dashboard pribadi, alokasi (`scope=mine`), isi tanggal, reschedule/batal jadwal 1 hari, tandai visum dicap, upload foto GPS, isi laporan, ajukan pencairan/SPTJM. |
| **`capabilities.is_pj_kegiatan`** | Semua hak Pegawai + tab/filter **Pantau Tim (`scope=pj`)**: melihat alokasi/jadwal/penugasan kegiatan yang dipimpinnya, menekan **Ingatkan** (cooldown 24 jam), dan **Tandai Dikumpulkan**. |
| **`capabilities.can_approve_dispensasi`** *(PPK / Super Admin)* | Akses halaman `/dispensasi` (`GET /api/pwa/dispensasi` + putuskan `DISETUJUI`/`DITOLAK`). |
| **`capabilities.is_global_monitor`** *(Super Admin / Operator Umum / Bendahara / Kepala Satker / PPSPM / PPK)* | Dapat memakai filter `scope=all` dan menandai **Sudah Dikumpulkan**. |

---

## 3. Arsitektur Frontend & Struktur Folder yang Disarankan

```text
src/
├── main.ts               # Framework7.use(Framework7Svelte), import CSS bundle, mount(App)
├── App.svelte            # <App theme="auto" {routes}> + <View main browserHistory ...> + <Toolbar tabbar>
├── routes.ts             # Definisi rute Framework7 (/, /jadwal, /laporan, /profil, /alokasi-translok/:id, dll.)
├── styles/
│   └── app.css           # Override CSS vars Framework7 (--f7-theme-color: #0D9488, dll.) dari design-tokens.json
├── api/
│   ├── client.ts         # Fetch wrapper + Bearer token + handler 401/403/422/503
│   └── auth.ts           # /api/pwa/auth/* & SSO redirect helper
├── stores/               # Svelte 5 runes stores (.svelte.ts): auth, dashboard, alokasi, jadwal, penugasan, dispensasi, master
├── types/
│   └── api.generated.ts  # Dihasilkan oleh openapi-typescript dari contracts/openapi.yaml
├── components/
│   ├── layout/           # AppTabbar.svelte (<Toolbar tabbar icons bottom>), MaintenanceView.svelte
│   ├── ui/               # StatusBadge.svelte, GroupBadge.svelte, DeadlineBanner.svelte, StepProgressBar.svelte, FilterChipRow.svelte, EmptyState.svelte, SkeletonList.svelte
│   └── translok/         # CalendarDatePicker.svelte, CameraGpsCapture.svelte, ManualOverrideSheet.svelte, LocationSelector.svelte
├── pages/
│   ├── LoginPage.svelte
│   ├── SsoCallbackPage.svelte
│   ├── HomePage.svelte
│   ├── KameraPage.svelte         # Foto-first capture tanpa pilih ST (FAB)
│   ├── FotoInboxPage.svelte      # Inbox foto S3 belum terkait -> link ke ST
│   ├── AlokasiDetailPage.svelte
│   ├── JadwalListPage.svelte
│   ├── JadwalDetailPage.svelte
│   ├── LaporanListPage.svelte
│   ├── LaporanFormPage.svelte
│   ├── DispensasiQueuePage.svelte
│   └── ProfilPage.svelte
└── utils/
    ├── imageCompression.ts   # Kompresi foto < 1.5 MB sebelum upload
    ├── watermarkCanvas.ts    # Overlay cap GPS + timestamp kontras tinggi
    ├── exifReader.ts         # Prefill GPS & waktu asli saat ambil foto dari galeri
    ├── offlinePhotoQueue.ts  # Antrean IndexedDB idempoten (client_uuid) + retry online
    ├── tapUnlock.ts          # Utilitas gestur 7-tap toggle (buka/tutup + timeout 2.5s)
    ├── scheduleGrouping.ts   # Pratinjau pengelompokan tanggal berurutan vs terpisah
    └── deepLink.ts           # Simpan/pulihkan target URL saat belum login
```

*Catatan Routing*: Gunakan **1 `<View main url="/">`** dengan `browserHistory: true`, `browserHistorySeparator: ''`, `browserHistoryRoot: ''`, dan `browserHistoryInitialMatch: true` agar 6 deep-link WA dan `/auth/callback` bekerja langsung tanpa hash `#!`.

---

## 4. Kontrak Deep-Link WhatsApp & Cetak PDF

Notifikasi WhatsApp dari Dokter V mengirim tautan langsung ke domain PWA (`PWA_URL=https://dokterv.dvlpid.my.id`):

| Rute PWA | Dipicu dari WA / UI | Aksi Utama |
|:---|:---|:---|
| `/auth/callback?code=...` | Redirect dari rIDM SSO SAML | Tukar `code` via `POST /api/pwa/auth/exchange`, simpan token, redirect ke tujuan awal. |
| `/alokasi-translok/:id` | `T1`, `T2`, `T7` *(kuota belum lengkap)* | Pilih tanggal turun + lokasi + transportasi → `POST /jadwal`. |
| `/jadwal-translok/:id` | `T3` *(jika belum terhubung ST)*, `T4a`/`T4b` *(jika belum terhubung ST)*, `T5`/`T6` *(jika belum terhubung ST)*, `T7` *(jadwal)* | 1-tap `Visum Dicap`, `Reschedule`, `Batal`, `Collect` (PJ), `Ingatkan` (PJ). |
| `/penugasan/:id/laporan` | `T3` *(jika `requires_visum=false`)*, `T5`, `T6`, `T8`, `T9` *(hasil)* | Lengkapi laporan, AI polish, cetak PDF, SPTJM, dan **Ajukan Pencairan**. |
| `/penugasan/:id/laporan?tab=foto` | `T4a`, `T4b` *(saat sudah terhubung ST)* | Langsung buka panel kamera **Foto GPS** + pemilih **Galeri S3 belum terkait**. |
| `/kamera` | FAB **Foto** (dari tab mana pun) | Ambil foto cepat tanpa pilih ST → GPS + timestamp otomatis → IndexedDB queue → S3. |
| `/foto-lapangan` | Beranda / Tab Laporan | Inbox foto tersimpan di S3 (`UNLINKED`) → hubungkan ke ST dengan saran tanggal/lokasi. |
| `/dispensasi` | `T9` *(PPK saat ada pengajuan telat)* | Daftar antrean `MENUNGGU_PPK` + tombol `Setujui` / `Tolak`. |

**URL Cetak Resmi Backend** *(buka dengan `<Link external target="_blank" rel="noopener" href={...}>` ke domain backend agar tidak dicegat Framework7 Router, jangan fetch lewat JSON)*:
- Surat Tugas / SPD: gunakan `dokumen.surat_tugas.url_cetak_efektif` (pada `PwaPenugasan`) atau `penugasan.url_cetak` (pada `PwaJadwalTranslok`) — backend otomatis memilih `${API_BASE}/cetak/penugasan-bersama/{penugasan_id}` bila anggota grup > 1, atau `${API_BASE}/cetak/penugasan/{penugasan_id}` bila tunggal.
- Laporan Perjadin PDF F4: `${API_BASE}/cetak/laporan-perjadin/{penugasan_id}?format=pdf`
- SPTJM Keterlambatan PDF F4: `${API_BASE}/cetak/laporan-perjadin/{penugasan_id}/sptjm?format=pdf`

---

## 5. Penanganan Status HTTP & Keamanan Token

- Simpan Bearer token di `localStorage` (`dokterv_pwa_token`) dan kirim header `Authorization: Bearer <token>` + `Accept: application/json`.
- **`503`**: Tampilkan pesan *"Layanan PWA sedang dinonaktifkan sementara"* dan tombol buka Dokter V Desktop (`VITE_ADMIN_URL`).
- **`401`**: Hapus token lokal, simpan `pathname + search` ke `sessionStorage` (`dokterv_redirect_after_login`), arahkan ke `/login`.
- **`403`**: Tampilkan pesan izin dari server tanpa memaksa retry.
- **`422`**: Render pesan `errors` di bawah field terkait (atau alert banner jika error kuota/bentrok).
- **Idempotency**: Kirim header `Idempotency-Key: <uuid>` pada `POST/PUT/PATCH /penugasan/{id}/laporan-perjadin` untuk mencegah pengiriman ganda saat sinyal seluler putus-nyambung.
- **Catatan Perilaku Kontrak**:
  - `GET /api/pwa/dashboard` mengembalikan `upcoming_jadwals` (jadwal Matriks) dan `upcoming_penugasans` (ST Perjadin/Translok non-Matriks seperti Pelatihan Hotel, Luar Kota, ST Bersama) tanpa duplikasi.
  - `GET /api/pwa/penugasan?scope=mine` hanya menampilkan penugasan milik pengguna (`nip = user`); gunakan `scope=pj` untuk memantau kegiatan yang dipimpin atau `include_submitted=true` jika ingin melihat pengajuan buatan sendiri untuk orang lain.
  - Setiap Pegawai dalam **ST Bersama** mengisi **1 laporan perjadin per `penugasan_id`** miliknya sendiri.
  - `PATCH /api/pwa/jadwal-translok/{id}/reschedule` hanya mengubah `tanggal` (lokasi dan transportasi mengikuti jadwal sebelumnya).
  - `POST /api/pwa/jadwal-translok/{id}/visum-stamped` bersifat satu arah (belum tersedia endpoint *undo*).
  - `DELETE /api/pwa/penugasan/{id}/laporan-perjadin/photos` mengirim JSON body `{"path": "..."}` (pastikan wrapper HTTP tidak membuang body pada request `DELETE`).

### Alur SSO rIDM (Tanpa Secret / Tanpa Client ID di PWA)

PWA `dokterv.dvlpid.my.id` memakai pola **BFF SAML Relay + One-Time Code (120 detik)** melalui backend Dokter V, sehingga **tidak memerlukan registrasi klien terpisah di IdP/rIDM dan tidak menyimpan `client_id`, `client_secret`, ataupun private key** di kode frontend (aman untuk repositori publik).

1. Saat boot atau di `/login`, panggil `GET /api/pwa/auth/config` untuk membaca `data.sso_enabled`, `data.password_login_enabled`, dan `data.sso_start_url`.
2. Saat tombol **Masuk dengan SSO BPS** ditekan, lakukan navigasi browser penuh (`window.location.assign(...)` — **bukan** `fetch` / XHR):
   ```ts
   const callbackUrl = `${window.location.origin}/auth/callback`;
   window.location.assign(`${ssoStartUrl}?redirect_uri=${encodeURIComponent(callbackUrl)}`);
   ```
3. Backend mengarahkan browser ke IdP rIDM, memverifikasi SAML assertion di `/saml/acs`, lalu mengarahkan kembali ke `/auth/callback`:
   - **Berhasil**: `?code=<one_time_code>` → tukar dalam `<= 120` detik via `POST /api/pwa/auth/exchange` (`{ code, device_name }`), simpan Bearer token, lalu bersihkan query parameter dengan `f7router.navigate(target, { reloadAll: true, clearPreviousHistory: true })`.
   - **Gagal pada SAML**: `?error=...&error_description=...` (kode: `user_not_found`, `saml_verification_failed`, `saml_unauthenticated`, `saml_error`) atau `401` saat `exchange` kedaluwarsa → tampilkan pesan error di `/login`.
4. **Origin Callback Terdaftar di Staging**: `https://dokterv.dvlpid.my.id`, `https://dokterv-stg.dvlpid.my.id`, `http://localhost:5173`, dan `http://127.0.0.1:5173` (origin lain ditolak `400`).
5. **Logout**: `POST /api/pwa/auth/logout` mencabut token Sanctum perangkat ini (sesi SSO browser tetap aktif); `POST /api/pwa/auth/logout-all` mencabut seluruh token PWA; untuk keluar penuh dari sesi SSO (atau ganti akun rIDM), arahkan browser ke `${API_BASE}/saml/logout`.

---

## 6. Arsitektur *Foto-First* & Penyimpanan Shared S3 Core (`dokterv`)

> [!NOTE] **Status Backend (`Phase 012` — Implemented)**
> - **Direct ST upload**: `POST/DELETE /api/pwa/penugasan/{id}/laporan-perjadin/photos` (langsung terikat ke 1 ST).
> - **Foto-First S3 Inbox (`Phase 012`)**: `/api/pwa/field-photos*` (termasuk `POST /link-batch` dan signed preview `/media/field-photos/{id}/{filename}`) untuk **RustFS Shared S3 Core (`s3-core:9000`, bucket `dokterv`)**.

### A. Mengapa Upload Tidak Memegang Key S3 di Browser
1. `http://s3-core:9000` hanya dapat diakses di dalam jaringan Docker internal Coolify (bukan internet publik).
2. PWA adalah *public client* — menaruh `S3_ACCESS_KEY` / `S3_SECRET_KEY` di `VITE_*` membocorkan seluruh bucket.
3. **Pola Direkomendasikan (Backend Relay)**:
   ```text
   [PWA /kamera]
       │  (offline / sinyal buruk)
       ▼
   [IndexedDB Queue]  ──(saat online, idempoten via client_uuid)──►  POST /api/pwa/field-photos
                                                                          │
                                                                          ▼
                                                                 [Dokter V Backend]
                                                                  ├─ Storage::disk('s3') -> bucket: dokterv
                                                                  │   prefix: field-photos/{nip}/{YYYY}/{MM}/{uuid}.jpg (private)
                                                                  └─ Tabel DB: field_photos (status=UNLINKED + provenance)
   ```
   *(Opsi masa depan jika S3 kelak diekspos via TLS publik dengan CORS ketat: presigned PUT ber-TTL pendek `5 menit` via `POST /api/pwa/field-photos/presign` → `PUT` langsung ke S3 → `POST /confirm`.)*

### B. Provenance Metadata & Anti-Tamper Audit Trail
Setiap foto lapangan wajib memisahkan **fakta tangkapan asli** dari **nilai tampilan/efektif** agar penyesuaian manual untuk kasus GPS indoor meleset atau *backfill* foto kamera bawaan tetap dapat diaudit:

| Kelompok | Field | Keterangan |
| :--- | :--- | :--- |
| **Asal Perangkat/EXIF** *(immutable bila tersedia)* | `captured_at`, `device_latitude`, `device_longitude`, `accuracy_m`, `sha256` | Dicatat otomatis saat jepret atau dibaca dari EXIF galeri. |
| **Nilai Efektif** *(dicetak di watermark & laporan)* | `effective_taken_at`, `effective_latitude`, `effective_longitude`, `alamat_terdeteksi` | Default sama dengan asal; dapat diubah lewat sheet 7-tap. |
| **Provenance** | `coord_source` (`GPS_DEVICE`\|`EXIF`\|`MANUAL_ADJUSTED`), `time_source` (`DEVICE_CLOCK`\|`EXIF`\|`MANUAL_ADJUSTED`), `is_manual_override` | Penanda audit untuk backend; bukan sekadar flag UI. |

### C. Strategi Offline (Wajib Kompatibel Android & iOS Safari)
- Simpan blob terkompresi (`< 1.5 MB`) + metadata + `client_uuid` di **IndexedDB** saat offline atau request timeout.
- Picu upload ulang otomatis pada event `window.addEventListener('online', ...)` dan saat aplikasi dibuka (`visibilitychange`), plus tombol **Kirim Ulang** manual di `/foto-lapangan`. *(Jangan bergantung penuh pada Background Sync API karena iOS Safari belum mendukungnya.)*
- Gunakan `client_uuid` sebagai kunci idempotensi di server sehingga retry saat sinyal putus-nyambung tidak pernah menduplikasi objek S3.
- Sajikan URL foto lewat *temporary presigned GET* atau endpoint proxy backend (karena bucket `dokterv` bersifat **private**).
