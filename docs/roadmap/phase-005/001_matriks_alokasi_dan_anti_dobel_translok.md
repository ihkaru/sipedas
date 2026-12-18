# 001. Matriks Alokasi Translok & Anti-Dobel Translok Pegawai

> [!NOTE] **Metadata Modul**
> - **ID Modul**: `PLN-P005-001`
> - **Fase**: [Fase 005](README.md)
> - **Prioritas**: `P0`
> - **Status**: `COMPLETED`
> - **Dependensi**: `PLN-P001`

---

## 1. Sasaran Modul

Menyediakan kendali kuota translok per kegiatan dan per petugas melalui Matriks Alokasi Translok, pengajuan jadwal *self-service* yang otomatis membentuk Surat Tugas, serta perlindungan keras (*hard-block*) agar Pegawai tidak pernah memiliki dua tugas ber-translok/perjadin pada tanggal kalender yang sama.

---

## 2. Masalah yang Diselesaikan

- PJ kegiatan sebelumnya tidak memiliki mekanisme membatasi berapa kali masing-masing petugas boleh menerima translok dalam satu kegiatan.
- Pengajuan ST manual terpisah rawan bentrok tanggal antar-kegiatan (termasuk tugas `NON_SPPD` yang sebenarnya memiliki anggaran translok, maupun ST berstatus `DIKIRIM` yang belum bernomor SPD).
- Tidak ada pengingat berkala bagi pegawai yang belum melengkapi jadwal kuota atau belum mengumpulkan berkas melewati batas waktu.

---

## 3. Spesifikasi Teknis & Berkas Terdampak

### Migrasi & Model
- `database/migrations/2026_12_16_150000_add_translok_config_to_kegiatans_table.php` — menambah `has_translok`, `enforce_kuota_translok`, `jenis_surat_tugas_default`, `level_lokasi_pegawai`.
- `database/migrations/2026_12_16_150100_create_alokasi_transloks_table.php` & `app/Models/AlokasiTranslok.php`.
- `database/migrations/2026_12_16_150150_create_jadwal_transloks_table.php` & `app/Models/JadwalTranslok.php`.
- `database/migrations/2026_12_16_150200_add_deadline_and_sptjm_to_laporan_perjadins_table.php` & `database/migrations/2026_12_17_100000_add_reminder_tracking_columns.php`.

### Service, UI, & Command
- `app/Services/SuratTugas/TranslokQuotaService.php` — cek kuota, `isPerjadinOrTranslok()`, `applyPerjadinOrTranslokFilter()`, `findPegawaiDateConflicts()`.
- `app/Services/SuratTugas/TranslokScheduleService.php` — pengelompokan tanggal berurutan → ST, `submitMitraSuratTugas()`, `rescheduleSchedule()`, `cancelSchedule()`, `syncFromPenugasan()`, `scopeVisibleForUser()`, `getPersonalSummary()`.
- `app/Services/SuratTugas/TranslokMatrixImportService.php` — *paste* TSV/CSV Excel & impor dari Manmit.
- `app/Services/SuratTugas/SuratTugasService.php`, `SuratTugasValidationService.php`, `app/Models/Penugasan.php`, `app/Http/Controllers/SuratTugasQuickApprovalController.php` — penguncian baris Pegawai & validasi ulang bentrok tanggal.
- `app/Filament/Resources/KegiatanResource.php`, `AlokasiTranslokRelationManager.php`, `JadwalTranslokResource.php`, `ListJadwalTransloks.php`, `PenugasanResource.php`, `Pengaturan.php`.
- `app/Services/TranslokReminderService.php`, `app/Services/PerjadinDeadlineService.php`, `app/Console/Commands/RemindPerjadinDeadlinesCommand.php` — jadwal harian kerja 08:00 di `routes/console.php`.

---

## 4. Aturan Bisnis & *Edge Cases*

- **Anti-Dobel-Translok Pegawai**: memblokir per tanggal kalender lintas semua jenis SPPD dan `NON_SPPD` pada kegiatan dengan `has_translok = true && jenis_surat_tugas_default = NON_SPPD`. `NON_SPPD` tanpa translok tetap diizinkan.
- **Mitra**: tetap dikecualikan dari pemblokiran bentrok tanggal antar-kegiatan.
- **Reschedule & Cancel**: hanya diizinkan untuk jadwal tanpa ST atau ST 1 hari berstatus `DIKIRIM`/`PERLU_REVISI` yang belum dikumpulkan.
- **Paste Excel**: baris dengan nama pegawai/mitra ganda ditolak ke `invalid_rows` (wajib memakai NIP atau ID Sobat).

---

## 5. Kriteria Penerimaan (*Acceptance Criteria*)

- [x] Pengajuan tanggal berurutan tergabung menjadi 1 ST dan tanggal terpisah menjadi ST tersendiri.
- [x] Bentrok tanggal Pegawai lintas kegiatan (termasuk `DIKIRIM` & `NON_SPPD` translok) ditolak di UI, Service, Quick Approval, dan API.
- [x] Pembatalan/penolakan ST membersihkan baris `jadwal_transloks` terkait dan mengembalikan kuota.
- [x] Pengingat WA baseline berjalan pada hari kerja dengan cooldown 3 hari tanpa mengirim pesan saat `--dry-run`.

---

## 6. Perintah Verifikasi

```bash
php artisan test tests/Unit/TranslokQuotaServiceTest.php tests/Unit/TranslokNoDoubleDateTest.php tests/Unit/TranslokScheduleAndReminderTest.php tests/Unit/TranslokMatrixImportServiceTest.php
```
