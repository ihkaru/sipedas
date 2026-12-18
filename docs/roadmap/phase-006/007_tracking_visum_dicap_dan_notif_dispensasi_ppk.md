# 007. Tracking Status Visum Dicap & Notifikasi Dispensasi PPK (`T9`)

> [!NOTE] **Metadata Modul**
> - **ID Modul**: `PLN-P006-007`
> - **Fase**: [Fase 006](README.md)
> - **Prioritas**: `P2`
> - **Status**: `COMPLETED`
> - **Dependensi**: `PLN-P006-003`, `PLN-P006-004`

---

## 1. Sasaran Modul

Menyempurnakan akurasi pengingat visum melalui penanda ringan **"Visum Sudah Dicap"** dan menambahkan notifikasi *event-driven* untuk alur dispensasi keterlambatan antara Pegawai dan PPK (`T9`).

---

## 2. Masalah yang Diselesaikan

- Jika pegawai sudah mengecap visum di lokasi sebelum jam 14:00 namun belum sempat menyerahkan kertas fisik ke PJ, pengingat `T4b` masih berpotensi menanyakan soal cap visum.
- Saat pegawai mengajukan pencairan terlambat (`MENUNGGU_PPK`), PPK belum mendapat pemberitahuan WA instan, dan pegawai belum mendapat kabar WA saat PPK menyetujui/menolak.

---

## 3. Spesifikasi Teknis & Berkas Terdampak

- Migrasi tambah kolom `jadwal_transloks.visum_dicap_at` (`timestamp`, nullable).
- `JadwalTranslokResource` & `PwaJadwalTranslokController`:
  - Aksi ringan tandai visum sudah dicap + endpoint `POST /api/pwa/jadwal-translok/{id}/visum-stamped` (khusus ST berjenis SPPD).
  - `T4b` dan `T5` mengecek `visum_dicap_at`: jika sudah terisi, fokus pesan beralih ke laporan perjadin dan penyerahan fisik.
- `LaporanPerjadinService` (`submitPencairan`, `decideDispensasi`):
  - Saat status berubah menjadi `MENUNGGU_PPK`, kirim WA ke PPK aktif (`Pegawai::getPpkByDate()` / role `ppk`) dengan link ke layar dispensasi.
  - Saat PPK memutuskan `DISETUJUI` atau `DITOLAK`, kirim WA ke pegawai pemilik penugasan.

---

## 4. Aturan Bisnis & *Edge Cases*

- Untuk `NON_SPPD`, endpoint `visum-stamped` menolak dengan `422` karena `NON_SPPD` tidak memiliki lembar visum.
- Notifikasi `T9` tetap menghormati pengaturan global WA dan opt-out nomor tujuan.

---

## 5. Kriteria Penerimaan (*Acceptance Criteria*)

- [x] Jadwal dengan `visum_dicap_at != null` dilewati oleh pengingat cap visum `T4b` jam 14:00.
- [x] Submit terlambat memicu WA ke PPK, dan keputusan PPK memicu WA ke Pegawai.

---

## 6. Perintah Verifikasi

```bash
php artisan test --filter=TranslokVisumAndDispensasiNotificationTest
./vendor/bin/phpstan analyse --memory-limit=2G --no-progress
```
