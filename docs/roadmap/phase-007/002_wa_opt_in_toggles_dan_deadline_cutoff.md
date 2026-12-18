# 002. Toggle WA *Opt-In* & *Cut-Off Date* Pengingat Tenggat

> [!NOTE] **Metadata Modul**
> - **ID Modul**: `PLN-P007-002`
> - **Fase**: [Fase 007](README.md)
> - **Prioritas**: `P0`
> - **Status**: `COMPLETED`
> - **Dependensi**: `PLN-P006-001`, `PLN-P006-004`

---

## 1. Sasaran Modul
Mencegah pengingat WhatsApp baru aktif secara otomatis saat deploy perdana dengan mengubah 3 toggle pengingat perjadin/translok menjadi *opt-in* (`false` by default) serta menyediakan batas tanggal *cut-off* (`REMINDER_DEADLINE_CUTOFF_DATE`) untuk pengingat tenggat 1 bulan (`T8`).

---

## 2. Masalah yang Diselesaikan
Sebelumnya, key `whatsapp_notify_perjadin_deadline`, `whatsapp_notify_perjadin_visum`, dan `whatsapp_notify_perjadin_pj_digest` otomatis bernilai `true` ketika belum tersimpan di tabel `settings`, sehingga menyalakan `schedule:run` di produksi berisiko langsung mengirim pesan `T8` ke ST historis dari `main` (yang seluruhnya belum memiliki `diajukan_pencairan_at`).

---

## 3. Spesifikasi Teknis & Berkas Terdampak

### Berkas yang Ditambah / Diubah
- `app/Services/WhatsappNotifier.php` — menambah `DEFAULT_DISABLED_EVENTS` untuk ketiga event perjadin/translok pada `isEventEnabled()`.
- `app/Models/Setting.php` — mengubah fallback `Setting::get()` ketiga key tersebut ke `$default ?? false`.
- `app/Filament/Pages/Pengaturan.php` — mengubah nilai awal form Pengaturan untuk ketiga toggle tersebut ke `false` bila belum ada di DB.
- `config/dokter_v.php` — menambah `reminders.deadline_cutoff_date` dari `REMINDER_DEADLINE_CUTOFF_DATE`.
- `.env.example` — mendokumentasikan `REMINDER_DEADLINE_CUTOFF_DATE=`.
- `tests/Unit/TranslokUxAndReminderMitigationTest.php` — mengaktifkan `whatsapp_notify_perjadin_deadline` secara eksplisit pada skenario uji digest.
- `tests/Feature/Phase007TransitionGuardrailTest.php` — memverifikasi default *opt-in* dan pemblokiran pengiriman sampai toggle dinyalakan.

---

## 4. Aturan Bisnis & *Edge Cases*
- Event notifikasi WhatsApp lama (`whatsapp_notify_st_*`, `whatsapp_notify_pengajuan_*`, dll.) tetap mempertahankan default `true` agar alur existing di `main` tidak terganggu.
- `REMINDER_DEADLINE_CUTOFF_DATE` bersifat opsional (`YYYY-MM-DD`); jika kosong, perilaku `T8` tanpa batas tanggal tetap berjalan seperti semula.

---

## 5. Kriteria Penerimaan (*Acceptance Criteria*)
- [x] `WhatsappNotifier::isEventEnabled()` dan `Setting::get()` mengembalikan `false` untuk 3 key baru saat DB belum memiliki nilai.
- [x] `WhatsappNotifier::send()` menahan pesan untuk 3 event tersebut hingga diaktifkan di Pengaturan.
- [x] `config('dokter_v.reminders.deadline_cutoff_date')` membaca `REMINDER_DEADLINE_CUTOFF_DATE` atau `null` bila kosong.

---

## 6. Perintah Verifikasi

```bash
docker exec sikendis-app-run php artisan test tests/Feature/Phase007TransitionGuardrailTest.php tests/Unit/WhatsappNotificationOptOutTest.php tests/Unit/TranslokUxAndReminderMitigationTest.php
docker exec sikendis-app-run ./vendor/bin/phpstan analyse --memory-limit=2G --no-progress
docker exec sikendis-app-run ./vendor/bin/pint --test config/dokter_v.php app/Services/WhatsappNotifier.php app/Models/Setting.php app/Filament/Pages/Pengaturan.php
```
