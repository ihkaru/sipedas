# 002. Infrastruktur Scheduler Produksi & Layanan Deep Link WA

> [!NOTE] **Metadata Modul**
> - **ID Modul**: `PLN-P006-002`
> - **Fase**: [Fase 006](README.md)
> - **Prioritas**: `P0`
> - **Status**: `COMPLETED`
> - **Dependensi**: `PLN-P006-001`

---

## 1. Sasaran Modul

Memastikan Laravel Scheduler benar-benar berjalan otomatis di produksi (Coolify/Docker), seluruh jam kirim WA dapat dikonfigurasi tanpa mengubah kode, dan setiap pesan WA memuat tautan sekali klik (*deep link*) ke PWA maupun rute cetak PDF.

---

## 2. Masalah yang Diselesaikan

- Saat ini `Dockerfile` maupun `docker-compose` belum menjalankan proses `php artisan schedule:run` / `schedule:work`, sehingga jadwal di `routes/console.php` tidak otomatis tereksekusi kecuali ada cron eksternal.
- Pesan WA saat ini hanya menyebut nama menu ("di menu Monitoring Translok"), belum menyertakan URL langsung ke halaman cetak ST/visum atau layar PWA.

---

## 3. Spesifikasi Teknis & Berkas Terdampak

- `config/dokter_v.php` (atau seksi `reminders` di dalamnya): konfigurasi jam kirim (`07:00`, `08:00`, `08:30`, `14:00`, `15:30`), `cooldown_days` (default `3`), dan `overdue_start_days` (default `3`).
- `app/Services/SuratTugas/TranslokDeepLinkService.php`:
  - `jadwalUrl(JadwalTranslok $jadwal): string` & `alokasiUrl(AlokasiTranslok $alokasi): string` mengarah ke `config('pwa.url')` bila diisi, atau fallback ke URL panel Dokter V (`/a/...`).
  - `laporanUrl(Penugasan $penugasan): string`, `sptjmUrl(Penugasan $penugasan): string`, `cetakStUrl(Penugasan $penugasan): string`.
  - Helper `previousWorkday(Carbon $date): Carbon` dan `nextWorkday(Carbon $date): Carbon` memakai `TanggalMerah::isLibur()`.
  - Helper `requiresVisum(?string $jenisSuratTugas): bool` (`$jenisSuratTugas !== Constants::NON_SPPD`).
- `routes/console.php`: daftarkan jadwal hari kerja untuk perintah pra-berangkat/visum, digest pagi, dan rekap PJ sesuai konfigurasi.
- `PRODUCTION_GUIDE.md`: dokumentasikan setup Coolify *Scheduled Task* (`* * * * * php artisan schedule:run >> /dev/null 2>&1`) atau container sidecar scheduler dengan `LOCK` agar tidak berjalan ganda.

---

## 4. Aturan Bisnis & *Edge Cases*

- Jangan gunakan worker duplikat jika container app berjalan dengan Octane/FrankenPHP; cukup 1 cron `schedule:run` per menit atau 1 kontainer scheduler terpisah dengan `withoutOverlapping()`.
- Jika `PWA_URL` kosong, deep link otomatis fallback ke `config('app.url')`.

---

## 5. Kriteria Penerimaan (*Acceptance Criteria*)

- [x] `TranslokDeepLinkService` menghasilkan URL valid baik saat `PWA_URL` diset maupun kosong.
- [x] `previousWorkday()` mengembalikan hari Jumat (atau Kamis jika Jumat libur nasional) untuk tugas hari Senin.
- [x] Panduan deployment produksi memuat instruksi aktivasi `schedule:run`.

---

## 6. Perintah Verifikasi

```bash
php artisan schedule:list
./vendor/bin/phpstan analyse --memory-limit=2G --no-progress
```
