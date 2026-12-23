# 001. Agregasi Progres `Rangkaian` & *Backfill* Data Legacy

> [!NOTE] **Metadata Modul**
> - **ID Modul**: `PLN-P015-001`
> - **Fase**: [Fase 015](README.md)
> - **Prioritas**: `P1`
> - **Status**: `PROPOSED`
> - **Dependensi**: `PLN-P008-002`, `PLN-P013-001`, `PLN-P014-001`

---

## 1. Sasaran Modul

Membangun *service* agregasi berkinerja tinggi (tanpa *N+1 query*) yang merangkum status hulu→hilir seluruh sub-kegiatan, alokasi honor, dan pengajuan pembayaran di bawah 1 `KegiatanManmit` (`Rangkaian`), plus alat bantu *backfill* opsional bagi 87% `kegiatans` TA 2026 yang belum bertaut.

---

## 2. Masalah yang Diselesaikan

- Pada TA 2026, hanya **39 / 303 `kegiatans` (`12,9%`)** yang terisi `kegiatan_manmit_id` (mis. `SUSENAS`: 30/31 `NULL`; `UBINAN`: 9/9 `NULL`; `IMK`: 6/15 `NULL`), sehingga tanpa alat bantu penautan, tampilan progres per survei akan tampak bolong.
- Belum ada *read model* / DTO terpadu yang menggabungkan `honors`, `alokasi_honors`, `kegiatans`, `penugasans`, `laporan_perjadins`, dan `sp_pengajuan` menjadi persentase & status *"langkah berikutnya"*.

---

## 3. Spesifikasi Teknis & Berkas Terdampak

### Berkas yang Ditambah / Diubah
- `app/Services/Rangkaian/RangkaianProgressService.php` — mengembalikan DTO terstruktur untuk 1 `KegiatanManmit`:
  - Ringkasan `kak_induk` (sudah dibuat / belum).
  - Rekap `honors` & `alokasi_honors` (jumlah petugas, SPK/BAST siap, belum tertaut ke `sp_pengajuan`).
  - Rekap per sub-`kegiatan` (`penugasans`: draf / disetujui / dicetak / dikumpulkan / dicairkan; `laporan_perjadins` selesai).
  - Rekap `sp_pengajuan` dikelompokkan per `jenis_belanja_kode` (status: `Belum Diajukan` / `Di PPSPM` / `Siap Cair Bendahara` / `Cair`).
  - Rekomendasi deterministik `next_action` (label, target URL, role pemilik).
- `app/Console/Commands/SuggestRangkaianLinksCommand.php` — perintah CLI `--dry-run` (default) / `--apply` yang mengusulkan tautan `kegiatan_manmit_id` berbasis kecocokan nama token & tahun untuk ditinjau admin (*tidak pernah* menimpa data yang sudah terisi).
- `app/Filament/Resources/KegiatanResource.php` — peringatan ringan (opsional, bukan blokir) bila membuat `Kegiatan` baru tanpa memilih `Rangkaian`.

---

## 4. Aturan Bisnis & *Edge Cases*

- **Tidak memaksa pengajuan non-survei:** Pengajuan rutin kantor (listrik, internet, ATK umum, gaji) tetap boleh `kegiatan_manmit_id = NULL`.
- **Single-query aggregation:** Gunakan `withCount` / `groupBy` SQL per `kegiatan_manmit_id` — bukan *looping* query per baris di Blade/Livewire.
- **Zero destructive backfill:** *Command* hanya mengisi kolom yang masih `NULL` dan menyimpan laporan hasil pencocokan untuk verifikasi manusia.

---

## 5. Kriteria Penerimaan (*Acceptance Criteria*)

- [ ] `RangkaianProgressService::for($manmit)` mengembalikan rekap lengkap dengan jumlah query konstan (`O(1)` terhadap jumlah sub-kegiatan).
- [ ] `php artisan rangkaian:suggest-links --dry-run` menampilkan kandidat tautan `IMK`/`SUSENAS`/`UBINAN` tanpa mengubah database.
- [ ] Data yang sudah memiliki `kegiatan_manmit_id` tidak pernah ditimpa.

---

## 6. Perintah Verifikasi

```bash
php artisan test --filter=RangkaianProgressServiceTest
./vendor/bin/phpstan analyse --memory-limit=2G --no-progress
./vendor/bin/pint --test
```
