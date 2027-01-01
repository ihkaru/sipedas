# DESIGN.md — Dokter V Web Landing Page (Januari 2027 Anti-AI-Slop)

Dokumen ini menyelaraskan landing page **Dokter V Web** (`resources/views/welcome.blade.php`) dengan bahasa desain **Dokter V PWA** (`dokterv-pwa`), berdasarkan riset pola UI *anti-AI-slop* per **Desember 2026 / Januari 2027**.

## 1. Pola AI-Slop yang Dilarang & Alternatifnya

| Pola Dilarang | Alasan | Alternatif Dipilih | Rasional |
|:---|:---|:---|:---|
| Gradien ungu-cyan neon & orb blur (`filter: blur()`) | Terlalu generik, membebani GPU, terasa *crypto/AI wrapper* | **Obsidian `#000000` / Crisp Mist `#f8fafc` + BPS Blue `#006aa3`** + SVG kontur topografi halus | Wibawa institusional, kontras WCAG AA+ (`5.85:1` light, `12.6:1` dark), hemat baterai. |
| Default font seragam (`Inter`/`Roboto` saja) | Ciri utama template prompt otomatis | **`Google Sans` + aksen italic `Newsreader` + `IBM Plex Mono` (`tabular-nums`)** | Hirarki editorial tajam untuk tajuk, UI tenang, dan presisi angka/metadata. |
| Ikon `sparkles` & klaim *"Powered by AI"* | *Sparkle fatigue* di sektor pemerintahan | **Outcome-led copy + ikon SVG garis fungsional + panel transparansi *human-in-the-loop*** | Membangun kepercayaan melalui keterbukaan kendali petugas. |
| Dinding 3 kartu simetris / card-in-card | Semua fitur terlihat berbobot sama | **Asymmetric hero split + pipeline 4-langkah berpemisah hairline (`1px`) + indeks modul 2 kolom** | Ruang napas terarah dan kepadatan informasi fungsional. |
| Foto stok Unsplash kantor generik | Tidak mewakili identitas produk | **Showcase UI nyata Dokter V Web & PWA Mobile** yang dibangun langsung oleh koreografi 6 kursor | Membuktikan fungsi nyata produk dalam 3 detik pertama. |

## 2. Identitas Bersama Web & PWA
- **Logo:** `public/logo.svg` (`09 · Heritage Knot V` — Biru `#008ED6`, Hijau `#5EA828`, Amber `#E4851A`, simpul Teal `#0D9488`).
- **Identitas & Kepanjangan Resmi:** **DOKTER-V** (*Digitalisasi dan Otomatisasi Kelola Transaksi Keuangan Elektronik Real-time - Verifikasi*) dipertahankan di `<title>`, hero identity line, strip verifikasi dokumen (`V·01`–`V·03` tepat di bawah hero), dan footer agar narasi **"Input Sekali → 21 Dokumen → Verifikasi Real-time"** utuh.
- **Aksen Primary 60-30-10:** BPS Blue `#006aa3` (light) / `#7dd3fc` (dark).
- **Koreografi Kursor (`public/js/landing-cursors.js`):** 6 aktor (`Tata`, `Warna`, `Tipe`, `Desain`, `Rapi`, `Verif`) berbasis `translate3d`, `scaleX`/`scaleY` guides, per-frame `WeakMap` rect cache, typo `.dvc-slip`, `::highlight(dvc-untyped)` + fallback `clip-path`, dan `Konflik` clash — non-interaktif (`pointer-events: none`) dan menghormati `prefers-reduced-motion`.
- **Backdrop Ambient Abstrak AI-Assisted:** Kontur topografi, pita orbital tri-warna, dan titik kisi halus di SVG murni (`transform`/`opacity`, 18–28 detik loop, jeda otomatis saat `document.hidden`).
- **Sorotan Utama (*Flagship SSOT*):** Section `01 · Fitur Unggulan` memvisualisasikan alur **Input Sekali → 21 Endpoint Dokumen PDF & XLSX** (POK/Manmit, Drop-PDF FP BOS, Agenda Surat Terpusat, Foto GPS PWA → hub `Heritage Knot V` → daftar dokumen terfilter dengan kontrol *segmented* tanpa double border).
- **Transisi Blank-Canvas & Priority CTA:** `html.dvc-boot-blank` (failsafe `1600ms`) memastikan seluruh UI hero dibangun oleh 6 kursor dengan tombol **`Masuk Panel Web`** & **`Masuk Web`** selesai paling duluan (`~0.4–0.6s`).

## 3. Animate-on-Scroll & Scroll-Driven Motion (Januari 2027)
Riset per **Januari 2027** menunjukkan CSS Scroll-Driven Animations (`scroll()` & `view()`) sudah berstatus *Baseline Newly available* (Chrome/Edge 115+, Safari 26, Firefox 159) dan berjalan penuh di *compositor thread* tanpa membebani main thread/INP.

| Teknik Dipilih | Alasan Anti-AI-Slop & Performa | Fallback / Aksesibilitas |
|:---|:---|:---|
| **Reading Progress Bar (`scroll(root block)`)** | Hairline 2px GPU `scaleX` di tepi bawah navbar — indikator posisi baca tanpa JS listener | Disembunyikan otomatis via `@supports` / `prefers-reduced-motion` |
| **Ambient Hero Parallax (`scroll(root block)`)** | Pergerakan vertikal halus (`translate3d`) pada kontur SVG & subtle navbar elevation | Hanya `transform`, tanpa `filter: blur()` |
| **Directional Micro-Reveals (`html.dv-js-reveal [data-reveal]`)** | Varian `up`/`left`/`right`/`scale` dengan jarak kecil (`12–18px`), easing `cubic-bezier(0.16, 1, 0.3, 1)`, stagger rapat (`40–55ms`, total `< 400ms`), tanpa bounce kartun | *Progressive enhancement*: tanpa JS / saat `prefers-reduced-motion`, semua konten langsung `opacity: 1` |
| **SSOT Hub & Connector Scrub (`view()`)** | Garis konektor hairline (`scaleX`) dan panel `AI` accent line terscrub halus sesuai posisi gulir (`animation-range: entry 8% cover 36%`) | Dideklarasikan setelah shorthand `animation` di dalam `@supports` + `@media (prefers-reduced-motion: no-preference)` |
| **Count-Up & Active ScrollSpy** | Angka `21` di hub SSOT animasi halus saat terlihat; link navbar menyorot section aktif | Nilai asli `21` tetap ada di DOM untuk SEO/no-JS |
| **Filter Segmented Cross-Fade** | Baris dokumen yang berganti kategori (`Semua / Surat / Perjadin / Keuangan`) meluncur halus (`translate3d` + `opacity`) | Langsung tampil bila `prefers-reduced-motion` aktif |

## 4. Standar Bahasa Awam & Bebas Jargon (Januari 2027 Plain-Language UX)
Mengacu pada prinsip *plain-language UX writing* dan keterbacaan layanan pemerintahan (Januari 2027), landing page ditujukan bagi pegawai BPS, pengelola keuangan, dan petugas lapangan—bukan tim rekayasa perangkat lunak. Istilah teknis dan nama kode internal diganti bahasa sehari-hari yang langsung dipahami:
- Hindari: `PWA`, `endpoint`, `SAML 2.0`, `rIDM`, `API key`, `offline queue`, `read-only`, `diff`, `drift`, `watermark`, `human-in-the-loop`, `pipeline`, `audit trail`, `native`, `blended/MOOC/Sync`, `XLSX`, `AMOLED`, `generasi dokumen`, `Sipancong`, path `/cetak`.
- Gunakan: `aplikasi HP / Versi HP`, `jenis dokumen`, `akun BPS (SSO)`, `tersimpan tanpa sinyal`, `hanya lihat`, `perubahan`, `selisih`, `cap lokasi peta`, `tetap Anda yang memutuskan`, `alur pemeriksaan`, `riwayat tercatat`, `PDF & Excel`, `gelap pekat`, `pembuatan dokumen`, `verifikasi pembayaran`.

## 5. Penempatan Kepanjangan Akronim & Backdrop Interaktif (Januari 2027)
- **Hero Eyebrow Masthead + Brand-as-Graphic Strip:** Kepanjangan **DOKTER-V** ditempatkan di slot *eyebrow* kontras tinggi tepat di atas H1 (badge monospace `DOKTER-V` + teks utama) agar langsung terbaca dalam uji 3 detik, diperkuat bilah 7 kolom *hairline* **`D · O · K · T · E · R · V`** dengan **`V · Verifikasi`** disorot BPS Blue sebagai jembatan menuju pilar `V·01`–`V·03`.
- **Backdrop Responsif Mouse 120Hz (Pure GPU, Zero Blur):** Aura & kontur SVG tri-warna BPS dipertegas agar tampak hidup di mode terang maupun gelap pekat. Lapisan `<g data-px-depth>` dan `.dv-mouse-spotlight` digerakkan dengan `translate3d` berbasis **time-adjusted exponential LERP** (`requestAnimationFrame` otomatis berhenti saat diam, hanya aktif pada `pointer: fine` dan non-`prefers-reduced-motion`). Rect hero di-cache saat resize/scroll agar bebas *layout thrashing*; elemen `.dv-stage` sengaja tetap diam supaya koreografi 6 kursor tetap presisi.

## 6. Ikonografi Bare Duotone Anti-AI-Slop (Januari 2027)
- **Hindari:** ikon di dalam kotak persegi pastel/tinted rounded square, emoji dekoratif, ikon `sparkles`, dan efek kaca 3D berat.
- **Standar Dipilih:** inline SVG bergaya **Lucide/Phosphor** (`viewBox="0 0 24 24"`, `stroke-width="1.75"`, `stroke-linecap/linejoin="round"`, `aria-hidden="true"`), **tanpa kotak latar belakang (*bare uncontained*)**, dengan sentuhan lapisan *duotone* halus (`fill-opacity: 0.12–0.16`) khusus di bagian aksen agar tetap tajam di mode terang maupun gelap pekat. Zero dependensi eksternal / zero tambahan request HTTP.
