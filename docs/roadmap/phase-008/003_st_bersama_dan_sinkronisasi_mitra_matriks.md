# 003. ST Bersama Mitra per Lokasi & Sinkronisasi Matriks

> [!NOTE] **Metadata Modul**
> - **ID Modul**: `PLN-P008-003`
> - **Fase**: [Fase 008](README.md)
> - **Prioritas**: `P1`
> - **Status**: `COMPLETED`
> - **Dependensi**: `PLN-P008-001`

---

## 1. Sasaran Modul

Memungkinkan penerbitan **1 Surat Tugas Bersama** (`grup_id` dan `surat_tugas_id` tunggal) bagi Mitra pada Matriks Translok yang bertugas di lokasi sama, memilih moda transportasi secara tepat, serta menyinkronkan ST Mitra manual (termasuk ST Bersama campuran Pegawai & Mitra) ke `alokasi_transloks.penugasan_mitra_id`.

---

## 2. Masalah yang Diselesaikan

1. `TranslokScheduleService::submitMitraSuratTugas()` sebelumnya selalu membuat 1 ST terpisah per Mitra dan men-hardcode `TRANSPORTASI_KENDARAAN_PRIBADI` meskipun kegiatan berjenis `NON_SPPD` atau `PAKET_MEETING`.
2. ST Mitra atau ST Bersama campuran (`PEGAWAI_MITRA`) yang dibuat manual melalui `SuratTugasService::create()` belum otomatis menautkan `alokasi_transloks.penugasan_mitra_id`, berbeda dengan alur Pegawai yang sudah otomatis tersinkron ke `jadwal_transloks`.

---

## 3. Spesifikasi Teknis & Berkas Terdampak

### Berkas yang Ditambah / Diubah
- `app/Services/SuratTugas/TranslokScheduleService.php` — dukungan parameter `$mode` (`per_mitra` | `bersama_per_lokasi`), `$transportasi`, pengelompokan kanonik lokasi `buildMitraLocationGroupKey()`, dan default transportasi per jenis ST (`null` untuk `NON_SPPD`)
- `app/Services/SuratTugas/SuratTugasService.php` — sinkronisasi otomatis `alokasi_transloks.penugasan_mitra_id` di dalam loop Mitra `create()` saat `has_translok === true`
- `app/Filament/Resources/KegiatanResource/RelationManagers/AlokasiTranslokRelationManager.php` — form pilihan `mode` dan `transportasi` pada modal aksi `Ajukan ST Mitra`

### Rincian Implementasi
- Mode `per_mitra` tetap menjadi default kompatibel mundur ketika Mitra tersebar di lokasi berbeda; mode `bersama_per_lokasi` menggabungkan Mitra dengan kunci lokasi kanonik identik ke satu pemanggilan `SuratTugasService::create()` sehingga menghasilkan satu `grup_id`, satu nomor ST saat disetujui, dan satu notifikasi WhatsApp.
- Ketika `jenis_surat_tugas === NON_SPPD` atau `Tanpa Lokasi Tujuan`, `transportasi` otomatis diset `null`.

---

## 4. Aturan Bisnis & *Edge Cases*

- Urutan array ID wilayah (`desa_kel_ids`, `kecamatan_ids`, `kabkot_ids`, `prov_ids`) maupun spasi/kapitalisasi `nama_tempat_tujuan` dinormalisasi sebelum pengelompokan agar Mitra di lokasi yang sama tetap tergabung dalam 1 ST Bersama.
- Setiap `AlokasiTranslok` Mitra dalam batch ST Bersama tetap tertaut masing-masing ke record `Penugasan`-nya sendiri via `penugasan_mitra_id`.

---

## 5. Kriteria Penerimaan (*Acceptance Criteria*)

- [ ] `submitMitraSuratTugas()` mendukung `per_mitra` dan `bersama_per_lokasi` dengan pengelompokan lokasi kanonik dan penautan `penugasan_mitra_id` yang benar.
- [ ] `NON_SPPD` menyimpan `transportasi = null`; `PAKET_MEETING` memakai default `TRANSPORTASI_KENDARAAN_UMUM` bila tidak ditentukan.
- [ ] Pembuatan ST Mitra atau `PEGAWAI_MITRA` manual via `SuratTugasService::create()` otomatis menautkan `alokasi_transloks.penugasan_mitra_id` yang masih kosong.

---

## 6. Perintah Verifikasi

```bash
php artisan test tests/Feature/Phase008KegiatanInvariantAndStBersamaTest.php tests/Feature/PenugasanAndMitraMatrixUxTest.php tests/Unit/TranslokScheduleAndReminderTest.php
./vendor/bin/phpstan analyse --memory-limit=2G --no-progress
./vendor/bin/pint --test
```
