# 001. Skema Target Pengumpulan PJ & Toggle Pengaturan WA

> [!NOTE] **Metadata Modul**
> - **ID Modul**: `PLN-P006-001`
> - **Fase**: [Fase 006](README.md)
> - **Prioritas**: `P0`
> - **Status**: `COMPLETED`
> - **Dependensi**: `PLN-P005-001`

---

## 1. Sasaran Modul

Menyiapkan kolom basis data dan pengaturan UI untuk mendukung target percepatan pengumpulan berkas per kegiatan (`target_pengumpulan_at`), pelacakan timestamp *anti-spam* tiap titik pengingat, serta pemisahan *toggle* kategori notifikasi WhatsApp di menu **Pengaturan**.

---

## 2. Masalah yang Diselesaikan

- Saat ini tabel `kegiatans` hanya memiliki `tgl_akhir_perjadin`, belum ada tanggal target khusus dari PJ ketika suatu kegiatan ingin segera dicairkan.
- Satu *toggle* `whatsapp_notify_perjadin_deadline` tidak cukup memisahkan pengingat pra-berangkat/visum, digest batas kumpul, dan rekap PJ.

---

## 3. Spesifikasi Teknis & Berkas Terdampak

### Migrasi Baru
- Tambah kolom di `kegiatans`:
  - `target_pengumpulan_at` (`date`, nullable)
  - `last_pj_digest_at` (`timestamp`, nullable)
- Tambah kolom di `alokasi_transloks`:
  - `last_notified_at` (`timestamp`, nullable) — untuk batch `T1`
  - `last_nudged_at` (`timestamp`, nullable) — cooldown 24 jam tombol colek PJ
- Tambah kolom di `jadwal_transloks`:
  - `reminded_h1_at` (`timestamp`, nullable) — dedup `T3`
  - `reminded_h0_pagi_at` (`timestamp`, nullable) — dedup `T4a`
  - `reminded_h0_siang_at` (`timestamp`, nullable) — dedup `T4b`
  - `reminded_h1_post_at` (`timestamp`, nullable) — dedup `T5`
  - `last_nudged_at` (`timestamp`, nullable) — cooldown 24 jam tombol colek PJ

### UI & Resource
- `app/Filament/Resources/KegiatanResource.php`: tambah `DatePicker::make('target_pengumpulan_at')` pada seksi translok (opsional, tampil saat `has_translok === true`).
- `app/Filament/Pages/Pengaturan.php` & `app/Models/Setting.php`: tambah toggle:
  - `whatsapp_notify_perjadin_visum` (default `true` pada Fase 006, diubah menjadi `false` / *opt-in* di [Fase 007](../phase-007/002_wa_opt_in_toggles_dan_deadline_cutoff.md)) — untuk `T3`, `T4a`, `T4b`
  - `whatsapp_notify_perjadin_pj_digest` (default `true` pada Fase 006, diubah menjadi `false` / *opt-in* di [Fase 007](../phase-007/002_wa_opt_in_toggles_dan_deadline_cutoff.md)) — untuk `T7`
  - pertahankan `whatsapp_notify_perjadin_deadline` (default `true` pada Fase 006, diubah menjadi `false` / *opt-in* di [Fase 007](../phase-007/002_wa_opt_in_toggles_dan_deadline_cutoff.md)) — untuk `T1`, `T2`, `T5`, `T6`, `T8`
- `app/Http/Resources/Api/Pwa/PwaAlokasiTranslokResource.php` & `PwaMasterController.php`: sertakan `target_pengumpulan_at` pada objek `kegiatan`.

---

## 4. Aturan Bisnis & *Edge Cases*

- Migrasi wajib idempoten (`Schema::hasColumn()` guard) dan aman dijalankan pada DB lokal/produksi tanpa mengganggu data eksisting.
- Jika `has_translok` diubah menjadi `false` saat `EditKegiatan`, `target_pengumpulan_at` ikut di-reset menjadi `null`.

---

## 5. Kriteria Penerimaan (*Acceptance Criteria*)

- [x] Seluruh kolom baru tersedia dan ter-cast dengan benar di `Kegiatan`, `AlokasiTranslok`, dan `JadwalTranslok`.
- [x] PJ dapat mengisi `target_pengumpulan_at` di Filament dan PWA menerima nilainya di respons JSON.
- [x] Toggle baru tampil di halaman **Pengaturan** dan dihormati oleh `WhatsappNotifier::isEventEnabled()`.

---

## 6. Perintah Verifikasi

```bash
php artisan migrate --force
php artisan test --filter=PwaApiTest
./vendor/bin/phpstan analyse --memory-limit=2G --no-progress
```
