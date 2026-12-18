# 002. Hierarki Rangkaian (`kegiatan_manmits`) & Duplikasi Kegiatan

> [!NOTE] **Metadata Modul**
> - **ID Modul**: `PLN-P008-002`
> - **Fase**: [Fase 008](README.md)
> - **Prioritas**: `P1`
> - **Status**: `COMPLETED`
> - **Dependensi**: `PLN-P008-001`

---

## 1. Sasaran Modul

Mempermudah PJ mengelompokkan beberapa `Kegiatan` (masing-masing berjenis ST tunggal) ke dalam satu `Rangkaian` menggunakan tabel `kegiatan_manmits` yang sudah ada, sekaligus menyederhanakan pembuatan kegiatan turunan dan opsi lokasi default.

---

## 2. Masalah yang Diselesaikan

1. Ketika satu program memiliki beberapa jenis ST (mis. Pelatihan Zoom `NON_SPPD` dan Pelatihan Hotel `PAKET_MEETING`), PJ sebelumnya kesulitan membuat `Rangkaian` baru langsung dari form `Kegiatan` atau menduplikasi konfigurasi kegiatan yang sudah ada.
2. Dari halaman `KegiatanManmitResource`, PJ belum bisa melihat dan menambah daftar `Kegiatan` (Surat Tugas) yang berada di bawah rangkaian tersebut.
3. Default `level_lokasi_pegawai` masih `LEVEL_PENUGASAN_DESA_KELURAHAN` (hanya ~2,5% kasus di produksi) dan belum menyediakan pilihan `LEVEL_PENUGASAN_TANPA_LOKASI`.

---

## 3. Spesifikasi Teknis & Berkas Terdampak

### Berkas yang Ditambah / Diubah
- `app/Models/KegiatanManmit.php` — helper `generateUniqueId()` serta penegasan relasi `kegiatans()`
- `app/Filament/Resources/KegiatanResource.php` — inline `createOptionForm` pada field `Rangkaian`, aksi **Duplikat**, kolom/filter tambahan di tabel, serta default `level_lokasi_pegawai = LEVEL_PENUGASAN_KECAMATAN` + opsi `LEVEL_PENUGASAN_TANPA_LOKASI`
- `app/Filament/Resources/KegiatanResource/Pages/CreateKegiatan.php` — penggunaan `Kegiatan::generateUniqueSlug()`
- `app/Filament/Resources/KegiatanResource/Pages/EditKegiatan.php` — aksi **Duplikat** di header
- `app/Filament/Resources/KegiatanManmitResource.php` — kolom jumlah `Kegiatan` dan penanganan nilai nullable `jenis_kegiatan`
- `app/Filament/Resources/KegiatanManmitResource/RelationManagers/KegiatansRelationManager.php` — tab daftar & pembuatan sub-`Kegiatan` di bawah `Rangkaian`
- `app/Filament/Resources/KegiatanResource/RelationManagers/AlokasiTranslokRelationManager.php` — sembunyikan aksi `Tarik Petugas dari Manmit` jika `Rangkaian` belum memiliki master `honors`

### Rincian Implementasi
- `KegiatanManmit::generateUniqueId()` mendukung nama dengan atau tanpa tanda kurung secara aman tanpa bentrok primary key string.
- Aksi **Duplikat** menyalin metadata dasar (`kegiatan_manmit_id`, `pj_kegiatan_id`, rentang tanggal) tanpa menyalin `Penugasan` atau `AlokasiTranslok`, memungkinkan PJ langsung memilih `jenis_surat_tugas_default` dan `has_translok` berbeda.

---

## 4. Aturan Bisnis & *Edge Cases*

- Baris `Rangkaian` yang dibuat inline dari `KegiatanResource` memiliki `jenis_kegiatan = null` dan `frekuensi_kegiatan = null`, sehingga tidak muncul sebagai beban honor SPK/BAST dan tombol `Tarik Petugas dari Manmit` hanya tampil jika `honors` ada.

---

## 5. Kriteria Penerimaan (*Acceptance Criteria*)

- [ ] PJ dapat membuat `Rangkaian` baru secara inline saat membuat/mengedit `Kegiatan`.
- [ ] PJ dapat menduplikasi `Kegiatan` dalam `Rangkaian` yang sama dari tabel maupun halaman Edit `Kegiatan`.
- [ ] `KegiatanManmitResource` menampilkan tab `Daftar Kegiatan (Surat Tugas)` tanpa error saat `jenis_kegiatan` bernilai `null`.
- [ ] Default `level_lokasi_pegawai` adalah `Kecamatan` dan opsi `Tanpa Lokasi Tujuan` tersedia.

---

## 6. Perintah Verifikasi

```bash
php artisan test tests/Feature/Phase008KegiatanInvariantAndStBersamaTest.php
./vendor/bin/phpstan analyse --memory-limit=2G --no-progress
./vendor/bin/pint --test
```
