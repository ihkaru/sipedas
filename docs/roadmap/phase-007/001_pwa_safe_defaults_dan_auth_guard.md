# 001. Default Aman PWA & Guard Auth/SSO (`503`)

> [!NOTE] **Metadata Modul**
> - **ID Modul**: `PLN-P007-001`
> - **Fase**: [Fase 007](README.md)
> - **Prioritas**: `P0`
> - **Status**: `COMPLETED`
> - **Dependensi**: `PLN-P005-003`, `PLN-P006-002`

---

## 1. Sasaran Modul
Memastikan aplikasi Dokter V aman dideploy ke produksi sebelum aplikasi PWA terpisah siap dengan menjadikan `PWA_ENABLED=false` dan `PWA_URL=''` sebagai default, serta menutup endpoint autentikasi/SSO PWA dengan HTTP `503` saat fitur PWA belum diaktifkan.

---

## 2. Masalah yang Diselesaikan
Sebelumnya, `config/pwa.php` menyetel `PWA_ENABLED=true` dan `PWA_URL=http://localhost:5173`, sementara pengecekan `config('pwa.enabled')` baru terpasang di middleware `EnsurePwaToken` (bukan di `login`, `exchange`, `startSso`, `completeSso`). Jika env produksi lupa disetel, *deep link* WhatsApp akan mengarah ke `localhost:5173` dan endpoint SSO PWA tetap terbuka.

---

## 3. Spesifikasi Teknis & Berkas Terdampak

### Berkas yang Ditambah / Diubah
- `config/pwa.php` — default `PWA_ENABLED=false` dan `PWA_URL=''`.
- `.env.example` — menyelaraskan default `PWA_ENABLED=false`, `PWA_URL=`, dan `PWA_ALLOWED_REDIRECT_URLS=`.
- `app/Http/Middleware/EnsurePwaToken.php` — menyelaraskan fallback `config('pwa.enabled', false)`.
- `app/Services/SuratTugas/TranslokDeepLinkService.php` — menyelaraskan fallback `config('pwa.enabled', false)`.
- `app/Http/Controllers/Api/Pwa/PwaAuthController.php` — fallback `config('pwa.enabled', false)` pada `config()` (tetap `200`), guard `503` pada `login()`, `exchange()`, `startSso()`, dan `completeSso()`, serta menghapus fallback `http://localhost:5173`.
- `tests/Feature/Api/PwaApiTest.php` — mengaktifkan `pwa.enabled=true` & `pwa.url` pada `setUp()`.
- `tests/Feature/Phase007TransitionGuardrailTest.php` — memverifikasi default dan status `503`/`400`/`200`.

---

## 4. Aturan Bisnis & *Edge Cases*
- `GET /api/pwa/auth/config` tetap mengembalikan `200` dengan `data.pwa_enabled = false` agar klien atau monitoring dapat mendeteksi status kesiapan PWA.
- Saat `PWA_ENABLED=false`, `TranslokDeepLinkService` otomatis memakai URL panel Filament Dokter V (`/a/...`).
- Saat `PWA_ENABLED=true` tetapi `PWA_URL` dan `PWA_ALLOWED_REDIRECT_URLS` masih kosong, `/pwa/sso/start` menolak dengan `400` tanpa fallback ke `localhost`.

---

## 5. Kriteria Penerimaan (*Acceptance Criteria*)
- [x] `config('pwa.enabled')` default `false`, `config('pwa.url')` default `''`, `config('pwa.allowed_redirect_urls')` default `[]`.
- [x] `login`, `exchange`, `sso/start`, `sso/complete`, dan route terlindungi `pwa.token` mengembalikan `503` saat `PWA_ENABLED=false`.
- [x] `TranslokDeepLinkService::isPwaActive()` mengembalikan `false` dan tidak menghasilkan URL `localhost:5173`.

---

## 6. Perintah Verifikasi

```bash
docker exec sikendis-app-run php artisan test tests/Feature/Phase007TransitionGuardrailTest.php tests/Feature/Api/PwaApiTest.php
docker exec sikendis-app-run ./vendor/bin/phpstan analyse --memory-limit=2G --no-progress
docker exec sikendis-app-run ./vendor/bin/pint --test config/pwa.php app/Http/Middleware/EnsurePwaToken.php app/Http/Controllers/Api/Pwa/PwaAuthController.php app/Services/SuratTugas/TranslokDeepLinkService.php
```
