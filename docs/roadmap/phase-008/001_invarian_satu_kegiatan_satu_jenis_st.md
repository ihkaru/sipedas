# 001. Invarian 1 Kegiatan = 1 Jenis Surat Tugas

> [!NOTE] **Metadata Modul**
> - **ID Modul**: `PLN-P008-001`
> - **Fase**: [Fase 008](README.md)
> - **Prioritas**: `P0`
> - **Status**: `COMPLETED`
> - **Dependensi**: `PLN-P005-001`

---

## 1. Sasaran Modul

Menjadikan `Kegiatan` sebagai sumber kebenaran tunggal untuk `jenis_surat_tugas` melalui aturan **1 Kegiatan = 1 Jenis Surat Tugas**, sehingga pengaju tidak perlu memilih ulang jenis ST saat mengajukan penugasan, sekaligus tetap mendukung kegiatan legacy (`jenis_surat_tugas_default = null`).

---

## 2. Masalah yang Diselesaikan

1. Pada `PenugasanResource::formPengajuan()`, field `jenis_surat_tugas` masih berada di atas `kegiatan_id` dan dapat dipilih bebas meskipun kegiatan sudah menetapkan `jenis_surat_tugas_default`.
2. Validasi backend di `TranslokQuotaService::validateAllocation()` dan `SuratTugasValidationService` baru memblokir `NON_SPPD → SPPD` satu arah, belum menolak ketidakcocokan `SPPD → NON_SPPD` atau antar-jenis SPPD.
3. PJ masih bisa mengubah `jenis_surat_tugas_default` atau `has_translok` pada `Kegiatan` yang sudah memiliki `Penugasan` aktif.

---

## 3. Spesifikasi Teknis & Berkas Terdampak

### Berkas yang Ditambah / Diubah
- `app/Models/Kegiatan.php` — helper `generateUniqueSlug()`, `hasActivePenugasans()`, dan `assertConfigChangeAllowed()`
- `app/Models/Penugasan.php` — penjagaan invarian jenis ST pada `ajukanRevisi()`
- `app/Services/SuratTugas/SuratTugasValidationService.php` — pewarisan otomatis `jenis_surat_tugas` dari `kegiatan.jenis_surat_tugas_default` saat kosong, penolakan ketidakcocokan 2-arah, dan helper label
- `app/Services/SuratTugas/TranslokQuotaService.php` — validasi ketidakcocokan 2-arah pada `validateAllocation()`
- `app/Services/SuratTugas/SuratTugasService.php` — penjagaan invarian pada `update()` (Pegawai & Mitra)
- `app/Filament/Resources/PenugasanResource.php` — urutan field `kegiatan_id` di atas `jenis_surat_tugas` + penguncian otomatis bila `jenis_surat_tugas_default` terisi
- `app/Filament/Resources/KegiatanResource.php` & `Pages/EditKegiatan.php` — penguncian field UI dan guard server-side saat ada ST aktif

### Rincian Implementasi
- Jika `jenis_surat_tugas` tidak dikirim pada payload `create`/`check` dan `kegiatan_id` memiliki `jenis_surat_tugas_default`, nilai otomatis diwarisi dari kegiatan.
- Jika `jenis_surat_tugas` dikirim eksplisit dan berbeda dengan `kegiatan.jenis_surat_tugas_default` (non-null), sistem menolak di kedua arah tanpa menimpa secara diam-diam.
- Ketika `kegiatan.jenis_surat_tugas_default === null` (data legacy), dropdown tetap tersedia dan perilaku fallback lama dipertahankan.

---

## 4. Aturan Bisnis & *Edge Cases*

- Penolakan/pembatalan seluruh ST (`DITOLAK`, `DIBATALKAN`) tidak dihitung sebagai ST aktif, sehingga konfigurasi `Kegiatan` tetap boleh diperbaiki selama belum ada ST aktif (`ACTIVE_STATUSES`).
- Pemindahan `kegiatan_id` saat `update()` tanpa mengirim `jenis_surat_tugas` otomatis mewarisi `jenis_surat_tugas_default` kegiatan tujuan dan mereset `transportasi = null` bila tujuan adalah `NON_SPPD`.

---

## 5. Kriteria Penerimaan (*Acceptance Criteria*)

- [ ] `PenugasanResource::formPengajuan()` menampilkan `kegiatan_id` sebelum `jenis_surat_tugas` dan mengunci `jenis_surat_tugas` ketika `jenis_surat_tugas_default` kegiatan tidak kosong.
- [ ] `SuratTugasService::create()`, `update()`, `TranslokQuotaService::validateAllocation()`, dan `Penugasan::ajukanRevisi()` menolak ketidakcocokan jenis ST 2-arah dan mewarisi default bila omitted.
- [ ] Kegiatan legacy (`jenis_surat_tugas_default = null`) tetap berfungsi tanpa error.
- [ ] Edit `Kegiatan` menolak perubahan `jenis_surat_tugas_default` atau `has_translok` jika sudah ada ST aktif.

---

## 6. Perintah Verifikasi

```bash
php artisan test tests/Feature/Phase008KegiatanInvariantAndStBersamaTest.php tests/Unit/TranslokQuotaServiceTest.php
./vendor/bin/phpstan analyse --memory-limit=2G --no-progress
./vendor/bin/pint --test
```
