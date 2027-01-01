# 014. Fase 014: Aturan 12 Jenis Belanja (Zero POK) & Artefak Inti

> [!NOTE] **Metadata Fase**
> - **ID Rencana**: `PLN-P014`
> - **Status**: `IN_PROGRESS`
> - **Prioritas Eksekusi**: `P1` — Tahap 2 (target akhir Januari 2027, setelah [Fase 013](../phase-013/README.md))
> - **Prasyarat**: `PLN-P013`
> - **Dokumen Induk**: [Roadmap Pengembangan Dokter-V](../../ROADMAP.md) | [Katalog Roadmap](../README.md) | [Alur Pembayaran End-to-End](../../ALUR_PEMBAYARAN_END_TO_END.md)

---

## 1. Latar Belakang & Tujuan

Pegawai baru TA 2027 tidak lagi bisa bergantung pada memori senior (*tribal knowledge*) untuk membedakan `TRANSLOK [Biasa]` vs `JLN`, kapan `Blok Presensi` dilarang/wajib, aturan PBJ `≤10jt`/`≤50jt`/`>50jt`, maupun kewajiban pendetailan Modul Persediaan (`521811`) dan Aset Tetap (`53xxxx`) di SAKTI.

Fase 014 menanamkan pengetahuan tersebut sebagai **tabel aturan statis ~12–15 baris (*Opsi B — Zero POK Table*)**, melengkapi 5 generator dokumen inti, dan menstandarkan **1 arsip tunggal Google Drive**. Fase ini **menggantikan** konsep tabel pagu/saldo `MakAnggaran` pada `PLN-P002-008` (ditandai `DEPRECATED`).

---

## 2. Ruang Lingkup

### Termasuk (*In-Scope*)
- Tabel statis **Aturan 12 Jenis Belanja** (tanpa tabel POK/saldo/pagu) beserta banner *guardrail* `Blok Presensi`, PBJ, `521811` Persediaan, & `53xxxx` BMN.
- Generator **1× KAK Induk per `Kegiatan`/`Rangkaian`** (AI-drafted, *reusable*), **Analisis Kebutuhan ringkas 1 hal.**, **SK KPA + Lampiran 1** (*khusus Honor Mitra massal dinamis*), **Perincian Biaya**, dan **DPR**.
- Standardisasi **1 Link Google Drive** + checklist **slot upload PDF** untuk dokumen volume rendah/eksternal (`Surat Pesanan` INAPROC, `Laporan INDA`, `Notulensi Rapat`, `Rekap BBM`, `SPBy`, `SP2D-BANK`, `Transfer-Receipts`).

### Tidak Termasuk (*Out-of-Scope*)
- Sinkronisasi tabel/saldo POK (`pagu_sisa`, `pagu_booked`, revisi POK) ke Dokter-V.
- Generator `Surat Pesanan`, `Laporan INDA`, `Notulensi Rapat`, maupun `Rekap BBM` otomatis.
- Modul/integrasi khusus `BMN (53xxxx)`, `Gaji/Lembur (51xxxx)`, dan `Outsourcing (522191)`.
- Duplikasi arsip SPJ ke `s3-core` (khusus foto lapangan PWA Phase 012).

---

## 3. Ikhtisar Arsitektur / Alur

```mermaid
flowchart LR
    A["Pilih 1 dari 12 Jenis Belanja (Zero POK)"] --> B["Guardrail: Tipe Form BOS, Blok Presensi, Checklist SPJ, Banner 521811/53xxxx"]
    B --> C["Generate 1x KAK Induk + AK 1 hal. + SK KPA (Honor Dinamis) + Perincian/DPR"]
    C --> D["Checklist Slot Upload PDF Eksternal di 1 Link Google Drive"]
```

---

## 4. Matriks Modul Kerja (`001`–`003`)

| No. | ID Modul | Berkas Spesifikasi | Ringkasan Deliverable | Prioritas | Status |
|:---:|:---|:---|:---|:---:|:---:|
| 001 | `PLN-P014-001` | [001_aturan_12_jenis_belanja_zero_pok.md](001_aturan_12_jenis_belanja_zero_pok.md) | Tabel statis 12 Jenis Belanja, guardrail `Blok Presensi`, PBJ, & banner `521811`/`53xxxx` | `P1` | `PROPOSED` |
| 002 | `PLN-P014-002` | [002_generator_kak_induk_ak_sk_perincian_dpr.md](002_generator_kak_induk_ak_sk_perincian_dpr.md) | 1× KAK Induk (AI), AK ringkas 1 hal., SK KPA Honor dinamis, Perincian Biaya, & DPR | `P1` | `PROPOSED` |
| 003 | `PLN-P014-003` | [003_standar_arsip_gdrive_dan_slot_upload.md](003_standar_arsip_gdrive_dan_slot_upload.md) | Standar 1 Link Google Drive + checklist slot upload PDF eksternal/volume rendah | `P1` | `PROPOSED` |

---

## 5. Kriteria Keberhasilan & Quality Gate

- [ ] Seluruh 12 kasus pembayaran memiliki baris aturan & checklist deterministik di database (seeded idempoten).
- [ ] Tidak ada tabel POK/saldo anggaran yang diduplikasi di Dokter-V.
- [ ] `php artisan test`, `./vendor/bin/phpstan analyse --memory-limit=2G`, dan `./vendor/bin/pint --test` lulus bersih.

---

## 6. Rujukan Terkait

- [Roadmap Pengembangan Dokter-V](../../ROADMAP.md)
- [Katalog Paket Roadmap](../README.md)
- [Alur Pembayaran End-to-End](../../ALUR_PEMBAYARAN_END_TO_END.md)
