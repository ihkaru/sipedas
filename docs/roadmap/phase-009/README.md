# 009. Fase 009: Akselerasi UX ST Bersama, Pengajuan Massal & Approval Grup

> [!NOTE] **Metadata Fase**
> - **ID Rencana**: `PLN-P009`
> - **Status**: `IN_PROGRESS` *(seluruh 3 modul selesai di branch fitur `feat/translok-perjadin-matrix`, menunggu merge & rilis produksi)*
> - **Prioritas Eksekusi**: `P1` — Akselerasi pengajuan ST Bersama campuran Pegawai+Mitra, tab Surat Tugas di Kegiatan, dan approval grup atomik 1-klik
> - **Prasyarat**: `PLN-P008`
> - **Dokumen Induk**: [Roadmap Pengembangan Dokter-V](../../ROADMAP.md) | [Katalog Roadmap](../README.md)

---

## 1. Latar Belakang & Tujuan

Meskipun invarian `1 Kegiatan = 1 Jenis ST` dan ST Bersama Mitra per lokasi sudah tersedia di Fase 008, pengajuan ST Bersama campuran (`Pegawai + Mitra`) dalam jumlah besar (30–200+ orang seperti pelatihan, rapat, atau FGD) masih mengharuskan PJ berpindah ke Dashboard dan memilih peserta satu per satu di multi-select, sedangkan approver di web Filament masih menyetujui per baris atau memakai *bulk selection*.

Fase ini bertujuan untuk:
1. Menghadirkan aksi **Ajukan ST Bersama** kontekstual langsung di halaman `Edit Kegiatan` dan `Matriks Alokasi Translok` (mendukung sumber Matriks, Rangkaian/Manmit + Pegawai tambahan, **Paste dari Excel campuran**, Pilih Manual, dan seleksi massal baris Matriks).
2. Menyediakan **Setujui Grup** dan **Tolak Grup** atomik 1-klik di Filament (berbagi implementasi `SuratTugasService::approveGroup()` & `rejectGroup()` dengan `SuratTugasQuickApprovalController`), menampilkan badge `ST Bersama (N org)`, serta memperbaiki modal `Lihat` agar daftar anggota tampil lengkap sebelum disetujui.
3. Menambahkan tab **Surat Tugas** (`PenugasansRelationManager`) di `Edit Kegiatan` beserta opsi paginasi lebih besar dan QoL `level_lokasi_mitra`.

---

## 2. Ruang Lingkup

### Termasuk (*In-Scope*)
- `TranslokMatrixImportService::resolveMixedParticipantsFromPaste()` untuk resolusi campuran NIP / ID Sobat / Nama dari tempelan Excel/Sheets.
- `SuratTugasService::approveGroup()` & `rejectGroup()` dengan transaksi atomik, penguncian baris Pegawai, dan pencegahan duplikasi kode dengan `SuratTugasQuickApprovalController`.
- `app/Filament/Support/SuratTugasBersamaAction.php` (aksi tunggal + *bulk action* dari Matriks) dan `PenugasansRelationManager.php` pada `KegiatanResource`.
- Aksi `Setujui Grup` / `Tolak Grup`, deskripsi `ST Bersama (N org)`, perbaikan modal `Lihat` status `DIKIRIM`/`PERLU_REVISI`, dan paginasi `50`/`100`.

### Tidak Termasuk (*Out-of-Scope*)
- Perubahan skema database atau migrasi tabel baru.
- Melewati validasi kuota `enforce_kuota_translok` atau anti-dobel-translok Pegawai.
- Perubahan pada `SuratTugasNotificationService` maupun kontrak `/api/pwa/*`.

---

## 3. Ikhtisar Arsitektur / Alur

```mermaid
flowchart LR
    K["Edit Kegiatan / Matriks Translok"] --> A["Ajukan ST Bersama (Matriks / Manmit / Paste Excel / Manual)"]
    A --> S["SuratTugasService::create (1 grup_id)"]
    S --> Q["Setujui Grup (1-Klik Web / WA Quick Approval)"]
    Q --> P["1 Nomor ST (+ 1 SPD) & PDF Bersama"]
```

---

## 4. Matriks Modul Kerja (`001`–`003`)

| No. | ID Modul | Berkas Spesifikasi | Ringkasan Deliverable | Prioritas | Status |
|:---:|:---|:---|:---|:---:|:---:|
| 001 | `PLN-P009-001` | [001_pengajuan_st_bersama_kontekstual_dan_paste_excel.md](001_pengajuan_st_bersama_kontekstual_dan_paste_excel.md) | Aksi kontekstual `Ajukan ST Bersama`, Bulk Matriks, & Paste Excel campuran | `P0` | `COMPLETED` |
| 002 | `PLN-P009-002` | [002_approval_grup_atomik_dan_visibilitas_tim.md](002_approval_grup_atomik_dan_visibilitas_tim.md) | `approveGroup()`/`rejectGroup()` atomik, `Setujui/Tolak Grup`, badge tim, & modal `Lihat` | `P0` | `COMPLETED` |
| 003 | `PLN-P009-003` | [003_tab_surat_tugas_kegiatan_dan_qol_matriks.md](003_tab_surat_tugas_kegiatan_dan_qol_matriks.md) | `PenugasansRelationManager` di `Edit Kegiatan`, PDF langsung, paginasi `50`/`100`, & QoL lokasi | `P1` | `COMPLETED` |

---

## 5. Kriteria Keberhasilan & Quality Gate

- [x] Seluruh kriteria penerimaan pada modul `001`–`003` terpenuhi.
- [x] `php artisan test` lulus 100% termasuk `tests/Feature/Phase009StBersamaUxAndGroupApprovalTest.php`.
- [x] `./vendor/bin/phpstan analyse --memory-limit=2G` nol error baru pada berkas terdampak.
- [x] `./vendor/bin/pint --test` bersih pada seluruh berkas PHP baru.
- [x] Dokumen alur kerja ([WORKFLOW_TRANSLOK_PERJADIN.md](../../WORKFLOW_TRANSLOK_PERJADIN.md)) diperbarui.

---

## 6. Rujukan Terkait

- [Roadmap Pengembangan Dokter-V](../../ROADMAP.md)
- [Katalog Paket Roadmap](../README.md)
- [Alur Kerja End-to-End Translok & Perjadin](../../WORKFLOW_TRANSLOK_PERJADIN.md)
