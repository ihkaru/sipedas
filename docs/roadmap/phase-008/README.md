# 008. Fase 008: Invarian 1 Kegiatan = 1 Jenis ST, Hierarki Rangkaian, & ST Bersama

> [!NOTE] **Metadata Fase**
> - **ID Rencana**: `PLN-P008`
> - **Status**: `IN_PROGRESS` *(seluruh 3 modul selesai di branch fitur `feat/translok-perjadin-matrix`, menunggu merge & rilis produksi)*
> - **Prioritas Eksekusi**: `P1` — Penguatan invarian domain penugasan, pengelompokan `Rangkaian`, dan penerbitan ST Bersama Mitra
> - **Prasyarat**: `PLN-P005`, `PLN-P007`
> - **Dokumen Induk**: [Roadmap Pengembangan Dokter-V](../../ROADMAP.md) | [Katalog Roadmap](../README.md)

---

## 1. Latar Belakang & Tujuan

Hasil evaluasi alur pengajuan Surat Tugas di lapangan menunjukkan bahwa menentukan jenis surat tugas (`NON_SPPD` vs `SPPD`) pada saat pengajuan berisiko menimbulkan inkonsistensi data dalam satu `Kegiatan`, sementara PJ sering membutuhkan pemisahan sub-kegiatan (mis. Pelatihan Zoom `NON_SPPD` vs Pelatihan Hotel `PAKET_MEETING`) di bawah satu payung `Rangkaian` yang sama serta opsi penerbitan **ST Bersama** bagi Mitra yang bertugas di lokasi yang sama.

Fase ini bertujuan untuk:
1. Menegakkan invarian **1 Kegiatan = 1 Jenis Surat Tugas** pada UI pengajuan dan layanan validasi backend (dengan kompatibilitas penuh untuk kegiatan legacy `jenis_surat_tugas_default = null`).
2. Memanfaatkan tabel `kegiatan_manmits` yang sudah ada sebagai **Rangkaian** tanpa migrasi skema baru, dilengkapi pembuatan inline, tab daftar `Kegiatan`, dan aksi **Duplikat Kegiatan**.
3. Mendukung penerbitan **ST Bersama per Lokasi** pada Matriks Translok Mitra (`grup_id`), pilihan moda transportasi yang sesuai, serta sinkronisasi otomatis ST Mitra manual ke `alokasi_transloks.penugasan_mitra_id`.

---

## 2. Ruang Lingkup

### Termasuk (*In-Scope*)
- Pembalikan urutan form pengajuan (`kegiatan_id` terlebih dahulu lalu `jenis_surat_tugas` otomatis terisi & terkunci), serta validasi 2-arah pada `SuratTugasValidationService`, `TranslokQuotaService`, `SuratTugasService`, dan `Penugasan::ajukanRevisi()`.
- Penguncian perubahan `jenis_surat_tugas_default` dan `has_translok` ketika `Kegiatan` sudah memiliki `Penugasan` aktif, plus default `level_lokasi_pegawai = LEVEL_PENUGASAN_KECAMATAN` dan opsi `LEVEL_PENUGASAN_TANPA_LOKASI`.
- Pembuatan `Rangkaian` inline pada `KegiatanResource`, aksi **Duplikat**, dan `KegiatansRelationManager` pada `KegiatanManmitResource`.
- Mode `per_mitra` vs `bersama_per_lokasi` dan pemilihan transportasi pada `submitMitraSuratTugas()` & `AlokasiTranslokRelationManager`, serta auto-link `penugasan_mitra_id` pada `SuratTugasService::create()`.

### Tidak Termasuk (*Out-of-Scope*)
- Pembuatan tabel baru `rangkaians` atau perubahan skema migrasi database.
- Backfill paksa pada 852 baris kegiatan legacy dengan `jenis_surat_tugas_default = null`.
- Perubahan kontrak breaking pada endpoint `/api/pwa/*`.

---

## 3. Ikhtisar Arsitektur / Alur

```mermaid
flowchart LR
    R["Rangkaian (kegiatan_manmits)"] --> K1["Kegiatan A (1 Jenis ST)"]
    R --> K2["Kegiatan B / Duplikat (1 Jenis ST)"]
    K1 --> P["Pengajuan ST / Matriks Translok"]
    P --> G["ST Tunggal / ST Bersama (grup_id)"]
```

---

## 4. Matriks Modul Kerja (`001`–`003`)

| No. | ID Modul | Berkas Spesifikasi | Ringkasan Deliverable | Prioritas | Status |
|:---:|:---|:---|:---|:---:|:---:|
| 001 | `PLN-P008-001` | [001_invarian_satu_kegiatan_satu_jenis_st.md](001_invarian_satu_kegiatan_satu_jenis_st.md) | Invarian 1 Kegiatan = 1 Jenis ST (2-arah), kunci edit aktif, & urutan form pengajuan | `P0` | `COMPLETED` |
| 002 | `PLN-P008-002` | [002_hierarki_rangkaian_dan_duplikasi_kegiatan.md](002_hierarki_rangkaian_dan_duplikasi_kegiatan.md) | Inline `Rangkaian`, `KegiatansRelationManager`, aksi Duplikat, & default lokasi Kecamatan | `P1` | `COMPLETED` |
| 003 | `PLN-P008-003` | [003_st_bersama_dan_sinkronisasi_mitra_matriks.md](003_st_bersama_dan_sinkronisasi_mitra_matriks.md) | ST Bersama Mitra per lokasi (`grup_id`), pilihan transportasi, & auto-sync `penugasan_mitra_id` | `P1` | `COMPLETED` |

---

## 5. Kriteria Keberhasilan & Quality Gate

- [x] Seluruh kriteria penerimaan pada modul `001`–`003` terpenuhi.
- [x] `php artisan test` lulus 100% termasuk `tests/Feature/Phase008KegiatanInvariantAndStBersamaTest.php`.
- [x] `./vendor/bin/phpstan analyse --memory-limit=2G` nol error baru pada berkas terdampak.
- [x] `./vendor/bin/pint --test` bersih pada seluruh berkas PHP baru.
- [x] Dokumen alur kerja ([WORKFLOW_TRANSLOK_PERJADIN.md](../../WORKFLOW_TRANSLOK_PERJADIN.md)) dan [AGENTS.md](../../../AGENTS.md) diperbarui.

---

## 6. Rujukan Terkait

- [Roadmap Pengembangan Dokter-V](../../ROADMAP.md)
- [Katalog Paket Roadmap](../README.md)
- [Alur Kerja End-to-End Translok & Perjadin](../../WORKFLOW_TRANSLOK_PERJADIN.md)
