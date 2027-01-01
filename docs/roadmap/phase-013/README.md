# 013. Fase 013: Sipancong Lean, Relasi Hulu–Hilir, & Drop-PDF FP BOS

> [!NOTE] **Metadata Fase**
> - **ID Rencana**: `PLN-P013`
> - **Status**: `IN_PROGRESS`
> - **Prioritas Eksekusi**: `P0` — Tahap 1 *Quick Wins* (target awal Januari 2027, sebelum puncak Februari)
> - **Prasyarat**: `PLN-P011` (dan selaras dengan `Phase 012` S3 foto PWA yang dicadangkan di `docs/pwa-handoff/`)
> - **Dokumen Induk**: [Roadmap Pengembangan Dokter-V](../../ROADMAP.md) | [Katalog Roadmap](../README.md) | [Alur Pembayaran End-to-End](../../ALUR_PEMBAYARAN_END_TO_END.md)

---

## 1. Latar Belakang & Tujuan

Audit produksi `sikendis.sp_pengajuan` TA 2025 (575 baris) & TA 2026 (676 baris) menunjukkan tiga gesekan terbesar: (1) hulu (`kegiatan_manmits`, `kegiatans`, `honors`, `penugasans`) terputus dari `sp_pengajuan`, (2) banyak kolom/opsi mati ≥ 1 tahun masih membebani UI Bendahara & Sipancong, serta (3) operator masih mengetik ulang `No. FP`, `Detail FA`, `Uraian`, `Nominal`, `Daftar Nominatif`, `Kuitansi`, dan `Non-Randis` secara manual.

Fase 013 menutup ketiga gesekan tersebut dengan pendekatan **ramping (*lean*)** berbasis bukti produksi — tanpa duplikasi POK dan tanpa penyimpanan rekening/NPWP.

---

## 2. Ruang Lingkup

### Termasuk (*In-Scope*)
- Relasi FK opsional `sp_pengajuan` → `kegiatan_manmit_id` / `kegiatan_id` / `jenis_belanja_kode`.
- Pembersihan *dead fields* Sipancong berbasis audit DB 2025–2026, penyederhanaan `status_pembayaran_id` ke 3 opsi nyata (`Sudah CMS`, `Sudah LS`, `Sudah Tunai`), validasi `tanggal_pembayaran <= hari ini`, sinkronisasi Klik Cair Massal ke hulu, dan toggle `kirim_wa`.
- **Drop-PDF AI Parser (`ai.dvlpid.my.id`)** khusus **1 PDF saja: Form Permintaan (FP) BOS** (termasuk multi-FP).
- Generator **Daftar Nominatif bersih** (`Nama`, `NIP/ID Sobat`, `Bruto`, `PPh 21`, `Netto` — *tanpa rekening/NPWP*), **Kuitansi**, dan **Surat Pernyataan Non-Randis**.

### Tidak Termasuk (*Out-of-Scope* — Di Luar Fase 013)
- Penyimpanan rekening/NPWP, ekspor `CSV SPP 237`, atau `Batch CMS` (dikelola di SAKTI/CMS Bank).
- Parser bukti cair (`SPBy`/`SP2D-BANK`) maupun 6 varian PDF SAKTI (terbukti `0%` pemakaian `nomor_dokumen` sepanjang 2026).
- Tabel aturan 12 Jenis Belanja & generator `KAK Induk`/`AK`/`SK KPA`/`Perincian Biaya`/`DPR` (milik [Fase 014](../phase-014/README.md)).
- Halaman agregasi 1-halaman progres survei (milik [Fase 015](../phase-015/README.md)).
- Geotagging 4 titik & Vision AI Visum (milik [Fase 016](../phase-016/README.md)).

---

## 3. Ikhtisar Arsitektur / Alur

```mermaid
flowchart LR
    A["Hulu: Kegiatan / Honor / ST"] --> B["Drop PDF FP BOS (ai.dvlpid.my.id)"]
    B --> C["Prefill sp_pengajuan (No. FP, Detail FA, Uraian, Nominal, FK Hulu)"]
    C --> D["Generate Nominatif Bersih, Kuitansi, Non-Randis"]
    D --> E["PPSPM (1 Gerbang Substantif)"]
    E --> F["Bendahara Klik Cair Massal (CMS / LS / Tunai) -> Sync Hulu + WA"]
```

---

## 4. Matriks Modul Kerja (`001`–`003`)

| No. | ID Modul | Berkas Spesifikasi | Ringkasan Deliverable | Prioritas | Status |
|:---:|:---|:---|:---|:---:|:---:|
| 001 | `PLN-P013-001` | [001_sipancong_lean_dan_relasi_hulu_hilir.md](001_sipancong_lean_dan_relasi_hulu_hilir.md) | FK opsional hulu→Sipancong, pruning *dead fields* 2025–2026, 3 opsi status bayar, sync Cair Massal | `P0` | `PROPOSED` |
| 002 | `PLN-P013-002` | [002_drop_pdf_fp_bos_ai_parser.md](002_drop_pdf_fp_bos_ai_parser.md) | Ekstraktor 1-PDF FP BOS (termasuk multi-FP) via `ai.dvlpid.my.id` → auto-prefill Sipancong | `P0` | `PROPOSED` |
| 003 | `PLN-P013-003` | [003_generator_nominatif_kuitansi_non_randis.md](003_generator_nominatif_kuitansi_non_randis.md) | Generator Daftar Nominatif bersih (tanpa rekening/NPWP), Kuitansi, & Non-Randis | `P0` | `PROPOSED` |

---

## 5. Kriteria Keberhasilan & Quality Gate

- [ ] Seluruh kriteria penerimaan pada `001`–`003` terpenuhi tanpa memutus data historis 2025–2026.
- [ ] `php artisan test` lulus 100% (termasuk feature test migrasi/cleanup, parser FP BOS dengan mock HTTP, dan generator PDF/Excel).
- [ ] `./vendor/bin/phpstan analyse --memory-limit=2G` nol error baru.
- [ ] `./vendor/bin/pint --test` bersih pada seluruh file baru/diubah.
- [ ] Dokumen [ALUR_PEMBAYARAN_END_TO_END.md](../../ALUR_PEMBAYARAN_END_TO_END.md) & [BUSINESS_RULES.md](../../BUSINESS_RULES.md) diselaraskan.

---

## 6. Rujukan Terkait

- [Roadmap Pengembangan Dokter-V](../../ROADMAP.md)
- [Katalog Paket Roadmap](../README.md)
- [Alur Pembayaran End-to-End](../../ALUR_PEMBAYARAN_END_TO_END.md)
