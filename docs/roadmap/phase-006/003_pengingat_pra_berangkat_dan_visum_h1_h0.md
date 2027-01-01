# 003. Pengingat Pra-Berangkat & Visum H-1 / H-0 (`T3`, `T4a`, `T4b`)

> [!NOTE] **Metadata Modul**
> - **ID Modul**: `PLN-P006-003`
> - **Fase**: [Fase 006](README.md)
> - **Prioritas**: `P0`
> - **Status**: `COMPLETED`
> - **Dependensi**: `PLN-P006-001`, `PLN-P006-002`

---

## 1. Sasaran Modul

Menghilangkan dua penyebab utama keterlambatan berkas perjadin di lapangan: **lembar ST/SPD visum ketinggalan** sebelum berangkat dan **lupa meminta cap/TTD visum** saat sudah berada di lokasi.

---

## 2. Masalah yang Diselesaikan

Selama ini belum ada pengingat sebelum dan saat hari-H perjalanan dinas. Petugas baru diingatkan seminggu setelah pulang (H+7), ketika sudah sulit kembali meminta cap ke kantor desa atau kecamatan.

---

## 3. Spesifikasi Teknis & Berkas Terdampak

- `app/Console/Commands/RemindTranslokFieldCheckCommand.php` (mis. `perjadin:remind-field-check {--window=all|h1|h0_pagi|h0_siang} {--dry-run} {--force-weekend} {--force}`):
  1. **`T3` (`h1` — default `15:30` hari kerja)**:
     - Cari jadwal aktif Pegawai yang tanggalnya jatuh pada **hari kerja berikutnya** (sehingga jadwal Senin diingatkan Jumat sore, atau Kamis sore bila Jumat tanggal merah).
     - Isi pesan (jika SPPD): ingatkan cetak ST/SPD dan masukkan **lembar visum** ke tas + tautan `/cetak/penugasan/{id}`.
     - Dedup dengan `jadwal_transloks.reminded_h1_at`.
  2. **`T4a` (`h0_pagi` — default `07:00` hari kerja)**:
     - Cari jadwal aktif Pegawai pada tanggal **hari ini**.
     - Isi pesan: ceklist akhir sebelum berangkat (pastikan ST disetujui & lembar visum terbawa jika SPPD).
     - Dedup dengan `jadwal_transloks.reminded_h0_pagi_at`.
  3. **`T4b` (`h0_siang` — default `14:00` hari kerja)**:
     - Cari jadwal aktif Pegawai pada tanggal **hari ini**, belum `sudah_dikumpulkan`, dan belum `visum_dicap_at` (bila kolom ada).
     - Isi pesan: ingatkan sebelum kantor desa/kecamatan tutup untuk **minta cap & TTD visum** serta ambil **foto GPS** via tautan cepat PWA.
     - Dedup dengan `jadwal_transloks.reminded_h0_siang_at`.

---

## 4. Aturan Bisnis & *Edge Cases*

- **SPPD vs `NON_SPPD`**: untuk tugas `NON_SPPD` ber-translok, kalimat *visum/cap desa* **wajib dihilangkan** — fokus pada jadwal turun, foto dokumentasi GPS, dan catatan lapangan.
- **Gabungan Multi-Jadwal**: jika satu ST mencakup hari berurutan (mis. Senin–Selasa), `T3` hanya dikirim sekali sebelum hari pertama (atau per jadwal dengan teks ringkas rentang tanggal ST agar tidak spam).
- **Status Aman**: skip jadwal pada ST yang berstatus `DITOLAK`, `DIBATALKAN`, atau `sudah_dikumpulkan = true`.
- Timestamp `reminded_*` **hanya** dicatat bila respons HTTP `WhatsappNotifier::send()` berhasil (`$response !== null && $response->successful()`).

---

## 5. Kriteria Penerimaan (*Acceptance Criteria*)

- [x] Jadwal hari Senin menerima pengingat `T3` pada hari Jumat (atau hari kerja terakhir sebelumnya jika Jumat libur).
- [x] Tugas `NON_SPPD` tidak pernah menerima teks ajakan membawa/mengecap visum.
- [x] Pemanggilan ulang command di hari yang sama tidak mengirim pesan ganda.

---

## 6. Perintah Verifikasi

```bash
php artisan perjadin:remind-field-check --window=h1 --dry-run
php artisan test --filter=TranslokFieldCheckReminderTest
```
