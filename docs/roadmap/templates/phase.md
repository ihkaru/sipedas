# {NNN}. Fase {NNN}: {Judul Fase}

> [!NOTE] **Metadata Fase**
> - **ID Rencana**: `PLN-P{NNN}`
> - **Status**: `PROPOSED` (`PROPOSED` | `ACCEPTED` | `IN_PROGRESS` | `BLOCKED` | `COMPLETED` | `DEPRECATED`)
> - **Prioritas Eksekusi**: `{P0/P1/P2/P3}` — `{Urutan atau posisi eksekusi terhadap fase lain}`
> - **Prasyarat**: `{ID fase/modul prasyarat atau "Tidak ada"}`
> - **Dokumen Induk**: [Roadmap Pengembangan Dokter-V](../../ROADMAP.md) | [Katalog Roadmap](../README.md)

---

## 1. Latar Belakang & Tujuan

{Jelaskan masalah nyata yang diselesaikan oleh fase ini dan sasaran yang ingin dicapai.}

---

## 2. Ruang Lingkup

### Termasuk (*In-Scope*)
- {Daftar kemampuan/komponen yang dibangun pada fase ini}

### Tidak Termasuk (*Out-of-Scope*)
- {Batasan eksplisit agar tidak terjadi scope creep}

---

## 3. Ikhtisar Arsitektur / Alur

```mermaid
flowchart LR
    A["Input / Pemicu"] --> B["Layanan Inti"]
    B --> C["Output / Verifikasi"]
```

---

## 4. Matriks Modul Kerja (`001`–`NNN`)

| No. | ID Modul | Berkas Spesifikasi | Ringkasan Deliverable | Prioritas | Status |
|:---:|:---|:---|:---|:---:|:---:|
| 001 | `PLN-P{NNN}-001` | `[001_contoh_modul.md](001_contoh_modul.md)` | {Ringkasan singkat} | `P0` | `PROPOSED` |

---

## 5. Kriteria Keberhasilan & Quality Gate

- [ ] Seluruh kriteria penerimaan pada setiap modul terpenuhi.
- [ ] `php artisan test` lulus 100% (termasuk test suite baru untuk fase ini).
- [ ] `./vendor/bin/phpstan analyse --memory-limit=2G` nol error baru.
- [ ] `./vendor/bin/pint --test` bersih pada file baru/diubah.
- [ ] Dokumen alur kerja/kontrak terkait (mis. `WORKFLOW_*.md`, `PWA_API.md`, `BUSINESS_RULES.md`) diperbarui.

---

## 6. Rujukan Terkait

- [Roadmap Pengembangan Dokter-V](../../ROADMAP.md)
- [Katalog Paket Roadmap](../README.md)
