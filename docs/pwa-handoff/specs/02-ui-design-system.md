# Sistem Desain & Pedoman UI (`dokterv.dvlpid.my.id`)

Seluruh warna, tipografi, radius, dan ukuran target mengacu pada [design-tokens.json](../contracts/design-tokens.json).

---

## 1. Karakter Visual (*Calm Government-Modern*)

- **Tema Utama**: BPS Teal (`#0D9488`) dengan `theme="auto"` (Material di Android, iOS di iPhone/iPad), mendukung penuh **`light` / `dark` / `system` (`color-scheme: light dark`)** melalui semantic CSS token & Framework7 v9 **`.dark`** / `autoDarkTheme: true` (bukan pure `#000000`). Input di dalam `<List>` memakai `transparent`, input *boxed* memakai `--surface-input`, serta override `:-webkit-autofill` agar warna input selalu menyatu dengan latar sekitarnya. Lihat standar lengkap (termasuk aturan `min-width: 0` anti-wrap & overflow) di [06-ui-theme-caching-and-copy-standards.md](06-ui-theme-caching-and-copy-standards.md).
- **Hindari kepadatan & duplikasi navigasi**: maksimum 2 tombol aksi per kartu; aksi sekunder taruh di halaman detail, `<Sheet>`, atau `<Actions>`. Jangan duplikasi tujuan bottom tabbar (`Beranda`, `Jadwal`, `Laporan`, `Profil`) sebagai tombol peluncur di header atau kartu utama Beranda.
- **Edge-to-edge & `safe-area-inset-*`**: gunakan `viewport-fit=cover`, dual `<meta name="theme-color" media="(prefers-color-scheme: ...)">` (disinkronkan dinamis lewat JS saat ganti tema/rute), serta warna latar `<Navbar>` / `<Toolbar>` yang menyatu penuh ke area status bar dan gesture handle bawah.

```css
/* src/styles/app.css — selaras contracts/design-tokens.json + light/dark adaptif */
:root {
  color-scheme: light dark;
  --f7-theme-color: #0D9488;
  --f7-theme-color-rgb: 13, 148, 136;
  --f7-theme-color-shade: #0F766E;
  --f7-theme-color-tint: #14B8A6;
  --f7-page-bg-color: light-dark(#F8FAFC, #0F172A);
  --surface-card: light-dark(#FFFFFF, #1E293B);
  --border-subtle: light-dark(rgba(15, 23, 42, 0.10), rgba(248, 250, 252, 0.12));
  --f7-font-family: "Plus Jakarta Sans", "Inter", system-ui, -apple-system, sans-serif;
}
```

---

## 2. Daftar Komponen Primitif Wajib (`framework7-svelte`)

| Komponen | Implementasi `framework7-svelte` & Standar |
|:---|:---|
| `StatusBadge` | `<Badge>` pill (maks **1 badge status utama per kartu**) yang selalu dipetakan via `Record<Enum, StatusMeta>` — **dilarang** menampilkan teks underscore mentah seperti `MENDEKATI_BATAS`, `MENUNGGU_PPK`, atau `belum_dibuat`. Info sekunder taruh di metadata row teks (`·`). |
| `GroupBadge` | Teks metadata inline (`ST Bersama · N org`) pada kartu daftar agar bebas *badge soup*; boleh memakai `<Chip>` ringkas hanya di halaman detail. |
| `StepProgressBar` | `<Progressbar>` + label langkah ringkas untuk progres jadwal (`Dijadwalkan → Disetujui → Visum Dicap* → Dikumpulkan`) dan form laporan (`1. Foto GPS → 2. Isi Laporan → 3. Pencairan`). |
| `FilterChipRow` | Deretan `<Chip>` / `<Segmented>` di `<Subnavbar>` atau baris horizontal (`overflow-x: auto; white-space: nowrap`) untuk filter di `/jadwal` dan `/laporan` (`Perlu Dikerjakan`, `Semua Perjadin`, `Tampilkan Non-SPPD`). |
| `StickyActionBar` | `<Toolbar bottom>` di dalam `<Page>` untuk aksi form panjang (`/penugasan/:id/laporan`). |
| `DeadlineBanner` | `<Card outline>` di `/penugasan/:id/laporan` yang menampilkan `batas_pengajuan_at`, `sisa_hari`, dan status `status_dispensasi`. |
| `CalendarDatePicker` | `f7.calendar.create({ containerEl, multiple: true, disabled, minDate, maxDate })` (atau `<ListInput type="datepicker">`) dengan sel tanggal >=44×44px; tanggal di `disabled_dates` nonaktif dengan info (`"Libur"` vs `"Sudah ada ST/Translok"`). |
| `LocationSelector` | `<List strong inset>` + `<ListItem smartSelect>` (atau `<ListInput type="select">`) mengikuti `kegiatan.level_lokasi_pegawai` (`KECAMATAN` sebagai default baru, `DESA_KELURAHAN`, `KABUPATEN_KOTA`, `NAMA_TEMPAT`, atau disembunyikan pada `TANPA_LOKASI`). |
| `CameraGpsCapture` | `<Button>` / layar `/kamera` dengan `<input type="file" accept="image/*" capture="environment" class="display-none" />`, otomatis panggil Geolocation API + baca EXIF galeri, overlay watermark Canvas, kompres gambar `<1.5 MB`, masukkan ke IndexedDB queue (`client_uuid`), dan pratinjau lewat `<PhotoBrowser>`. |
| `QuickCameraFab` | `<Fab position="right-bottom">` di atas `<Toolbar tabbar>` pada 4 tab utama (`<Icon f7="camera_fill" />`) — 1 tap ke `/kamera` tanpa memilih ST lebih dulu. |
| `SyncStatusPill` | `<Chip>` ringkas status unggah per foto (**tanpa istilah `S3`**): `Menunggu Sinyal` (netral/kuning), `Mengunggah...` (`<Preloader>`), `Tersimpan` (teal/hijau), `Gagal — Coba Lagi` (merah). |
| `ManualOverrideSheet` | `<Sheet>` tersembunyi (hanya terbuka/tertutup lewat utilitas `tapUnlock` **7× ketuk** pada pill GPS/waktu) berisi marker peta / input `lat, lng`, picker `datetime`, tombol reset ke GPS asli, dan indikator halus `Disesuaikan Manual` saat aktif. |
| `OfflineQueueBanner` | `<Card outline>` non-blocking di `/` dan `/foto-lapangan` bila ada foto mengantre di IndexedDB (`"N foto menunggu sinyal"` + tombol **Kirim Ulang**). |
| `AppTabbar` | `<Toolbar tabbar icons bottom>` dengan 4 item (`Beranda`, `Jadwal`, `Laporan`, `Profil`), ikon `framework7-icons` + label jelas. |
| Konfirmasi, Toast, & Loading | `<Sheet>`, `<Actions>`, `f7.dialog.confirm(...)` untuk aksi destruktif/sensitif (**Batalkan Jadwal**, **Tandai Dikumpulkan**, **Putuskan Dispensasi**), `f7.toast.create(...)` untuk feedback, serta `<SkeletonBlock>` (`skeleton-text skeleton-effect-wave`) & `<Page ptr onPtrRefresh={...}>`. |

---

## 3. Aksesibilitas & Performa Jaringan Desa

1. **Target Sentuh Minimum**: `44x44px` (`min-height: 44px; min-width: 44px`) untuk semua tombol, tab, chip filter, dan sel tanggal.
2. **Kompresi Foto Sebelum Upload**: Gunakan `browser-image-compression` (`maxSizeMB: 1.5`, `maxWidthOrHeight: 1920`, `useWebWorker: true`) agar foto kamera HP 8–12 MB tidak gagal timeout di jaringan seluler lambat dan selalu di bawah batas backend `10 MB`.
3. **Feedback Loading & Double-Submit Guard**: Nonaktifkan tombol submit selama mutasi berjalan, tampilkan `<Preloader>` kecil di tombol, dan kirim `Idempotency-Key` pada `upsertLaporan`.
4. **Tanpa Aksi *Hover-Only***: Semua kontrol harus bisa diakses lewat sentuhan (*touch*) dengan umpan balik *ripple/highlight* bawaan Framework7.
5. **Kerapian & Hierarki Visual Mobile**:
   - Gunakan `font-variant-numeric: tabular-nums` pada seluruh tanggal, kuota (`1/4`), dan hitungan hari tenggat agar angka sejajar rapi.
   - Terapkan `-webkit-line-clamp: 2` pada nama kegiatan BPS yang panjang agar kartu tetap simetris, serta padding `16px` / gap `12px` sebagai ruang bernapas minimal.
   - Sembunyikan kartu prioritas Beranda yang bernilai `0`, serta batasi maksimal 2 tombol CTA per kartu.

---

## 4. Kamus *Microcopy* Resmi (Bahasa Indonesia)

| Situasi | Teks yang Direkomendasikan |
|:---|:---|
| Pra-berangkat (`requires_visum=true && requires_spd=true`) | *"Pastikan lembar Surat Tugas / SPD & Visum dibawa. Jangan lupa minta cap/TTD di lokasi."* |
| Pra-berangkat (`NON_SPPD` ber-translok: `requires_visum=true && requires_spd=false`) | *"Pastikan Surat Tugas & lembar Visum dibawa. Jangan lupa minta cap/TTD di lokasi."* *(Jangan sebut `"SPD"`!)* |
| Pra-berangkat (`NON_SPPD` tanpa translok: `requires_visum=false`) | *"Tugas Non-SPPD: cukup ambil foto GPS dokumentasi dan lengkapi laporan perjadin."* *(Jangan sebut `"visum"` maupun `"SPD"`!)* |
| Visum belum dicap | *"Sudah tiba di kantor desa/kecamatan? Tandai jika visum sudah dicap & ditandatangani."* |
| Visum sudah dicap | *"Visum dicap pada {tanggal jam}. Pengingat H-0 siang tidak akan dikirim lagi."* |
| Pratinjau gabungan tanggal | *"Tanggal berurutan otomatis digabung menjadi 1 Surat Tugas; tanggal terpisah dibuat ST tersendiri."* |
| Nudge WA (`sent: true`) | *"Pengingat WhatsApp berhasil dikirim ke petugas."* |
| Nudge WA (`sent: false` karena cooldown) | *"Pengingat tidak dikirim (notifikasi WA nonaktif, opt-out, atau baru diingatkan dalam 24 jam terakhir)."* |
| Layanan PWA mati (`503`) | *"Mode Mobile (PWA) sedang tidak aktif. Silakan lanjutkan pekerjaan melalui Dokter V Desktop."* |
| ST Bersama (Form Laporan) | *"ST Bersama (N orang) — laporan ini diisi terpisah untuk penugasan Anda pribadi."* |
| Lokasi `TANPA_LOKASI` | *"Penugasan ini tidak memerlukan tujuan wilayah spesifik."* |
| Filter Non-SPPD (`/laporan`) | *"Tampilkan Non-SPPD (rapat/Zoom tanpa translok)"* |
| Foto tersimpan offline | *"Tersimpan di perangkat — otomatis terkirim saat sinyal tersedia."* |
| Foto tersinkron ke server | *"Foto tersimpan. Hubungkan ke Surat Tugas kapan saja di Galeri Foto."* |
| 7-Tap Manual Unlock / Lock | *"Mode penyesuaian lokasi & waktu aktif."* / *"Mode penyesuaian ditutup."* |
| Foto belum terkait di Beranda | *"{N} foto lapangan belum dihubungkan ke Surat Tugas."* |
