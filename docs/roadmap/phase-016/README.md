# 016. Fase 016: Field Capture Berjenjang & *Soft Guardrails* AI

> [!NOTE] **Metadata Fase**
> - **ID Rencana**: `PLN-P016`
> - **Status**: `IN_PROGRESS`
> - **Prioritas Eksekusi**: `P2` — Tahap 3 (Februari 2027+, setelah [Fase 013](../phase-013/README.md) & [Fase 014](../phase-014/README.md))
> - **Prasyarat**: `PLN-P011`, `Phase 012` (`field-photos` S3 PWA), `PLN-P014-001`
> - **Dokumen Induk**: [Roadmap Pengembangan Dokter-V](../../ROADMAP.md) | [Katalog Roadmap](../README.md) | [Alur Pembayaran End-to-End](../../ALUR_PEMBAYARAN_END_TO_END.md)

---

## 1. Latar Belakang & Tujuan

Saat puncak pendataan 2027 (SPKRT & Susenas), dua risiko utama muncul di lapangan dan meja PPSPM: (1) beban administrasi lapangan yang berlebihan jika aturan *geotagging* ketat diterapkan merata pada translok lokal biasa, dan (2) penolakan berulang di meja PPSPM akibat kekurangan kecil pada foto Visum atau ketidaksinkronan antar-berkas.

Fase 016 menambahkan **pengaman adaptif dan lunak (*soft guardrails*)** di atas infrastruktur `s3-core` foto PWA (`Phase 012`) dan `ai.dvlpid.my.id`.

---

## 2. Ruang Lingkup

### Termasuk (*In-Scope*)
- Aturan **Geotagging 4 Titik (PMK 119/2023) KHUSUS `JLN` / `524111` (SPD)**; `TRANSLOK [Biasa]` (`524113`) tetap cukup **1 foto lapangan ber-GPS** (+ foto Visum).
- **AI Vision Verifier (*soft warning* saja)** untuk foto Visum (cek TTD, cap, jabatan, & nama responden) — *tidak pernah memblokir submit*.
- **AI Pre-Flight Auditor** untuk membantu cross-check 6 checklist Sipancong sebelum dikirim ke PPSPM (+ integrasi copilot pegawai baru `aina-wa` opsional).

### Tidak Termasuk (*Out-of-Scope*)
- OCR struk SPBU thermal → `Rekap BBM` (dipangkas per keputusan `K5`).
- Pemblokiran keras (*hard block*) saat foto Visum gelap/miring/kurang sinyal.
- Penyimpanan bundel PDF SPJ di `s3-core` (tetap di Google Drive).

---

## 3. Ikhtisar Arsitektur / Alur

```mermaid
flowchart LR
    A["PWA Foto Lapangan (s3-core Phase 012)"] --> B{"Jenis ST?"}
    B -- "TRANSLOK Biasa (524113)" --> C["1 Foto GPS + Foto Visum"]
    B -- "JLN / 524111 (SPD)" --> D["Geotagging 4 Titik (PMK 119/2023)"]
    C --> E["Vision AI: Soft Warning Visum (tidak memblokir)"]
    D --> E
    E --> F["Pre-Flight Auditor 6/6 sebelum Meja PPSPM"]
```

---

## 4. Matriks Modul Kerja (`001`–`002`)

| No. | ID Modul | Berkas Spesifikasi | Ringkasan Deliverable | Prioritas | Status |
|:---:|:---|:---|:---|:---:|:---:|
| 001 | `PLN-P016-001` | [001_geotagging_4_titik_khusus_jln.md](001_geotagging_4_titik_khusus_jln.md) | Geotagging 4 titik khusus `JLN`/`524111` (memakai `s3-core` Phase 012) | `P2` | `PROPOSED` |
| 002 | `PLN-P016-002` | [002_soft_warning_visum_dan_preflight_auditor.md](002_soft_warning_visum_dan_preflight_auditor.md) | Vision AI *soft warning* foto Visum & Pre-Flight Auditor 6 checklist sebelum PPSPM | `P2` | `PROPOSED` |

---

## 5. Kriteria Keberhasilan & Quality Gate

- [ ] `TRANSLOK [Biasa]` tidak pernah diminta 4-titik geotagging.
- [ ] Peringatan Vision AI Visum bersifat informatif (*soft warning*) dan tidak pernah menggagalkan *submit* laporan.
- [ ] `php artisan test`, `./vendor/bin/phpstan analyse --memory-limit=2G`, dan `./vendor/bin/pint --test` lulus bersih.

---

## 6. Rujukan Terkait

- [Roadmap Pengembangan Dokter-V](../../ROADMAP.md)
- [Katalog Paket Roadmap](../README.md)
- [Alur Pembayaran End-to-End](../../ALUR_PEMBAYARAN_END_TO_END.md)
