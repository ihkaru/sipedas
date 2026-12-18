# Dokter V PWA — Frontend Handoff Context Package (`dokterv.dvlpid.my.id`)

Paket konteks *Spec-Driven Development* (SDD) siap-salin (*drop-in*) untuk membangun aplikasi PWA **Dokter V Mobile Companion** di repositori terpisah menggunakan **AGY CLI**.

---

## 1. Cara Memakai Paket Ini di Repositori Frontend Baru

1. **Salin seluruh isi folder ini ke root repositori frontend baru** (termasuk folder tersembunyi `.agents/`):
   ```bash
   mkdir dokterv-pwa && cd dokterv-pwa
   git init
   cp -r /path/ke/sipedas/docs/pwa-handoff/. .
   # Salin juga aset ikon resmi dari repositori backend:
   cp /path/ke/sipedas/public/logo.svg public/logo.svg
   cp /path/ke/sipedas/public/android-chrome-192x192.png public/android-chrome-192x192.png
   cp /path/ke/sipedas/public/android-chrome-512x512.png public/android-chrome-512x512.png
   cp /path/ke/sipedas/public/apple-touch-icon.png public/apple-touch-icon.png
   ```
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
| [contracts/openapi.yaml](contracts/openapi.yaml) | Kontrak mesin **OpenAPI 3.1.0** lengkap untuk seluruh 34 endpoint `/api/pwa/*` + `/pwa/sso/*`. |
| [contracts/design-tokens.json](contracts/design-tokens.json) | Token warna, tipografi, spasi, radius, dan ukuran target sentuh selaras tema Dokter V. |
| [specs/00-boundaries-and-architecture.md](specs/00-boundaries-and-architecture.md) | Batas tegas peran Dokter V Backend vs PWA, role/capabilities, arsitektur, dan *deep link* WA. |
| [specs/01-ux-flows-and-screens.md](specs/01-ux-flows-and-screens.md) | Arsitektur informasi 4 tab, *tap-count budget*, wireframe layar, state machine, dan aturan `NON_SPPD`. |
| [specs/02-ui-design-system.md](specs/02-ui-design-system.md) | Pedoman visual *outdoor-friendly*, komponen primitif, aksesibilitas, kompresi foto, dan microcopy Indonesia. |
| [specs/03-environment-and-coolify.md](specs/03-environment-and-coolify.md) | Konfigurasi `.env`, `vite-plugin-pwa`, `Dockerfile` + `nginx.conf`, dan deploy `dokterv.dvlpid.my.id` di Coolify. |
| [specs/04-implementation-checklist.md](specs/04-implementation-checklist.md) | Rencana milestone `M0`–`M5` lengkap dengan prompt siap-tempel untuk AGY CLI dan kriteria uji. |

---

## 3. Prompt Perdana untuk AGY CLI (*Milestone M0*)

> Baca `AGENTS.md`, `.agents/skills/dokterv-pwa-builder/SKILL.md`, `contracts/openapi.yaml`, `contracts/design-tokens.json`, dan semua berkas di `specs/`.
> Inisialisasi proyek PWA mobile-first untuk Dokter V (`M0` di `specs/04-implementation-checklist.md`) menggunakan Vite + React + TypeScript strict + Tailwind CSS + TanStack Query + React Router + `vite-plugin-pwa`.
> Generate tipe API ke `src/types/api.generated.ts` dari `contracts/openapi.yaml`, buat API client bertipe ketat mengarah ke `VITE_API_BASE_URL` (default `https://admin-stg.dvlpid.my.id`), implementasikan halaman `/login` (`auth/config`, login email/password untuk mode `hybrid`/`email_password`, serta tombol SSO SAML ke `/pwa/sso/start` + `/auth/callback` exchange) dan guard status `503`/`401`, lalu jalankan `npm run typecheck && npm run build`.
