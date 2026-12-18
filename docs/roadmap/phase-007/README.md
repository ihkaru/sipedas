# 007. Fase 007: Pengaman Transisi & Default Aman Pra-PWA

> [!NOTE] **Metadata Fase**
> - **ID Rencana**: `PLN-P007`
> - **Status**: `IN_PROGRESS` *(seluruh 3 modul selesai di branch fitur `feat/translok-perjadin-matrix`, menunggu merge & rilis produksi)*
> - **Prioritas Eksekusi**: `P0` — Gerbang transisi aman sebelum merge [Fase 005](../phase-005/README.md) & [Fase 006](../phase-006/README.md) ke `main`
> - **Prasyarat**: `PLN-P005`, `PLN-P006`
> - **Dokumen Induk**: [Roadmap Pengembangan Dokter-V](../../ROADMAP.md) | [Katalog Roadmap](../README.md)

---

## 1. Latar Belakang & Tujuan

Seluruh alur kerja Fase 005 dan Fase 006 sudah dapat berjalan penuh di **Filament Desktop** tanpa menunggu aplikasi PWA mobile terpisah selesai. Namun, sebelum menggabungkan branch fitur ke `main`, diperlukan pengaman transisi agar:
1. Tautan WhatsApp produksi tidak pernah mengarah ke `http://localhost:5173` ketika PWA belum rilis, dan endpoint auth/SSO PWA tertutup aman (`503`).
2. Pengingat WhatsApp baru (`T1`–`T9`) bersifat *opt-in* dan tidak langsung menembak surat tugas historis dari `main` saat cron pertama kali dinyalakan.
3. Kartu tenggat 1 bulan pada `LaporanPerjadinPage` tidak menandai surat tugas lama yang sudah `DICAIRKAN` atau `DIKUMPULKAN` sebelum *cut-off* sebagai `TERLAMBAT`.

---

## 2. Ruang Lingkup

### Termasuk (*In-Scope*)
- Mengubah default `PWA_ENABLED=false` & `PWA_URL=''` serta menambahkan guard `503` pada endpoint login, exchange, dan SSO PWA.
- Menjadikan 3 toggle WA perjadin/translok bersifat *opt-in* (`false` by default) dan menambahkan `REMINDER_DEADLINE_CUTOFF_DATE` (`deadline_cutoff_date`).
- Menganggap ST lama berstatus `DICAIRKAN` (serta `DIKUMPULKAN` sebelum *cut-off*) sebagai `SELESAI_DIAJUKAN` pada evaluasi tenggat & tampilan kartu SPTJM.

### Tidak Termasuk (*Out-of-Scope*)
- Pelonggaran validasi form `KegiatanResource` pada edit kegiatan lama (`has_translok`, `jenis_surat_tugas_default`).
- Penambahan *feature flag* penyembunyian menu `Monitoring Translok` di sidebar Filament.

---

## 3. Strategi Rollout Bertahap (4 Tahap)

```mermaid
flowchart LR
    T0["Tahap 0: Deploy Senyap<br/>(PWA_ENABLED=false, Toggle WA=off, Cutoff=YYYY-MM-DD)"] --> T1["Tahap 1: Pilot Desktop<br/>(1-2 Kegiatan Baru has_translok=Ya)"]
    T1 --> T2["Tahap 2: Nyalakan Reminder WA<br/>(Cron aktif, nyalakan toggle bertahap)"]
    T2 --> T3["Tahap 3: Nyalakan PWA<br/>(Ubah env PWA_ENABLED=true & PWA_URL tanpa deploy ulang)"]
```

---

## 4. Matriks Modul Kerja (`001`–`003`)

| No. | ID Modul | Berkas Spesifikasi | Ringkasan Deliverable | Prioritas | Status |
|:---:|:---|:---|:---|:---:|:---:|
| 001 | `PLN-P007-001` | [001_pwa_safe_defaults_dan_auth_guard.md](001_pwa_safe_defaults_dan_auth_guard.md) | Default `PWA_ENABLED=false` & `PWA_URL=''`, guard `503` login/SSO/exchange | `P0` | `COMPLETED` |
| 002 | `PLN-P007-002` | [002_wa_opt_in_toggles_dan_deadline_cutoff.md](002_wa_opt_in_toggles_dan_deadline_cutoff.md) | Toggle WA baru default `false` (*opt-in*) & `REMINDER_DEADLINE_CUTOFF_DATE` | `P0` | `COMPLETED` |
| 003 | `PLN-P007-003` | [003_evaluasi_tenggat_st_legacy_selesai.md](003_evaluasi_tenggat_st_legacy_selesai.md) | Evaluasi & Blade kartu tenggat ST lama `DICAIRKAN`/pra-cutoff `DIKUMPULKAN` | `P1` | `COMPLETED` |

---

## 5. Kriteria Keberhasilan & Quality Gate

- [x] Seluruh unit & feature test transisi dan regresi terkait lulus.
- [x] PHPStan Level 5 nol error baru pada berkas Fase 007.
- [x] Laravel Pint bersih pada seluruh berkas PHP yang diubah/ditambah.
- [ ] Merge branch `feat/translok-perjadin-matrix` ke `main` & rilis dengan env Tahap 0.

---

## 6. Rujukan Terkait

- [Roadmap Pengembangan Dokter-V](../../ROADMAP.md)
- [Katalog Paket Roadmap](../README.md)
- [Alur Kerja End-to-End Translok & Perjadin](../../WORKFLOW_TRANSLOK_PERJADIN.md)
- [Panduan Produksi & Deployment](../../../PRODUCTION_GUIDE.md)
