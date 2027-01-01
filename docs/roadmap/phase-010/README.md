# 010. Fase 010: Sinkronisasi API PWA, Alur E2E Lengkap, & Penguatan UX/UI Handoff

> [!NOTE] **Metadata Fase**
> - **ID Rencana**: `PLN-P010`
> - **Status**: `IN_PROGRESS` *(seluruh 2 modul selesai di branch fitur `feat/translok-perjadin-matrix`, menunggu merge & rilis produksi)*
> - **Prioritas Eksekusi**: `P1` — Menyelaraskan API `/api/pwa/*`, kontrak OpenAPI, dan paket handoff PWA dengan seluruh perkembangan Fase 008–009
> - **Prasyarat**: `PLN-P008`, `PLN-P009`
> - **Dokumen Induk**: [Roadmap Pengembangan Dokter-V](../../ROADMAP.md) | [Katalog Roadmap](../README.md)

---

## 1. Latar Belakang & Tujuan

Setelah implementasi invarian `1 Kegiatan = 1 Jenis ST` (Fase 008) dan pengajuan ST Bersama campuran + approval grup atomik (Fase 009), endpoint `/api/pwa/*` serta paket dokumentasi `docs/pwa-handoff/` perlu diselaraskan agar tim frontend membangun PWA (`dokterv.dvlpid.my.id`) berdasarkan kondisi sistem paling mutakhir — baik untuk penggunaan **saat di lapangan** maupun **pasca lapangan**.

---

## 2. Ruang Lingkup

### Termasuk (*In-Scope*)
- Perbaikan isolasi `GET /api/pwa/penugasan?scope=mine` (`nip = user`, dengan opt-in `include_submitted=true`), penambahan `dashboard.upcoming_penugasans`, metadata `ST Bersama` (`grup_member_count`, `is_surat_tugas_bersama`, `url_cetak_efektif`), serta penyelarasan fallback `LEVEL_PENUGASAN_KECAMATAN` dan `transportasi = null` untuk `NON_SPPD`/`TANPA_LOKASI`.
- Pembaruan `docs/pwa-handoff/contracts/openapi.yaml`, `docs/PWA_API.md`, diagram & matriks E2E 2 pintu masuk × 4 fase di `specs/05-e2e-workflow-and-qa-scenarios.md`, serta peningkatan UX/UI pada `specs/01-ux-flows-and-screens.md`, `specs/02-ui-design-system.md`, `AGENTS.md`, `SKILL.md`, dan `README.md`.

### Tidak Termasuk (*Out-of-Scope*)
- Perubahan *breaking* terhadap 34 endpoint `/api/pwa/*` yang sudah ada.
- Pembuatan layar approval ST di PWA atau perubahan migrasi DB.

---

## 3. Ikhtisar Arsitektur / Alur

```mermaid
flowchart LR
    API["/api/pwa/* (Additive Sync)"] --> OA["openapi.yaml"]
    OA --> E2E["specs/05 E2E (2 Pintu x 4 Fase)"]
    E2E --> UX["specs/01 & 02 UX/UI (Lapangan & Pasca Lapangan)"]
```

---

## 4. Matriks Modul Kerja (`001`–`002`)

| No. | ID Modul | Berkas Spesifikasi | Ringkasan Deliverable | Prioritas | Status |
|:---:|:---|:---|:---|:---:|:---:|
| 001 | `PLN-P010-001` | [001_sinkronisasi_api_pwa_dan_scope_mine.md](001_sinkronisasi_api_pwa_dan_scope_mine.md) | Isolasi `scope=mine`, `upcoming_penugasans`, metadata ST Bersama, & default lokasi/transport | `P0` | `COMPLETED` |
| 002 | `PLN-P010-002` | [002_pembaruan_kontrak_openapi_dan_handoff_e2e.md](002_pembaruan_kontrak_openapi_dan_handoff_e2e.md) | Pembaruan `openapi.yaml`, `PWA_API.md`, UX/UI handoff, & E2E 2 pintu × 4 fase (`QA-11`–`QA-12`) | `P1` | `COMPLETED` |

---

## 5. Kriteria Keberhasilan & Quality Gate

- [x] Seluruh kriteria penerimaan modul `001`–`002` terpenuhi.
- [x] `php artisan test` lulus 100% termasuk `tests/Feature/Api/Phase010PwaApiSyncTest.php`.
- [x] `./vendor/bin/phpstan analyse --memory-limit=2G` nol error baru pada berkas terdampak.
- [x] `./vendor/bin/pint --test` bersih pada berkas PHP baru.
- [x] Paket `docs/pwa-handoff/` tetap *self-contained*, valid YAML/Markdown, dan bebas rahasia/kredensial.

---

## 6. Rujukan Terkait

- [Roadmap Pengembangan Dokter-V](../../ROADMAP.md)
- [Katalog Paket Roadmap](../README.md)
- [Spesifikasi REST API PWA](../../PWA_API.md)
