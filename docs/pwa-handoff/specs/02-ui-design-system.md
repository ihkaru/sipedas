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
| `DeadlineBanner` | Kartu atas di `/penugasan/:id/laporan` yang menampilkan `batas_pengajuan_at`, `sisa_hari`, dan status `status_dispensasi`. |
| `CalendarDatePicker` | Kalender multi-select mobile-first dengan minimal ukuran sel `44x44px`; tanggal di `disabled_dates` berwarna abu-abu dengan tooltip singkat (`"Libur"` vs `"Sudah ada ST/Translok"`). |
| `LocationSelector` | Cascading dropdown mengikuti `kegiatan.level_lokasi_pegawai` (`DESA_KELURAHAN`: Kecamatan → multi-Desa; `KECAMATAN`: multi-Kecamatan; `KABUPATEN_KOTA`: multi-Kabkot; `NAMA_TEMPAT`: input teks; `TANPA_LOKASI`: disembunyikan). |
| `CameraGpsCapture` | Input file `accept="image/*" capture="environment"`, otomatis panggil Geolocation API, tampilkan preview koordinat + akurasi, kompres gambar sebelum `POST`. |
| `BottomNav` | 4 item (`Beranda`, `Jadwal`, `Laporan`, `Profil`), `min-h-[64px]`, ikon 20px + label 11px jelas. |
| `BottomSheet` / `ConfirmDialog` | Wajib dipakai untuk aksi destruktif/sensitif (**Batalkan Jadwal**, **Tandai Dikumpulkan**, **Putuskan Dispensasi**). |

---

## 3. Aksesibilitas & Performa Jaringan Desa

1. **Target Sentuh Minimum**: `44x44px` (`min-h-11 min-w-11`) untuk semua tombol, tab, chip filter, dan sel tanggal.
2. **Kompresi Foto Sebelum Upload**: Gunakan `browser-image-compression` (`maxSizeMB: 1.5`, `maxWidthOrHeight: 1920`, `useWebWorker: true`) agar foto kamera HP 8–12 MB tidak gagal timeout di jaringan seluler lambat dan selalu di bawah batas backend `10 MB`.
3. **Feedback Loading & Double-Submit Guard**: Nonaktifkan tombol submit selama mutasi berjalan, tampilkan spinner kecil di tombol, dan kirim `Idempotency-Key` pada `upsertLaporan`.
4. **Tanpa Aksi *Hover-Only***: Semua kontrol harus bisa diakses lewat sentuhan (*touch*).

---

## 4. Kamus *Microcopy* Resmi (Bahasa Indonesia)

| Situasi | Teks yang Direkomendasikan |
|:---|:---|
| Pra-berangkat (`SPPD`) | *"Pastikan lembar Surat Tugas & Visum dibawa. Jangan lupa minta cap/TTD di lokasi."* |
| Pra-berangkat (`NON_SPPD`) | *"Tugas Non-SPPD: cukup ambil foto GPS dokumentasi dan lengkapi laporan perjadin."* *(Dilarang menyebut visum/cap desa!)* |
| Visum belum dicap | *"Sudah tiba di kantor desa/kecamatan? Tandai jika visum sudah dicap & ditandatangani."* |
| Visum sudah dicap | *"Visum dicap pada {tanggal jam}. Pengingat H-0 siang tidak akan dikirim lagi."* |
| Pratinjau gabungan tanggal | *"Tanggal berurutan otomatis digabung menjadi 1 Surat Tugas; tanggal terpisah dibuat ST tersendiri."* |
| Nudge WA (`sent: true`) | *"Pengingat WhatsApp berhasil dikirim ke petugas."* |
| Nudge WA (`sent: false` karena cooldown) | *"Pengingat tidak dikirim (notifikasi WA nonaktif, opt-out, atau baru diingatkan dalam 24 jam terakhir)."* |
| Layanan PWA mati (`503`) | *"Mode Mobile (PWA) sedang tidak aktif. Silakan lanjutkan pekerjaan melalui Dokter V Desktop."* |
