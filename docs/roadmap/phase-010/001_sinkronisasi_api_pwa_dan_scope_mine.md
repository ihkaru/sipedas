# 001. Sinkronisasi API `/api/pwa/*` & Isolasi `scope=mine`

> [!NOTE] **Metadata Modul**
> - **ID Modul**: `PLN-P010-001`
> - **Fase**: [Fase 010](README.md)
> - **Prioritas**: `P0`
> - **Status**: `COMPLETED`
> - **Dependensi**: `PLN-P008-001`, `PLN-P009-001`

---

## 1. Sasaran Modul

Menjaga respons `/api/pwa/*` tetap akurat dan bersih saat Pegawai memakai PWA di lapangan maupun pasca lapangan, terutama saat PJ menerbitkan ST Bersama campuran atau saat Pegawai mengikuti Pelatihan Hotel (`Paket Meeting`) / Perjadin Luar Kota di luar Matriks Translok.

---

## 2. Masalah yang Diselesaikan

1. `GET /api/pwa/penugasan?scope=mine` sebelumnya memakai `where('nip', $nip)->orWhere('nip_pengaju', $nip)` sehingga PJ yang mengajukan ST Bersama untuk puluhan Mitra/Pegawai lain kebanjiran baris milik orang lain di tab Laporan pribadi.
2. `GET /api/pwa/dashboard` (`upcoming_jadwals`) hanya membaca `jadwal_transloks`, sehingga ST Perjadin/Translok non-Matriks (`Paket Meeting`, `Luar Kota`, `ST Bersama`) tidak muncul di Beranda PWA.
3. Resource `PwaPenugasanResource` & `PwaJadwalTranslokResource` belum menyertakan penanda `ST Bersama` (`grup_member_count`, `is_surat_tugas_bersama`, `url_cetak_efektif`), dan `PwaAlokasiTranslokResource` / `TranslokScheduleService` masih memakai fallback `LEVEL_PENUGASAN_DESA_KELURAHAN`.

---

## 3. Spesifikasi Teknis & Berkas Terdampak

### Berkas yang Ditambah / Diubah
- `app/Http/Controllers/Api/Pwa/PwaPenugasanController.php` — `scope=mine` strictly `nip = user` (+ opt-in `include_submitted=true`), eager load `kegiatan.kegiatanManmit` & `withCount('satuGrupPengajuan')`
- `app/Http/Controllers/Api/Pwa/PwaDashboardController.php` — tambahan `upcoming_penugasans` untuk ST non-Matriks aktif/mendatang tanpa duplikasi
- `app/Http/Controllers/Api/Pwa/PwaJadwalTranslokController.php` & `PwaAlokasiTranslokController.php` — eager load `satuGrupPengajuan` count & `kegiatan.kegiatanManmit`
- `app/Http/Resources/Api/Pwa/PwaPenugasanResource.php`, `PwaJadwalTranslokResource.php`, & `PwaAlokasiTranslokResource.php` — metadata tim, `requires_visum`, `requires_transportasi`, `default_transportasi`, dan fallback `KECAMATAN`
- `app/Services/SuratTugas/TranslokScheduleService.php` — fallback `LEVEL_PENUGASAN_KECAMATAN` & transportasi `null` untuk `NON_SPPD`/`TANPA_LOKASI`

---

## 4. Aturan Bisnis & *Edge Cases*

- `upcoming_penugasans` memfilter `whereDoesntHave('jadwalTransloks', active)` agar tugas Matriks tidak muncul ganda di Beranda, dan memakai `applyPerjadinOrTranslokFilter` agar `NON_SPPD` tanpa translok (rapat/Zoom) tidak memenuhi Beranda lapangan.

---

## 5. Kriteria Penerimaan (*Acceptance Criteria*)

- [ ] `scope=mine` hanya mengembalikan tugas `nip = user`; `include_submitted=true` menyertakan pengajuan buatan user.
- [ ] `upcoming_penugasans` memuat `PAKET_MEETING`/`LUAR_KOTA` non-Matriks tanpa duplikasi `upcoming_jadwals`.
- [ ] Metadata ST Bersama (`is_surat_tugas_bersama`, `grup_member_count`, `url_cetak_efektif`) dan flag `requires_transportasi` akurat.

---

## 6. Perintah Verifikasi

```bash
php artisan test tests/Feature/Api/Phase010PwaApiSyncTest.php tests/Feature/Api/PwaApiTest.php
./vendor/bin/phpstan analyse --memory-limit=2G --no-progress
./vendor/bin/pint --test
```
