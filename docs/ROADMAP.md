# Roadmap Pengembangan Dokter-V

> [!NOTE] **Visi Strategis Dokter-V**
> Menjadikan **Dokter-V** sebagai platform tata kelola penugasan, persuratan dinas, perjalanan dinas (SPPD & translok), verifikasi berkas keuangan, dan pembayaran honor mitra statistik yang **andal, adaptif, dan siap pakai untuk seluruh 514 Satuan Kerja BPS Kabupaten/Kota di Indonesia**.

---

## 1. Peta Jalan Antar-Fase

```mermaid
flowchart LR
    P001["Fase 001: Fondasi Inti (COMPLETED)"] --> P002["Fase 002: Generalisasi Multi-Satker (IN_PROGRESS)"]
    P001 --> P005["Fase 005: Matriks Translok, SSOT Laporan, & API PWA (IN_PROGRESS)"]
    P005 --> P006["Fase 006: Smart WA Reminder & Akselerasi PJ (IN_PROGRESS)"]
    P006 --> P007["Fase 007: Pengaman Transisi & Default Aman (IN_PROGRESS)"]
    P007 --> P008["Fase 008: 1 Kegiatan = 1 Jenis ST, Rangkaian, & ST Bersama (IN_PROGRESS)"]
    P008 --> P009["Fase 009: Akselerasi UX ST Bersama & Approval Grup (IN_PROGRESS)"]
    P009 --> P010["Fase 010: Sinkronisasi API PWA & Handoff E2E (IN_PROGRESS)"]
    P010 --> P011["Fase 011: Visum vs SPD & Kelengkapan E2E/WA Handoff (IN_PROGRESS)"]
    P011 --> P012["Fase 012: Foto-First S3 Inbox PWA (IN_PROGRESS)"]
    P012 --> P013["Fase 013: Pengajuan Pembayaran Lean, Hulu-Hilir & Unggah PDF FP BOS (PROPOSED)"]
    P013 --> P014["Fase 014: Aturan 12 Jenis Belanja Zero POK & Artefak Inti (PROPOSED)"]
    P014 --> P015["Fase 015: Pusat Kendali Progres Survei E2E (PROPOSED)"]
    P014 --> P016["Fase 016: Field Capture 4-Titik JLN & Soft Guardrails AI (PROPOSED)"]
    P002 --> P003["Fase 003: Interoperabilitas BPS (PROPOSED)"]
    P003 --> P004["Fase 004: Cloud Multi-Tenant & SRE (PROPOSED)"]
```

---

## 2. Indeks Master Fase

Nomor fase (`001`–`999`) bersifat **imutabel** (*tidak pernah digeser*), sedangkan urutan pengerjaan diatur melalui **Prioritas Eksekusi**. Rincian modul teknis dikelola per berkas bernomor di [Katalog Roadmap](roadmap/README.md).

| Fase | ID Rencana | Inisiatif Utama | Prioritas Eksekusi | Modul | Status | Dokumen Master |
|:---:|:---|:---|:---:|:---:|:---:|:---|
| **001** | `PLN-P001` | Fondasi Inti, Kepatuhan Regulasi & Stabilitas | Selesai | 1 Master | `COMPLETED` | [phase-001/README.md](roadmap/phase-001/README.md) |
| **002** | `PLN-P002` | Generalisasi Framework Multi-Satker (Invarian/Varian) | Bertahap (paralel) | 11 Modul | `IN_PROGRESS` | [phase-002/README.md](roadmap/phase-002/README.md) |
| **003** | `PLN-P003` | Interoperabilitas Ekosistem BPS (FASIH, SBR, Wilkerstat) | Jangka Menengah (`P2`) | 1 Master | `PROPOSED` | [phase-003/README.md](roadmap/phase-003/README.md) |
| **004** | `PLN-P004` | Enterprise Cloud Multi-Tenant & Autonomous SRE | Jangka Panjang (`P3`) | 1 Master | `PROPOSED` | [phase-004/README.md](roadmap/phase-004/README.md) |
| **005** | `PLN-P005` | Matriks Translok, SSOT Laporan Perjadin, & API PWA | Aktif (branch fitur) | 3 Modul | `IN_PROGRESS` | [phase-005/README.md](roadmap/phase-005/README.md) |
| **006** | `PLN-P006` | Smart WhatsApp Reminder & Akselerasi Pencairan PJ | Aktif (branch fitur) | 8 Modul | `IN_PROGRESS` | [phase-006/README.md](roadmap/phase-006/README.md) |
| **007** | `PLN-P007` | Pengaman Transisi & Default Aman Pra-PWA | Aktif (gerbang rilis) | 3 Modul | `IN_PROGRESS` | [phase-007/README.md](roadmap/phase-007/README.md) |
| **008** | `PLN-P008` | Invarian 1 Kegiatan = 1 Jenis ST, Rangkaian, & ST Bersama | Aktif (branch fitur) | 3 Modul | `IN_PROGRESS` | [phase-008/README.md](roadmap/phase-008/README.md) |
| **009** | `PLN-P009` | Akselerasi UX ST Bersama, Pengajuan Massal & Approval Grup | Aktif (branch fitur) | 3 Modul | `IN_PROGRESS` | [phase-009/README.md](roadmap/phase-009/README.md) |
| **010** | `PLN-P010` | Sinkronisasi API PWA, Alur E2E Lengkap, & UX/UI Handoff | Aktif (branch fitur) | 2 Modul | `IN_PROGRESS` | [phase-010/README.md](roadmap/phase-010/README.md) |
| **011** | `PLN-P011` | Pemisahan `requires_visum` vs `requires_spd` & Kelengkapan E2E/WA | Aktif (branch fitur) | 2 Modul | `IN_PROGRESS` | [phase-011/README.md](roadmap/phase-011/README.md) |
| **012** | `PLN-P012` | *(Dicadangkan)* Foto-First S3 Inbox PWA (`/api/pwa/field-photos*`) | Backend live | Handoff | `IN_PROGRESS` | [pwa-handoff/README.md](pwa-handoff/README.md) |
| **013** | `PLN-P013` | Pengajuan & Verifikasi Pembayaran Lean, Relasi Hulu–Hilir, & Unggah PDF FP BOS | Tahap 1 (`P0`, Awal Jan 2027) | 3 Modul | `IN_PROGRESS` | [phase-013/README.md](roadmap/phase-013/README.md) |
| **014** | `PLN-P014` | Aturan 12 Jenis Belanja (Zero POK) & Artefak Inti | Tahap 2 (`P1`, Akhir Jan 2027) | 3 Modul | `IN_PROGRESS` | [phase-014/README.md](roadmap/phase-014/README.md) |
| **015** | `PLN-P015` | Pusat Kendali Progres Survei End-to-End (1 Halaman/`Rangkaian`) | Setelah 013–014 (`P1`, Feb 2027) | 2 Modul | `IN_PROGRESS` | [phase-015/README.md](roadmap/phase-015/README.md) |
| **016** | `PLN-P016` | Field Capture 4-Titik `JLN` & *Soft Guardrails* AI | Tahap 3 (`P2`, Feb 2027+) | 2 Modul | `IN_PROGRESS` | [phase-016/README.md](roadmap/phase-016/README.md) |

---

## 3. Ringkasan Tiap Fase

### Fase 001 — Fondasi Inti, Kepatuhan Regulasi & Stabilitas (`COMPLETED`)
- Otomasi Surat Tugas & SPPD, validasi batas honor mitra PMK SBM 2026, alur pengujian & verifikasi tagihan pembayaran (Bendahara → PPSPM → PPK), gateway WhatsApp multi-provider, delegasi approval, dan hardening storage/log.
- Rujukan: [phase-001/README.md](roadmap/phase-001/README.md).

### Fase 002 — Generalisasi Framework Multi-Satker (`IN_PROGRESS`)
- Dekoupling parameter satker ke `config/satker.php`, tokenizer nomor surat, desentralisasi wilayah & rute, wizard CLI `satker:init`, template impor/ekspor, branding dinamis, serta mode login fleksibel (`sso_saml`, `hybrid`, `email_password`).
- Rujukan: [phase-002/README.md](roadmap/phase-002/README.md) (11 modul bernomor `001`–`011`).

### Fase 003 — Interoperabilitas Ekosistem BPS (`PROPOSED`)
- Penarikan beban kerja & bukti dari FASIH-SM, sinkronisasi direktori SBR, konektor master wilayah Wilkerstat/MFD Online, dan integrasi pelaporan SIMLHP.
- Rujukan: [phase-003/README.md](roadmap/phase-003/README.md).

### Fase 004 — Enterprise Cloud Multi-Tenant & Autonomous SRE (`PROPOSED`)
- Isolasi tenant skala provinsi/nasional, agen AI rekonsiliasi keuangan, dan telemetry/autonomous healing terpusat.
- Rujukan: [phase-004/README.md](roadmap/phase-004/README.md).

### Fase 005 — Matriks Translok, SSOT Laporan Perjadin, & API PWA (`IN_PROGRESS`)
- Matriks alokasi kuota translok per kegiatan, anti-dobel-translok Pegawai per tanggal, penghapusan foto ganda di `jadwal_transloks` ke `laporan_perjadins`, sinkronisasi status kumpul, serta fondasi REST API `/api/pwa/*` berbasis Sanctum & SSO *one-time code*.
- Rujukan: [phase-005/README.md](roadmap/phase-005/README.md) (3 modul `001`–`003`), [WORKFLOW_TRANSLOK_PERJADIN.md](WORKFLOW_TRANSLOK_PERJADIN.md), [PWA_API.md](PWA_API.md).

### Fase 006 — Smart WhatsApp Reminder & Akselerasi Pencairan PJ (`IN_PROGRESS`)
- Pengingat pra-berangkat bawa lembar visum (`H-1 15:30`), ceklist hari-H (`07:00` & `14:00` sebelum kantor tutup), *digest* pagi gabungan (`08:00`) dengan percepatan `H+1`/`H+3`, target kumpul per kegiatan oleh PJ, notifikasi batch matriks, rekap PJ & tombol "Ingatkan Sekarang" (cooldown 24 jam), serta runner scheduler produksi.
- Rujukan: [phase-006/README.md](roadmap/phase-006/README.md) (8 modul `001`–`008`).

### Fase 007 — Pengaman Transisi & Default Aman Pra-PWA (`IN_PROGRESS`)
- Default `PWA_ENABLED=false` & `PWA_URL=''` dengan guard `503` pada endpoint login/exchange/SSO PWA, toggle WA baru bersifat *opt-in* (`false`), *cut-off date* pengingat tenggat `T8` (`REMINDER_DEADLINE_CUTOFF_DATE`), dan evaluasi `SELESAI_DIAJUKAN` untuk ST lama `DICAIRKAN`/pra-*cut-off* `DIKUMPULKAN`.
- Rujukan: [phase-007/README.md](roadmap/phase-007/README.md) (3 modul `001`–`003`).

### Fase 008 — Invarian 1 Kegiatan = 1 Jenis ST, Hierarki Rangkaian, & ST Bersama (`IN_PROGRESS`)
- Penegakan invarian 1 `Kegiatan` = 1 `Jenis ST` (2-arah pada pengajuan & revisi, tetap kompatibel dengan kegiatan legacy `jenis_surat_tugas_default = null`), kunci edit saat ada ST aktif, pemanfaatan `kegiatan_manmits` sebagai `Rangkaian` (inline + tab `Kegiatan` + aksi **Duplikat**), default lokasi `Kecamatan`, serta ST Bersama Mitra per lokasi (`grup_id`) dan auto-sync `penugasan_mitra_id`.
- Rujukan: [phase-008/README.md](roadmap/phase-008/README.md) (3 modul `001`–`003`).

### Fase 009 — Akselerasi UX ST Bersama, Pengajuan Massal & Approval Grup (`IN_PROGRESS`)
- Aksi kontekstual **Ajukan ST Bersama** langsung di `Edit Kegiatan` & `Matriks Alokasi Translok` (sumber Matriks, Rangkaian/Manmit + Pegawai tambahan, **Paste Excel campuran**, Manual, dan *bulk action* baris Matriks), tab **Surat Tugas** di `Edit Kegiatan`, persetujuan/penolakan grup atomik 1-klik (`Setujui Grup` / `Tolak Grup`), serta visibilitas badge tim `ST Bersama (N org)` dan modal `Lihat`.
- Rujukan: [phase-009/README.md](roadmap/phase-009/README.md) (3 modul `001`–`003`).

### Fase 010 — Sinkronisasi API PWA, Alur E2E Lengkap, & UX/UI Handoff (`IN_PROGRESS`)
- Isolasi `GET /api/pwa/penugasan?scope=mine` (`nip = user`), penambahan `dashboard.upcoming_penugasans` untuk ST non-Matriks/ST Bersama, metadata tim (`is_surat_tugas_bersama`, `grup_member_count`, `url_cetak_efektif`), penyelarasan fallback `LEVEL_PENUGASAN_KECAMATAN` & transportasi, serta pembaruan `openapi.yaml`, UX/UI, dan diagram E2E lengkap di `docs/pwa-handoff/`.
- Rujukan: [phase-010/README.md](roadmap/phase-010/README.md) (2 modul `001`–`002`).

### Fase 011 — Pemisahan `requires_visum` vs `requires_spd` & Kelengkapan E2E/WA (`IN_PROGRESS`)
- Pemisahan `requires_visum` (bernilai `true` untuk `SPPD` & `NON_SPPD` ber-translok; `false` hanya untuk `NON_SPPD` tanpa translok) dari `requires_spd` (`true` hanya untuk `SPPD`), perbaikan `cetakStUrl()` untuk ST Bersama, audit parity 100% rute `/api/pwa/*` vs `openapi.yaml`, serta pelengkapan peta WA (Event ST real-time + `T1`–`T9` + fallback Desktop) di `docs/pwa-handoff/`.
- Rujukan: [phase-011/README.md](roadmap/phase-011/README.md) (2 modul `001`–`002`).

### Fase 013 — Pengajuan & Verifikasi Pembayaran Lean, Relasi Hulu–Hilir, & Unggah PDF FP BOS (`PROPOSED`, `P0`)
- Relasi FK opsional `sp_pengajuan` → `kegiatan_manmit_id` / `kegiatan_id` / `jenis_belanja_kode`, pruning *dead fields* berbasis audit DB 2025–2026 (`jenis_dokumen_id`, `nomor_dokumen`, `nominal_dibayarkan`/`dikembalikan`, `tanggapan_*`, `MediaLibrary`, 7→3 `status_pembayaran_id` + validasi tanggal ≤ hari ini + sync Cair Massal ke hulu), **Drop-PDF AI khusus 1 PDF (`FP BOS`)**, serta generator **Daftar Nominatif bersih**, **Kuitansi**, dan **Non-Randis**.
- Rujukan: [phase-013/README.md](roadmap/phase-013/README.md) (3 modul `001`–`003`).

### Fase 014 — Aturan 12 Jenis Belanja (Zero POK) & Artefak Inti (`PROPOSED`, `P1`)
- Tabel statis aturan 12 kasus (*Opsi B — Zero POK Table*, menggantikan `PLN-P002-008` yang ditandai `DEPRECATED`), guardrail `Blok Presensi`, ambang PBJ, banner `521811`/`53xxxx`, generator **1× KAK Induk (AI)**, **AK ringkas 1 hal.**, **SK KPA dinamis** (*khusus Honor Mitra massal*), **Perincian Biaya**, **DPR**, serta standar **1 Link Google Drive**.
- Rujukan: [phase-014/README.md](roadmap/phase-014/README.md) (3 modul `001`–`003`).

### Fase 015 — Pusat Kendali Progres Survei End-to-End (`PROPOSED`, `P1`)
- Agregasi progres lintas `kegiatan_manmits` → `honors`/`alokasi_honors` + sub-`kegiatans` → `penugasans` + `sp_pengajuan` (plus *backfill helper* bagi `kegiatans` legacy yang belum bertaut) dan **1 halaman `Progress End-to-End`** di `KegiatanManmitResource` dengan tombol aksi 1-klik.
- Rujukan: [phase-015/README.md](roadmap/phase-015/README.md) (2 modul `001`–`002`).

### Fase 016 — Field Capture Berjenjang & *Soft Guardrails* AI (`PROPOSED`, `P2`)
- **Geotagging 4 titik (PMK 119/2023) khusus `JLN`/`524111`** (`TRANSLOK [Biasa]` cukup 1 foto GPS `s3-core` `Phase 012` + Visum), **Vision Verifier *soft warning*** foto Visum (tanpa blokir keras & tanpa OCR struk SPBU), dan **Pre-Flight Auditor 6/6** sebelum PPSPM.
- Rujukan: [phase-016/README.md](roadmap/phase-016/README.md) (2 modul `001`–`002`).

---

## 4. Hierarki Dokumentasi (3 Lapis)

1. **`AGENTS.md`** *(dengan wrapper [GEMINI.md](../GEMINI.md))* — Standar arsitektur permanen, protokol kerja *Roadmap-First*, dan *Verification Gauntlet*.
2. **`docs/ROADMAP.md` & `docs/roadmap/README.md`** — Indeks eksekutif & katalog seluruh fase/modul bernomor 3 digit (`phase-NNN/MMM_<slug>.md`).
3. **`docs/WORKFLOW_TRANSLOK_PERJADIN.md`, `docs/PWA_API.md`, `docs/BUSINESS_RULES.md`, `docs/architecture/`** — Kontrak alur kerja E2E, API, aturan bisnis, dan arsitektur sistem (*single source of truth*).
