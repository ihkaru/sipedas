# 004. Digest Pagi Pegawai & Akselerasi H+1 / H+3 (`T2`, `T5`, `T6`, `T8`)

> [!NOTE] **Metadata Modul**
> - **ID Modul**: `PLN-P006-004`
> - **Fase**: [Fase 006](README.md)
> - **Prioritas**: `P0`
> - **Status**: `COMPLETED`
> - **Dependensi**: `PLN-P006-001`, `PLN-P006-002`

---

## 1. Sasaran Modul

Mengonsolidasikan seluruh pengingat rutin pagi hari (`08:00`) menjadi **1 pesan *digest* per Pegawai**, mempercepat pengingat berkas belum terkumpul dari H+7 menjadi **H+1** (`T5`) dan **H+3** (`T6`), serta menyesuaikan isi dan ritme pesan dengan status laporan aktual dan target PJ.

---

## 2. Masalah yang Diselesaikan

- Saat ini `RemindPerjadinDeadlinesCommand` mengirim 1 pesan terpisah per kegiatan untuk Fase 1 dan baru menyentuh berkas belum kumpul di H+7 (Fase 2).
- Pesan lama tidak membedakan apakah petugas belum mengunggah foto, belum menyusun laporan, atau sudah selesai laporan dan tinggal menyerahkan visum fisik.

---

## 3. Spesifikasi Teknis & Berkas Terdampak

- Perbarui `app/Services/TranslokReminderService.php` & `app/Console/Commands/RemindPerjadinDeadlinesCommand.php`:
  1. **`T5` (H+1 pagi)**: jadwal aktif tanggal `kemarin` (atau hari kerja sebelumnya) yang belum `sudah_dikumpulkan` dan belum `reminded_h1_post_at` → ingatkan mumpung masih ingat untuk unggah foto GPS, lengkapi laporan perjadin, dan serahkan berkas visum ke PJ.
  2. **`T6` (H+3+ atau melewati `target_pengumpulan_at`)**: turunkan ambang `findUncollectedSchedules()` dari `>= 7` hari menjadi `>= 3` hari sejak tanggal translok (atau `today > target_pengumpulan_at`).
  3. **Ritme Adaptif**: cooldown normal `3` hari; turun menjadi `1` hari kerja apabila `target_pengumpulan_at` / `tgl_akhir_perjadin` tinggal `<= 3` hari atau sudah terlewati.
  4. **Status-Aware Copy** (cek `penugasan.laporanPerjadin`):
     - Belum ada laporan → *"Laporan belum dibuat & foto belum diunggah"*
     - Draf tanpa tabel/uraian → *"Laporan masih draf"*
     - Laporan selesai → *"Laporan selesai — tinggal serahkan berkas fisik/visum ke PJ"*
  5. **Agregasi 1 Digest per Pegawai**: kumpulkan item `T2` (sisa kuota), `T5` (H+1), `T6` (H+3+/overdue), dan `T8` (batas 1 bulan H-7/H-3/H-1) per `nip`, kirim maksimal 1 WA terformat rapi beserta deep link masing-masing.

---

## 4. Aturan Bisnis & *Edge Cases*

- Pertahankan signature command `perjadin:remind-deadlines` beserta flag `--dry-run`, `--force-weekend`, dan `--force` agar backward-compatible dengan test & cron lama.
- Jika `diajukan_pencairan_at` sudah terisi atau `sudah_dikumpulkan = true`, item `T5`/`T6`/`T8` otomatis berhenti.
- Timestamp `last_incomplete_reminded_at`, `last_uncollected_reminded_at`, `reminded_h1_post_at`, dan `last_deadline_reminded_stage` hanya di-update jika pengiriman WA sukses.

---

## 5. Kriteria Penerimaan (*Acceptance Criteria*)

- [x] Pegawai dengan 3 kegiatan aktif belum lengkap menerima **1 pesan digest**, bukan 3 pesan terpisah.
- [x] Jadwal yang sudah berumur H+3 muncul di digest (atau lebih cepat jika melewati `target_pengumpulan_at`).
- [x] Pesan membedakan status laporan aktual (`belum ada` vs `draft` vs `selesai`).

---

## 6. Perintah Verifikasi

```bash
php artisan perjadin:remind-deadlines --dry-run --force-weekend
php artisan test tests/Unit/TranslokScheduleAndReminderTest.php tests/Unit/TranslokUxAndReminderMitigationTest.php
```
