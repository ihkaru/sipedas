# 003. Fondasi REST API PWA Terisolasi (`/api/pwa/*`)

> [!NOTE] **Metadata Modul**
> - **ID Modul**: `PLN-P005-003`
> - **Fase**: [Fase 005](README.md)
> - **Prioritas**: `P0`
> - **Status**: `COMPLETED`
> - **Dependensi**: `PLN-P005-002`

---

## 1. Sasaran Modul

Menyediakan REST API khusus pengguna lapangan (PWA mobile terpisah) di bawah `/api/pwa/*` yang aman, mendukung login lokal maupun SSO SAML *one-time code exchange*, terisolasi penuh dari endpoint agent `/api/v1/*`, dan menerapkan otorisasi kepemilikan NIP serta peran secara ketat.

---

## 2. Masalah yang Diselesaikan

- Endpoint `/api/v1/*` dirancang untuk integrasi/coding agent menggunakan `X-API-KEY` dengan hak penuh lintas user sehingga berbahaya jika dipakai langsung oleh klien PWA pegawai biasa.
- Sebelumnya belum tersedia konfigurasi CORS, handler JSON untuk `api/*` tanpa header `Accept`, maupun endpoint API untuk alokasi translok, kalender `disabled_dates`, jadwal translok, unggah foto GPS, SPTJM, dan persetujuan dispensasi PPK.

---

## 3. Spesifikasi Teknis & Berkas Terdampak

- `config/cors.php`, `config/pwa.php`, `.env.example`, dan `bootstrap/app.php` (`pwa.token` alias + `shouldRenderJsonWhen` untuk `api/*`).
- `app/Http/Middleware/EnsurePwaToken.php` & `app/Http/Middleware/ApiKeyMiddleware.php` — token ability `['pwa']` diterima di `/api/pwa/*` dan ditolak `403` di `/api/v1/*`.
- `app/Http/Controllers/Api/Pwa/`:
  - `PwaAuthController.php` (`config`, `login`, `startSso`, `completeSso`, `exchange`, `me`, `logout`, `logoutAll`).
  - `PwaDashboardController.php`, `PwaAlokasiTranslokController.php`, `PwaJadwalTranslokController.php`, `PwaPenugasanController.php`, `PwaMasterController.php`.
- `app/Http/Resources/Api/Pwa/`: `PwaAlokasiTranslokResource.php`, `PwaJadwalTranslokResource.php`, `PwaPenugasanResource.php`.
- `routes/api.php`, `routes/web.php`, `docs/PWA_API.md`, dan `tests/Feature/Api/PwaApiTest.php`.

---

## 4. Aturan Bisnis & *Edge Cases*

- `redirect_uri` pada alur SSO `/pwa/sso/start` & `/pwa/sso/complete` divalidasi ketat (skema, host, port, dan batas prefix path) terhadap `PWA_ALLOWED_REDIRECT_URLS`.
- Kode SSO bersifat sekali pakai (*single-use* via `Cache::pull()`) dengan TTL default 120 detik.
- `logout-all` hanya mencabut token ber-ability `pwa`, tanpa memutus token agent `['*']`.
- Setiap resource mengecek kepemilikan NIP, peran PJ kegiatan, PPK (`canApproveDispensasi`), atau `isGlobalMonitor` sebelum memberi akses.

---

## 5. Kriteria Penerimaan (*Acceptance Criteria*)

- [x] `GET /api/pwa/auth/config` publik dan `GET /api/pwa/auth/me` tanpa token selalu mengembalikan JSON `401`.
- [x] Token `['pwa']` ditolak `403` pada `/api/v1/penugasan` dan `/api/v1/pegawais`.
- [x] Handshake SSO SAML *one-time code* menolak domain tidak terdaftar (`400`) dan menolak pemakaian ulang `code` (`401`).
- [x] Seluruh siklus jadwal, foto GPS, draft/upsert laporan, SPTJM, dispensasi PPK, dan collect teruji di `PwaApiTest`.

---

## 6. Perintah Verifikasi

```bash
php artisan route:list --path=api/pwa
php artisan test tests/Feature/Api/PwaApiTest.php
```
