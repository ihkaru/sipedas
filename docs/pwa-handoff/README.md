# Dokter V PWA — Frontend Handoff Context Package (`dokterv.dvlpid.my.id`)

Paket konteks *Spec-Driven Development* (SDD) siap-salin (*drop-in*) untuk membangun aplikasi PWA **Dokter V Mobile Companion** berbasis **Framework7 Svelte (Framework7 v9 + Svelte 5)** di repositori terpisah menggunakan **AGY CLI**.

---

## 1. Cara Memakai Paket Ini di Repositori Frontend Baru

1. **Ambil isi paket ini (tanpa perlu clone seluruh repo backend) ke root repositori frontend baru**:
   ```bash
   # Opsi A: Sparse-checkout langsung dari GitHub (direkomendasikan)
   git clone --filter=blob:none --no-checkout --depth 1 --branch feat/translok-perjadin-matrix \
     https://github.com/ihkaru/sipedas.git /tmp/sipedas-handoff
   git -C /tmp/sipedas-handoff sparse-checkout set --no-cone \
     docs/pwa-handoff public/logo.svg public/android-chrome-192x192.png public/android-chrome-512x512.png public/apple-touch-icon.png
   git -C /tmp/sipedas-handoff checkout

   mkdir -p dokterv-pwa/public && cd dokterv-pwa
   git init
   cp -r /tmp/sipedas-handoff/docs/pwa-handoff/. .
   cp /tmp/sipedas-handoff/public/logo.svg \
      /tmp/sipedas-handoff/public/android-chrome-192x192.png \
      /tmp/sipedas-handoff/public/android-chrome-512x512.png \
      /tmp/sipedas-handoff/public/apple-touch-icon.png public/
   rm -rf /tmp/sipedas-handoff

   # Opsi B: Jika sudah memiliki clone lokal repositori sipedas
   # mkdir -p dokterv-pwa/public && cd dokterv-pwa && git init
   # cp -r /path/ke/sipedas/docs/pwa-handoff/. .
   # cp /path/ke/sipedas/public/{logo.svg,android-chrome-192x192.png,android-chrome-512x512.png,apple-touch-icon.png} public/
   ```
   > [!IMPORTANT] **Tidak Perlu API Key / Secret Backend**
   > - PWA adalah *public client* (semua `VITE_*` terbaca di bundle browser), sehingga frontend **tidak pernah membutuhkan `DOKTER_V_API_KEY`** maupun secret backend lainnya. Autentikasi `/api/pwa/*` memakai token Sanctum Bearer per-pengguna (`["pwa"]`). Untuk login di staging, gunakan akun SSO BPS (rIDM) atau akun QA staging yang dibagikan secara terpisah.
   > - SSO BPS (rIDM) sudah aktif untuk `dokterv.dvlpid.my.id`, `dokterv-stg.dvlpid.my.id`, dan `http://localhost:5173` melalui relay backend (`GET /pwa/sso/start` → `/auth/callback?code=...`) tanpa `client_id`, `client_secret`, ataupun registrasi klien terpisah di PWA — aman untuk repositori publik.
2. **Siapkan environment lokal**:
   - Staging Backend (branch `feat/translok-perjadin-matrix`): `https://admin-stg.dvlpid.my.id`
   - Production Backend (nanti setelah rilis): `https://admin.dvlpid.my.id`
   - Domain target PWA di Coolify: `https://dokterv.dvlpid.my.id`
   - `http://localhost:5173` dan `https://dokterv.dvlpid.my.id` sudah masuk *whitelist* CORS dan `PWA_ALLOWED_REDIRECT_URLS` di staging.
3. **Generate TypeScript types dari OpenAPI 3.1**:
   ```bash
   npx openapi-typescript ./contracts/openapi.yaml -o ./src/types/api.generated.ts
   ```
4. **Jalankan AGY CLI** di folder repositori baru dan tempel prompt perdana di bawah.

---

## 2. Daftar Isi Paket Konteks

| Berkas | Fungsi Utama |
|:---|:---|
| [AGENTS.md](AGENTS.md) | *Single Source of Truth* aturan arsitektur, kontrak API, larangan, dan perintah verifikasi untuk coding agent. |
| [GEMINI.md](GEMINI.md) | Wrapper kompatibilitas tipis penunjuk ke `AGENTS.md`. |
| [.agents/skills/dokterv-pwa-builder/SKILL.md](.agents/skills/dokterv-pwa-builder/SKILL.md) | Agent Skill standar terbuka (*progressive disclosure*) untuk membangun halaman & integrasi PWA. |
| [contracts/openapi.yaml](contracts/openapi.yaml) | Kontrak mesin **OpenAPI 3.1.0** lengkap: 40+ operasi `/api/pwa/*` + SSO + suite **Phase 012** (`/api/pwa/field-photos*` untuk inbox S3 *Foto-First*). |
| [contracts/design-tokens.json](contracts/design-tokens.json) | Token warna, tipografi, spasi, radius, dan ukuran target sentuh selaras tema Dokter V. |
| [specs/00-boundaries-and-architecture.md](specs/00-boundaries-and-architecture.md) | Batas tegas peran Dokter V Backend vs PWA, role/capabilities, arsitektur, dan *deep link* WA. |
| [specs/01-ux-flows-and-screens.md](specs/01-ux-flows-and-screens.md) | Arsitektur informasi 4 tab, *tap-count budget*, wireframe layar, state machine, dan aturan `NON_SPPD`. |
| [specs/02-ui-design-system.md](specs/02-ui-design-system.md) | Pedoman visual *outdoor-friendly*, pemetaan komponen `framework7-svelte`, CSS vars, kompresi foto, & microcopy Indonesia. |
| [specs/03-environment-and-coolify.md](specs/03-environment-and-coolify.md) | Konfigurasi `.env`, `vite.config.ts` Svelte + `vite-plugin-pwa`, `Dockerfile` + `nginx.conf`, dan deploy `dokterv.dvlpid.my.id` di Coolify. |
| [specs/04-implementation-checklist.md](specs/04-implementation-checklist.md) | Rencana milestone `M0`–`M5` lengkap dengan prompt siap-tempel untuk AGY CLI dan kriteria uji. |
| [specs/05-e2e-workflow-and-qa-scenarios.md](specs/05-e2e-workflow-and-qa-scenarios.md) | Diagram alur end-to-end 2 pintu masuk × 4 fase, matriks jenis ST, peta reminder Event ST & `T1`–`T9` (PWA + fallback Desktop), & skenario `QA-01`–`QA-19`. |
| [specs/06-ui-theme-caching-and-copy-standards.md](specs/06-ui-theme-caching-and-copy-standards.md) | Standar SWR / `ETag` / `304` / `412` / `?since=`, tema `light`/`dark`/`system` & border adaptif, edge-to-edge safe-area & `theme-color`, gate deterministik CI (`stylelint`, `axe-core`, Playwright), kamus anti-jargon (`S3`/`Inbox`), & anti-duplikasi tabbar. |

---

## 3. Prompt Perdana untuk AGY CLI (*Milestone M0*)

> Baca `AGENTS.md`, `.agents/skills/dokterv-pwa-builder/SKILL.md`, `contracts/openapi.yaml`, `contracts/design-tokens.json`, dan semua berkas di `specs/`.
> Inisialisasi proyek PWA mobile-first untuk Dokter V (`M0` di `specs/04-implementation-checklist.md`) menggunakan **Framework7 v9 (`framework7/lite-bundle` + `framework7/css/bundle`) + `framework7-svelte` v9 + Svelte 5 (*runes & snippets only*) + Vite + TypeScript strict + `framework7-icons` + `vite-plugin-pwa`** (tanpa React maupun Tailwind CSS).
> Generate tipe API ke `src/types/api.generated.ts` dari `contracts/openapi.yaml`, setup `Framework7.use(Framework7Svelte)` di `src/main.ts`, `1 <View main url="/">` (`browserHistory: true`, `browserHistorySeparator: ''`) dan `<Toolbar tabbar icons bottom>` 4 tab di `src/App.svelte`, buat API client bertipe ketat mengarah ke `VITE_API_BASE_URL` (default `https://admin-stg.dvlpid.my.id`), implementasikan `/login` (`auth/config`, email/password `hybrid`, tombol SSO SAML ke `/pwa/sso/start` + `/auth/callback` exchange) dan guard status `503`/`401`, lalu jalankan `npm run typecheck && npm run build`.

---

## 4. Changelog Delta (Sinkron Fase 008–013 & Production PWA Polish)

- **Delta Production PWA Polish (Des 2026 — Obsidian Dark, Calendar, Motion, Multi-Year, GPS Map Camera)**:
  - **Fiscal Year Rollover API (`FiscalYearScopeService`):** query params opsional `?tahun=`, `?include_archived=`, env `PWA_FISCAL_CUTOFF_GRACE_DAYS`, overlap ST lintas tahun, preservasi jadwal mendatang awal tahun depan, `fiscal_context` + `archive_summary` pada dashboard, arsip dinamis `field-photos?status=ARCHIVED`, serta `fiscal_year`/`is_archived` pada resource (`contracts/openapi.yaml` tersinkron).
  - **Obsidian AMOLED Dark Mode & Framework7 Calendar Fix:** `#000000` / `#08080a` / `#050507`, `manifest.webmanifest` `theme_color: "#000000"`, reset `.toolbar.toolbar-top` & `el.replaceChildren()` pada kalender inline.
  - **Motion & Universal SWR:** `@number-flow/svelte` dengan replay `page:afterout`/`page:beforein`, `transitions.dev` GPU-composited, SWR + `.dv-sync-indicator` di **100%** halaman data, stabilisasi signed `preview_url` (`photoCache.ts`), & `Tahun Data` global + empty states anti-slop.
  - **GPS Map Camera:** multi-shot non-blocking + filmstrip + `multiple` gallery import + watermark mini-map satelit **Esri World Imagery** CORS-safe + pin merah + pre-warm & fallback offline.
  - Rincian lengkap di [specs/06-ui-theme-caching-and-copy-standards.md](specs/06-ui-theme-caching-and-copy-standards.md) Bagian 10–14.

- **Delta *Foto-First* Capture → S3 Inbox → Link ST (*Draft Phase 012*)**:
  - Menambahkan alur lapangan *zero-friction*: **Quick Camera (`/kamera`)** dengan GPS + timestamp otomatis, **IndexedDB offline queue** (`client_uuid` idempoten, aman untuk iOS Safari & jaringan desa), dan unggah ke **S3 RustFS bucket `dokterv`** melalui backend relay (tanpa secret S3 di `VITE_*`).
  - Menambahkan **Inbox Foto Belum Terkait (`/foto-lapangan`)** dan pemilih *"Ambil dari Galeri S3"* pada `/penugasan/:id/laporan?tab=foto` untuk menghubungkan foto ke Surat Tugas setelah pulang dengan saran otomatis tanggal & wilayah.
  - Menambahkan spesifikasi **toggle tersembunyi 7-tap** untuk penyesuaian manual marker koordinat & timestamp (buka dengan 7× ketuk, tutup dengan 7× ketuk lagi) lengkap dengan **provenance audit trail** (`coord_source`, `time_source`, `is_manual_override`, `captured_at`, `device_latitude/longitude`).
  - Menambahkan kontrak **Phase 012** pada `contracts/openapi.yaml` (`/api/pwa/field-photos*` + `/link-batch` + `field_photos_summary`) serta skenario uji `QA-13`–`QA-14` (sudah diimplementasikan di backend bersama adapter `league/flysystem-aws-s3-v3` dan preview signed URL `/media/field-photos/{id}/{filename}`).
- **Delta Stack (`Framework7 Svelte`)**:
  - Menyelaraskan seluruh spesifikasi, arsitektur folder, pemetaan komponen, dan prompt `M0`–`M5` ke **Framework7 v9 + `framework7-svelte` v9 + Svelte 5** (*runes & snippets only*, tanpa React/Tailwind CSS), lengkap dengan `browserHistory` tanpa hash (`#!`), `<Link external>` untuk PDF/SSO, CSS vars `#0D9488`, serta `SKILL.md` `v1.3.0` (tanpa mengubah kontrak `openapi.yaml` maupun `design-tokens.json`).
- **Delta Phase 011 (`requires_visum` vs `requires_spd` & Kelengkapan E2E/WA)**:
  - Memisahkan `requires_visum` (bernilai `true` untuk seluruh `SPPD` **dan** `NON_SPPD` ber-translok `has_translok=true`; `false` hanya untuk `NON_SPPD` tanpa translok) dari `requires_spd` (`true` hanya untuk `SPPD`) pada `PwaAlokasiTranslok.kegiatan`, `PwaJadwalTranslok.penugasan`, dan `PwaPenugasan`.
  - Memperbaiki `cetakStUrl` untuk ST Bersama (`/cetak/penugasan-bersama/{id}`) dan melengkapi `specs/05-e2e-workflow-and-qa-scenarios.md` dengan peta Event ST real-time + `T1`–`T9` (beserta fallback Desktop saat `PWA_ENABLED=false`) serta pembaruan `QA-06`.
- **Endpoint & Field Baru (`openapi.yaml`, Fase 008–010)**:
  - `GET /api/pwa/dashboard` menambah `upcoming_penugasans` (ST Perjadin/Translok non-Matriks seperti Pelatihan Hotel, Luar Kota, & ST Bersama).
  - `GET /api/pwa/penugasan?scope=mine` kini ketat memfilter `nip = user` (opsional `include_submitted=true`).
  - `PwaAlokasiTranslok.kegiatan` menambah `rangkaian_nama`, `requires_visum`, `requires_transportasi`, dan `default_transportasi` (fallback level lokasi menjadi `LEVEL_PENUGASAN_KECAMATAN`).
  - `PwaPenugasan` & `PwaJadwalTranslok` menambah `grup_member_count`, `is_surat_tugas_bersama`, `requires_visum`, serta `url_cetak_efektif` / `url_cetak`.
- **Pembaruan Spesifikasi UX/UI & E2E**:
  - [specs/05-e2e-workflow-and-qa-scenarios.md](specs/05-e2e-workflow-and-qa-scenarios.md): alur E2E 2 pintu masuk × 4 fase, matriks perilaku per jenis ST, fokus *Saat di Lapangan* vs *Pasca Lapangan*, dan skenario `QA-11`–`QA-12`.
  - [specs/01-ux-flows-and-screens.md](specs/01-ux-flows-and-screens.md) & [specs/02-ui-design-system.md](specs/02-ui-design-system.md): penambahan `GroupBadge`, `StepProgressBar`, `FilterChipRow`, dan `StickyActionBar`.
