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

---

## 3. Ringkasan Tiap Fase

### Fase 001 — Fondasi Inti, Kepatuhan Regulasi & Stabilitas (`COMPLETED`)
- Otomasi Surat Tugas & SPPD, validasi batas honor mitra PMK SBM 2026, pipeline verifikasi Sipancong (Bendahara → PPSPM → PPK), gateway WhatsApp multi-provider, delegasi approval, dan hardening storage/log.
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

---

## 4. Hierarki Dokumentasi (3 Lapis)

1. **`AGENTS.md`** *(dengan wrapper [GEMINI.md](../GEMINI.md))* — Standar arsitektur permanen, protokol kerja *Roadmap-First*, dan *Verification Gauntlet*.
2. **`docs/ROADMAP.md` & `docs/roadmap/README.md`** — Indeks eksekutif & katalog seluruh fase/modul bernomor 3 digit (`phase-NNN/MMM_<slug>.md`).
3. **`docs/WORKFLOW_TRANSLOK_PERJADIN.md`, `docs/PWA_API.md`, `docs/BUSINESS_RULES.md`, `docs/architecture/`** — Kontrak alur kerja E2E, API, aturan bisnis, dan arsitektur sistem (*single source of truth*).
