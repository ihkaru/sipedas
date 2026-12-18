# 002. SSOT Laporan Perjadin & Sinkronisasi Status

> [!NOTE] **Metadata Modul**
> - **ID Modul**: `PLN-P005-002`
> - **Fase**: [Fase 005](README.md)
> - **Prioritas**: `P0`
> - **Status**: `COMPLETED`
> - **Dependensi**: `PLN-P005-001`

---

## 1. Sasaran Modul

Menghilangkan duplikasi penyimpanan foto/GPS/catatan dan memusatkan seluruh alur laporan perjadin, bukti lapangan, tenggat 1 bulan, SPTJM keterlambatan, keputusan dispensasi PPK, serta sinkronisasi status pengumpulan ke satu sumber kebenaran (*Single Source of Truth*).

---

## 2. Masalah yang Diselesaikan

- Tabel `jadwal_transloks` sebelumnya menyimpan 6 kolom bukti lapangan (`foto_path`, `foto_taken_at`, `foto_latitude`, `foto_longitude`, `foto_lokasi_label`, `catatan_lapangan`) yang terpisah dan tidak sinkron dengan `laporan_perjadins`.
- Status pengumpulan tersebar di 3 tempat (`jadwal_transloks.sudah_dikumpulkan`, `laporan_perjadins.diajukan_pencairan_at`, dan `riwayat_pengajuans.status = STATUS_PENGAJUAN_DIKUMPULKAN`) tanpa sinkronisasi.
- Logika simpan SPTJM, pengajuan pencairan, dan dispensasi PPK sempat terduplikasi antara komponen UI Filament dan layer service.

---

## 3. Spesifikasi Teknis & Berkas Terdampak

- `database/migrations/2026_12_17_110000_drop_redundant_photo_columns_from_jadwal_transloks_table.php` — melakukan *backfill* foto yang sudah tertaut ke `penugasan_id` ke `laporan_perjadins`, lalu menghapus 6 kolom foto/GPS/catatan dari `jadwal_transloks`.
- `app/Models/JadwalTranslok.php` & `app/Models/Penugasan.php` — menghapus atribut foto dari `JadwalTranslok` dan menambahkan relasi `Penugasan::jadwalTransloks()`.
- `app/Services/LaporanPerjadinService.php` — menambahkan otorisasi (`canViewPenugasan`, `canEditTenggat`, `canApproveDispensasi` dengan fallback `Pegawai::getPpkByDate()`), dukungan `is_draft` pada `check()`, sanitasi `sptjm_file_path` dan unggah `sptjm_file`, metode SRP (`saveSptjm`, `submitPencairan`, `markSubmittedByCollection`, `decideDispensasi`, `attachFieldPhoto`, `deleteFieldPhoto`), serta koordinat GPS aktual di `buildPhotoDetails()`.
- `app/Services/SuratTugas/TranslokScheduleService.php` — memperbarui `markCollected()` agar secara atomik menyinkronkan `diajukan_pencairan_at` dan `STATUS_PENGAJUAN_DIKUMPULKAN` saat seluruh jadwal aktif pada `penugasan_id` telah terkumpul.
- `app/Filament/Pages/LaporanPerjadinPage.php`, `app/Filament/Resources/JadwalTranslokResource.php`, `ListJadwalTransloks.php`, dan `app/Http/Controllers/Api/LaporanPerjadinApiController.php` (menggunakan trait `ExtractsLaporanPerjadinInput`).

---

## 4. Aturan Bisnis & *Edge Cases*

- Pada ST multi-hari (beberapa baris `jadwal_transloks`), menandai 1 hari terkumpul **tidak** memajukan status ST sampai seluruh hari aktif pada ST tersebut berstatus `sudah_dikumpulkan = true`.
- Pengajuan pencairan setelah batas 1 bulan wajib mengisi `alasan_keterlambatan` untuk penerbitan SPTJM dan otomatis masuk status `MENUNGGU_PPK`.
- Caller API tidak dapat menyuntikkan `sptjm_file_path` sembarangan di luar direktori `laporan-perjadin-sptjm/`.

---

## 5. Kriteria Penerimaan (*Acceptance Criteria*)

- [x] Kolom `foto_path`, `foto_taken_at`, `foto_latitude`, `foto_longitude`, `foto_lokasi_label`, dan `catatan_lapangan` tidak lagi ada di `jadwal_transloks`.
- [x] Unggah foto lapangan menyimpan file & metadata GPS aktual langsung ke `laporan_perjadins`.
- [x] `markCollected()` pada seluruh jadwal ST menyinkronkan `diajukan_pencairan_at` dan `STATUS_PENGAJUAN_DIKUMPULKAN`.
- [x] `LaporanPerjadinPage` dan `/api/pwa/*` memanggil metode `LaporanPerjadinService` yang sama.

---

## 6. Perintah Verifikasi

```bash
php artisan test tests/Unit/TranslokUxAndReminderMitigationTest.php tests/Unit/PerjadinDeadlineServiceTest.php tests/Feature/Api/LaporanPerjadinApiTest.php
```
