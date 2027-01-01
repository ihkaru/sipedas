# 002. Sinkronisasi `openapi.yaml`, Peta WA Lengkap, & Kelengkapan E2E `pwa-handoff`

> [!NOTE] **Metadata Modul**
> - **ID Modul**: `PLN-P011-002`
> - **Fase**: [Fase 011](README.md)
> - **Prioritas**: `P1`
> - **Status**: `COMPLETED`
> - **Dependensi**: `PLN-P011-001`

---

## 1. Sasaran Modul

Menyelaraskan `docs/pwa-handoff/` dan dokumentasi backend dengan pemisahan `requires_visum` vs `requires_spd`, memverifikasi parity 100% rute `/api/pwa/*` terhadap `contracts/openapi.yaml`, serta melengkapi `specs/05-e2e-workflow-and-qa-scenarios.md` dengan peta reminder Event ST real-time + `T1`–`T9`, fallback Desktop saat `PWA_ENABLED=false`, pengaman transisi, dan `QA-06`.

---

## 2. Berkas Terdampak

- `docs/pwa-handoff/contracts/openapi.yaml` — tambah `requires_spd` dan deskripsi `requires_visum` / `include_visum_sppd`.
- `docs/pwa-handoff/specs/05-e2e-workflow-and-qa-scenarios.md` — perbarui diagram Mermaid, matriks jenis ST, §5 Peta Lengkap Pengingat WA (Event ST + `T1`–`T9` + fallback Desktop + pengaman transisi & batasan cakupan), §6, dan `QA-06`.
- `docs/pwa-handoff/{AGENTS.md,.agents/skills/dokterv-pwa-builder/SKILL.md,README.md,specs/00-boundaries-and-architecture.md,specs/01-ux-flows-and-screens.md,specs/02-ui-design-system.md,specs/04-implementation-checklist.md}`.
- `AGENTS.md`, `docs/WORKFLOW_TRANSLOK_PERJADIN.md`, `docs/PWA_API.md`.

---

## 3. Kriteria Penerimaan (*Acceptance Criteria*)

- [x] Audit Python mengonfirmasi 31 path / 37 operasi `/api/pwa/*` + 2 rute SSO = 33 path pada `openapi.yaml` dengan `0` missing dan `0` extra, tanpa karakter tab.
- [x] Seluruh tautan Markdown lokal valid, nol href `file:///` di `AGENTS.md`/`docs/`, `docs/pwa-handoff/` tetap *self-contained*, dan bebas dari rahasia/kredensial.
- [x] Tidak ada lagi aturan yang melarang visum secara menyeluruh hanya karena `NON_SPPD`.
