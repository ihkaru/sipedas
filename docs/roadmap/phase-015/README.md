# 015. Fase 015: Pusat Kendali Progres Survei End-to-End (1 Halaman per `Rangkaian`)

> [!NOTE] **Metadata Fase**
> - **ID Rencana**: `PLN-P015`
> - **Status**: `IN_PROGRESS`
> - **Prioritas Eksekusi**: `P1` — Setelah [Fase 013](../phase-013/README.md) & [Fase 014](../phase-014/README.md) (target Februari 2027)
> - **Prasyarat**: `PLN-P008`, `PLN-P013-001`, `PLN-P014-001`
> - **Dokumen Induk**: [Roadmap Pengembangan Dokter-V](../../ROADMAP.md) | [Katalog Roadmap](../README.md) | [Alur Pembayaran End-to-End](../../ALUR_PEMBAYARAN_END_TO_END.md)

---

## 1. Latar Belakang & Tujuan

Eksplorasi DB produksi TA 2026 menunjukkan bahwa **1 kegiatan survei** dapat memicu hingga **8 jenis kasus pembayaran sekaligus** — contoh paling lengkap:
- **`IMK 2026` (`Survei Industri Mikro dan Kecil`)**: **25 pengajuan** lintas **8 jenis kasus** (`1A` Honor Pendataan, `2` Translok, `3` Supervisi, `4` Honor INDA, `6B` Paket Data, `8A` Perlengkapan, `8B` Percetakan VIMK26, `9` Konsumsi Pelatihan) dan sudah memiliki **7 sub-`kegiatans` + 1 `honors`** di bawah `kegiatan_manmits.id = 'IMK'`.
- **`SUSENAS 2026`**: **17 pengajuan** lintas **8 jenis kasus** (termasuk `1B` Honor Pengolahan & multi-FP `1021, 1022`).
- **`UBINAN 2026`**: **53 pengajuan** lintas **7 jenis kasus** (termasuk `6A` Penggantian Biaya Responden).

Namun saat ini baru **39 dari 303 `kegiatans` TA 2026 (`12,9%`)** yang terhubung ke `kegiatan_manmit_id` (di `SUSENAS`: 30/31 masih `NULL`; di `UBINAN`: 9/9 `NULL`), dan `sp_pengajuan` sama sekali belum punya FK ke induk survei. Fase 015 memanfaatkan **`KegiatanManmitResource` yang sudah ada** menjadi **1 halaman Pusat Kendali End-to-End** agar user cukup memilih 1 survei, melihat seluruh progres kegiatan turunannya, dan mengeklik langsung langkah berikutnya tanpa bingung berpindah menu.

---

## 2. Ruang Lingkup

### Termasuk (*In-Scope*)
- *Service* agregasi progres lintas `kegiatan_manmits` → `honors`/`alokasi_honors` + sub-`kegiatans` → `penugasans`/`laporan_perjadins` + `sp_pengajuan`.
- *Helper* penautan / *backfill* aman `kegiatan_manmit_id` bagi `kegiatans` & `sp_pengajuan` legacy yang masih `NULL`.
- **1 halaman `Progress End-to-End` pada `KegiatanManmitResource`** berisi stepper hulu→hilir, kartu progres per sub-kegiatan & jenis kasus belanja, serta tombol aksi 1-klik (*deep-link* / modal kontekstual) ke langkah berikutnya.

### Tidak Termasuk (*Out-of-Scope*)
- Mengganti atau menduplikasi halaman CRUD `KegiatanResource`, `HonorResource`, atau `PengajuanResource` (halaman ini murni **orkestrator & navigasi 1-klik**).
- Pembuatan ulang parser PDF, tabel aturan 12 kasus, atau generator dokumen (semuanya memakai ulang layanan [Fase 013](../phase-013/README.md) & [Fase 014](../phase-014/README.md)).

---

## 3. Ikhtisar Arsitektur / Alur

```mermaid
flowchart LR
    M["Pilih 1 Survei / Rangkaian (KegiatanManmit, mis. IMK 2026)"] --> H["Honors & Alokasi (SPK, BAST, Nominatif)"]
    M --> K["Sub-Kegiatans (ST, Matriks Translok, LPD)"]
    M --> P["Sipancong (sp_pengajuan lintas 8+ jenis kasus)"]
    H --> UI["1 Halaman Progress End-to-End (Stepper + Tombol 1-Klik)"]
    K --> UI
    P --> UI
```

---

## 4. Matriks Modul Kerja (`001`–`002`)

| No. | ID Modul | Berkas Spesifikasi | Ringkasan Deliverable | Prioritas | Status |
|:---:|:---|:---|:---|:---:|:---:|
| 001 | `PLN-P015-001` | [001_agregasi_rangkaian_dan_backfill_legacy.md](001_agregasi_rangkaian_dan_backfill_legacy.md) | *Roll-up service* progres survei + CLI/UI *backfill* link `kegiatan_manmit_id` legacy | `P1` | `PROPOSED` |
| 002 | `PLN-P015-002` | [002_halaman_progress_end_to_end_survei.md](002_halaman_progress_end_to_end_survei.md) | Halaman Filament `Progress End-to-End` di `KegiatanManmitResource` dengan aksi 1-klik | `P1` | `PROPOSED` |

---

## 5. Kriteria Keberhasilan & Quality Gate

- [ ] Memilih `IMK 2026` menampilkan seluruh sub-kegiatan, alokasi honor, dan pengajuan terkait dalam 1 layar dengan metrik progres akurat (query bebas *N+1*).
- [ ] Setiap item yang belum selesai memiliki tombol navigasi/aksi 1-klik langsung ke layar lanjutan yang tepat.
- [ ] `php artisan test`, `./vendor/bin/phpstan analyse --memory-limit=2G`, dan `./vendor/bin/pint --test` lulus bersih.

---

## 6. Rujukan Terkait

- [Roadmap Pengembangan Dokter-V](../../ROADMAP.md)
- [Katalog Paket Roadmap](../README.md)
- [Fase 008: Hierarki Rangkaian (`kegiatan_manmits`)](../phase-008/002_hierarki_rangkaian_dan_duplikasi_kegiatan.md)
