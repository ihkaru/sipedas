# 002. Pembaruan Kontrak OpenAPI, Dokumentasi E2E, & UX/UI Handoff

> [!NOTE] **Metadata Modul**
> - **ID Modul**: `PLN-P010-002`
> - **Fase**: [Fase 010](README.md)
> - **Prioritas**: `P1`
> - **Status**: `COMPLETED`
> - **Dependensi**: `PLN-P010-001`

---

## 1. Sasaran Modul

Memperbarui kontrak `openapi.yaml`, menyinkronkan `docs/PWA_API.md`, menyempurnakan pedoman UX/UI di `docs/pwa-handoff/`, serta menyajikan diagram E2E lengkap (2 pintu masuk × 4 fase waktu) dan matriks perilaku per jenis ST agar siap ditinjau dan dieksekusi oleh tim frontend.

---

## 2. Masalah yang Diselesaikan

1. Diagram E2E di `specs/05-e2e-workflow-and-qa-scenarios.md` sebelumnya baru memetakan jalur Matriks Translok, belum mencakup jalur ST Bersama/Non-Matriks (`Paket Meeting`, `Luar Kota`, `NON_SPPD` Zoom/Rapat).
2. Spesifikasi UX/UI di `specs/01-ux-flows-and-screens.md` dan `specs/02-ui-design-system.md` perlu penajaman pemisahan konteks *Saat di Lapangan* vs *Pasca Lapangan*, primitif `GroupBadge` / `StepProgressBar` / `FilterChipRow` / `StickyActionBar`, serta aturan cetak `url_cetak_efektif`.

---

## 3. Spesifikasi Teknis & Berkas Terdampak

### Berkas yang Ditambah / Diubah
- `docs/pwa-handoff/contracts/openapi.yaml` & `docs/PWA_API.md`
- `docs/pwa-handoff/specs/05-e2e-workflow-and-qa-scenarios.md`
- `docs/pwa-handoff/specs/01-ux-flows-and-screens.md`
- `docs/pwa-handoff/specs/02-ui-design-system.md`
- `docs/pwa-handoff/specs/00-boundaries-and-architecture.md`
- `docs/pwa-handoff/specs/04-implementation-checklist.md`
- `docs/pwa-handoff/AGENTS.md`, `docs/pwa-handoff/.agents/skills/dokterv-pwa-builder/SKILL.md`, & `docs/pwa-handoff/README.md`

---

## 4. Aturan Bisnis & *Edge Cases*

- Seluruh dokumen di `docs/pwa-handoff/` wajib 100% *self-contained* (tanpa tautan keluar folder `docs/pwa-handoff/`) dan bebas rahasia/kredensial/URL konsol admin karena repositori bersifat publik.

---

## 5. Kriteria Penerimaan (*Acceptance Criteria*)

- [ ] `openapi.yaml` tervalidasi dan konsisten dengan respons controller/resource `/api/pwa/*`.
- [ ] `specs/05-e2e-workflow-and-qa-scenarios.md` memuat diagram E2E 2 pintu masuk × 4 fase, matriks perilaku per jenis ST, dan skenario `QA-11`–`QA-12`.
- [ ] Audit tautan Markdown & pemindaian keamanan pada `docs/pwa-handoff/` lulus tanpa error.

---

## 6. Perintah Verifikasi

```bash
php artisan test tests/Feature/Api/Phase010PwaApiSyncTest.php
```
