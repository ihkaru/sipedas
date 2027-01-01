# 001. Pemisahan `requires_visum` vs `requires_spd` & Perbaikan `cetakStUrl` ST Bersama

> [!NOTE] **Metadata Modul**
> - **ID Modul**: `PLN-P011-001`
> - **Fase**: [Fase 011](README.md)
> - **Prioritas**: `P0`
> - **Status**: `COMPLETED`
> - **Dependensi**: `PLN-P010-001`

---

## 1. Sasaran Modul

Memastikan `NON_SPPD` yang memiliki translok (`has_translok = true`) tetap diperlakukan sebagai tugas lapangan ber-visum (`requires_visum = true`) sementara `requires_spd = false`, serta memastikan `TranslokDeepLinkService::cetakStUrl()` menghasilkan URL `/cetak/penugasan-bersama/{id}` untuk ST Bersama.

---

## 2. Spesifikasi Teknis & Berkas Terdampak

- `app/Services/SuratTugas/TranslokDeepLinkService.php`:
  - `requiresVisum(?string $jenisSuratTugas, ?bool $hasTranslok = null): bool`
  - `requiresSpd(?string $jenisSuratTugas): bool`
  - `cetakStUrl(Penugasan $penugasan): string` (mendeteksi ST Bersama dari `satu_grup_pengajuan_count`, `isSuratTugasBersama() === true`, atau `satuGrupPengajuan()->count() > 1`)
- `app/Http/Controllers/Api/Pwa/PwaPenugasanController.php` — perbaikan `show()` meneruskan `$q->getQuery()` ke `JadwalTranslok::applyActiveFilter()` karena `Model::load()` mengirim relasi `HasMany`.
- `app/Http/Resources/Api/Pwa/PwaPenugasanResource.php`, `PwaAlokasiTranslokResource.php`, `PwaJadwalTranslokResource.php` — teruskan `$hasTranslok` ke `requiresVisum()` dan tambahkan field aditif `requires_spd`.
- `app/Filament/Resources/JadwalTranslokResource.php`, `app/Services/SuratTugas/TranslokScheduleService.php`, `app/Services/TranslokReminderService.php`, `app/Console/Commands/RemindTranslokFieldCheckCommand.php` — teruskan `$hasTranslok` dan pisahkan label `"Surat Tugas"` vs `"Surat Tugas / SPD"` pada `T3`.
- `tests/Unit/Phase006SmartReminderTest.php`, `tests/Feature/Api/PwaApiTest.php`, `tests/Feature/Api/Phase010PwaApiSyncTest.php`.

---

## 3. Kriteria Penerimaan (*Acceptance Criteria*)

- [x] `SPPD` mengembalikan `requires_visum = true`, `requires_spd = true`.
- [x] `NON_SPPD` ber-translok (`has_translok = true`) mengembalikan `requires_visum = true`, `requires_spd = false`, `markVisumStamped` sukses (`200`), dan `T3` menyebut `"Surat Tugas"` + `"lembar visum"` tanpa `"SPD"`.
- [x] `NON_SPPD` tanpa translok (`has_translok = false`) mengembalikan `requires_visum = false`, `requires_spd = false`, `markVisumStamped` ditolak (`422`), dan `T3` tidak menyebut `"visum"` maupun `"SPD"`.
- [x] `TranslokDeepLinkService::cetakStUrl()` mengembalikan `/cetak/penugasan-bersama/{id}` untuk ST Bersama dan `/cetak/penugasan/{id}` untuk ST tunggal.
