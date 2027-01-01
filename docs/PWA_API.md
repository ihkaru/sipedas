# Dokter V — PWA Companion REST API (`/api/pwa/*`)

Dokumen ini menjelaskan fondasi REST API untuk aplikasi PWA mobile terpisah yang berinteraksi dengan backend **Dokter V**.

> [!NOTE] **Paket Handoff Frontend (`dokterv.dvlpid.my.id`)**
> Untuk kontrak mesin **OpenAPI 3.1**, `AGENTS.md` frontend, design tokens, dan spesifikasi layar UX/UI siap pakai AGY CLI, lihat [docs/pwa-handoff/README.md](pwa-handoff/README.md).

---

## 1. Arsitektur Single Source of Truth (Tanpa Redundansi)

1. **Penyimpanan Foto, GPS, & Catatan Lapangan Terpusat**
   - `jadwal_transloks` adalah pointer jadwal ringan (`alokasi_translok_id`, `penugasan_id`, `tanggal`, lokasi, transportasi, status pengumpulan).
   - Seluruh foto dokumentasi lapangan, koordinat GPS (`latitude`, `longitude`, `koordinat`), `taken_at`, `lokasi_label`, dan catatan disimpan terpusat di `laporan_perjadins` (`foto_dokumentasi` + `isi_kegiatan.foto_metadata`).
2. **Sinkronisasi Status Pengumpulan & Pencairan**
   - Ketika seluruh jadwal aktif pada suatu `penugasan_id` telah ditandai dikumpulkan (`POST /api/pwa/jadwal-translok/{id}/collect`), backend otomatis:
     - Menutup countdown tenggat 1 bulan (`laporan_perjadins.diajukan_pencairan_at` bila masih kosong).
     - Memajukan `riwayat_pengajuans.status` menjadi `STATUS_PENGAJUAN_DIKUMPULKAN` (jika sebelumnya `DISETUJUI` atau `DICETAK`).
3. **Isolasi Token & Otorisasi**
   - `/api/pwa/*` memakai Laravel Sanctum (`auth:sanctum` + middleware `pwa.token`) dengan token ability `["pwa"]`.
   - Token `["pwa"]` **ditolak (`403`)** pada `/api/v1/*` (yang ditujukan untuk integrasi/coding agent).
   - Setiap endpoint `/api/pwa/*` memvalidasi kepemilikan NIP atau peran (Pegawai, PJ Kegiatan, PPK, Bendahara, Global Monitor).

---

## 2. Konfigurasi Environment (`.env`)

```dotenv
# Default bawaan repositori adalah PWA_ENABLED=false dan PWA_URL kosong; aktifkan saat PWA siap:
PWA_ENABLED=true
PWA_URL=https://pwa.example.com
PWA_ALLOWED_REDIRECT_URLS=https://pwa.example.com,http://localhost:5173
PWA_TOKEN_TTL_MINUTES=43200
PWA_SSO_CODE_TTL_SECONDS=120

CORS_ALLOWED_ORIGINS=https://pwa.example.com,http://localhost:5173
CORS_ALLOWED_ORIGINS_PATTERNS=
CORS_SUPPORTS_CREDENTIALS=true
```

> [!NOTE] **Perilaku Saat `PWA_ENABLED=false`**
> Endpoint `GET /api/pwa/auth/config` tetap mengembalikan `200` (`pwa_enabled: false`), sedangkan `POST /api/pwa/auth/login`, `POST /api/pwa/auth/exchange`, `GET /pwa/sso/start`, `GET /pwa/sso/complete`, dan seluruh route ber-middleware `pwa.token` mengembalikan HTTP `503`.

---

## 3. Alur Autentikasi PWA

### A. Cek Mode Autentikasi
- `GET /api/pwa/auth/config` (publik)
  - Mengembalikan `auth_mode` (`sso_saml` | `hybrid` | `email_password`), `password_login_enabled`, `sso_enabled`, `sso_start_url`, dan metadata `satker`.

### B. Login Email & Password (`hybrid` / `email_password`)
- `POST /api/pwa/auth/login`
  - Body JSON: `{ "email": "...", "password": "...", "device_name": "pwa-android" }`
  - Mengembalikan `token` (`Bearer`), `expires_at`, `user` (termasuk `roles`, `capabilities`, `pegawai`), dan `satker`.
  - Ditolak dengan `403` apabila `AUTH_MODE=sso_saml`.

### C. Login SSO SAML 2.0 (One-Time Code Exchange)
1. PWA mengarahkan browser ke:
   `GET /pwa/sso/start?redirect_uri=https://pwa.example.com/auth/callback`
   *(hanya `redirect_uri` yang cocok dengan `PWA_ALLOWED_REDIRECT_URLS` yang diterima)*.
2. Dokter V menjalankan SSO SAML (`rIDM`), lalu mengarahkan kembali ke `redirect_uri?code=<one-time-code>`.
3. PWA menukar `code` (sekali pakai, TTL default 120 detik) menjadi Sanctum Bearer token:
   `POST /api/pwa/auth/exchange` dengan body `{ "code": "...", "device_name": "pwa-ios" }`.

### D. Profil & Sesi Token
- `GET /api/pwa/auth/me`
- `POST /api/pwa/auth/logout` — mencabut token aktif saat ini.
- `POST /api/pwa/auth/logout-all` — mencabut seluruh token ber-ability `pwa` milik user (tanpa mencabut token agent `/api/v1`).

---

## 4. Katalog Endpoint (`/api/pwa/*`)

Semua endpoint di bawah ini wajib menyertakan header `Authorization: Bearer <token>`.

### Dashboard
- `GET /api/pwa/dashboard` — ringkasan jatah translok, tenggat laporan perjadin, antrean PJ/PPK, dan 5 jadwal terdekat.

### Alokasi & Pengajuan Jadwal Translok
- `GET /api/pwa/alokasi-translok?scope=mine|pj|all&active_only=1&only_incomplete=0&q=` *(menyertakan `kegiatan.target_pengumpulan_at`)*
- `GET /api/pwa/alokasi-translok/{id}` — detail alokasi, daftar jadwal aktif, `occupied_dates`, `libur_dates`, `disabled_dates`, opsi transportasi.
- `POST /api/pwa/alokasi-translok/{id}/jadwal` — pilih tanggal turun lapangan; otomatis menggabungkan tanggal berurutan menjadi 1 ST dan memvalidasi anti-dobel-translok Pegawai.
- `POST /api/pwa/alokasi-translok/{id}/remind` — kirim pengingat WA manual ke pegawai yang belum melengkapi kuota tanggal (khusus PJ Kegiatan / Bendahara / Admin; *cooldown* 24 jam).

### Jadwal Translok & Pengumpulan Berkas
- `GET /api/pwa/jadwal-translok?scope=mine|pj|all&kegiatan_id=&sudah_dikumpulkan=&has_laporan=&from=&to=&q=&per_page=20` *(menyertakan `visum_dicap_at`)*
- `GET /api/pwa/jadwal-translok/disabled-dates?alokasi_translok_id=&jenis_surat_tugas=`
- `GET /api/pwa/jadwal-translok/{id}`
- `PATCH|PUT /api/pwa/jadwal-translok/{id}/reschedule` — ubah tanggal (`{ "tanggal": "YYYY-MM-DD" }`).
- `DELETE /api/pwa/jadwal-translok/{id}` — batalkan jadwal (& ST 1 hari jika masih `DIKIRIM`/`PERLU_REVISI`).
- `POST /api/pwa/jadwal-translok/{id}/collect` — tandai berkas dikumpulkan (khusus PJ Kegiatan / Bendahara / Super Admin).
- `POST /api/pwa/jadwal-translok/{id}/remind` — kirim pengingat WA manual untuk jadwal yang belum dikumpulkan (khusus PJ / Bendahara / Admin; *cooldown* 24 jam).
- `POST /api/pwa/jadwal-translok/{id}/visum-stamped` — tandai lembar visum sudah dicap di lokasi (khusus tugas SPPD).

### Penugasan, Laporan Perjadin, Foto Lapangan, & SPTJM
- `GET /api/pwa/penugasan?scope=mine|pj|all&status=&jenis_surat_tugas=&perjadin_only=1&has_laporan=&kegiatan_id=&tahun=&bulan=&q=&updated_since=&per_page=20` *(opsional `updated_since=<ISO-8601>` untuk delta sync)*
- `GET /api/pwa/penugasan/{id}`
- `GET /api/pwa/penugasan/{id}/laporan-perjadin?workdays_only=0` *(mengembalikan header `ETag` & `data.version_etag`; mendukung `If-None-Match` -> `304 Not Modified`)*
- `POST /api/pwa/penugasan/{id}/laporan-perjadin/check` (mendukung `is_draft=true`)
- `POST|PUT|PATCH /api/pwa/penugasan/{id}/laporan-perjadin` (mendukung `Idempotency-Key` dengan header `X-Idempotency-Replayed: true` saat replay, `If-Match` -> `412 Precondition Failed` saat konflik versi, `is_draft`, `foto_files[]`, `foto_base64[]`, `sptjm_file`, `use_ai`).
  - **Fallback Manual & Re-AI**: Jika `use_ai=true` dan layanan AI gagal/mati, data manual (`harian`, `periodik`, atau `tabel_kegiatan`) tetap tersimpan aman (`200/201`) dengan `ai_used=false` dan pesan di `ai_error`. Jika pegawai sudah mengisi sebagian/seluruh laporan secara manual, kirim ulang `use_ai=true` (dengan payload manual ataupun `{ "use_ai": true }` terhadap draf tersimpan) untuk merapikannya kembali via AI tanpa kehilangan `foto_metadata`.
- `POST /api/pwa/penugasan/{id}/laporan-perjadin/photos` — unggah 1 foto lapangan (multipart `foto` + opsional `taken_at`, `latitude`, `longitude`, `koordinat`, `lokasi_label`, `tanggal`, `catatan`).
- `DELETE /api/pwa/penugasan/{id}/laporan-perjadin/photos` — hapus foto (`{ "path": "laporan-perjadin/..." }`).
- `POST /api/pwa/penugasan/{id}/laporan-perjadin/sptjm` — simpan alasan & scan SPTJM keterlambatan (`multipart` `sptjm_file`).
- `POST /api/pwa/penugasan/{id}/laporan-perjadin/submit` — ajukan pencairan (wajib `alasan_keterlambatan` jika lewat batas 1 bulan).
- `POST /api/pwa/penugasan/{id}/laporan-perjadin/dispensasi` — keputusan PPK (`{ "decision": "DISETUJUI" | "DITOLAK" }`).
- `GET /api/pwa/dispensasi?status=MENUNGGU_PPK` — antrean persetujuan dispensasi PPK.

### Master & Referensi
- `GET /api/pwa/master/options` — enum jenis ST, transportasi, level penugasan, status pengajuan/dispensasi, info satker.
- `GET /api/pwa/master/wilayah?level=kabkot|kecamatan|desa&kec_id=&q=`
- `GET /api/pwa/master/preset-rute?kecamatan=&include_visum_sppd=1` *(set `0` untuk `NON_SPPD` agar template langkah tanpa frasa `"cap visum SPPD"`)*
- `GET /api/pwa/master/kegiatan?has_translok=1&active_only=0&q=&per_page=30`

### Pembaruan Sinkronisasi Fase 010 (Aditif / *Non-Breaking*)
- `GET /api/pwa/dashboard` menambahkan `upcoming_penugasans` untuk menampilkan ST SPPD atau `NON_SPPD` ber-translok aktif/mendatang di luar `jadwal_transloks` (mis. Pelatihan Hotel `Paket Meeting`, Perjadin Luar Kota, ST Bersama).
- `GET /api/pwa/penugasan?scope=mine` kini ketat memfilter `nip = user` (opsional `include_submitted=true` bila ingin menyertakan pengajuan yang dibuat untuk orang lain).
- `PwaAlokasiTranslokResource` menyertakan `rangkaian_nama`, `requires_visum` (`true` untuk SPPD & `NON_SPPD` ber-translok; `false` untuk `NON_SPPD` tanpa translok), `requires_spd` (`true` hanya untuk SPPD), `requires_transportasi`, dan `default_transportasi` (fallback level lokasi: `LEVEL_PENUGASAN_KECAMATAN`).
- `PwaPenugasanResource` dan `PwaJadwalTranslokResource` menyertakan metadata tim (`grup_member_count`, `is_surat_tugas_bersama`, `requires_visum`, `requires_spd`, dan `url_cetak_efektif` / `url_cetak` yang otomatis memilih `/cetak/penugasan-bersama/{id}` bila anggota > 1).

### Standar Transport & Offline-First PWA (Desember 2026)
- **Correlation & Clock Skew**: Seluruh respons `/api/pwa/*` menyertakan header `X-Request-Id` dan `X-Server-Time` (ISO-8601).
- **Optimistic Concurrency Control (`ETag` / `If-Match`)**: `GET` & `POST|PUT|PATCH` `/api/pwa/penugasan/{id}/laporan-perjadin` mengembalikan header `ETag` (`data.version_etag`). Kirim `If-Match: <etag>` saat sync offline untuk mencegah *silent overwrite* (server merespons `412 Precondition Failed` dengan `current_etag` & `server_data` untuk UI resolusi konflik).
- **Error Metadata (RFC 9457 Compatible)**: Respons error `4xx`/`5xx` dari `/api/pwa/*` menyertakan `request_id`, `problem_type` (`urn:sipedas:error:*`), dan `retryable` (`boolean`) agar antrean outbox PWA tahu apakah request aman di-retry otomatis atau perlu intervensi user.
- **Delta Sync (`updated_since`)**: `GET /api/pwa/penugasan` dan `GET /api/pwa/field-photos` mendukung query `?updated_since=<ISO-8601>` untuk sinkronisasi inkremental hemat kuota.
