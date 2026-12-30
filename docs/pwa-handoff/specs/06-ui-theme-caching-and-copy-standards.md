# Standar Tema Dark/Light, Edge-to-Edge, SWR Caching & Bahasa UI (`dokterv.dvlpid.my.id`)

Dokumen ini menetapkan standar teknis & UX wajib untuk tim frontend PWA **Dokter V Mobile Companion** (`Framework7 v9 + Svelte 5 + Vite + TypeScript + vite-plugin-pwa`) berdasarkan praktik terbaik 2026 dan kapabilitas aktual REST API `/api/pwa/*`.

---

## 1. Pola Minim Reload & Pembaruan Data Transparan (SWR + API Kita)

Backend `/api/pwa/*` (lihat `openapi.yaml v1.2.0` dan `PwaApiHeadersMiddleware`) sudah menyediakan seluruh primitif HTTP standar:

| Mekanisme | Status Backend Saat Ini | Peran di PWA |
| :--- | :--- | :--- |
| **Strong `ETag` + `If-None-Match` → `304 Not Modified`** | **Aktif di semua `GET /api/pwa/*`** (termasuk `version_etag` semantik pada detail laporan). | Saat pindah tab, tampilkan cache dulu lalu kirim `If-None-Match`. Jika `304`, **nol re-parse JSON & nol re-render**. |
| **`Cache-Control: private, no-cache` + `Vary: Authorization`** | **Aktif otomatis** (tidak menimpa `private, max-age=3600` pada signed media preview). | Browser/SW boleh menyimpan respons lokal secara privat per-user, namun wajib revalidasi `ETag`. |
| **Delta / Incremental Sync (`?since=<ISO-8601>`)** | **Aktif** di `/api/pwa/penugasan`, `/api/pwa/jadwal-translok`, `/api/pwa/field-photos`. | Tarik hanya baris yang `updated_at >= last_synced_at` lalu merge ke store/IndexedDB. |
| **CORS `exposed_headers`** | **Diekspos**: `ETag`, `Last-Modified`, `X-Server-Time`, `X-Request-Id`, `Content-Disposition`. | Pastikan klien membaca `res.headers.get('ETag')` dan `res.headers.get('X-Server-Time')`. |
| **Optimistic Concurrency (`If-Match` → `412`)** | **Aktif** di `PUT/POST /api/pwa/penugasan/{id}/laporan` (`current_updated_at` + `ETag`). | Cegah overwrite diam-diam saat laporan diedit dari dua tab/perangkat. |

### Aturan UX Saat Data Baru Tiba (Jangan Ubah Layar Diam-Diam)
1. **Navigasi Instan (*Stale-While-Revalidate*):** simpan cache per-endpoint di memory + IndexedDB (Svelte store / TanStack Query). Saat user kembali ke tab yang pernah dibuka, **langsung tampilkan data terakhir** — hindari full-page skeleton/spinner yang bikin layar melompat.
2. **Indikator Revalidasi Halus (Non-Blocking):** selama background fetch berjalan, tampilkan bar/chip tipis `"Menyinkronkan…"` atau timestamp `"Diperbarui 2 mnt lalu"` (mengacu `X-Server-Time`).
3. **Deferred Swap / Banner *"Data Baru Tersedia"* pada Form/Detail Aktif:**
   - Pada **daftar pasif** yang sedang tidak difokuskan user → boleh merge item yang berubah + sorotan warna halus 1–2 detik + badge `"Diperbarui"`.
   - Pada **form yang sedang diedit** (mis. `Isi Laporan`) atau detail yang sedang dibaca → **jangan pernah menimpa isi form atau menggeser posisi scroll secara diam-diam**. Bandingkan `ETag` respons baru dengan `ETag` yang dirender; jika berbeda, munculkan banner/pill `"Versi terbaru tersedia · Muat Ulang"`.
4. **Penanganan Konflik `412 Precondition Failed`:** tampilkan dialog jelas `"Laporan sudah diubah di perangkat lain. Muat versi terbaru agar perubahan Anda tidak tertimpa?"` dengan opsi **Muat Versi Terbaru** / **Salin Catatan Saya**.
5. **Opt-In Klarifikasi AI (`clarification_mode`):** server memakai default **`off`** bila field tidak dikirim (demi kompatibilitas PWA lama). PWA baru **wajib** mengirim `"clarification_mode": "auto"` secara eksplisit saat memakai fitur klarifikasi 1-sesi.

---

## 2. Dark / Light / System Mode & Komponen Berbasis Warna

Gunakan arsitektur **3-layer semantic token** (`color-scheme: light dark` + CSS `light-dark()` + class **`.dark`** Framework7 v9 / `autoDarkTheme: true`). **Komponen UI dilarang memakai hex mentah** — hanya bind ke semantic token.

> *Catatan Framework7 v9:* gunakan class **`.dark`** pada `<html>` (dan `autoDarkTheme: true` di init Framework7). Bila ada style lama memakai `.theme-dark`, migrasikan ke `.dark` agar tidak terpecah antara background dan komponen bawaan Framework7.

```css
:root {
  color-scheme: light dark;

  /* 1. Permukaan (hindari pure #000000 agar tidak halation/silau) */
  --surface-canvas: light-dark(#F8FAFC, #0F172A);
  --surface-card: light-dark(#FFFFFF, #1E293B);
  --surface-elevated: light-dark(#FFFFFF, #243247); /* naik luminance ~5–8% di dark mode */
  --surface-bar: light-dark(#FFFFFF, #0F172A);       /* wajib sama dengan theme-color! */

  /* 2. Teks & Border Adaptif (alpha border, bukan abu solid terang!) */
  --text-primary: light-dark(#0F172A, #F8FAFC);
  --text-secondary: light-dark(#475569, #CBD5E1);
  --border-subtle: light-dark(rgba(15, 23, 42, 0.08), rgba(248, 250, 252, 0.12));
  --border-control: light-dark(rgba(15, 23, 42, 0.24), rgba(248, 250, 252, 0.28)); /* >= 3:1 */

  /* 3. Badge & Banner Semantik (wajib pasang icon/label, bukan warna saja) */
  --tone-info-bg: light-dark(#EFF6FF, rgba(59, 130, 246, 0.16));
  --tone-info-fg: light-dark(#1E40AF, #BFDBFE);
  --tone-info-border: light-dark(#BFDBFE, rgba(96, 165, 250, 0.35));

  --tone-success-bg: light-dark(#ECFDF5, rgba(16, 185, 129, 0.16));
  --tone-success-fg: light-dark(#065F46, #A7F3D0);
  --tone-success-border: light-dark(#A7F3D0, rgba(52, 211, 153, 0.35));

  --tone-warn-bg: light-dark(#FFFBEB, rgba(245, 158, 11, 0.16));
  --tone-warn-fg: light-dark(#92400E, #FDE68A);
  --tone-warn-border: light-dark(#FDE68A, rgba(251, 191, 36, 0.35));

  --tone-danger-bg: light-dark(#FEF2F2, rgba(239, 68, 68, 0.16));
  --tone-danger-fg: light-dark(#991B1B, #FECACA);
  --tone-danger-border: light-dark(#FECACA, rgba(248, 113, 113, 0.35));
}
```

### Aturan Kontras Pasangan Foreground ↔ Background (WCAG 2.2 + APCA)
- **Wajib uji kedua mode secara terpisah** — pasangan warna yang lolos di mode terang sering gagal di mode gelap (mis. teks putih di atas kuning pucat, teks abu gelap di atas badge biru gelap, atau label muted yang tenggelam).
- **Ambang wajib:**
  - Teks normal (`<18px`): **WCAG 2.2 >= 4.5:1** (target persepsi modern **APCA `Lc >= 60–75`** sesuai ukuran/polaritas).
  - Teks besar (`>=18px` bold / `>=24px`) & komponen non-teks (border input, ikon aksi, focus ring): **WCAG 2.2 >= 3:1**.
- **Gunakan pasangan token (`*-bg` selalu dipasangkan dengan `*-fg` pasangannya)** — jangan pernah mencampur `--tone-warn-bg` dengan `color: white` atau `--text-muted` sembarangan.
- **Larangan keras:**
  - Jangan gunakan `filter: invert(1)` atau membalik hex secara naif (warna status jadi rusak).
  - Jangan gunakan `#000000` murni untuk kanvas dark mode (picu *halation* / silau).
  - Jangan gunakan aksen neon/saturasi tinggi di dark mode — turunkan saturasi & naikkan lightness-nya agar nyaman dibaca.
  - Uji seluruh state interaktif (`default`, `hover/pressed`, `focus`, `disabled`).

### Aturan Kunci Button, Card & Border (Anti-Jelek saat Pindah Light ↔ Dark)
- **Jangan pakai `border: 1px solid #E2E8F0` / `border-gray-200` statis** — saat mode gelap aktif, garis abu terang itu terlihat seperti "bingkai neon" kasar. Gunakan `--border-subtle` berbasis **alpha (`rgba`)**, atau card **tanpa border** yang dibedakan lewat elevasi luminance (`--surface-card` di atas `--surface-canvas`).
- **Tombol sekunder/outline:** pakai `--border-control` (kontras >= **3:1** terhadap latar di kedua mode) dan teks `--text-primary` / `--f7-theme-color`.
- **Banner:** gunakan latar lembut (`--tone-*-bg`), teks tinggi kontras (`--tone-*-fg`, WCAG **>= 4.5:1**), dan garis aksen sisi kiri `3px solid var(--tone-*-border)` alih-alih kotak solid menyala.
- **Ikon SVG:** selalu gunakan `currentColor` (hindari fill hex permanen).
- **Anti-FOUC saat boot:** pasang inline script kecil di `<head>` sebelum Svelte mount untuk membaca preferensi tema (`light` / `dark` / `system`) dan memasang class `.dark` + atribut `color-scheme` sebelum paint pertama.

### Konsistensi Warna Input, Select, Textarea & Autofill (Anti-"Kotak Aneh")
Masalah yang sering terjadi: kotak `<input>`/`<select>`/`<textarea>` tampak putih terang di tengah card gelap, atau abu kusam di tengah card putih — terutama saat browser menyalakan **autofill** atau *user-agent stylesheet* tidak mengikuti mode.

1. **Sinkronkan Hierarki Surface (Base → Card/List → Input):**
   ```css
   :root {
     color-scheme: light;
     --f7-page-bg-color: #F8FAFC;
     --f7-card-bg-color: #FFFFFF;
     --f7-list-bg-color: #FFFFFF;
     --f7-input-bg-color: transparent;        /* menyatu di dalam list inset */
     /* atau jika input standalone (boxed): #F1F5F9 di atas card #FFFFFF */
   }

   html.dark {
     color-scheme: dark;
     --f7-page-bg-color: #0F172A;             /* Layer 0: canvas */
     --f7-card-bg-color: #1E293B;             /* Layer 1: card / list */
     --f7-list-bg-color: #1E293B;
     --f7-input-bg-color: #243247;            /* Layer 2: input sedikit lebih terang, BUKAN putih/abu terang */
   }
   ```
   - **Di dalam `<List strong inset>` Framework7:** gunakan struktur standar `<ListItem>` / `<ListInput>` (`item-content item-input` → `item-input-wrap`) dengan input **`transparent`** agar otomatis menyatu dengan permukaan card/list tanpa kotak ganda.
   - **Input berdiri sendiri (*boxed* / searchbar):** naikkan luminance tipis ~5–8% dari permukaan card (`--surface-input`), **jangan** pernah memakai `background: #fff` atau `bg-gray-100` hardcoded.
2. **Wajib Override Autofill Browser (Chrome/Safari):**
   ```css
   input:-webkit-autofill,
   input:-webkit-autofill:hover,
   input:-webkit-autofill:focus,
   textarea:-webkit-autofill,
   select:-webkit-autofill {
     -webkit-text-fill-color: var(--text-primary) !important;
     -webkit-box-shadow: 0 0 0 1000px var(--f7-input-bg-color) inset !important;
     transition: background-color 5000s ease-in-out 0s;
   }
   ```
   Pastikan `color-scheme: light` / `color-scheme: dark` ikut diset pada `html` agar *datepicker*, *dropdown select*, dan *scrollbar* bawaan OS tidak berkedip putih di mode gelap.
3. **Placeholder & Fokus Input:** teks placeholder wajib punya kontras layak di kedua mode (`--text-secondary`), dan border kontrol fokus memakai `--f7-theme-color` / kontras >= **3:1**.

---

## 3. Ketahanan Layout terhadap Teks Panjang (Anti-Wrap Aneh & Overflow)

Nama kegiatan BPS, nama pegawai bergelar panjang, dan badge status sering memiliki panjang tak terduga. Pada Flexbox mobile, item default memiliki `min-width: auto` sehingga menolak mengecil dan mendorong badge/tombol keluar layar atau memecah teks per huruf secara buruk.

### Resep CSS Wajib untuk Baris Flex Mobile
```css
.row {
  display: flex;
  align-items: center;
  gap: 8px;
  width: 100%;
}

/* 1. Wajib pada child teks fleksibel agar boleh menyusut */
.row-text {
  flex: 1 1 auto;
  min-width: 0;
}

/* 2. Lindungi ikon, badge status, dan tombol aksi agar tidak ter-squish / terwrap aneh */
.row-icon,
.row-badge,
.row-action {
  flex-shrink: 0;
  white-space: nowrap;
}

/* 3. Truncation 1 baris (subjudul, nama lokasi, label pendek) */
.truncate-1 {
  display: block;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

/* 4. Clamp 2 baris (nama kegiatan BPS panjang pada kartu) */
.truncate-2 {
  display: -webkit-box;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
  overflow: hidden;
  overflow-wrap: anywhere; /* aman untuk kode/nomor ST panjang tanpa spasi */
  min-width: 0;
}
```
- **Chip / filter horizontal:** gunakan `overflow-x: auto; flex-wrap: nowrap; white-space: nowrap;` pada deretan filter agar chip tidak bertumpuk 3 baris memenuhi layar.
- **Teks angka & tanggal:** gunakan `font-variant-numeric: tabular-nums;` agar kolom kuota/tenggat sejajar dan tidak menggeser elemen sebelah saat angka berubah.
- **Aturan ruang tombol di kartu sempit (`320px–360px`):** bila kartu memiliki judul panjang + badge + 2 tombol, **tumpuk metadata dan tombol di baris bawah terpisah** (`flex-direction: column`), bukan dipaksa 1 baris horizontal.

---

## 4. Edge-to-Edge Safe Area, Status Bar & Gesture Handle

Untuk menghilangkan celah warna yang "terputus" di belakang jam/status bar HP (atas) maupun gesture pill (bawah) di Android Chrome & iOS Safari:

1. **Viewport wajib `viewport-fit=cover`:**
   ```html
   <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
   ```
2. **Dual `<meta name="theme-color">` + Sinkronisasi Dinamis JS:**
   ```html
   <meta name="theme-color" content="#FFFFFF" media="(prefers-color-scheme: light)">
   <meta name="theme-color" content="#0F172A" media="(prefers-color-scheme: dark)">
   ```
   - Saat pengguna mengganti tema manual (Light/Dark/System) atau masuk halaman berlatar gelap (mis. `/kamera` `#0B1120`), **helper JS wajib memperbarui `content` tag `theme-color`** agar status bar HP persis sama warnanya dengan piksel teratas `<Navbar>` / header halaman.
   - Nilai `theme_color` & `background_color` di `manifest.webmanifest` harus cocok dengan warna dasar (`#FFFFFF` / `#0F172A`).
3. **iOS Safari Standalone:**
   ```html
   <meta name="apple-mobile-web-app-capable" content="yes">
   <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
   ```
   Karena `black-translucent` membuat status bar transparan, `<Navbar>` / container teratas **wajib** diberi `background: var(--surface-bar); padding-top: env(safe-area-inset-top);` sehingga teks status bar kontras di kedua mode.
4. **Gesture Handle Area (Bawah — Android Edge-to-Edge & iOS Home Indicator):**
   - `<Toolbar tabbar icons bottom>` dan `<Toolbar bottom>` wajib memiliki `background: var(--surface-bar);` yang melebar **penuh sampai tepi bawah layar** (termasuk di belakang area `env(safe-area-inset-bottom)`), lalu isi tombolnya diberi `padding-bottom: env(safe-area-inset-bottom, 0px);` (bukan `margin-bottom`!).
   - Hindari menumpuk ruang putih/abu ganda antara konten `<Page>` dan tabbar — gunakan `--f7-toolbar-height` Framework7 dengan `background` satu kesatuan token `--surface-bar`.
   - Untuk sticky footer dinamis di Android Chrome, manfaatkan fallback `env(safe-area-inset-bottom, 0px)` (serta `env(safe-area-max-inset-bottom)` bila didukung) agar tidak memicu *layout thrashing* saat scroll.

---

## 5. Gate Deteksi Deterministik untuk Stack PWA (`Framework7 Svelte + Vite + Playwright`)

Untuk menjaga kualitas UI/UX secara otomatis di CI / sebelum rilis (tanpa mengandalkan review mata saja):

| Lapisan Gate | Tool Deterministik | Apa yang Dicek Otomatis |
| :--- | :--- | :--- |
| **1. Token, Border & Input CSS** | `stylelint` (`color-no-hex`, `declaration-property-value-disallowed-list`) | Tolak hex mentah (`#e2e8f0`, `#fff`, `#000`), `background: white` pada input, & border solid statis di file komponen `src/pages/**` dan `src/components/**`; wajib pakai `var(--...)` semantic token. |
| **2. Copy, Anti-Jargon & Anti-Enum Underscore** | Script AST/ripgrep + TypeScript `Record<Enum, Meta>` | Blokir kata teknis terlarang (`S3`, `RustFS`, `IndexedDB`, `Inbox`, `ETag`, `client_uuid`, `412`) di teks tampilan `.svelte`; verifikasi tidak ada enum mentah ber-underscore (`MENDEKATI_BATAS`, `STATUS_PENGAJUAN_`, `PERJALAN_DINAS_`, `belum_dibuat`) yang dirender langsung. |
| **3. Kontras & Visual Dual-Mode (WCAG 2.2)** | `Playwright` + `@axe-core/playwright` | Jalankan rute utama (`/`, `/jadwal`, `/laporan`, `/profil`, `/kamera`, `/foto-lapangan`, `/penugasan/:id/laporan`) dengan `colorScheme: 'light'` **dan** `colorScheme: 'dark'`; pastikan `violations === []` (WCAG AA >= 4.5:1 teks, >= 3:1 border/ikon kontrol, plus sanity-check APCA bila diaktifkan) + cek background `<input>` serasi dengan permukaan card induk + simpan screenshot untuk inspeksi. |
| **4. Layout Overflow & Stress-Test Teks Panjang** | Assertion Playwright (`viewport: 360×800` & `320×640`) | Injeksi nama kegiatan & nomor ST panjang tanpa spasi, lalu pastikan `document.documentElement.scrollWidth <= window.innerWidth` (nol horizontal overflow) dan badge/tombol tidak terpotong atau menumpuk vertikal. |
| **5. Seam Status Bar Check** | Assertion Playwright | Verifikasi `<meta name="viewport">` memuat `viewport-fit=cover`, `<meta name="theme-color">` selalu sama dengan `getComputedStyle(navbar).backgroundColor` pada mode `light` maupun `dark`, dan `paddingBottom` tabbar menghormati safe-area. |
| **6. SWR / Offline Check** | Assertion Playwright | Buka `/penugasan/:id/laporan` → navigasi keluar → kembali; verifikasi request kedua mengirim `If-None-Match` dan menerima `304`, serta tidak me-render spinner layar penuh bila cache sudah tersedia. |

---

## 6. Anti-"Badge Soup" pada Kartu Mobile (Batas & Alternatif Desain)

Menumpuk 4–6 badge/pill dalam 1 kartu mobile merusak fokus mata dan membuat pengguna lambat memindai daftar.

### Aturan Wajib Kartu Daftar Mobile
1. **Batas keras: maks 1 badge status utama per kartu** (yang paling menentukan tindakan user saat ini, mis. `Terlambat` / `Mendekati Batas` / `Menunggu PPK`).
2. **Ganti badge sekunder menjadi Metadata Row teks bersih** dipisah titik tengah (`·`) dengan warna `--text-secondary`:
   - ❌ **Badge Soup:** `[Perjalanan Dalam Kota]` `[ST Bersama · 4 org]` `[Disetujui]` `[Draft]` `[Mendekati Batas]`
   - ✅ **Bersih & Cepat Dipindai:**
     - Baris 1 (Judul + 1 Badge): **`Survei IMK 2026 — Uji Lapangan`** &nbsp;&nbsp; `[Mendekati Batas]`
     - Baris 2 (Metadata teks): `Dalam Kota · ST Bersama (4 org) · 10–12 Des 2026`
     - Baris 3 (Tersier): `Kec. Segedong · Draf tersimpan`
3. **Alternatif lain pengganti badge berlebih:**
   - **Aksen border kiri kartu (`3px solid`)** untuk menandai urgensi/status (tanpa menambah pill baru).
   - **Primary + Overflow (`+2`)** bila memang ada banyak label tag di halaman detail.
   - **Progressive Disclosure:** pindahkan informasi teknis/sekunder (nomor SPD, sumber koordinat, status disposisi detail) ke halaman detail atau `<Sheet>`, bukan dipajang semua di kartu daftar.
   - **Uji Redundansi & Uji Aksi:** jangan taruh badge `[Perjadin]` di setiap kartu halaman yang memang sudah berisi daftar Perjadin; tanyakan *"apakah badge ini mengubah aksi user sekarang?"* Jika tidak, hapus atau jadikan teks kecil.

---

## 7. Larangan Teks Underscore / Enum Mentah (Exhaustive Label Mapping)

**Jangan pernah merender nilai enum API mentah** (seperti `MENDEKATI_BATAS`, `STATUS_PENGAJUAN_DISETUJUI`, `PERJALAN_DINAS_DALAM_KOTA`, `belum_dibuat`) langsung ke UI. Gunakan **dictionary TypeScript `Record<UnionType, LabelMeta>`** yang bersifat *exhaustive* (build gagal bila backend menambah status baru belum dipetakan) + fungsi fallback aman yang mengganti `_` dengan spasi.

```ts
// src/lib/status-labels.ts — gunakan `as const` union + Record (tanpa TS enum)
export function formatFallbackLabel(raw: string): string {
  return raw
    .replace(/^(STATUS_PENGAJUAN_|LEVEL_PENUGASAN_|TRANSPORTASI_)/, '')
    .replace(/_/g, ' ')
    .toLowerCase()
    .replace(/\b\w/g, (c) => c.toUpperCase());
}
```

### Peta Label Resmi dari `contracts/openapi.yaml`

| Field / Enum API | Nilai Mentah (DILARANG di UI) | Label Manusia di UI |
| :--- | :--- | :--- |
| `status_tenggat` | `AMAN` / `MENDEKATI_BATAS` / `TERLAMBAT` / `SELESAI_DIAJUKAN` | `Aman` / `Mendekati Batas` / `Terlambat` / `Sudah Diajukan` |
| `status_dispensasi` | `NONE` / `MENUNGGU_PPK` / `DISETUJUI` / `DITOLAK` | *(sembunyikan)* / `Menunggu PPK` / `Disetujui PPK` / `Ditolak PPK` |
| `status_pengajuan` | `STATUS_PENGAJUAN_DIKIRIM` / `PERLU_REVISI` / `DISETUJUI` / `DICETAK` / `DIKUMPULKAN` / `DICAIRKAN` / `DIBATALKAN` / `DITOLAK` | `Diajukan` / `Perlu Revisi` / `Disetujui` / `Dicetak` / `Dikumpulkan` / `Cair` / `Dibatalkan` / `Ditolak` |
| `status_laporan` | `belum_dibuat` / `draft` / `selesai` | `Belum Dibuat` / `Draf` / `Selesai` |
| `jenis_surat_tugas` | `NON_SPPD` / `PERJALAN_DINAS_DALAM_KOTA` / `PERJALANAN_DINAS_LUAR_KOTA` / `PERJALANAN_DINAS_PAKET_MEETING` | `Non-SPPD` / `Dalam Kota` / `Luar Kota` / `Paket Meeting` |
| `field_photos.status` | `UNLINKED` / `LINKED` / `ARCHIVED` | `Belum Tertaut` / `Sudah Tertaut` / `Diarsipkan` |
| `coord_source` / `time_source` | `GPS_DEVICE` / `DEVICE_CLOCK` / `EXIF` / `MANUAL_ADJUSTED` | `GPS Perangkat` / `Jam Perangkat` / `Dari Foto` / `Disesuaikan Manual` |

---

## 8. Kamus Bahasa Sederhana (Hapus Jargon Teknis dari UI)

**Prinsip:** pengguna lapangan adalah pegawai/mitra statistik BPS, bukan engineer backend. Tulis apa yang mereka rasakan & lakukan.

| ❌ Hindari di UI (Jargon Teknis) | ✅ Gunakan di UI (Bahasa Sehari-hari) |
| :--- | :--- |
| `S3`, `Tersimpan S3`, `S3 Sync`, `Galeri S3` | **`Tersimpan`**, **`Tersimpan di server`**, **`Galeri Foto`** |
| `Inbox`, `Inbox Foto` | **`Galeri Foto`**, **`Foto Belum Tertaut`** |
| `IndexedDB`, `Local Queue`, `Outbox` | **`Tersimpan di perangkat`** / **`Menunggu Sinyal`** |
| `EXIF`, `Metadata EXIF` | **`Tanggal & lokasi foto`** |
| `client_uuid`, `Idempotency-Key` | *(sembunyikan sepenuhnya — internal teknis)* |
| `ETag`, `304`, `412 Precondition Failed` | **`Versi terbaru tersedia · Muat Ulang`** / **`Data sudah diubah di perangkat lain`** |
| `API`, `Endpoint`, `Payload` | **`Server`** / **`Data laporan`** |
| `Dashboard` | **`Beranda`** |

---

## 9. Prinsip Anti-Duplikasi Navigasi (Bottom Tabbar vs Beranda)

1. **Satu Tujuan Utama = Satu Pintu Navigasi Permanen:** keempat menu utama (**`Beranda`**, **`Jadwal`**, **`Laporan`**, **`Profil`**) **hanya** hidup di `<Toolbar tabbar icons bottom>`.
   - **Jangan** taruh tombol logo/link `"Beranda"`, `"Buka Jadwal"`, `"Lihat Profil"`, atau tombol peluncur duplikat di `<Navbar>` atas maupun di deretan kartu cepat statis Beranda.
2. **Peran Beranda = Tindakan Mendesak Kontekstual (bukan Menu Duplikat):**
   - Tampilkan kartu di `/` **hanya jika ada aksi nyata** (`count > 0`, mis. `"2 kuota jadwal belum diisi"`, `"3 foto belum dihubungkan ke Surat Tugas"`, `"1 berkas mendekati batas waktu"`). Jika `0`, sembunyikan agar Beranda tetap tenang & cepat dipahami.
3. **Header Atas (`<Navbar>`) Minimal:** hanya untuk **judul halaman**, tombol **Kembali (`<`)** saat masuk sub-halaman, dan maksimal 1 aksi kontekstual halaman tersebut (bukan duplikat tabbar).
4. **Gunakan Kata Benda untuk Tab:** `Beranda`, `Jadwal`, `Laporan`, `Profil` (3–5 item, target sentuh >= `44×44px`, status aktif terkunci jelas).

---

## 10. Obsidian AMOLED Dark Mode & Android Gesture Bar (Implementasi Des 2026)

- **Canvas & Permukaan Obsidian:** `html.dark` menggunakan latar utama **`#000000`**, permukaan kartu/kalender/list **`#08080a`**, track searchbar & segmented control **`#050507`**, dan border hairline **`rgba(255, 255, 255, 0.11)`** (hindari abu-abu pudar berlapis seperti `#161618` / `#27272a`).
- **Kartu Prioritas / To-Do Tenang:** di mode gelap, gunakan permukaan `#08080a` + **hanya aksen garis kiri `3px`** (merah/amber/biru/teal) + tombol monokrom `#141418` — **dilarang** menumpuk blok isi warna-warni & tombol merah/oranye solid berturut-turut.
- **Segmented & Filter Chips:** unselected `#000000` outline bersih; selected tint 20–24% + border hairline aksen (`Semua` diselaraskan ke **teal**, bukan biru elektrik).
- **Android WebAPK Gesture Handle:** set `manifest.webmanifest` `theme_color` & `background_color` ke **`#000000`** untuk dark mode. Catatan Chromium Issue `40759522`: WebAPK meng-compile `theme_color` statis ke APK wrapper — perubahan `<meta name="theme-color">` langsung mengubah top bar, tetapi bottom gesture bar baru berubah setelah rebuild WebAPK (~24 jam) atau **uninstall → hapus site data → install ulang**.

---

## 11. Framework7 v9 Inline Calendar Guard

- Framework7 v9 `renderToolbar()` menghasilkan `.toolbar.toolbar-top` (bukan `.toolbar.calendar-header`). Aturan global `.navbar ~ * .toolbar-top` menggeser toolbar bulan/tahun turun ~64px menimpa header hari & baris tanggal `1–6`.
- **Wajib** override `.calendar-inline-wrap .calendar .toolbar.toolbar-top` (beserta selector `.md .navbar ~ *`) dengan `position: relative !important; top: 0 !important; transform: none !important;` dan reset `--f7-page-toolbar-top-offset: 0px !important;`.
- Karena `calendar.destroy()` mode inline tidak menghapus DOM yang di-append ke `containerEl`, **wajib** memanggil `el.replaceChildren()` sebelum `f7.calendar.create(...)` dan di cleanup `$effect`.

---

## 12. Motion (`@number-flow/svelte` + `transitions.dev`) & Universal SWR

- **NumberFlow (`@number-flow/svelte`, MIT):** bungkus dalam `AnimatedNumber.svelte` (`locales="id-ID"`, `tabular-nums`, `respectMotionPreference={true}`). Dengarkan `page:afterout` (reset senyap ke `0` saat tersembunyi) & `page:beforein` (roll `0 → nilai` tiap kembali ke halaman `keepAlive: true`).
- **Transisi GPU-composited (`transitions.dev`):** hanya animasikan `transform` & `opacity` (`dv-panel-reveal`, `dv-agenda-swap`, `dv-todo-stagger`, `dv-todo-card`), penuh dukungan `@media (prefers-reduced-motion: reduce)`.
- **Universal SWR & `.dv-sync-indicator`:** **seluruh** halaman data (`/`, `/jadwal`, `/laporan`, `/foto-lapangan`, `/dispensasi`, `/jadwal-translok/:id`, `/alokasi-translok/:id`, `/penugasan/:id/laporan`) wajib hidrasi sinkron via `readApiCache()` (tampilkan skeleton hanya jika cache kosong & data kosong) dan memakai bar tipis `.dv-sync-indicator` saat validasi latar belakang. Seluruh halaman list utama + Galeri + Dispensasi memakai `keepAlive: true`.
- **Stabilisasi Signed Preview URL (`photoCache.ts`):** karena `FieldPhotoService::makePreviewUrl()` merotasi `?expires=&signature=` tiap request sementara `serveSignedPreview` sudah mengirim `Cache-Control: private, max-age=3600`, client wajib mempertahankan URL lama per `(id, sha256)` selama sisa masa berlaku `> 300s` (dan mengosongkannya saat logout via `clearApiCache()`).

---

## 13. Fiscal Year Rollover & Context-Matched Empty States

- **API Kontrak (`FiscalYearScopeService`):**
  - Query params standar opsional: `?tahun=<int>` (default tahun aktif server) dan `?include_archived=<bool>` (default `false`). Masa tenggang awal Januari dapat diatur via env `PWA_FISCAL_CUTOFF_GRACE_DAYS` (default `0`).
  - **ST lintas tahun** (`29 Des – 2 Jan`) tetap tampil di kedua tahun (overlap filter). Saat default tahun aktif tanpa `?tahun=`, ST mendatang awal tahun berikutnya (`>= Jan 1` / `>= today`) tetap tampil.
  - **Arsip foto non-destruktif:** `status=ARCHIVED` mengembalikan foto berstatus `ARCHIVED` **atau** foto tahun sebelumnya tanpa mutasi DB; `loadCandidatePenugasansForUser()` dibatasi ke tahun yang sama.
  - **Metadata respons:** `meta.tahun_aktif`, `meta.tahun`, `meta.is_archived`, `meta.available_years`, plus `fiscal_context` & `archive_summary` pada `/api/pwa/dashboard`, dan `fiscal_year` / `is_archived` pada resource penugasan, jadwal, & foto.
- **UX Multi-Tahun:** 1 kontrol global **`Tahun Data`** di `ProfilPage`, banner tenang `ArchiveBanner` (hanya baca) saat melihat arsip, tab **`Arsip`** di Galeri, chip `Arsip {tahun}` di Laporan, dan tautan tenang *Lihat Arsip* di Beranda.
- **Empty States Anti-Slop:**
  - *All caught up:* `"Semua tugas tahun {tahun} beres"` / `"Tidak ada laporan tertunda"` (tanpa exclamation/gimmick).
  - *Filtered / dead-end:* `"Tidak ditemukan untuk '{query}'"` + CTA tunggal **`Hapus Filter`**.
  - *Arsip / zero-data:* jelaskan konteks + maksimal 1 CTA relevan (`Buka Kamera` / `Kembali ke {tahun_aktif}`).
- **Bahasa Profil:** petakan `user.roles` lewat `formatRoleLabel()` (bebas snake_case), ganti `Monitor` → `Pemantau`, `Akhiri Sesi SSO rIDM (Browser)` → `Keluar Akun BPS di Browser`.

---

## 14. GPS Map Camera: Multi-Shot Burst & Satellite Map Watermark

- **Non-Blocking Multi-Shot Pipeline (`/kamera`):**
  - Shutter (`Jepret`) **tidak pernah diblokir** oleh kompresi, unduh peta satelit, atau unggah S3.
  - Gunakan `<input type="file" capture="environment">` untuk kualitas kamera native + `<input multiple>` pada `Dari HP`.
  - Tiap jepretan langsung memicu **shutter flash (`dv-shutter-flash`)**, haptik (`navigator.vibrate(35)`), dan thumbnail instan di **filmstrip sesi (`dv-filmstrip`)** dengan status live (`…` proses / `◷` antre / `↑` unggah / `✓` selesai / `!` gagal).
  - Pengguna bebas mengambil 2–3× foto beruntun lalu menekan **`Selesai (N)`** untuk kembali ke Galeri sementara unggahan selesai di latar belakang via `photoQueueStore`.
- **Satellite Mini-Map Watermark (`satelliteMapTile.ts` + `watermarkCanvas.ts`):**
  - Sumber tile gratis tanpa API key & CORS-safe (`Access-Control-Allow-Origin: *`): **Esri World Imagery** `https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}`.
  - Gunakan `crossOrigin = 'anonymous'`, grid 2×2 Web Mercator agar koordinat selalu tepat di tengah crop persegi, marker pin merah + border putih + atribusi `Esri`, cache memori LRU (24 tile), dan `prewarmSatelliteTiles()` saat GPS terkunci.
  - Timeout ketat `3.5s` dengan fallback aman (jika offline, watermark teks waktu + koordinat tetap tercetak tanpa gagal / tanpa tainted canvas).
- **Reverse Geocoding Gratis Tanpa API Key (`reverseGeocode.ts`):**
  - Menggunakan **BigDataCloud Client-Side Reverse Geocoding API** (`https://api.bigdatacloud.net/data/reverse-geocode-client?localityLanguage=id`) yang memang dirancang untuk browser, gratis tanpa API key, dan CORS `*`.
  - Parse `localityInfo.administrative` (`adminLevel` `6` Kecamatan, `5` Kabupaten/Kota, `4` Provinsi) agar hasilnya `"Mempawah Hilir, Mempawah, Kalimantan Barat"` (bukan `"Kalimantan"` dari `principalSubdivision`).
  - Cache grid `~110 m` (`toFixed(3)`, LRU 40 entri), timeout ketat, simpan ke `alamat_terdeteksi` & cetak di baris atas watermark.

---

## 15. Native File Sharing (Web Share API Level 2) & CORS `/media/*`

- **Istilah standar:** **Web Share API Level 2** (`navigator.share({ files: [file] })` + `navigator.canShare({ files: [file] })`) untuk membuka **Native Share Sheet** OS dengan berkas foto/video asli (bukan tautan URL).
- **Wajib CORS `/media/*`:** `config/cors.php` backend wajib menyertakan `'media/*'` di `'paths'` agar `fetch(preview_url, { mode: 'cors' })` tidak diblokir browser.
- **Transient User Activation:** Lightbox memanggil `preloadMediaFile()` begitu slide aktif tampil agar saat user mengetuk **Bagikan**, `File` dibaca **sinkron** dari cache RAM sebelum memanggil `navigator.share({ title, text, files: [file] })` tanpa `await` jaringan di depannya. Bila `NotAllowedError` terjadi karena gestur kadaluarsa di *slow-path*, kembalikan `'retry_needed'` (*"File siap dikirim — ketuk Bagikan sekali lagi."*) alih-alih diam-diam menyalin URL.
