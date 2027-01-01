# Audit Duplikasi Dokumentasi Flow & *Spec Drift*

Dokumen ini mencatat temuan audit nyata pada **2027-01-01** atas seluruh dokumentasi alur kerja (*wireflow*, *user flow*, *runtime view*, dan *PWA handoff*) di repo `sipedas` dan `dokterv-pwa`.

## 1. Peta Duplikasi / Tumpang Tindih Dokumentasi Existing

| Kelompok Dokumen | Lokasi | Cakupan | Temuan Duplikasi & Keputusan SSOT |
| --- | --- | --- | --- |
| Root `docs/` ad-hoc | `SOP_DOKTER-V.md`, `ALUR_PEMBAYARAN_END_TO_END.md`, `WORKFLOW_TRANSLOK_PERJADIN.md`, `AGENDA_SURAT_GOVERNANCE.md`, `SPESIFIKASI_LPD_AI.md` | Alur ST, honor, pembayaran 12 kasus, translok, agenda surat, LPD AI | **Tumpang tindih sebagian** pada alur ST/LPD/Pembayaran. **Keputusan:** Biarkan utuh sebagai dokumen kebijakan/referensi mendalam; seluruh **peta wireflow kanonis** dan **traceability tabel DB** kini terpusat di `docs/flows/`. |
| arc42 Runtime View | `docs/architecture/06_runtime_view.md` | 4 diagram alur (ST, LPD AI, Honor/SPK/BAST, Berkas Keuangan) | **Tumpang tindih** dengan `SOP_DOKTER-V.md` dan `ALUR_PEMBAYARAN_END_TO_END.md`. **Keputusan:** `06_runtime_view.md` tetap menjadi ringkasan arsitektur tinggi dan merujuk ke `docs/flows/wireflows/wf-*.md`. |
| Roadmap Fase 1–16 | `docs/roadmap/phase-001` s.d. `phase-016` | Narasi perubahan per fase | **Terpecah-pecah**, tidak mencerminkan status gabungan terkini. **Keputusan:** Perlakukan sebagai arsip historis keputusan fase, bukan referensi alur operasional. |
| Duplikasi Label Menu Filament | `app/Filament/Resources/PengaturanResource.php` vs `app/Filament/Pages/Pengaturan.php`; label `Pengajuan` di grup `Surat Tugas` vs grup `Pembayaran` | UI Navigasi Filament | **Berisiko membingungkan user lama!** Dua menu bernama `Pengaturan` (tabel `pengaturans` vs `settings`) dan dua menu bernama `Pengajuan` (`penugasans` vs `sp_pengajuan`). **Rekomendasi:** bedakan label menjadi `Pengajuan ST` vs `Pengajuan Pembayaran`, dan `Pengaturan Sistem` vs `Pengaturan Umum` (dengan konfirmasi sebelum mengubah). |

## 2. Temuan *Spec Drift* Nyata (`sipedas/docs/pwa-handoff/specs/` ↔ `dokterv-pwa/specs/`)

Hasil `diff -rq` pada **2027-01-01** menemukan **3 file yang sudah berbeda (*drift*)**:

| File | Kondisi | Contoh Selisih yang Terdeteksi |
| --- | --- | --- |
| `01-ux-flows-and-screens.md` | **DRIFT** | `sipedas` memiliki bagian **Klarifikasi Selektif 1-Sesi (`clarification_mode: "auto"`)** & kebijakan non-blocking tanggal foto; salinan di `dokterv-pwa` tertinggal (snapshot `2026-12-30`). |
| `02-ui-design-system.md` | **DRIFT** | Berbeda antara repo backend dan frontend PWA. |
| `05-e2e-workflow-and-qa-scenarios.md` | **DRIFT** | Berbeda antara repo backend dan frontend PWA (termasuk pembaruan istilah *Sipancong*). |

## 3. Aturan Pencegahan Duplikasi & Drift ke Depan

1. **Satu arah sinkronisasi kontrak:** `sipedas/docs/pwa-handoff/specs/` adalah *upstream* kontrak API & alur backend; salinan di `dokterv-pwa/specs/` wajib diperbarui lewat skrip/PR sinkronisasi eksplisit.
2. **Jangan copy-paste diagram Mermaid** ke 3 dokumen berbeda — gunakan tautan Markdown relatif ke `docs/flows/wireflows/wf-*.md`.
3. **Jalankan linter coverage di CI / sebelum merge:** `python3 scripts/audit_flows_matrix.py` untuk menjamin 100% Model Eloquent & Filament Resource/Page terpetakan ke tepat satu `WF-XX`.
