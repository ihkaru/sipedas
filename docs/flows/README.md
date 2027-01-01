# SSOT Wireflow & Pemetaan Persistensi Dokter V (`docs/flows/`)

Direktori ini adalah **Single Source of Truth (SSOT)** bergaya **Docs-as-Code** (Januari 2027) untuk memastikan **tidak ada satu pun alur kerja (*wireflow*) pengguna lama yang terlewat** saat transisi UI Dokter V Web (Filament v5) ↔ **Dokter V Mobile (PWA)**.

## Aturan Anti-Duplikasi (SSOT Policy)

1. **Satu alur, satu rumah kanonis.** Semua diagram *wireflow* berbasis *entity → CRUD → UI → route* tinggal di `docs/flows/wireflows/wf-*.md`.
2. **Dokumen lain hanya menautkan**, bukan menyalin ulang diagram *flow* lengkap:
   - `docs/architecture/06_runtime_view.md` → ringkasan arsitektur (arc42) yang merujuk ke `docs/flows/wireflows/`.
   - `docs/roadmap/phase-*` → catatan sejarah implementasi per fase (jangan dijadikan acuan UX aktif).
   - `docs/pwa-handoff/specs/` → kontrak eksternal ke repo `dokterv-pwa/specs/` (lihat audit *drift* di [03-duplication-and-drift-audit.md](./03-duplication-and-drift-audit.md)).
3. **Wajib lolos audit deterministik.** Setiap menambah `app/Models/*.php`, `app/Filament/Resources/*Resource.php`, atau migrasi tabel baru, perbarui [01-persistence-crud-matrix.md](./01-persistence-crud-matrix.md) dan jalankan:
   ```bash
   python3 scripts/audit_flows_matrix.py
   ```

## Struktur Folder Kanonis

```text
docs/flows/
├── README.md                              # Indeks SSOT & aturan anti-duplikasi
├── 01-persistence-crud-matrix.md          # Backtrack 100% tabel DB prod & 47 Model -> Resource/Page/Route -> Wireflow ID
├── 02-legacy-to-new-transition-map.md     # Peta transisi "Dulu -> Sekarang" & strategi dual-path onboarding user lama
├── 03-duplication-and-drift-audit.md      # Audit duplikasi dokumen flow existing & drift pwa-handoff vs dokterv-pwa
└── wireflows/
    ├── wf-01-penugasan-st-approval.md     # Penomoran surat, ST tunggal/bersama, quick-approve WA (action_tokens)
    ├── wf-02-laporan-perjadin-pwa.md      # Laporan Perjadin web legacy <-> PWA (draft, foto GPS, AI, SPTJM, pencairan)
    ├── wf-03-translok-matriks.md          # Alokasi & jadwal translok, anti-dobel, visum, dispensasi PPK
    ├── wf-04-honor-mitra-spk-bast.md      # Mitra, kemitraan, honor SBM, alokasi honor, SPK, BAST, Manmit
    ├── wf-05-verifikasi-tagihan.md        # Pengajuan & verifikasi pembayaran (sp_pengajuan, riwayat_pengajuans)
    ├── wf-06-master-admin-portal.md       # Pegawai, PLH, PPK, SLS, microsite, custom_pages, pengaturan, API & telemetry
    └── wf-07-konsumsi-dan-barang.md       # Belanja konsumsi/ATK/cetak/pemeliharaan & kuitansi rekanan (tanpa wajib ST)
```

## Indeks Wireflow

| ID | File | Domain Utama | Status Data Prod (`sikendis`, 2027-01-01) |
| --- | --- | --- | --- |
| `WF-01` | [wf-01-penugasan-st-approval.md](./wireflows/wf-01-penugasan-st-approval.md) | Penugasan, Nomor Surat, Tujuan ST, Approval WA | **Aktif berat** (`nomor_surats: 18.037`, `penugasans: 5.933`, `action_tokens: 2.123`) |
| `WF-02` | [wf-02-laporan-perjadin-pwa.md](./wireflows/wf-02-laporan-perjadin-pwa.md) | Laporan Perjadin (Web ↔ PWA), Foto GPS, AI, SPTJM | **Masa transisi** (`laporan_perjadins: 82`, `field_photos: 0`) |
| `WF-03` | [wf-03-translok-matriks.md](./wireflows/wf-03-translok-matriks.md) | Matriks Translok, Anti-Dobel, Visum, Dispensasi | **Baru dirilis** (`alokasi_transloks: 0`, `jadwal_transloks: 0`) |
| `WF-04` | [wf-04-honor-mitra-spk-bast.md](./wireflows/wf-04-honor-mitra-spk-bast.md) | Mitra, Kemitraan, Honor, Alokasi Honor, SPK/BAST | **Aktif berat** (`alokasi_honors: 5.159`, `kemitraans: 1.360`, `honors: 885`) |
| `WF-05` | [wf-05-verifikasi-tagihan.md](./wireflows/wf-05-verifikasi-tagihan.md) | Pengajuan & Verifikasi Pembayaran (`sp_*`) | **Aktif berat** (`riwayat_pengajuans: 6.745`, `sp_pengajuan: 1.251`) |
| `WF-06` | [wf-06-master-admin-portal.md](./wireflows/wf-06-master-admin-portal.md) | Master Data, PLH/PPK, Microsite, Custom Page, API & Telemetry | **Aktif** (`master_sls: 1.328`, `api_audit_logs: 148`, `pwa_telemetry_events: 147`) |
| `WF-07` | [wf-07-konsumsi-dan-barang.md](./wireflows/wf-07-konsumsi-dan-barang.md) | Konsumsi Pelatihan, ATK, Cetak, Pemeliharaan & Kuitansi Rekanan | **Aktif** (`215` pengajuan/tahun di `sp_pengajuan`, tanpa wajib ST) |
