# AGENTS.md — Dokter V PWA Mobile Companion (`dokterv.dvlpid.my.id`)

> [!NOTE] **Identitas Produk & Batas Repositori**
> - **Aplikasi ini**: **Dokter V Mobile Companion (PWA)** — pendamping lapangan ringan untuk **Pegawai**, **PJ Kegiatan** (operasional lapangan), dan **PPK** (dispensasi terlambat).
> - **Backend SSOT**: **Dokter V Core** (Laravel + Filament Desktop, staging `https://admin-stg.dvlpid.my.id`, produksi `https://admin.dvlpid.my.id`).
> - **SSOT Instruksi Agent**: Berkas ini adalah sumber kebenaran tunggal (*Single Source of Truth*); [GEMINI.md](GEMINI.md) hanyalah wrapper tipis penunjuk ke berkas ini.

---

## 1. Tech Stack & Perintah Standar

- **Stack Wajib**: **Framework7 v9** (`framework7/lite-bundle` + `framework7/css/bundle`) + **`framework7-svelte` v9** + **Svelte 5** (*runes & snippets only*) + Vite + TypeScript (`strict: true`, tanpa `any`) + `framework7-icons` + `vite-plugin-pwa` + `browser-image-compression` + IndexedDB offline queue (mis. `idb-keyval` / native IndexedDB) (state via Svelte 5 runes store `.svelte.ts`; tanpa React maupun Tailwind CSS).
- **Kontrak API**: `contracts/openapi.yaml` (OpenAPI 3.1.0) → hasilkan tipe lewat `openapi-typescript` ke `src/types/api.generated.ts`.
- **Perintah Wajib**:
  ```bash
  npm run generate:api   # openapi-typescript ./contracts/openapi.yaml -o ./src/types/api.generated.ts
  npm run typecheck      # svelte-check --tsconfig ./tsconfig.json
  npm run lint           # eslint .
  npm run test           # vitest run
  npm run build          # vite build
  # f7kit audit --staged --json  (opsional jika f7kit terpasang)
  ```

---

## 2. Aturan Keras (*Non-Negotiable Guardrails*)

1. **Jangan Tulis Ulang Tipe Response Backend**: Selalu gunakan tipe hasil `npm run generate:api` dari [contracts/openapi.yaml](contracts/openapi.yaml). Jangan menebak nama field atau bentuk JSON.
2. **Hanya Panggil `/api/pwa/*` & `/pwa/sso/*`**:
   - Dilarang keras memanggil `/api/v1/*` — token Sanctum ber-ability `["pwa"]` **selalu ditolak `403`** di `/api/v1/*`.
   - Autentikasi memakai `Authorization: Bearer <token>` (bukan session cookie Laravel), kecuali redirect browser ke `GET /pwa/sso/start?redirect_uri=...`.
   - Jangan meminta atau menyimpan `DOKTER_V_API_KEY`, kredensial **S3 / RustFS** (`S3_*_ACCESS_KEY`, `S3_*_SECRET_KEY`), atau secret backend apa pun pada variabel `VITE_*` — PWA adalah *public client* di browser. Upload foto ke S3 bucket `dokterv` wajib melalui relay backend (`/api/pwa/field-photos`) atau *presigned PUT* ber-TTL pendek jika endpoint TLS publik S3 tersedia.
   - Jangan *hardcode* URL IdP/rIDM atau memanggil IdP langsung dari PWA — selalu gunakan `data.sso_start_url` dari `GET /api/pwa/auth/config` dengan navigasi browser penuh (`window.location.assign`).
3. **Patuhi Pemisahan Peran (Dokter V Desktop vs PWA)**:
   - **Jangan bangun di PWA**: CRUD Kegiatan, `Rangkaian` (`kegiatan_manmits`), Matriks Excel Paste/Impor Manmit, Pengajuan ST Bersama/Mitra, Approval ST Grup, Pengajuan & Verifikasi Pembayaran (`/a/pembayaran`), Honor/SPK/BAST, Manajemen Master Pegawai/Mitra/SLS, dan Pengaturan WhatsApp.
   - **Invarian `1 Kegiatan = 1 Jenis ST`**: Jenis ST sudah dikunci pada `Kegiatan` di Desktop; PWA hanya menampilkan label read-only (`jenis_surat_tugas_label`) dan tidak menampilkan dropdown pemilih jenis ST.
   - Dokumen cetak PDF resmi dibuka di tab baru dari URL backend (`dokumen.surat_tugas.url_cetak_efektif` atau `penugasan.url_cetak` agar otomatis memilih `/cetak/penugasan-bersama/{id}` saat ST Bersama) memakai `<Link external target="_blank" rel="noopener">` agar tidak dicegat Framework7 Router.
4. **Aturan Teks `NON_SPPD`, `TANPA_LOKASI`, & ST Bersama**:
   - Pisahkan guard **Visum** vs **SPD**:
     - Gate kata `"visum"`, `"cap desa"`, dan tombol **"Visum Dicap"** pada `requires_visum === true` (berlaku untuk seluruh `SPPD` **dan** `NON_SPPD` ber-translok `has_translok=true`; disembunyikan hanya bila `requires_visum === false`).
     - Gate kata `"SPD"`, `nomor_spd`, dan label `"Cetak SPD"` pada `requires_spd === true` (hanya `SPPD`; semua `NON_SPPD` tidak memakai SPD).
   - Bila `requires_transportasi === false` (`NON_SPPD` atau `LEVEL_PENUGASAN_TANPA_LOKASI`), sembunyikan dropdown transportasi dan kirim `null` (default `level_lokasi_pegawai` adalah `LEVEL_PENUGASAN_KECAMATAN`).
   - Tab `/laporan` memanggil `GET /api/pwa/penugasan?scope=mine&perjadin_only=true` secara default (`scope=mine` strictly `nip = user`), dengan toggle opsional `perjadin_only=false`. Setiap Pegawai dalam **ST Bersama** mengisi 1 laporan per `penugasan_id` miliknya sendiri.
5. **Perhatikan Ejaan Enum Backend (`Constants.php`)**:
   - `PERJALAN_DINAS_DALAM_KOTA` *(hanya satu `AN` pada `PERJALAN`)* — jangan tulis `PERJALANAN_DINAS_DALAM_KOTA`!
   - `PERJALANAN_DINAS_LUAR_KOTA` dan `PERJALANAN_DINAS_PAKET_MEETING` *(memakai `PERJALANAN`)*.
   - Selalu ambil label tampilan dari backend (`*_label` atau `GET /api/pwa/master/options`).
6. **Deep-Link WhatsApp Wajib Cocok Persis**:
   Framework7 Router (`<View main url="/">` dengan `browserHistory: true`, `browserHistorySeparator: ''`, `browserHistoryInitialMatch: true`) **wajib** mendukung 6 deep-link WhatsApp berikut ditambah 2 rute *Foto-First*:
   - `/auth/callback` *(menerima `?code=...` dari SSO SAML)*
   - `/alokasi-translok/:id` *(langsung ke form pilih tanggal & lokasi untuk alokasi `#id`)*
   - `/jadwal-translok/:id` *(detail jadwal `#id`: Visum Dicap, Reschedule/Batal, Collect, Ingatkan)*
   - `/penugasan/:id/laporan` *(laporan perjadin & SPTJM untuk penugasan `#id`)*
   - `/penugasan/:id/laporan?tab=foto` *(langsung buka tab/aksi kamera Foto GPS & pemilih Galeri S3)*
   - `/dispensasi` *(antrean persetujuan PPK)*
   - `/kamera` *(Foto Cepat lapangan tanpa perlu memilih ST terlebih dahulu; auto-GPS + timestamp + queue offline IndexedDB → S3)*
   - `/foto-lapangan` *(Galeri / Inbox foto belum terkait → hubungkan ke Surat Tugas dengan saran otomatis)*
   Jika pengguna belum login saat membuka salah satu tautan di atas, simpan URL tujuan ke `sessionStorage`, arahkan ke `/login`, lalu kembalikan ke URL tujuan setelah login/SSO berhasil.
   *(Khusus `/kamera`: jika token lokal sudah ada namun sedang offline, tetap izinkan ambil foto ke IndexedDB queue tanpa memblokir pengguna.)*
7. **Aturan *Foto-First*, Penyesuaian Manual Tersembunyi (7-Tap), & Audit Trail**:
   - Di lapangan, alur utama wajib *zero-friction*: **buka kamera → jepret → GPS & waktu otomatis → simpan antrean offline / unggah ke S3** tanpa memaksa pengguna memilih `Surat Tugas` lebih dulu.
   - Fitur **penyesuaian manual marker koordinat & timestamp** disembunyikan secara default di balik gestur **ketuk 7 kali berturut-turut** (dalam jendela `2.5` detik) pada badge/pill GPS & waktu di `/kamera` atau sheet detail foto; ketuk 7 kali lagi (atau tinggalkan halaman) untuk menutup kembali.
   - Gestur 7-tap adalah **pengaman UX agar tampilan tetap bersih dan bebas salah tekan — bukan mekanisme keamanan**. Saat nilai diubah manual, PWA **wajib tetap mengirim metadata asal** (`device_latitude`, `device_longitude`, `captured_at`, `coord_source`, `time_source`, `is_manual_override`) agar audit trail backend tetap utuh.
   - Kontrak `/api/pwa/field-photos*` (**Phase 012**) kini **live** di backend (termasuk `POST /api/pwa/field-photos/link-batch` dan `field_photos_summary.unlinked_count` di dashboard). Preview foto privat memakai `preview_url` signed URL (`/media/field-photos/{id}/{filename}`).
8. **Tangani Error Kontrak Secara Konsisten**:
   - `503`: Layanan PWA dinonaktifkan sementara → tampilkan layar pemeliharaan + tautan fallback ke `VITE_ADMIN_URL` (Filament Desktop).
   - `401`: Token kedaluwarsa/dicabut → hapus token lokal, simpan path saat ini, arahkan ke `/login`.
   - `403`: Hak akses tidak mencukupi (cek `user.capabilities` & `permissions.*` sebelum merender tombol aksi).
   - `422`: Tampilkan `errors` per field (mis. kuota habis, tanggal bentrok/libur, atau wajib isi `alasan_keterlambatan`).
9. **Aturan Framework7-First & Svelte 5 Runes**:
   - Gunakan komponen bawaan `framework7-svelte` (`App`, `View`, `Page`, `Navbar`, `Toolbar`, `List`, `ListItem`, `ListInput`, `Card`, `Badge`, `Chip`, `Button`, `Sheet`, `Actions`, `SkeletonBlock`, `f7.dialog`, `f7.toast`, `f7.calendar`) serta CSS variables Framework7 dari `contracts/design-tokens.json`. Dilarang *hand-roll* `<dialog>`, `<button>` polos, `<table>` polos, `<input>` polos, modal, atau tab bar kustom.
   - Wajib sintaks **Svelte 5 only** (`$state`, `$derived`, `$effect`, `$props()`, `$bindable()`, `{#snippet name()}...{/snippet}`, dan event props camelCase `onClick`, `onChange`, `onSubmit`); dilarang sintaks Svelte 4 (`export let`, `slot="..."`, `on:click`).
   - Wajib tambahkan `external` (`<Link external target="_blank" rel="noopener">`) untuk semua tautan cetak PDF `/cetak/...`, `VITE_ADMIN_URL`, dan `/saml/logout`.
   - *(Opsional)* Jika skill `framework7` / `framework7-svelte` dan CLI `f7kit` terpasang di mesin AGY CLI, gunakan untuk inspeksi demo/wrapper/CSS vars dan jalankan `f7kit audit --staged --json` sebelum commit.

---

## 3. Peta Rujukan Dokumentasi

- [contracts/openapi.yaml](contracts/openapi.yaml) — Kontrak API OpenAPI 3.1.0 (34 rute / 31 path / 37 operasi `/api/pwa/*` + 2 rute SSO = 33 path)
- [contracts/design-tokens.json](contracts/design-tokens.json) — Palet warna BPS Teal (`#0D9488`), status semantik, tipografi, spasi
- [specs/00-boundaries-and-architecture.md](specs/00-boundaries-and-architecture.md) — Pembagian peran sistem, arsitektur, autentikasi, & error handling
- [specs/01-ux-flows-and-screens.md](specs/01-ux-flows-and-screens.md) — Alur pengguna, 4 tab navigasi, *tap budget*, & wireframe
- [specs/02-ui-design-system.md](specs/02-ui-design-system.md) — Komponen UI, aksesibilitas lapangan, kompresi foto, & microcopy
- [specs/03-environment-and-coolify.md](specs/03-environment-and-coolify.md) — Konfigurasi `.env`, PWA manifest/SW, Dockerfile, Nginx, & deploy Coolify
- [specs/04-implementation-checklist.md](specs/04-implementation-checklist.md) — Milestone `M0`–`M5` & prompt eksekusi AGY CLI
- [specs/05-e2e-workflow-and-qa-scenarios.md](specs/05-e2e-workflow-and-qa-scenarios.md) — Alur end-to-end 2 pintu masuk × 4 fase (Desktop ↔ PWA), peta reminder `T1`–`T9`, & skenario `QA-01`–`QA-12`
