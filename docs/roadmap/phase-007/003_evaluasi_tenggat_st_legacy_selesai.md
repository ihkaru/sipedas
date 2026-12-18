# 003. Filter *Cut-Off* & Evaluasi Tenggat ST Legacy Selesai

> [!NOTE] **Metadata Modul**
> - **ID Modul**: `PLN-P007-003`
> - **Fase**: [Fase 007](README.md)
> - **Prioritas**: `P1`
> - **Status**: `COMPLETED`
> - **Dependensi**: `PLN-P007-002`

---

## 1. Sasaran Modul
Memastikan reminder `T8` menghormati `REMINDER_DEADLINE_CUTOFF_DATE`, serta memastikan ST lama dari `main` yang sudah `DICAIRKAN` (atau `DIKUMPULKAN` sebelum *cut-off*) dievaluasi sebagai `SELESAI_DIAJUKAN` pada `LaporanPerjadinPage` tanpa banner merah `TERLAMBAT` maupun kewajiban SPTJM.

---

## 2. Masalah yang Diselesaikan
Pada data historis `main`, ST yang sudah `DICAIRKAN` atau `DIKUMPULKAN` memiliki `laporan_perjadins.diajukan_pencairan_at = NULL`. Sebelum modul ini, `PerjadinDeadlineService::evaluate()` menandainya `TERLAMBAT` dan `wajib_sptjm = true`, sementara `findDueForReminder()` tidak memfilter tanggal *cut-off*.

---

## 3. Spesifikasi Teknis & Berkas Terdampak

### Berkas yang Ditambah / Diubah
- `app/Services/PerjadinDeadlineService.php` — menambah `getCutoffDate()` & `isBeforeCutoff()`, mengecualikan ST `DICAIRKAN` dan pra-*cut-off* `DIKUMPULKAN` (saat `diajukan_pencairan_at === null`) menjadi `SELESAI_DIAJUKAN` di `evaluate()`, serta memfilter query `tgl_akhir_tugas >= cutoff` dan skip `SELESAI_DIAJUKAN` di `findDueForReminder()`.
- `resources/views/filament/pages/partials/laporan-perjadin-tenggat.blade.php` — menganggap `status_tenggat === 'SELESAI_DIAJUKAN'` sebagai sudah selesai tanpa memanggil `Carbon::parse(null)`, dan menampilkan teks ringkas *"Berkas sudah selesai diproses (sudah dicairkan / riwayat sebelum transisi)"*.
- `tests/Feature/Phase007TransitionGuardrailTest.php` — memverifikasi batas *cut-off* `T8`, evaluasi `DICAIRKAN`/`DIKUMPULKAN`/`DISETUJUI`, pelestarian `is_terlambat` historis saat `diajukan_pencairan_at` terisi, dan hasil render Blade partial.

---

## 4. Aturan Bisnis & *Edge Cases*
- Jika `laporan_perjadins.diajukan_pencairan_at` sudah terisi (riwayat pengajuan resmi), nilai `is_terlambat` historis tetap dipertahankan untuk jejak audit.
- ST lama berstatus `DISETUJUI`/`DICETAK` sebelum *cut-off* tetap dinilai `TERLAMBAT` di kartu halaman laporan karena berkasnya belum pernah dikumpulkan/dicairkan, namun tidak memicu reminder `T8` jika `tgl_akhir_tugas < cutoff`.

---

## 5. Kriteria Penerimaan (*Acceptance Criteria*)
- [x] `findDueForReminder()` tidak mengembalikan penugasan dengan `tgl_akhir_tugas < deadline_cutoff_date` atau `status_tenggat === 'SELESAI_DIAJUKAN'`.
- [x] `evaluate()` mengembalikan `SELESAI_DIAJUKAN` (`is_terlambat = false`, `wajib_sptjm = false`) untuk ST `DICAIRKAN` dan `DIKUMPULKAN` pra-*cut-off* yang belum memiliki `diajukan_pencairan_at`.
- [x] Blade partial kartu tenggat tidak menampilkan tombol *Ajukan Pencairan* atau teks wajib SPTJM pada ST *legacy settled*.

---

## 6. Perintah Verifikasi

```bash
docker exec sikendis-app-run php artisan test tests/Feature/Phase007TransitionGuardrailTest.php tests/Unit/PerjadinDeadlineServiceTest.php
docker exec sikendis-app-run ./vendor/bin/phpstan analyse --memory-limit=2G --no-progress
docker exec sikendis-app-run ./vendor/bin/pint --test app/Services/PerjadinDeadlineService.php tests/Feature/Phase007TransitionGuardrailTest.php
```
