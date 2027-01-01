# 002. Halaman Filament `Progress End-to-End` per Survei

> [!NOTE] **Metadata Modul**
> - **ID Modul**: `PLN-P015-002`
> - **Fase**: [Fase 015](README.md)
> - **Prioritas**: `P1`
> - **Status**: `PROPOSED`
> - **Dependensi**: `PLN-P015-001`, `PLN-P013-002`, `PLN-P013-003`, `PLN-P014-002`

---

## 1. Sasaran Modul

Menghadirkan **1 halaman Pusat Kendali End-to-End** langsung di dalam `KegiatanManmitResource` (bukan aplikasi atau menu CRUD baru) agar PJ, operator, dan pegawai baru cukup memilih 1 survei (mis. `IMK 2026`), melihat seluruh kegiatan turunannya beserta status keuangannya, dan mengeklik **1 tombol kontekstual** untuk melanjutkan tahap berikutnya.

---

## 2. Masalah yang Diselesaikan

- Saat ini untuk mengawal 1 survei seperti `IMK 2026` (25 pengajuan, 8 jenis kasus), user harus melompat-lompat manual ke 5+ menu berbeda (`KegiatanManmit` → `Kegiatan` → `Matriks Translok` → `Penugasan` → `Alokasi Honor` → `Sipancong`).
- Pegawai baru tidak punya peta visual *"survei ini sudah sampai mana dan sekarang saya harus klik menu mana?"*.

---

## 3. Spesifikasi Teknis & Berkas Terdampak

### Berkas yang Ditambah / Diubah
- `app/Filament/Resources/KegiatanManmitResource/Pages/ProgressRangkaian.php` — halaman kustom Filament (`route: /{record}/progress`) terpasang sebagai aksi header/baris **Progress End-to-End** pada `KegiatanManmitResource`.
- `resources/views/filament/resources/kegiatan-manmit/pages/progress-rangkaian.blade.php` — tampilan ringkas:
  1. **Header & Stepper 5 Tahap:** `1. Persiapan (KAK Induk)` → `2. Pelaksanaan (ST/Matriks/Honor)` → `3. Pemberkasan (Nominatif/Kuitansi/Non-Randis/AK)` → `4. Verifikasi (Drop FP BOS & PPSPM)` → `5. Cair (Klik Cair Massal Bendahara)`.
  2. **Daftar Sub-Kegiatan Turunan (`kegiatans`):** badge jumlah ST per status + tombol 1-klik (`Buka Matriks`, `Ajukan ST Bersama`, `Cetak Nominatif/Non-Randis`).
  3. **Panel Honor & Kontrak (`honors`):** ringkasan SPK/BAST + tombol 1-klik (`Generate SK KPA Dinamis`, `Export Nominatif Bersih`, `Buat Pengajuan FP BOS`).
  4. **Matriks Pengajuan Sipancong per Jenis Belanja:** mengelompokkan kasus riil (mis. `1A`, `2`, `3`, `4`, `6B`, `8A`, `8B`, `9`) dengan status warna (`Belum Diajukan` / `Di PPSPM` / `Siap Cair` / `Cair`) + tombol **`+ Ajukan via Drop PDF FP BOS`** (terisi otomatis `kegiatan_manmit_id` & `jenis_belanja_kode`) dan tautan langsung ke tab **`PPSPM`** / **`Cair Massal`**.
  5. **Panel Rekomendasi "Langkah Berikutnya":** maksimal 3 aksi prioritas tertinggi bagi user yang sedang login.
- `app/Filament/Resources/KegiatanManmitResource.php` — daftarkan halaman `progress` dan tombol pintas di tabel.

---

## 4. Aturan Bisnis & *Edge Cases*

- **Otorisasi berbasis peran:** Tombol aksi menyesuaikan role (`PJ`/`Pengaju`, `PPSPM`, `Bendahara`) — user yang tidak berwenang tetap melihat progres secara *read-only* tanpa error `403`.
- **Prefill lintas halaman via query params:** Tombol `+ Ajukan via Drop PDF FP BOS` mengoper `kegiatan_manmit_id`, `kegiatan_id`, dan `jenis_belanja_kode` ke `CreatePengajuan` agar operator tidak perlu memilih ulang.
- **Tautan cepat "Tautkan Pengajuan/Kegiatan Belum Terhubung":** Menyediakan modal ringan bagi PJ untuk menautkan `kegiatans` atau `sp_pengajuan` lama yang masih `NULL` langsung dari halaman progres.

---

## 5. Kriteria Penerimaan (*Acceptance Criteria*)

- [ ] User dapat membuka `Progress End-to-End` untuk 1 `Rangkaian` (contoh skenario uji: survei dengan `honor`, 2 sub-`kegiatan`, dan ≥ 3 jenis kasus `sp_pengajuan`).
- [ ] Stepper 5 tahap dan tabel per jenis belanja menampilkan angka yang identik dengan data sumber (`O(1)` query agregasi).
- [ ] Seluruh tombol aksi membawa user langsung ke halaman/tab yang tepat dengan konteks `kegiatan_manmit_id` sudah terisi.
- [ ] Tombol aksi tersembunyi/nonaktif dengan aman sesuai peran user.

---

## 6. Perintah Verifikasi

```bash
php artisan test --filter=ProgressRangkaianPageTest
./vendor/bin/phpstan analyse --memory-limit=2G --no-progress
./vendor/bin/pint --test
```
