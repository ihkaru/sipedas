---
name: dokterv-pwa-builder
description: >-
  Guides development of the Dokter V Mobile Companion PWA (dokterv.dvlpid.my.id)
  using Framework7 Svelte (Framework7 v9 + Svelte 5 runes & snippets) against the
  /api/pwa/* OpenAPI 3.1 contract. Use when scaffolding the PWA repo, generating
  TypeScript types, implementing SSO SAML one-time code auth, building translok
  scheduling/visum/GPS photo/laporan/SPTJM/dispensasi screens, or configuring
  Coolify SPA deployment (do not use for backend Laravel edits or /api/v1/*).
metadata:
  version: "1.4.0"
  api_contract: "contracts/openapi.yaml"
---

# Dokter V PWA Builder Skill

Gunakan skill ini setiap kali menginisialisasi atau menambah fitur pada repositori frontend PWA **Dokter V** agar tetap 100% sinkron dengan kontrak backend dan prinsip UX mobile-first.

---

## 1. Alur Kerja Wajib Sebelum Menulis Kode

1. **Sinkronkan & Generate Tipe API**:
   - Baca endpoint terkait di `contracts/openapi.yaml`.
   - Pastikan `src/types/api.generated.ts` terbaru dengan `npm run generate:api`.
2. **Cek Batas Fitur & Izin**:
   - Verifikasi apakah fitur masuk lingkup PWA di `specs/00-boundaries-and-architecture.md`.
   - Gunakan `user.capabilities` (`is_global_monitor`, `can_approve_dispensasi`, `is_pj_kegiatan`) dan `permissions.*` dari payload resource (`can_submit`, `can_reschedule`, `can_cancel`, `can_mark_collected`, `can_mark_visum_stamped`, `can_remind`, `can_edit_laporan`, `can_approve_dispensasi`) — jangan hardcode logika role di frontend.
3. **Ikuti Alur Layar, Framework7-First, & Svelte 5 Runes**:
   - Rujuk `specs/01-ux-flows-and-screens.md` untuk wireframe dan *tap-count budget*.
   - Gunakan token dari `contracts/design-tokens.json` (sebagai CSS variables Framework7 di `src/styles/app.css`) dan komponen `framework7-svelte` v9 dari `specs/02-ui-design-system.md` (dilarang *hand-roll* `<dialog>`, `<button>` polos, atau tab kustom).
   - Wajib sintaks **Svelte 5 only** (`$state`, `$derived`, `$effect`, `$props()`, `$bindable()`, `{#snippet}`, event camelCase `onClick`/`onChange`/`onSubmit`; dilarang `export let`, `slot="..."`, `on:click`). Jika skill `framework7-svelte` / CLI `f7kit` terpasang, rujuk demo Kitchen Sink & jalankan `f7kit audit --staged --json`.
   - Inisialisasi `Framework7.use(Framework7Svelte)` (`framework7/lite-bundle` + `framework7/css/bundle`) di `src/main.ts`, dan gunakan 1 `<View main url="/">` dengan `browserHistory: true` dan `browserHistorySeparator: ''`.

---

## 2. Pola Implementasi Kunci

### A. Auth, SSO SAML, & Deep-Link Return
1. Panggil `GET /api/pwa/auth/config` saat boot aplikasi:
   - Jika `data.pwa_enabled === false` atau API membalas `503`, tampilkan halaman pemeliharaan + tombol ke `VITE_ADMIN_URL`.
   - Jika `data.sso_enabled === true`, tampilkan tombol utama SSO yang memicu navigasi browser penuh (`window.location.assign(...)`, jangan `fetch` atau popup) menuju:
     `${data.sso_start_url || API_BASE + '/pwa/sso/start'}?redirect_uri=${encodeURIComponent(window.location.origin + '/auth/callback')}`.
   - Jika `data.password_login_enabled === true` (`hybrid` / `email_password`), tampilkan form email/password di bawah tombol SSO (atau sebagai tab/accordion).
2. Pada rute `/auth/callback`, periksa query `error` / `error_description` terlebih dahulu (jika ada, arahkan ke `/login` dan tampilkan pesan error). Jika ada `code`, panggil `POST /api/pwa/auth/exchange`, simpan `token` + `user`, lalu `f7router.navigate(target, { reloadAll: true, clearPreviousHistory: true })` ke URL `sessionStorage` (`dokterv_redirect_after_login`) atau `/` agar `?code=` hilang dari riwayat browser.

### B. Beranda, Kalender Translok, & Anti-Dobel
- Beranda (`/`) menampilkan kartu prioritas (hanya jika `> 0`) serta gabungan `upcoming_jadwals` (Matriks) dan `upcoming_penugasans` (Non-Matriks / Pelatihan Hotel / Luar Kota / ST Bersama) tanpa duplikasi.
- Ambil `disabled_dates`, `occupied_dates`, dan `libur_dates` dari `GET /api/pwa/alokasi-translok/{id}`.
- Nonaktifkan tanggal di luar `[tgl_awal_perjadin, tgl_akhir_perjadin]` serta tanggal di `disabled_dates`.
- Hitung pratinjau pengelompokan ST di sisi klien (tanggal berurutan digabung 1 ST, tanggal terpisah dipecah menjadi beberapa ST) sebelum `POST /api/pwa/alokasi-translok/{id}/jadwal`.
- Jangan tampilkan pemilih jenis ST (ikut `jenis_surat_tugas_label` kegiatan), dan sembunyikan transportasi bila `kegiatan.requires_transportasi === false` (pakai `kegiatan.default_transportasi` bila `true`).

### C. *Foto-First* Field Capture, S3 Inbox, Offline Queue, & 7-Tap Manual Override
- **Pintu Cepat**: sediakan `<Fab>` **Foto** di pojok bawah untuk langsung masuk `/kamera` (1 tap dari semua tab utama) agar petugas di lapangan cukup **buka → jepret → selesai** tanpa mencari ST terlebih dahulu.
- **GPS, EXIF, & Watermark**: tangkap koordinat dengan `navigator.geolocation.getCurrentPosition(..., { enableHighAccuracy: true, timeout: 10000 })`; bila memilih foto dari galeri, baca metadata EXIF terlebih dahulu untuk prefill `taken_at` / GPS. Kompres gambar (`maxSizeMB: 1.5`, `maxWidthOrHeight: 1920`) sebelum antre/upload.
- **Offline Queue (IndexedDB)**: simpan blob foto + metadata + `client_uuid` (UUID v4 idempoten) ke IndexedDB saat offline atau upload gagal. Flush otomatis saat event `online` dan saat app dibuka kembali (*jangan mengandalkan Background Sync API saja karena tidak didukung iOS Safari*).
- **Upload S3 Aman (Zero Secret di PWA)**:
  - **Jangan** menyimpan access/secret key S3 RustFS di `VITE_*`.
  - Endpoint utama (*Phase 012*): `POST /api/pwa/field-photos` (backend relay ke bucket `dokterv`, idempoten via `client_uuid`), lalu hubungkan ke ST di `/foto-lapangan` via `POST /api/pwa/field-photos/{id}/link` atau `POST /api/pwa/field-photos/link-batch`. Preview memakai `preview_url` signed URL (`/media/field-photos/{id}/{filename}`).
- **Hidden 7-Tap Manual Override (UX Toggle + Audit Provenance)**:
  - Secara default, tampilan koordinat dan timestamp bersifat **read-only**.
  - Ketuk badge/pill GPS & waktu sebanyak **7 kali dalam 2.5 detik** untuk membuka `ManualOverrideSheet` (penyesuaian marker peta/koordinat + datetime), dan ketuk 7 kali lagi (atau tutup halaman) untuk menyembunyikan kembali.
  - Simpan dan kirim **dua lapis metadata**: nilai asal perangkat/EXIF (`captured_at`, `device_latitude`, `device_longitude`) serta nilai efektif (`effective_taken_at`, `effective_latitude`, `effective_longitude`, `coord_source`, `time_source`, `is_manual_override`). Jangan pernah menghilangkan metadata asal!

### D. `NON_SPPD`, Tab Laporan, & ST Bersama
- Gate label atau tombol terkait visum (`Visum Dicap`, pengingat cap desa) pada `requires_visum === true` (`SPPD` & `NON_SPPD` ber-translok), dan gate label atau field SPD (`Cetak SPD`, `nomor_spd`, `include_visum_sppd`) pada `requires_spd === true` (hanya `SPPD`).
- Tab `/laporan` memanggil `GET /api/pwa/penugasan?scope=mine&perjadin_only=true` secara default (`scope=mine` hanya menampilkan milik user sendiri); sediakan chip filter untuk membuka `perjadin_only=false`.
- Untuk item dengan `is_surat_tugas_bersama === true`, tampilkan badge `ST Bersama · {grup_member_count} org`, gunakan `url_cetak_efektif` / `url_cetak`, dan pertahankan 1 laporan per `penugasan.id` Pegawai.

---

## 3. Gerbang Verifikasi Sebelum Selesai

Selalu jalankan dan pastikan lulus sebelum menyatakan tugas selesai:
```bash
npm run typecheck
npm run lint
npm run test
npm run build
# opsional jika f7kit terpasang:
# f7kit audit --staged --json
```
