# Sistem Desain & Pedoman UI (`dokterv.dvlpid.my.id`)

Seluruh warna, tipografi, radius, dan ukuran target mengacu pada [design-tokens.json](../contracts/design-tokens.json).

---

## 1. Karakter Visual (*Calm Government-Modern*)

- **Tema Utama**: BPS Teal (`#0D9488`) dengan latar terang netral (`#F8FAFC`) dan kartu putih bersih (`#FFFFFF`) ber-border halus (`#E2E8F0`) agar **kontras tetap terbaca jelas di bawah sinar matahari lapangan**.
- **Hindari kepadatan berlebih**: maksimum 2 tombol aksi per kartu; aksi sekunder (seperti *Batalkan Jadwal* atau *Reschedule*) taruh di halaman detail atau `BottomSheet` konfirmasi.
- **Dukung `safe-area-inset-bottom`**: `BottomNav` (tinggi `64px`) wajib memberi ruang ekstra untuk iOS home indicator / Android gesture bar.

---

## 2. Daftar Komponen Primitif Wajib

| Komponen | Perilaku & Standar |
|:---|:---|
| `StatusBadge` | Pill `rounded-full` untuk `status_tenggat` (`AMAN`, `MENDEKATI_BATAS`, `TERLAMBAT`, `SELESAI_DIAJUKAN`) dan `status_pengajuan` (`DIKIRIM`, `DISETUJUI`, `DIKUMPULKAN`, dll.). |
| `GroupBadge` | Pill sekunder ringkas (`ST Bersama · N org`) saat `is_surat_tugas_bersama === true`, dengan ikon `Users` 14px. |
| `StepProgressBar` | Stepper horizontal ringkas untuk progres jadwal (`Dijadwalkan → Disetujui → Visum Dicap* → Dikumpulkan`) dan form laporan (`1. Foto GPS → 2. Isi Laporan → 3. Pencairan`). |
| `FilterChipRow` | Baris chip horizontal *scrollable* (tinggi min `44px`, `whitespace-nowrap`) untuk filter di `/jadwal` dan `/laporan` (`Perlu Dikerjakan`, `Semua Perjadin`, `Tampilkan Non-SPPD`). |
| `StickyActionBar` | Bilah aksi tetap di bawah viewport (`backdrop-blur bg-white/95 border-t`, hormati `safe-area-inset-bottom`) pada form panjang (`/penugasan/:id/laporan`). |
| `DeadlineBanner` | Kartu atas di `/penugasan/:id/laporan` yang menampilkan `batas_pengajuan_at`, `sisa_hari`, dan status `status_dispensasi`. |
| `CalendarDatePicker` | Kalender multi-select mobile-first dengan minimal ukuran sel `44x44px`; tanggal di `disabled_dates` berwarna abu-abu dengan tooltip singkat (`"Libur"` vs `"Sudah ada ST/Translok"`). |
| `LocationSelector` | Cascading dropdown mengikuti `kegiatan.level_lokasi_pegawai` (`KECAMATAN` sebagai default baru, `DESA_KELURAHAN`, `KABUPATEN_KOTA`, `NAMA_TEMPAT`, atau disembunyikan pada `TANPA_LOKASI`). |
| `CameraGpsCapture` | Input file `accept="image/*" capture="environment"`, otomatis panggil Geolocation API, tampilkan preview koordinat + akurasi, kompres gambar sebelum `POST`. |
| `BottomNav` | 4 item (`Beranda`, `Jadwal`, `Laporan`, `Profil`), `min-h-[64px]`, ikon 20px + label 11px jelas. |
| `BottomSheet` / `ConfirmDialog` | Wajib dipakai untuk aksi destruktif/sensitif (**Batalkan Jadwal**, **Tandai Dikumpulkan**, **Putuskan Dispensasi**). |

---

## 3. Aksesibilitas & Performa Jaringan Desa

1. **Target Sentuh Minimum**: `44x44px` (`min-h-11 min-w-11`) untuk semua tombol, tab, chip filter, dan sel tanggal.
2. **Kompresi Foto Sebelum Upload**: Gunakan `browser-image-compression` (`maxSizeMB: 1.5`, `maxWidthOrHeight: 1920`, `useWebWorker: true`) agar foto kamera HP 8–12 MB tidak gagal timeout di jaringan seluler lambat dan selalu di bawah batas backend `10 MB`.
3. **Feedback Loading & Double-Submit Guard**: Nonaktifkan tombol submit selama mutasi berjalan, tampilkan spinner kecil di tombol, dan kirim `Idempotency-Key` pada `upsertLaporan`.
4. **Tanpa Aksi *Hover-Only***: Semua kontrol harus bisa diakses lewat sentuhan (*touch*).
5. **Kerapian & Hierarki Visual Mobile**:
   - Gunakan `tabular-nums` pada seluruh tanggal, kuota (`1/4`), dan hitungan hari tenggat agar angka sejajar rapi.
   - Terapkan `line-clamp-2` pada nama kegiatan BPS yang panjang agar kartu tetap simetris, serta `p-4` / `gap-3` sebagai ruang bernapas minimal.
   - Sembunyikan kartu prioritas Beranda yang bernilai `0`, batasi maksimal 2 tombol CTA per kartu, dan beri umpan balik sentuh `active:scale-[0.98]`.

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
