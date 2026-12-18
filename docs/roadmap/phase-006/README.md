# 006. Fase 006: Smart WhatsApp Reminder & Akselerasi Pencairan PJ

> [!NOTE] **Metadata Fase**
> - **ID Rencana**: `PLN-P006`
> - **Status**: `IN_PROGRESS` *(seluruh 8 modul selesai & lolos QA di branch fitur `feat/translok-perjadin-matrix`, menunggu merge & rilis produksi)*
> - **Prioritas Eksekusi**: `P0` — Prioritas berikutnya setelah [Fase 005](../phase-005/README.md)
> - **Prasyarat**: `PLN-P005`
> - **Dokumen Induk**: [Roadmap Pengembangan Dokter-V](../../ROADMAP.md) | [Katalog Roadmap](../README.md)

---

## 1. Latar Belakang & Masalah Lapangan

Pengingat WhatsApp awal di Fase 005 hanya berjalan sekali sehari pukul 08:00 untuk kuota belum lengkap, berkas belum kumpul **H+7**, dan tenggat 1 bulan SPTJM. Di lapangan, akar keterlambatan laporan dan pencairan ternyata terjadi jauh lebih awal:
1. **Lembar ST/SPD visum tertinggal** di kantor/rumah saat pegawai berangkat turun lapangan.
2. **Lupa meminta cap dan TTD visum** ketika masih berada di kantor desa/kecamatan atau lokasi responden.
3. **Petugas tidak memberi tahu tanggal turun dan lokasi** kepada sistem/PJ secara tepat waktu.
4. **H+7 terlalu lama**: seminggu setelah kembali, detail lapangan sudah lupa dan berkas menumpuk sehingga PJ kesulitan mempercepat pencairan.
5. **PJ belum punya rekap otomatis dan tombol colek manual** untuk memantau siapa yang belum isi tanggal, belum buat laporan, atau belum menyerahkan visum fisik.

---

## 2. Peta Alur Pengingat (`T1`–`T9`)

```mermaid
flowchart LR
    T1["T1: Notif Matriks Awal (Batch PJ)"] --> T2["T2: Digest 08:00 Belum Isi Tanggal"]
    T2 --> T3["T3: H-1 15:30 Bawa Visum (SPPD)"]
    T3 --> T4a["T4a: H-0 07:00 Ceklist Berangkat"]
    T4a --> T4b["T4b: H-0 14:00 Cap Visum & Foto GPS"]
    T4b --> T5["T5: H+1 08:00 Lengkapi Laporan & Serahkan Visum"]
    T5 --> T6["T6: H+3+ / Target PJ Belum Kumpul"]
    T6 --> T8["T8: H-7/H-3/H-1 Batas 1 Bulan SPTJM"]
    T6 --> T7["T7: Rekap PJ & Tombol Ingatkan Sekarang"]
    T8 --> T9["T9: Event Dispensasi PPK"]
```

| Titik | Pemicu & Jam Default (WIB, *configurable*) | Penerima | Masalah yang Dicegah | Aturan SPPD vs `NON_SPPD` | Modul |
|:---:|:---|:---|:---|:---|:---:|
| **T1** | Manual batch PJ saat matriks siap | Pegawai baru dialokasikan | Pegawai tidak sadar punya jatah translok | Berlaku semua | [005](005_notifikasi_matriks_awal_batch_pj.md) |
| **T2** | *Digest* pagi `08:00` hari kerja | Pegawai | Lupa isi tanggal turun & lokasi | Berlaku semua | [004](004_digest_pagi_pegawai_dan_akselerasi_h1_h3.md) |
| **T3** | H-1 `15:30` *(hari kerja terakhir sebelum turun)* | Pegawai | Lembar ST/SPD visum ketinggalan | Khusus SPPD sebut visum; `NON_SPPD` tanpa visum | [003](003_pengingat_pra_berangkat_dan_visum_h1_h0.md) |
| **T4a** | H-0 `07:00` *(pagi hari keberangkatan)* | Pegawai | Ceklist akhir sebelum jalan | Khusus SPPD sebut visum | [003](003_pengingat_pra_berangkat_dan_visum_h1_h0.md) |
| **T4b** | H-0 `14:00` *(sebelum kantor desa/camat tutup)* | Pegawai | Lupa minta cap/TTD visum & foto GPS di lokasi | Khusus SPPD sebut visum; skip jika sudah dicap | [003](003_pengingat_pra_berangkat_dan_visum_h1_h0.md) |
| **T5** | H+1 `08:00` *(masuk digest pagi)* | Pegawai | Menunda laporan hingga lupa detail | Bedakan pesan sesuai status laporan/visum | [004](004_digest_pagi_pegawai_dan_akselerasi_h1_h3.md) |
| **T6** | H+3+ atau melewati target PJ (`08:00` digest) | Pegawai | Berkas macet menghambat pencairan | Aksi spesifik (laporan vs serah fisik) | [004](004_digest_pagi_pegawai_dan_akselerasi_h1_h3.md) |
| **T7** | Rekap PJ Senin & Kamis `08:30` + H-3/H-1 target PJ + tombol manual | PJ Kegiatan / Pegawai | PJ butuh percepatan pencairan tanpa cek manual | Rekap daftar tunggakan + cooldown 24 jam | [006](006_rekap_pj_dan_tombol_ingatkan_sekarang.md) |
| **T8** | H-7, H-3, H-1 batas 1 bulan (`08:00` digest) | Pegawai | Terkena kewajiban SPTJM keterlambatan | Link langsung ke halaman SPTJM | [004](004_digest_pagi_pegawai_dan_akselerasi_h1_h3.md) |
| **T9** | *Event-driven* saat telat diajukan & saat PPK memutuskan | PPK ↔ Pegawai | Dispensasi terlambat menumpuk | Berlaku untuk ST yang terlambat >1 bulan | [007](007_tracking_visum_dicap_dan_notif_dispensasi_ppk.md) |

---

## 3. Prinsip Anti-Spam & Efektivitas

1. **Maksimal 1 *Digest* Pagi per Pegawai (`08:00`)**: `T2`, `T5`, `T6`, dan `T8` digabung menjadi satu pesan terstruktur per pegawai, bukan pesan terpisah per kegiatan.
2. **Sadar Status & Jenis Surat Tugas**: `NON_SPPD` tidak pernah menyinggung cap/lembar visum; laporan yang sudah berstatus `selesai` tidak lagi disuruh mengunggah foto, melainkan menyerahkan visum fisik ke PJ.
3. **Target Cepat Opsional per Kegiatan**: kolom `kegiatans.target_pengumpulan_at` mempercepat ritme pengingat hanya untuk kegiatan yang dikejar pencairannya oleh PJ.
4. ***Deep Link* Sekali Klik**: setiap pesan menyertakan tautan langsung ke PWA (`config('pwa.url')`) atau cetak `/cetak/penugasan/{id}`.
5. **Menghormati Opt-Out & Toggle per Kategori**: seluruh pengiriman melewati `WhatsappNotifier::send()` dengan kategori toggle terpisah di `Pengaturan`.

> [!IMPORTANT] **Catatan Konfirmasi Sebelum Eksekusi**
> Jam kirim default (`07:00`, `08:00`, `08:30`, `14:00`, `15:30` WIB) dibuat dapat dikonfigurasi via `config/dokter_v.php` dan perlu dikonfirmasi sesuai jam tutup kantor desa/kecamatan setempat sebelum status fase diubah menjadi `ACCEPTED`.

---

## 4. Matriks Modul Kerja (`001`–`008`)

### Gelombang 1 (`P0` — Dampak Terbesar untuk Visum & Pencairan)
| No. | ID Modul | Berkas Spesifikasi | Ringkasan Deliverable | Prioritas | Status |
|:---:|:---|:---|:---|:---:|:---:|
| 001 | `PLN-P006-001` | [001_skema_target_pj_dan_toggle_pengaturan.md](001_skema_target_pj_dan_toggle_pengaturan.md) | Kolom `target_pengumpulan_at`, timestamp dedup T3/T4/T5, toggle event WA | `P0` | `COMPLETED` |
| 002 | `PLN-P006-002` | [002_infrastruktur_scheduler_dan_deep_link.md](002_infrastruktur_scheduler_dan_deep_link.md) | Runner cron produksi Coolify, jadwal `console.php`, `TranslokDeepLinkService` | `P0` | `COMPLETED` |
| 003 | `PLN-P006-003` | [003_pengingat_pra_berangkat_dan_visum_h1_h0.md](003_pengingat_pra_berangkat_dan_visum_h1_h0.md) | Reminder H-1 `15:30`, H-0 `07:00`, dan H-0 `14:00` (anti-lupa visum & cap) | `P0` | `COMPLETED` |
| 004 | `PLN-P006-004` | [004_digest_pagi_pegawai_dan_akselerasi_h1_h3.md](004_digest_pagi_pegawai_dan_akselerasi_h1_h3.md) | Digest 08:00 gabungan (`T2+T5+T6+T8`), akselerasi H+3, ritme adaptif | `P0` | `COMPLETED` |

### Gelombang 2 (`P1` — Kontrol PJ & QA Anti-Spam)
| No. | ID Modul | Berkas Spesifikasi | Ringkasan Deliverable | Prioritas | Status |
|:---:|:---|:---|:---|:---:|:---:|
| 005 | `PLN-P006-005` | [005_notifikasi_matriks_awal_batch_pj.md](005_notifikasi_matriks_awal_batch_pj.md) | Tombol batch "Kirim Notifikasi Matriks" (`T1`) di Filament PJ | `P1` | `COMPLETED` |
| 006 | `PLN-P006-006` | [006_rekap_pj_dan_tombol_ingatkan_sekarang.md](006_rekap_pj_dan_tombol_ingatkan_sekarang.md) | Rekap PJ terjadwal & tombol "Ingatkan Sekarang" ber-cooldown 24 jam (`T7`) | `P1` | `COMPLETED` |
| 008 | `PLN-P006-008` | [008_qa_matrix_anti_spam_dan_verifikasi.md](008_qa_matrix_anti_spam_dan_verifikasi.md) | Test suite lengkap lookback hari kerja, digest, status-aware, & otorisasi | `P1` | `COMPLETED` |

### Gelombang 3 (`P2` — Peningkatan Opsional)
| No. | ID Modul | Berkas Spesifikasi | Ringkasan Deliverable | Prioritas | Status |
|:---:|:---|:---|:---|:---:|:---:|
| 007 | `PLN-P006-007` | [007_tracking_visum_dicap_dan_notif_dispensasi_ppk.md](007_tracking_visum_dicap_dan_notif_dispensasi_ppk.md) | Flag opsional `visum_dicap_at` & notifikasi event dispensasi PPK (`T9`) | `P2` | `COMPLETED` |

---

## 5. Rujukan Terkait

- [Fase 005: Matriks Translok, SSOT Laporan Perjadin, & API PWA](../phase-005/README.md)
- [Panduan End-to-End Translok & Perjadin](../../WORKFLOW_TRANSLOK_PERJADIN.md)
- [Dokumentasi REST API PWA](../../PWA_API.md)
