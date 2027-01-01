# 003. Tab Surat Tugas di Edit Kegiatan & QoL Matriks

> [!NOTE] **Metadata Modul**
> - **ID Modul**: `PLN-P009-003`
> - **Fase**: [Fase 009](README.md)
> - **Prioritas**: `P1`
> - **Status**: `COMPLETED`
> - **Dependensi**: `PLN-P009-001`

---

## 1. Sasaran Modul

Menyediakan satu tempat terpusat di halaman `Edit Kegiatan` bagi PJ untuk memantau seluruh Surat Tugas milik kegiatan tersebut, menerbitkan ST Bersama, serta mencetak PDF tunggal/bersama tanpa bolak-balik ke Dashboard, ditambah penyempurnaan default level lokasi Mitra di Matriks Translok.

---

## 2. Masalah yang Diselesaikan

1. Di halaman `Edit Kegiatan`, PJ sebelumnya belum bisa melihat daftar Surat Tugas (`penugasans`) yang sudah terbit maupun mengunduh PDF Bersama langsung dari detail kegiatan.
2. Pada `AlokasiTranslokRelationManager`, dropdown `level_lokasi_mitra` belum menyediakan opsi `Tanpa Lokasi Tujuan` dan masih memakai default `Desa/Kelurahan` alih-alih mengikuti pengaturan `level_lokasi_pegawai` kegiatan.

---

## 3. Spesifikasi Teknis & Berkas Terdampak

### Berkas yang Ditambah / Diubah
- `app/Filament/Resources/KegiatanResource/RelationManagers/PenugasansRelationManager.php` — tab **Surat Tugas** pada `Edit Kegiatan`
- `app/Filament/Resources/KegiatanResource.php` — registrasi `PenugasansRelationManager` di `getRelations()`
- `app/Filament/Resources/KegiatanResource/RelationManagers/AlokasiTranslokRelationManager.php` — opsi `Tanpa Lokasi Tujuan` & smart default `level_lokasi_mitra`

### Rincian Implementasi
- `PenugasansRelationManager` menampilkan tertugas, jenis peserta beserta keterangan `ST Bersama (N org)`, tanggal perjadin, nomor ST, status pengajuan, header action `Ajukan ST Bersama`, serta tombol `PDF` / `PDF Bersama` langsung untuk status yang sudah disetujui.

---

## 4. Aturan Bisnis & *Edge Cases*

- Tombol cetak PDF hanya tampil pada baris dengan status `DISETUJUI`, `DICETAK`, `DIKUMPULKAN`, atau `DICAIRKAN`.

---

## 5. Kriteria Penerimaan (*Acceptance Criteria*)

- [ ] `PenugasansRelationManager` terdaftar di `KegiatanResource::getRelations()`.
- [ ] `AlokasiTranslokRelationManager` menyediakan `Tanpa Lokasi Tujuan` pada `level_lokasi_mitra` dan default mengikuti `level_lokasi_pegawai` kegiatan (atau `Kecamatan`).

---

## 6. Perintah Verifikasi

```bash
php artisan test tests/Feature/Phase009StBersamaUxAndGroupApprovalTest.php
./vendor/bin/phpstan analyse --memory-limit=2G --no-progress
./vendor/bin/pint --test
```
