# 006. Rekap Otomatis PJ & Tombol "Ingatkan Sekarang" (`T7`)

> [!NOTE] **Metadata Modul**
> - **ID Modul**: `PLN-P006-006`
> - **Fase**: [Fase 006](README.md)
> - **Prioritas**: `P1`
> - **Status**: `COMPLETED`
> - **Dependensi**: `PLN-P006-001`, `PLN-P006-002`

---

## 1. Sasaran Modul

Membantu PJ Kegiatan memantau dan mendorong penyelesaian berkas seluruh petugas secara cepat melalui **rekap terjadwal ke WA PJ** serta **tombol manual "Ingatkan Sekarang"** ber-cooldown 24 jam.

---

## 2. Masalah yang Diselesaikan

Ketika PJ mengejar target pencairan cepat, PJ harus membuka halaman matriks dan monitoring satu per satu lalu mengetik pesan WA manual ke masing-masing pegawai yang tertinggal.

---

## 3. Spesifikasi Teknis & Berkas Terdampak

- `app/Console/Commands/RemindPjTranslokSummaryCommand.php` (`perjadin:remind-pj-summary`):
  - Berjalan Senin & Kamis `08:30`, serta otomatis pada `H-3` & `H-1` sebelum `kegiatans.target_pengumpulan_at`.
  - Mengelompokkan seluruh kegiatan aktif ber-translok per `pj_kegiatan_id` menjadi **1 pesan ringkas** berisi daftar nama pegawai yang: (a) belum isi tanggal, (b) belum buat/selesaikan laporan, dan (c) belum kumpul visum fisik (untuk jadwal yang sudah lewat).
  - Dedup memakai `kegiatans.last_pj_digest_at` dan toggle `whatsapp_notify_perjadin_pj_digest`.
- Tombol manual **"Ingatkan Sekarang"**:
  - Di `AlokasiTranslokRelationManager` (untuk pegawai dengan sisa kuota > 0) & `JadwalTranslokResource` (untuk jadwal belum dikumpulkan).
  - Endpoint PWA untuk PJ/Bendahara: `POST /api/pwa/alokasi-translok/{id}/remind` dan `POST /api/pwa/jadwal-translok/{id}/remind`.
  - Cooldown keras **24 jam** memakai `last_nudged_at` agar petugas tidak ter-spam oleh klik berulang.

---

## 4. Aturan Bisnis & *Edge Cases*

- Jika semua petugas pada kegiatan sudah lengkap & terkumpul, **tidak** mengirim rekap kosong ke PJ.
- Otorisasi colek manual: `super_admin`, `bendahara`, `operator_umum`, atau PJ kegiatan (`$user->pegawai?->nip === $kegiatan->pj_kegiatan_id`).

---

## 5. Kriteria Penerimaan (*Acceptance Criteria*)

- [x] PJ dengan beberapa kegiatan aktif menerima rekap akurat tanpa kegiatan yang sudah bersih 100%.
- [x] Klik "Ingatkan Sekarang" kedua kali dalam <24 jam ditolak dengan pesan sisa waktu cooldown.
- [x] Pegawai biasa yang mencoba memanggil endpoint remind milik orang lain menerima `403`.

---

## 6. Perintah Verifikasi

```bash
php artisan perjadin:remind-pj-summary --dry-run
php artisan test --filter=TranslokPjSummaryAndNudgeTest
```
