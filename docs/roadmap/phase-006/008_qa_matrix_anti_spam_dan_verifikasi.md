# 008. Matriks QA Anti-Spam & Verifikasi Fase 006

> [!NOTE] **Metadata Modul**
> - **ID Modul**: `PLN-P006-008`
> - **Fase**: [Fase 006](README.md)
> - **Prioritas**: `P1`
> - **Status**: `COMPLETED`
> - **Dependensi**: `PLN-P006-003`, `PLN-P006-004`, `PLN-P006-005`, `PLN-P006-006`

---

## 1. Sasaran Modul

Menyediakan jaring pengaman otomatis (*heremetically isolated PHPUnit tests* dengan `Http::fake()`) untuk memastikan seluruh pengingat Fase 006 akurat waktunya, bebas spam, sadar status & jenis surat tugas, serta aman dari akses tidak sah.

---

## 2. Skenario Pengujian Wajib

1. **Lookback Hari Kerja (`T3`)**: jadwal hari Senin mengirim `T3` pada Jumat `15:30`; jika Jumat tanggal merah, mundur ke Kamis `15:30`.
2. **Pemisahan SPPD vs `NON_SPPD`**: jadwal `NON_SPPD` tidak mengandung kata "visum" pada pesan `T3`, `T4a`, `T4b`, maupun `T5`.
3. **1 Digest Pagi per Pegawai (`08:00`)**: pegawai dengan kombinasi item `T2`, `T5`, `T6`, dan `T8` lintas 3 kegiatan menerima tepat **1** request WA.
4. **Ritme Adaptif**: jarak `> 3` hari dari `target_pengumpulan_at` mengikuti cooldown 3 hari; jarak `<= 3` hari atau lewat target mengirim setiap hari kerja.
5. **Status-Aware Copy**: inspeksi pesan sesuai 3 kondisi `laporan_perjadins` (`null`, `draft`, `selesai`).
6. **Gagal Kirim Tidak Menandai Timestamp**: jika gateway WA mengembalikan HTTP 500, kolom `reminded_*` dan `last_*_reminded_at` tetap `null` agar bisa dicoba ulang.
7. **Dry-Run & Opt-Out / Toggle**: `--dry-run` menghasilkan `Http::assertNothingSent()`; toggle nonaktif atau nomor opt-out tidak mengirim WA.
8. **Otorisasi & Cooldown 24 Jam**: endpoint remind/nudge menolak user tanpa hak (`403`) dan menolak klik ulang dalam 24 jam (`422`).

---

## 3. Kriteria Penerimaan (*Acceptance Criteria*)

- [x] Seluruh skenario di atas teruji dalam test suite otomatis dan lulus 100% di SQLite `:memory:`.
- [x] Seluruh test suite eksisting (`Translok*`, `PwaApiTest`, `LaporanPerjadinApiTest`, `SuratTugasApprovalDelegationTest`) tetap lulus tanpa regresi.

---

## 4. Perintah Verifikasi

```bash
php artisan test
./vendor/bin/phpstan analyse --memory-limit=2G --no-progress
./vendor/bin/pint --test
```
