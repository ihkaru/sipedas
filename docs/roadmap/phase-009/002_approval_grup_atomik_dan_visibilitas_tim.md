# 002. Approval Grup Atomik & Visibilitas Tim

> [!NOTE] **Metadata Modul**
> - **ID Modul**: `PLN-P009-002`
> - **Fase**: [Fase 009](README.md)
> - **Prioritas**: `P0`
> - **Status**: `COMPLETED`
> - **Dependensi**: `PLN-P009-001`

---

## 1. Sasaran Modul

Menghadirkan aksi persetujuan & penolakan grup 1-klik (`Setujui Grup` dan `Tolak Grup`) di web Filament yang berbagi logika atomik dengan tautan Quick Approval WhatsApp, sekaligus meningkatkan visibilitas anggota tim ST Bersama di tabel pengajuan dan modal `Lihat`.

---

## 2. Masalah yang Diselesaikan

1. Di web Filament, tombol **Setujui** hanya memproses 1 baris, sehingga approver harus mencentang puluhan baris secara manual.
2. Logika persetujuan grup pada `SuratTugasQuickApprovalController` sebelumnya tertanam di controller sehingga berisiko menyimpang bila tidak diekstrak ke service.
3. Modal `Lihat` pada `PenugasanResource` hanya mengisi daftar rekan dari `satuSurat()->where(status = DISETUJUI)`, sehingga anggota tim yang masih berstatus `DIKIRIM` belum terlihat oleh approver.

---

## 3. Spesifikasi Teknis & Berkas Terdampak

### Berkas yang Ditambah / Diubah
- `app/Models/Penugasan.php` — anotasi tipe relasi `satuGrupPengajuan()`
- `app/Services/SuratTugas/SuratTugasService.php` — metode `approveGroup()` dan `rejectGroup()`
- `app/Http/Controllers/SuratTugasQuickApprovalController.php` — delegasi ke `SuratTugasService::approveGroup()`
- `app/Filament/Resources/PenugasanResource.php` — `withGroupCounts()`, aksi `setujui_grup` & `tolak_grup`, serta perbaikan modal `Lihat` untuk status `DIKIRIM`/`PERLU_REVISI`
- `app/Filament/Resources/PenugasanResource/Widgets/PenugasanTable.php` — penanda `ST Bersama (N org)` dan paginasi `50`/`100`
- `app/Filament/Resources/PenugasanResource/Widgets/PenugasanDisetujuiTable.php` — label `PDF Bersama`, penanda tim, dan paginasi `50`/`100`

### Rincian Implementasi
- `approveGroup()` mengunci seluruh baris Pegawai dalam `grup_id` secara terurut (`lockForUpdate()`), memeriksa bentrok tanggal sebelum memberi nomor surat, dan melakukan *rollback* penuh bila salah satu anggota bentrok.
- `rejectGroup()` menolak seluruh anggota `DIKIRIM` dalam grup dalam satu transaksi dan melepas tautan jadwal/alokasi transloknya.

---

## 4. Aturan Bisnis & *Edge Cases*

- Aksi `Setujui Grup (N)` / `Tolak Grup (N)` hanya muncul bila pengguna berwenang (`canSetujui()` / `canTolak()`) dan jumlah anggota berstatus `DIKIRIM` dalam `grup_id` lebih dari 1.
- Anggota dalam `grup_id` yang statusnya sudah bukan `DIKIRIM` dilewati tanpa error (`skipped`).

---

## 5. Kriteria Penerimaan (*Acceptance Criteria*)

- [ ] `approveGroup()` menyetujui seluruh anggota `DIKIRIM` dengan 1 `surat_tugas_id` (+ 1 `surat_perjadin_id` bila SPPD) dan me-rollback seluruh grup bila 1 Pegawai bentrok.
- [ ] `rejectGroup()` menolak seluruh anggota `DIKIRIM` dalam grup serta membersihkan `JadwalTranslok` dan `penugasan_mitra_id`.
- [ ] `SuratTugasQuickApprovalController` tetap mengembalikan status halaman sukses menggunakan `approveGroup()`.
- [ ] `PenugasanTable` menampilkan penanda `ST Bersama (N org)` tanpa error SQL.

---

## 6. Perintah Verifikasi

```bash
php artisan test tests/Feature/Phase009StBersamaUxAndGroupApprovalTest.php
./vendor/bin/phpstan analyse --memory-limit=2G --no-progress
./vendor/bin/pint --test
```
