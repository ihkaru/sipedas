# Katalog Rencana Pelaksanaan & Standar Roadmap Dokter-V

> [!NOTE] **Panduan Standar Pengembangan Berkelanjutan (*Roadmap-First*)**
> Direktori ini menyimpan seluruh paket fase (`phase-NNN/`) dan spesifikasi modul bernomor (`MMM_<slug>.md`) untuk evolusi platform **Dokter-V**. Untuk gambaran strategis tingkat tinggi, lihat [Roadmap Pengembangan Dokter-V](../ROADMAP.md).

---

## 1. Standar Struktur & Penomoran 3 Digit (`001`–`999`)

Agar repositori tetap rapi saat menampung ratusan fase dan modul tanpa polusi direktori akar, seluruh rencana kerja mengikuti struktur 3 digit rata-nol (*zero-padded 3 digits*) agar pengurutan abjad di terminal, IDE, dan GitHub selalu konsisten:

```text
docs/
├── ROADMAP.md                          # Indeks eksekutif & peta jalan antar-fase
├── WORKFLOW_TRANSLOK_PERJADIN.md       # Panduan end-to-end operasional Translok & Perjadin
├── PWA_API.md                          # Kontrak REST API untuk PWA mobile
└── roadmap/
    ├── README.md                       # [File Ini] Katalog fase, standar penamaan & lifecycle
    ├── templates/
    │   ├── phase.md                    # Template master phase-NNN/README.md
    │   └── module.md                   # Template modul MMM_<slug>.md
    ├── phase-001/                      # PLN-P001
    │   └── README.md
    ├── phase-002/                      # PLN-P002
    │   ├── README.md
    │   ├── 001_ssot_konfigurasi_satker.md
    │   └── ...
    ├── phase-003/                      # PLN-P003
    ├── phase-004/                      # PLN-P004
    ├── phase-005/                      # PLN-P005 (Translok, SSOT Laporan, API PWA)
    ├── phase-006/                      # PLN-P006 (Smart WA Reminder & Akselerasi PJ)
    ├── phase-007/                      # PLN-P007 (Pengaman Transisi & Default Aman)
    ├── phase-008/                      # PLN-P008 (1 Kegiatan = 1 Jenis ST, Rangkaian, & ST Bersama)
    ├── phase-009/                      # PLN-P009 (Akselerasi UX ST Bersama & Approval Grup)
    ├── phase-010/                      # PLN-P010 (Sinkronisasi API PWA & Handoff E2E)
    ├── phase-011/                      # PLN-P011 (Visum vs SPD & Kelengkapan E2E/WA Handoff)
    ├── [phase-012 dicadangkan]         # Foto-First S3 Inbox (docs/pwa-handoff/)
    ├── phase-013/                      # PLN-P013 (Pengajuan & Verifikasi Pembayaran Lean, Hulu-Hilir, FP BOS)
    ├── phase-014/                      # PLN-P014 (Aturan 12 Jenis Belanja Zero POK & Artefak Inti)
    ├── phase-015/                      # PLN-P015 (Pusat Kendali Progres Survei End-to-End)
    └── phase-016/                      # PLN-P016 (Field Capture 4-Titik JLN & Soft Guardrails AI)
```

### Aturan Penomoran & Hierarki
1. **Nomor Fase Imutabel (`phase-NNN`)**: Gunakan 3 digit (`phase-001` s.d. `phase-999`). Nomor fase yang sudah terbit **tidak pernah diubah atau digeser** meskipun urutan eksekusinya berubah; urutan pengerjaan diatur lewat kolom **Prioritas Eksekusi**.
2. **Entry Point Fase (`README.md`)**: Setiap folder `phase-NNN/` wajib memiliki `README.md` dengan ID `PLN-P{NNN}`.
3. **Modul Kerja Bernomor (`MMM_<slug>.md`)**: Setiap modul rinci memakai 3 digit (`001_<slug>.md` s.d. `999_<slug>.md`) dengan ID `PLN-P{NNN}-{MMM}` dan hanya menyimpan detail teknisnya di berkas modul tersebut (*single source of truth*, tanpa duplikasi ke `ROADMAP.md` atau `AGENTS.md`).
4. **Portabilitas Mutlak**: Seluruh berkas di `docs/` hanya boleh memakai tautan relatif repositori (mis. `../../WORKFLOW_TRANSLOK_PERJADIN.md`) dan dilarang mencantumkan path mesin lokal (`file:///...`) atau kredensial.

---

## 2. Siklus Hidup Status & Prioritas

| Status | Makna Operasional |
|:---|:---|
| `PROPOSED` | Spesifikasi disusun dan menunggu review/persetujuan sebelum dikerjakan. |
| `ACCEPTED` | Spesifikasi disetujui dan siap masuk pengerjaan. |
| `IN_PROGRESS` | Sedang diimplementasikan atau sudah selesai di branch fitur namun belum di-merge/deploy. |
| `BLOCKED` | Tertunda karena dependensi teknis, keputusan kebijakan, atau layanan eksternal. |
| `COMPLETED` | Seluruh kriteria penerimaan tercapai, lolos *Verification Gauntlet*, dan siap/sudah rilis. |
| `DEPRECATED` | Digantikan oleh fase/modul yang lebih baru. |

| Prioritas | Makna |
|:---:|:---|
| `P0` | Kritis / jalur utama saat ini. |
| `P1` | Tinggi — dampak operasional langsung setelah `P0`. |
| `P2` | Menengah — peningkatan UX/otomasi lanjutan. |
| `P3` | Opsional / visi jangka panjang. |

---

## 3. Matriks Katalog Fase Implementasi

| Fase | ID Rencana | Nama Paket / Inisiatif | Dokumen Induk | Modul | Prioritas Eksekusi | Status |
|:---:|:---|:---|:---|:---:|:---:|:---:|
| **001** | `PLN-P001` | Fondasi Inti, Kepatuhan Regulasi & Stabilitas | [phase-001/README.md](phase-001/README.md) | 1 Master | Selesai | `COMPLETED` |
| **002** | `PLN-P002` | Generalisasi Framework Multi-Satker | [phase-002/README.md](phase-002/README.md) | 11 Modul | Bertahap (paralel) | `IN_PROGRESS` |
| **003** | `PLN-P003` | Interoperabilitas Ekosistem BPS (FASIH, SBR, Wilkerstat) | [phase-003/README.md](phase-003/README.md) | 1 Master | Jangka Menengah (`P2`) | `PROPOSED` |
| **004** | `PLN-P004` | Enterprise Cloud Multi-Tenant & Autonomous SRE | [phase-004/README.md](phase-004/README.md) | 1 Master | Jangka Panjang (`P3`) | `PROPOSED` |
| **005** | `PLN-P005` | Matriks Translok, SSOT Laporan Perjadin, & API PWA | [phase-005/README.md](phase-005/README.md) | 3 Modul | Aktif (branch fitur) | `IN_PROGRESS` |
| **006** | `PLN-P006` | Smart WhatsApp Reminder & Akselerasi Pencairan PJ | [phase-006/README.md](phase-006/README.md) | 8 Modul | Aktif (branch fitur) | `IN_PROGRESS` |
| **007** | `PLN-P007` | Pengaman Transisi & Default Aman Pra-PWA | [phase-007/README.md](phase-007/README.md) | 3 Modul | Aktif (gerbang rilis) | `IN_PROGRESS` |
| **008** | `PLN-P008` | Invarian 1 Kegiatan = 1 Jenis ST, Rangkaian, & ST Bersama | [phase-008/README.md](phase-008/README.md) | 3 Modul | Aktif (branch fitur) | `IN_PROGRESS` |
| **009** | `PLN-P009` | Akselerasi UX ST Bersama, Pengajuan Massal & Approval Grup | [phase-009/README.md](phase-009/README.md) | 3 Modul | Aktif (branch fitur) | `IN_PROGRESS` |
| **010** | `PLN-P010` | Sinkronisasi API PWA, Alur E2E Lengkap, & UX/UI Handoff | [phase-010/README.md](phase-010/README.md) | 2 Modul | Aktif (branch fitur) | `IN_PROGRESS` |
| **011** | `PLN-P011` | Pemisahan `requires_visum` vs `requires_spd` & Kelengkapan E2E/WA | [phase-011/README.md](phase-011/README.md) | 2 Modul | Aktif (branch fitur) | `IN_PROGRESS` |
| **012** | `PLN-P012` | *(Dicadangkan)* Foto-First S3 Inbox (`/api/pwa/field-photos*`) | [pwa-handoff/README.md](../pwa-handoff/README.md) | Backend live | Selesai (backend) | `IN_PROGRESS` |
| **013** | `PLN-P013` | Pengajuan & Verifikasi Pembayaran Lean, Relasi Hulu–Hilir, & Unggah PDF FP BOS | [phase-013/README.md](phase-013/README.md) | 3 Modul | Tahap 1 (`P0`, Awal Jan 2027) | `IN_PROGRESS` |
| **014** | `PLN-P014` | Aturan 12 Jenis Belanja (Zero POK) & Artefak Inti | [phase-014/README.md](phase-014/README.md) | 3 Modul | Tahap 2 (`P1`, Akhir Jan 2027) | `IN_PROGRESS` |
| **015** | `PLN-P015` | Pusat Kendali Progres Survei End-to-End (1 Halaman/`Rangkaian`) | [phase-015/README.md](phase-015/README.md) | 2 Modul | Setelah 013–014 (`P1`, Feb 2027) | `IN_PROGRESS` |
| **016** | `PLN-P016` | Field Capture 4-Titik `JLN` & *Soft Guardrails* AI | [phase-016/README.md](phase-016/README.md) | 2 Modul | Tahap 3 (`P2`, Feb 2027+) | `IN_PROGRESS` |

---

## 4. Cara Menambahkan Fase atau Modul Baru

1. **Buat folder fase berikutnya**: `docs/roadmap/phase-NNN/` menggunakan nomor urut 3 digit berikutnya (`007`, `008`, dst.).
2. **Salin template fase**: gunakan [templates/phase.md](templates/phase.md) menjadi `phase-NNN/README.md` (`PLN-P{NNN}`).
3. **Pecah menjadi modul bernomor**: gunakan [templates/module.md](templates/module.md) menjadi `001_<slug>.md`, `002_<slug>.md`, dst. (`PLN-P{NNN}-{MMM}`).
4. **Daftarkan di katalog & indeks eksekutif**: tambahkan baris baru pada tabel di [README.md](README.md) ini dan ringkasan singkatnya di [ROADMAP.md](../ROADMAP.md).
5. **Sinkronkan kontrak & SOP**: jika implementasi mengubah alur operasional atau API, perbarui dokumen rujukan seperti [WORKFLOW_TRANSLOK_PERJADIN.md](../WORKFLOW_TRANSLOK_PERJADIN.md) atau [PWA_API.md](../PWA_API.md).
