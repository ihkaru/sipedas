# AGENTS.md — Dokter V PWA Mobile Companion (`dokterv.dvlpid.my.id`)

> [!NOTE] **Identitas Produk & Batas Repositori**
> - **Aplikasi ini**: **Dokter V Mobile Companion (PWA)** — pendamping lapangan ringan untuk **Pegawai**, **PJ Kegiatan** (operasional lapangan), dan **PPK** (dispensasi terlambat).
> - **Backend SSOT**: **Dokter V Core** (Laravel + Filament Desktop, staging `https://admin-stg.dvlpid.my.id`, produksi `https://admin.dvlpid.my.id`).
> - **SSOT Instruksi Agent**: Berkas ini adalah sumber kebenaran tunggal (*Single Source of Truth*); [GEMINI.md](GEMINI.md) hanyalah wrapper tipis penunjuk ke berkas ini.

---

## 1. Tech Stack & Perintah Standar

- **Stack Rekomendasi**: Vite + React 19 + TypeScript (`strict: true`, tanpa `any`) + Tailwind CSS + TanStack Query v5 + React Router v7 + `vite-plugin-pwa` + `lucide-react` + `browser-image-compression`.
- **Kontrak API**: `contracts/openapi.yaml` (OpenAPI 3.1.0) → hasilkan tipe lewat `openapi-typescript` ke `src/types/api.generated.ts`.
- **Perintah Wajib**:
  ```bash
  npm run generate:api   # openapi-typescript ./contracts/openapi.yaml -o ./src/types/api.generated.ts
  npm run typecheck      # tsc --noEmit
  npm run lint           # eslint .
  npm run test           # vitest run
  npm run build          # vite build
  ```

---

## 2. Aturan Keras (*Non-Negotiable Guardrails*)

1. **Jangan Tulis Ulang Tipe Response Backend**: Selalu gunakan tipe hasil `npm run generate:api` dari [contracts/openapi.yaml](contracts/openapi.yaml). Jangan menebak nama field atau bentuk JSON.
2. **Hanya Panggil `/api/pwa/*` & `/pwa/sso/*`**:
   - Dilarang keras memanggil `/api/v1/*` — token Sanctum ber-ability `["pwa"]` **selalu ditolak `403`** di `/api/v1/*`.
   - Autentikasi memakai `Authorization: Bearer <token>` (bukan session cookie Laravel), kecuali redirect browser ke `GET /pwa/sso/start?redirect_uri=...`.
   - Jangan meminta atau menyimpan `DOKTER_V_API_KEY` atau secret backend pada variabel `VITE_*` — PWA adalah *public client* di browser.
   - Jangan *hardcode* URL IdP/rIDM atau memanggil IdP langsung dari PWA — selalu gunakan `data.sso_start_url` dari `GET /api/pwa/auth/config` dengan navigasi browser penuh (`window.location.assign`).
3. **Patuhi Pemisahan Peran (Dokter V Desktop vs PWA)**:
   - **Jangan bangun di PWA**: CRUD Kegiatan, Matriks Excel Paste/Impor Manmit, Pengajuan ST Mitra, Sipancong (`/a/pembayaran`), Honor/SPK/BAST, Manajemen Master Pegawai/Mitra/SLS, dan Pengaturan WhatsApp.
   - Dokumen cetak PDF resmi (Surat Tugas/SPPD, Laporan Perjadin PDF, SPTJM PDF) dibuka di tab baru dari URL backend (`/cetak/...`).
4. **Aturan Teks `NON_SPPD` vs `SPPD`**:
   - Bila `jenis_surat_tugas === "NON_SPPD"`, UI **dilarang** menampilkan kata `"visum"`, `"cap desa"`, `"SPD"`, atau tombol **"Visum Dicap"**.
5. **Perhatikan Ejaan Enum Backend (`Constants.php`)**:
   - `PERJALAN_DINAS_DALAM_KOTA` *(hanya satu `AN` pada `PERJALAN`)* — jangan tulis `PERJALANAN_DINAS_DALAM_KOTA`!
   - `PERJALANAN_DINAS_LUAR_KOTA` dan `PERJALANAN_DINAS_PAKET_MEETING` *(memakai `PERJALANAN`)*.
   - Selalu ambil label tampilan dari backend (`*_label` atau `GET /api/pwa/master/options`).
6. **Deep-Link WhatsApp Wajib Cocok Persis**:
   Router PWA **wajib** mendukung 6 route berikut karena dikirim otomatis oleh notifikasi WhatsApp Dokter V:
   - `/auth/callback` *(menerima `?code=...` dari SSO SAML)*
   - `/alokasi-translok/:id` *(langsung ke form pilih tanggal & lokasi untuk alokasi `#id`)*
   - `/jadwal-translok/:id` *(detail jadwal `#id`: Visum Dicap, Reschedule/Batal, Collect, Ingatkan)*
   - `/penugasan/:id/laporan` *(laporan perjadin & SPTJM untuk penugasan `#id`)*
   - `/penugasan/:id/laporan?tab=foto` *(langsung buka tab/aksi kamera Foto GPS)*
   - `/dispensasi` *(antrean persetujuan PPK)*
   Jika pengguna belum login saat membuka salah satu tautan di atas, simpan URL tujuan ke `sessionStorage`, arahkan ke `/login`, lalu kembalikan ke URL tujuan setelah login/SSO berhasil.
7. **Tangani Error Kontrak Secara Konsisten**:
   - `503`: Layanan PWA dinonaktifkan sementara → tampilkan layar pemeliharaan + tautan fallback ke `VITE_ADMIN_URL` (Filament Desktop).
   - `401`: Token kedaluwarsa/dicabut → hapus token lokal, simpan path saat ini, arahkan ke `/login`.
   - `403`: Hak akses tidak mencukupi (cek `user.capabilities` & `permissions.*` sebelum merender tombol aksi).
   - `422`: Tampilkan `errors` per field (mis. kuota habis, tanggal bentrok/libur, atau wajib isi `alasan_keterlambatan`).

---

## 3. Peta Rujukan Dokumentasi

- [contracts/openapi.yaml](contracts/openapi.yaml) — Kontrak API OpenAPI 3.1.0 (34 endpoint `/api/pwa/*` + 2 rute SSO)
- [contracts/design-tokens.json](contracts/design-tokens.json) — Palet warna BPS Teal (`#0D9488`), status semantik, tipografi, spasi
- [specs/00-boundaries-and-architecture.md](specs/00-boundaries-and-architecture.md) — Pembagian peran sistem, arsitektur, autentikasi, & error handling
- [specs/01-ux-flows-and-screens.md](specs/01-ux-flows-and-screens.md) — Alur pengguna, 4 tab navigasi, *tap budget*, & wireframe
- [specs/02-ui-design-system.md](specs/02-ui-design-system.md) — Komponen UI, aksesibilitas lapangan, kompresi foto, & microcopy
- [specs/03-environment-and-coolify.md](specs/03-environment-and-coolify.md) — Konfigurasi `.env`, PWA manifest/SW, Dockerfile, Nginx, & deploy Coolify
- [specs/04-implementation-checklist.md](specs/04-implementation-checklist.md) — Milestone `M0`–`M5` & prompt eksekusi AGY CLI
- [specs/05-e2e-workflow-and-qa-scenarios.md](specs/05-e2e-workflow-and-qa-scenarios.md) — Alur end-to-end Matriks Translok, peta reminder `T1`–`T9`, & skenario QA staging
