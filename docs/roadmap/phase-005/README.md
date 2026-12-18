# 005. Fase 005: Matriks Translok, SSOT Laporan Perjadin, & API PWA

> [!NOTE] **Metadata Fase**
> - **ID Rencana**: `PLN-P005`
> - **Status**: `IN_PROGRESS` *(seluruh kode & 81 test lulus di branch fitur `feat/translok-perjadin-matrix`, menunggu merge & rilis produksi)*
> - **Prioritas Eksekusi**: `P0` — Aktif saat ini
> - **Prasyarat**: `PLN-P001`
> - **Dokumen Induk**: [Roadmap Pengembangan Dokter-V](../../ROADMAP.md) | [Katalog Roadmap](../README.md)

---

## 1. Latar Belakang & Tujuan

Sebelum Fase 005, pengelolaan uang translok per kegiatan tidak memiliki kontrol kuota per petugas, penjadwalan tanggal turun lapangan Pegawai tidak terikat matriks, bukti foto/GPS sempat tersimpan ganda antara jadwal dan laporan perjadin, serta belum ada REST API terisolasi untuk aplikasi PWA mobile terpisah.

Fase 005 menyatukan alur tersebut menjadi satu kerangka kerja terpadu yang aman dari duplikasi jadwal, bersih dari redundansi penyimpanan, dan siap dikonsumsi oleh PWA mobile maupun desktop Filament.

---

## 2. Ruang Lingkup

### Termasuk (*In-Scope*)
- Matriks alokasi translok per kegiatan (Pegawai & Mitra), impor Excel/Manmit, *self-service* pilih tanggal Pegawai, pengelompokan ST otomatis, dan *hard-block* anti-dobel-translok Pegawai per tanggal.
- Penghapusan kolom foto/GPS ganda di `jadwal_transloks`, pemusatan bukti & SPTJM di `laporan_perjadins`, dan sinkronisasi satu arah status pengumpulan berkas.
- Fondasi REST API `/api/pwa/*` berbasis Sanctum token ber-scope `pwa`, CORS, dan handshake SSO SAML *one-time code*.

### Tidak Termasuk (*Out-of-Scope*)
- Pemblokiran bentrok tanggal antar-kegiatan untuk **Mitra** (sengaja dikecualikan sampai mekanisme verifikasi tanggal visum Mitra ditetapkan).
- Integrasi langsung status pengumpulan/pencairan ke modul **Sipancong** (`/a/pembayaran`).
- Proyek frontend PWA terpisah (repositori terpisah di luar repositori backend Dokter-V).
- Pengingat WA multi-titik pra-berangkat/visum & rekap PJ (ditangani di [Fase 006](../phase-006/README.md)).

---

## 3. Ikhtisar Arsitektur

```mermaid
flowchart LR
    PJ["PJ Kegiatan (Filament Desktop)"] --> Matriks["Matriks Alokasi Translok"]
    Matriks --> Jadwal["JadwalTranslok (Pointer Jadwal)"]
    Pegawai["Pegawai (PWA / Filament)"] --> Jadwal
    Jadwal --> ST["Surat Tugas Otomatis & Anti-Dobel"]
    ST --> Laporan["LaporanPerjadin (SSOT Foto, GPS, SPTJM)"]
    Laporan --> Collect["Tandai Dikumpulkan & Sinkron Status"]
```

---

## 4. Matriks Modul Kerja (`001`–`003`)

| No. | ID Modul | Berkas Spesifikasi | Ringkasan Deliverable | Prioritas | Status |
|:---:|:---|:---|:---|:---:|:---:|
| 001 | `PLN-P005-001` | [001_matriks_alokasi_dan_anti_dobel_translok.md](001_matriks_alokasi_dan_anti_dobel_translok.md) | Matriks alokasi, ST otomatis, anti-dobel Pegawai, baseline reminder WA | `P0` | `COMPLETED` |
| 002 | `PLN-P005-002` | [002_ssot_laporan_perjadin_dan_sinkronisasi_status.md](002_ssot_laporan_perjadin_dan_sinkronisasi_status.md) | SSOT foto/GPS/SPTJM di `laporan_perjadins` & sinkron status kumpul | `P0` | `COMPLETED` |
| 003 | `PLN-P005-003` | [003_fondasi_rest_api_pwa_sanctum.md](003_fondasi_rest_api_pwa_sanctum.md) | Endpoint `/api/pwa/*`, CORS, SSO handshake, & isolasi token Sanctum | `P0` | `COMPLETED` |

---

## 5. Kriteria Keberhasilan & Quality Gate

- [x] Seluruh pengujian `PwaApiTest`, `LaporanPerjadinApiTest`, `PenugasanApiTest`, dan seluruh unit test `Translok*` + `PerjadinDeadlineServiceTest` lulus (81 test, 568 assertions).
- [x] PHPStan Level 5 nol error baru pada kode Fase 005.
- [x] Laravel Pint bersih pada seluruh berkas PHP baru.
- [ ] Merge branch `feat/translok-perjadin-matrix` ke `main` & jalankan migrasi produksi.

---

## 6. Rujukan Terkait

- [Panduan End-to-End Translok & Perjadin](../../WORKFLOW_TRANSLOK_PERJADIN.md)
- [Dokumentasi REST API PWA](../../PWA_API.md)
- [Fase 006: Smart WhatsApp Reminder & Akselerasi PJ](../phase-006/README.md)
