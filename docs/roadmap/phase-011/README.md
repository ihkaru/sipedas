# 011. Fase 011: Pemisahan `requires_visum` vs `requires_spd`, Audit Parity API, & Kelengkapan E2E/WA di `pwa-handoff`

> [!NOTE] **Metadata Fase**
> - **ID Rencana**: `PLN-P011`
> - **Status**: `IN_PROGRESS` *(menunggu merge branch `feat/translok-perjadin-matrix` ke `main`)*
> - **Prioritas Eksekusi**: `P1` — Meluruskan aturan bisnis `NON_SPPD` ber-translok tetap memakai lembar visum (tanpa SPD), memperbaiki `cetakStUrl` ST Bersama, dan melengkapi peta WA/E2E di `docs/pwa-handoff/`
> - **Prasyarat**: `PLN-P010`
> - **Dokumen Induk**: [Roadmap Pengembangan Dokter-V](../../ROADMAP.md) | [Katalog Roadmap](../README.md)

---

## 1. Latar Belakang & Tujuan

Audit menyeluruh terhadap kontrak `/api/pwa/*` vs `docs/pwa-handoff/contracts/openapi.yaml` mengonfirmasi parity 100% (34 rute / 31 path / 37 operasi `/api/pwa/*` + 2 rute SSO = 33 path). Namun, ditemukan ketidakselarasan aturan domain: `NON_SPPD` ber-translok (`has_translok = true`, seperti pemeriksaan lapangan dengan kuota translok) tetap membutuhkan **lembar visum** saat turun ke lapangan meskipun tidak menggunakan **SPD (`nomor_spd`)**. Selain itu, `TranslokDeepLinkService::cetakStUrl()` belum mengarah ke `/cetak/penugasan-bersama/{id}` untuk ST Bersama, dan peta reminder WA di `specs/05-e2e-workflow-and-qa-scenarios.md` perlu dilengkapi dengan event ST real-time serta fallback Desktop saat `PWA_ENABLED=false`.

---

## 2. Ruang Lingkup

### Termasuk (*In-Scope*)
- Pemisahan `TranslokDeepLinkService::requiresVisum($jenis, $hasTranslok)` (`true` untuk seluruh `SPPD` & `NON_SPPD` ber-translok; `false` hanya untuk `NON_SPPD` tanpa translok) dan `requiresSpd($jenis)` (`true` hanya untuk `SPPD`), serta field aditif `requires_spd` pada `PwaPenugasanResource`, `PwaAlokasiTranslokResource`, dan `PwaJadwalTranslokResource`.
- Perbaikan `TranslokDeepLinkService::cetakStUrl()` agar mendeteksi ST Bersama (`/cetak/penugasan-bersama/{id}`) dan penyesuaian teks `T3` pada `RemindTranslokFieldCheckCommand` agar `NON_SPPD` ber-translok menyebut `"Surat Tugas"` + `"lembar visum"` tanpa `"SPD"`.
- Sinkronisasi `docs/pwa-handoff/` (`contracts/openapi.yaml`, `specs/00..02,04..05`, `AGENTS.md`, `SKILL.md`, `README.md`) dan dokumen backend (`AGENTS.md`, `docs/WORKFLOW_TRANSLOK_PERJADIN.md`, `docs/PWA_API.md`).

### Tidak Termasuk (*Out-of-Scope*)
- Perubahan skema database atau migrasi baru.
- Perluasan `T3`/`T4a`/`T4b` ke `Penugasan` non-Matriks (masih khusus `JadwalTranslok`; dicatat sebagai batasan cakupan di `specs/05`).

---

## 3. Matriks Modul Kerja (`001`–`002`)

| No. | ID Modul | Berkas Spesifikasi | Ringkasan Deliverable | Prioritas | Status |
|:---:|:---|:---|:---|:---:|:---:|
| 001 | `PLN-P011-001` | [001_visum_vs_spd_and_cetak_deeplink.md](001_visum_vs_spd_and_cetak_deeplink.md) | Pemisahan `requires_visum` vs `requires_spd`, `cetakStUrl` ST Bersama, & test | `P0` | `COMPLETED` |
| 002 | `PLN-P011-002` | [002_pwa_handoff_e2e_wa_and_openapi_sync.md](002_pwa_handoff_e2e_wa_and_openapi_sync.md) | Sinkronisasi `openapi.yaml`, peta WA Event ST + `T1`–`T9` & fallback Desktop, serta `QA-06` | `P1` | `COMPLETED` |

---

## 4. Kriteria Keberhasilan & Quality Gate

- [x] Seluruh kriteria penerimaan modul `001`–`002` terpenuhi.
- [x] `php artisan test` lulus 100% pada suite Translok, Reminder, & API PWA.
- [x] `./vendor/bin/phpstan analyse --memory-limit=2G` nol error pada berkas terdampak.
- [x] `./vendor/bin/pint --test` bersih pada seluruh berkas PHP yang diubah.
- [x] Parity rute `/api/pwa/*` vs `openapi.yaml` (37 operasi, 33 path) terverifikasi `0` missing & `0` extra; `docs/pwa-handoff/` bebas rahasia & tetap *self-contained*.

---

## 5. Rujukan Terkait

- [Roadmap Pengembangan Dokter-V](../../ROADMAP.md)
- [Katalog Paket Roadmap](../README.md)
- [Spesifikasi REST API PWA](../../PWA_API.md)
