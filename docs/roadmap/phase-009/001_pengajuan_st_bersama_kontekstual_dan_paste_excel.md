# 001. Pengajuan ST Bersama Kontekstual & Paste Excel Campuran

> [!NOTE] **Metadata Modul**
> - **ID Modul**: `PLN-P009-001`
> - **Fase**: [Fase 009](README.md)
> - **Prioritas**: `P0`
> - **Status**: `COMPLETED`
> - **Dependensi**: `PLN-P008-001`, `PLN-P008-003`

---

## 1. Sasaran Modul

Memungkinkan PJ menerbitkan **1 ST Bersama** (khusus Pegawai, khusus Mitra, maupun campuran `Pegawai + Mitra`) langsung dari konteks `Kegiatan` atau `Matriks Translok` dengan dukungan sumber Matriks, Rangkaian (`Manmit`) + Pegawai tambahan, **Paste dari Excel campuran**, dan seleksi massal baris Matriks.

---

## 2. Masalah yang Diselesaikan

1. Untuk membuat ST Bersama campuran 30–200 orang, PJ harus keluar dari halaman `Kegiatan` ke Dashboard dan memilih peserta satu per satu di dropdown.
2. Fitur Paste Excel sebelumnya hanya melayani pemasukan baris ke `AlokasiTranslok` per jenis petugas, belum bisa langsung me-resolve daftar campuran NIP/ID Sobat/Nama menjadi peserta `SuratTugasService::create()`.

---

## 3. Spesifikasi Teknis & Berkas Terdampak

### Berkas yang Ditambah / Diubah
- `app/Services/SuratTugas/TranslokMatrixImportService.php` — metode `resolveMixedParticipantsFromPaste()`
- `app/Filament/Support/SuratTugasBersamaAction.php` — komponen aksi modal `Ajukan ST Bersama` dan *bulk action* `Ajukan ST Bersama (Terpilih)`
- `app/Filament/Resources/KegiatanResource/Pages/EditKegiatan.php` — header action `Ajukan ST Bersama`
- `app/Filament/Resources/KegiatanResource/RelationManagers/AlokasiTranslokRelationManager.php` — header & bulk action `Ajukan ST Bersama`

### Rincian Implementasi
- `resolveMixedParticipantsFromPaste()` mendukung input campuran NIP, ID Sobat, nama lengkap Pegawai/Mitra, format `Nama<TAB>NIP/ID_Sobat`, baris bernomor urut `1<TAB>61040001<TAB>Budi`, melewati header, mendeteksi nama ganda sebagai `ambiguous`, serta mengembalikan `not_found`.
- `SuratTugasBersamaAction` otomatis mewarisi `jenis_surat_tugas_default`, rentang tanggal kegiatan, dan pilihan transportasi yang sesuai, serta menyediakan tombol **Cetak PDF Bersama** langsung pada notifikasi sukses bila status otomatis disetujui.

---

## 4. Aturan Bisnis & *Edge Cases*

- Jika seluruh anggota yang dipilih kosong setelah deduplikasi, pengajuan ditolak dengan pesan jelas tanpa menyentuh database.
- Ketika kegiatan memiliki `enforce_kuota_translok = true`, seluruh peserta hasil Paste/Manual/Bulk tetap melewati validasi kuota dan anti-dobel-translok di `SuratTugasService::create()`.

---

## 5. Kriteria Penerimaan (*Acceptance Criteria*)

- [ ] `resolveMixedParticipantsFromPaste()` me-resolve NIP, ID Sobat, Nama, format `Nama\tKode`, baris bernomor, serta memisahkan `ambiguous` dan `not_found`.
- [ ] `Ajukan ST Bersama` tersedia di `Edit Kegiatan` dan `Matriks Alokasi Translok` (header & *bulk action*).

---

## 6. Perintah Verifikasi

```bash
php artisan test tests/Feature/Phase009StBersamaUxAndGroupApprovalTest.php
./vendor/bin/phpstan analyse --memory-limit=2G --no-progress
./vendor/bin/pint --test
```
