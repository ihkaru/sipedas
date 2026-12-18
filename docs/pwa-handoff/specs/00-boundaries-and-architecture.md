# Batas Peran Sistem & Arsitektur PWA (`dokterv.dvlpid.my.id`)

---

## 1. Pembagian Peran: Dokter V Backend vs PWA Mobile

**Dokter V (Filament Desktop)** tetap menjadi *Single Source of Truth* untuk perencanaan kegiatan, matriks kuota, verifikasi keuangan, dan pencairan. **PWA (`dokterv.dvlpid.my.id`)** adalah pendamping lapangan yang ringkas dan cepat untuk eksekusi harian di HP.

| Domain / Tugas | Dokter V (Filament Desktop) | PWA (`dokterv.dvlpid.my.id`) |
|:---|:---:|:---:|
| Buat & edit `Kegiatan` (`has_translok`, `target_pengumpulan_at`, level lokasi) | **Ya (Utama)** | Tidak (baca daftar via `/master/kegiatan`) |
| Susun Matriks Alokasi Translok (Excel paste, impor Manmit, atur kuota) | **Ya (Utama)** | Tidak |
| Ajukan Surat Tugas **Mitra** & pengelolaan honor/SPK/BAST | **Ya (Utama)** | Tidak |
| Lihat sisa kuota & **Isi Tanggal Turun Lapangan** (Pegawai) | Ya (cadangan) | **Ya (Utama — Mobile)** |
| **Ubah Tanggal (`reschedule`) / Batalkan** ST 1 hari (`DIKIRIM`/`PERLU_REVISI`) | Ya | **Ya (Utama — Mobile)** |
| Tandai **Visum Dicap** saat di desa/kecamatan | Ya | **Ya (Utama — 1 Tap)** |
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
├── api/
│   ├── client.ts             # Fetch wrapper + Bearer token + handler 401/403/422/503
│   ├── auth.ts               # /api/pwa/auth/* & SSO redirect helper
│   └── queries.ts            # TanStack Query hooks (dashboard, alokasi, jadwal, penugasan, dispensasi, master)
├── types/
│   └── api.generated.ts      # Dihasilkan oleh openapi-typescript dari contracts/openapi.yaml
├── components/
│   ├── layout/               # AppShell, BottomNav, TopHeader, MaintenanceBanner
│   ├── ui/                   # StatusBadge, DeadlineBanner, ActionCard, BottomSheet, EmptyState, SkeletonCard
│   └── translok/             # CalendarDatePicker, CameraGpsCapture, LocationSelector, GroupPreviewBadge
├── features/
│   ├── auth/                 # LoginPage, SsoCallbackPage
│   ├── dashboard/            # HomePage (ringkasan tugas & jadwal terdekat)
│   ├── alokasi/              # AlokasiDetailPage (kalender pilih tanggal + lokasi)
│   ├── jadwal/               # JadwalListPage, JadwalDetailPage (visum, reschedule, collect, nudge)
│   ├── laporan/              # LaporanListPage, LaporanFormPage (foto GPS, AI polish, SPTJM, submit)
│   ├── dispensasi/           # DispensasiQueuePage (khusus PPK)
│   └── profil/               # ProfilPage, logout & logoutAll
└── utils/
    ├── imageCompression.ts   # Kompresi foto < 1.5 MB sebelum upload
    ├── scheduleGrouping.ts   # Pratinjau pengelompokan tanggal berurutan vs terpisah
    └── deepLink.ts           # Simpan/pulihkan target URL saat belum login
```

---

## 4. Kontrak Deep-Link WhatsApp & Cetak PDF

Notifikasi WhatsApp dari Dokter V mengirim tautan langsung ke domain PWA (`PWA_URL=https://dokterv.dvlpid.my.id`):

| Rute PWA | Dipicu dari WA / UI | Aksi Utama |
|:---|:---|:---|
| `/auth/callback?code=...` | Redirect dari rIDM SSO SAML | Tukar `code` via `POST /api/pwa/auth/exchange`, simpan token, redirect ke tujuan awal. |
| `/alokasi-translok/:id` | `T1`, `T2`, `T7` *(kuota belum lengkap)* | Pilih tanggal turun + lokasi + transportasi → `POST /jadwal`. |
| `/jadwal-translok/:id` | `T3`, `T4a`, `T4b`, `T6`, `T7` *(jadwal)* | 1-tap `Visum Dicap`, `Reschedule`, `Batal`, `Collect` (PJ), `Ingatkan` (PJ). |
| `/penugasan/:id/laporan` | `T5`, `T6`, `T8` *(laporan / SPTJM)* | Lengkapi laporan, AI polish, cetak PDF, SPTJM, dan **Ajukan Pencairan**. |
| `/penugasan/:id/laporan?tab=foto` | `T4b` *(di lokasi lapangan)* | Langsung buka panel unggah/kamera **Foto GPS**. |
| `/dispensasi` | `T9` *(PPK saat ada pengajuan telat)* | Daftar antrean `MENUNGGU_PPK` + tombol `Setujui` / `Tolak`. |

**URL Cetak Resmi Backend** *(buka dengan `<a target="_blank" rel="noopener">` ke domain backend, jangan fetch lewat JSON)*:
- Surat Tugas / SPD: `${API_BASE}/cetak/penugasan/{penugasan_id}` (atau `/cetak/penugasan-bersama/{penugasan_id}`)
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
  - `PATCH /api/pwa/jadwal-translok/{id}/reschedule` hanya mengubah `tanggal` (lokasi dan transportasi mengikuti jadwal sebelumnya).
  - `POST /api/pwa/jadwal-translok/{id}/visum-stamped` bersifat satu arah (belum tersedia endpoint *undo*).
  - `DELETE /api/pwa/penugasan/{id}/laporan-perjadin/photos` mengirim JSON body `{"path": "..."}` (pastikan wrapper HTTP tidak membuang body pada request `DELETE`).
