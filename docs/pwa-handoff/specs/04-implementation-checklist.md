# Rencana Implementasi Bertahap (`M0`–`M5`) & Prompt AGY CLI

Kerjakan milestone ini secara berurutan di AGY CLI pada repositori frontend PWA.

---

## Milestone `M0`: Scaffold Proyek, OpenAPI Codegen, & Autentikasi + SSO
- **Target**: Proyek Vite + React + TS strict + Tailwind + TanStack Query + React Router + `vite-plugin-pwa`, tipe API ter-generate di `src/types/api.generated.ts`, API client bertipe ketat, layar `/login`, `/auth/callback`, `503` maintenance view, serta penyimpanan deep-link sebelum login.
- **Prompt AGY CLI**:
  > Baca `AGENTS.md`, `.agents/skills/dokterv-pwa-builder/SKILL.md`, `contracts/openapi.yaml`, `contracts/design-tokens.json`, dan `specs/00-boundaries-and-architecture.md`. Kerjakan `M0`: setup proyek, script `generate:api` (`openapi-typescript`), `src/api/client.ts` (handler `401`/`403`/`422`/`503`), `LoginPage`, `SsoCallbackPage`, `AppShell` dengan 4 tab bawah (`Beranda`, `Jadwal`, `Laporan`, `Profil`), dan `ProfilPage` (`logout`/`logoutAll`). Uji `npm run typecheck && npm run build`.

## Milestone `M1`: Beranda (`Dashboard`) & Daftar Kuota Alokasi
- **Target**: `HomePage` memanggil `GET /api/pwa/dashboard` dan `GET /api/pwa/alokasi-translok?only_incomplete=true`, menyembunyikan kartu prioritas bernilai `0`, menampilkan gabungan `upcoming_jadwals` (Matriks) dan `upcoming_penugasans` (Non-Matriks / ST Bersama / Luar Kota) lengkap dengan `GroupBadge` dan navigasi 1-tap ke tujuan masing-masing.
- **Prompt AGY CLI**:
  > Rujuk `specs/01-ux-flows-and-screens.md` dan `specs/02-ui-design-system.md`. Kerjakan `M1`: buat `HomePage` berbasis `GET /api/pwa/dashboard` dan `GET /api/pwa/alokasi-translok` lengkap dengan `SkeletonCard`, `EmptyState`, `StatusBadge`, `GroupBadge`, sembunyikan banner bernilai `0`, render `upcoming_jadwals` + `upcoming_penugasans`, dan navigasi 1-tap ke `/alokasi-translok/:id`, `/jadwal-translok/:id`, `/penugasan/:id/laporan`, dan `/dispensasi`. Uji `npm run typecheck && npm run build`.

## Milestone `M2`: Kalender & Pengajuan Jadwal Translok (`/alokasi-translok/:id`)
- **Target**: Layar detail kuota + `CalendarDatePicker` multi-select (`disabled_dates`, `occupied_dates`, `libur_dates`), pratinjau pengelompokan tanggal berurutan vs terpisah, label `jenis_surat_tugas_label` + `rangkaian_nama` read-only, `LocationSelector` dinamis per `level_lokasi_pegawai` (sembunyikan pada `TANPA_LOKASI`), pilihan transportasi kondisional (`requires_transportasi` / `default_transportasi`), dan submit `POST /api/pwa/alokasi-translok/{id}/jadwal`.
- **Prompt AGY CLI**:
  > Kerjakan `M2` sesuai `contracts/openapi.yaml` (`/alokasi-translok/{id}`, `/master/wilayah`, `/alokasi-translok/{id}/jadwal`) dan `specs/01-ux-flows-and-screens.md` bagian C. Pastikan `CalendarDatePicker` memakai target sentuh >=44px, menolak tanggal `disabled_dates`, menampilkan pratinjau jumlah ST yang akan terbentuk, menyembunyikan lokasi/transportasi sesuai flag `requires_transportasi`, dan menangani error `422` dari server. Uji unit helper pengelompokan tanggal + `npm run typecheck && npm run build`.

## Milestone `M3`: Monitoring Jadwal, 1-Tap Visum, Reschedule, & Aksi PJ
- **Target**: `JadwalListPage` (`/jadwal` dengan filter `scope=mine|pj|all`, status kumpul, pencarian) dan `JadwalDetailPage` (`/jadwal-translok/:id`) dengan `StepProgressBar` jadwal, `GroupBadge` (`is_surat_tugas_bersama`), 1-tap `markVisumStamped` (disembunyikan saat `requires_visum === false`, yaitu `NON_SPPD` tanpa translok), `reschedule`, `destroy` (batal), `collect`, `remind` (`nudge`), dan cetak ST memakai `penugasan.url_cetak`.
- **Prompt AGY CLI**:
  > Kerjakan `M3` untuk `/jadwal` dan `/jadwal-translok/:id` sesuai `contracts/openapi.yaml` dan `specs/01-ux-flows-and-screens.md` bagian D. Gunakan `permissions.*` dan `requires_visum` dari backend untuk menampilkan/menyembunyikan tombol, tampilkan `StepProgressBar` + `GroupBadge`, gunakan `penugasan.url_cetak` untuk cetak ST/ST Bersama, pakai `ConfirmDialog` untuk batal/collect, dan tampilkan feedback hasil `remind` (termasuk kasus `sent: false`).

## Milestone `M4`: Foto GPS Lapangan, Laporan Perjadin + AI, & SPTJM
- **Target**: `LaporanListPage` (`/laporan` dari `GET /api/pwa/penugasan?scope=mine&perjadin_only=true` + `FilterChipRow` termasuk toggle `Tampilkan Non-SPPD`) dan `LaporanFormPage` (`/penugasan/:id/laporan` mendukung `?tab=foto`) lengkap dengan `StepProgressBar` 3-langkah, `StickyActionBar`, `CameraGpsCapture` + kompresi gambar browser, input harian/periodik, `use_ai` + `preset-rute`, `check` dry-run, `Idempotency-Key`, upload `sptjm_file`, `submitPencairan`, dan link cetak PDF (`url_cetak_efektif`).
- **Prompt AGY CLI**:
  > Kerjakan `M4` untuk `/laporan` dan `/penugasan/:id/laporan` sesuai `contracts/openapi.yaml` dan `specs/01-ux-flows-and-screens.md` bagian E–F. Implementasikan `FilterChipRow` (`perjadin_only`), `GroupBadge` (`ST Bersama`), `StepProgressBar`, `StickyActionBar`, kompresi foto <1.5MB di `CameraGpsCapture` + Geolocation API, `DeadlineBanner`, `?tab=foto`, `Idempotency-Key`, dan validasi `alasan_keterlambatan` saat `is_terlambat=true`.

## Milestone `M5`: Antrean Dispensasi PPK, Polish PWA, & Siap Deploy Coolify
- **Target**: `DispensasiQueuePage` (`/dispensasi` untuk `can_approve_dispensasi`), `Dockerfile` + `docker/nginx.conf`, konfigurasi `vite-plugin-pwa` final (`NetworkOnly` untuk API), dan verifikasi end-to-end (`QA-01`–`QA-12` pada `specs/05-e2e-workflow-and-qa-scenarios.md`) terhadap staging `https://admin-stg.dvlpid.my.id`.
- **Prompt AGY CLI**:
  > Kerjakan `M5`: bangun `/dispensasi` (`GET /api/pwa/dispensasi` & `POST .../dispensasi`), lengkapi `vite-plugin-pwa` manifest & aturan Service Worker di `specs/03-environment-and-coolify.md`, tambahkan `Dockerfile` dan `docker/nginx.conf`, jalankan `npm run typecheck && npm run lint && npm run test && npm run build`, lalu uji seluruh skenario `QA-01` s.d. `QA-12` pada `specs/05-e2e-workflow-and-qa-scenarios.md` terhadap `https://admin-stg.dvlpid.my.id`.
