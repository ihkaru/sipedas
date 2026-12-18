# 005. Notifikasi Batch Matriks Awal oleh PJ (`T1`)

> [!NOTE] **Metadata Modul**
> - **ID Modul**: `PLN-P006-005`
> - **Fase**: [Fase 006](README.md)
> - **Prioritas**: `P1`
> - **Status**: `COMPLETED`
> - **Dependensi**: `PLN-P006-001`, `PLN-P006-002`

---

## 1. Sasaran Modul

Memberikan tombol batch kepada PJ untuk memberi tahu seluruh Pegawai di Matriks Alokasi Translok bahwa mereka mendapat jatah translok pada suatu kegiatan, lengkap dengan target tanggal pengumpulan dan tautan isi jadwal.

---

## 2. Masalah yang Diselesaikan

Saat PJ baru selesai mengimpor atau menyusun matriks puluhan pegawai, mengirim WA otomatis setiap kali PJ menekan "Tambah Petugas" atau "Simpan" akan memicu spam jika PJ masih mengedit angka kuota. Tanpa notifikasi awal sama sekali, pegawai baru tahu saat digest pagi berikutnya atau menunggu ditanya PJ.

---

## 3. Spesifikasi Teknis & Berkas Terdampak

- `app/Filament/Resources/KegiatanResource/RelationManagers/AlokasiTranslokRelationManager.php`:
  - Tambah header action `Action::make('kirim_notifikasi_matriks')` (*"Kirim Notifikasi Matriks"*).
  - Pilihan target di modal konfirmasi:
    1. *Hanya petugas yang belum pernah dinotifikasi* (`last_notified_at IS NULL` & sisa kuota > 0), atau
    2. *Semua pegawai yang masih memiliki sisa kuota > 0*.
- `app/Services/TranslokReminderService.php`: method `notifyMatrixAllocations(Kegiatan $kegiatan, bool $onlyUnnotified = true): array{sent: int, skipped: int, errors: list<string>}`.
- Catat `alokasi_transloks.last_notified_at = now()` setiap kali pesan berhasil terkirim.

---

## 4. Aturan Bisnis & *Edge Cases*

- Hanya mengirim ke baris `jenis_petugas = PEGAWAI` yang masih memiliki `sisa_kuota > 0` dan `nomor_wa` valid (serta tidak opt-out).
- Otorisasi dibatasi untuk PJ Kegiatan terkait, `operator_umum`, dan `super_admin`.

---

## 5. Kriteria Penerimaan (*Acceptance Criteria*)

- [x] Menambah/mengedit baris matriks tidak mengirim WA otomatis secara diam-diam.
- [x] Menekan tombol batch mengirim 1 WA per pegawai ber-kuota dan menampilkan ringkasan `Terkirim X, Dilewati Y`.

---

## 6. Perintah Verifikasi

```bash
php artisan test --filter=TranslokMatrixNotificationTest
./vendor/bin/phpstan analyse --memory-limit=2G --no-progress
```
