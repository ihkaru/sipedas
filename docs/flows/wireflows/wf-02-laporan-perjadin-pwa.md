# WF-02: Laporan Perjadin Dual-Path (Web Legacy ↔ PWA)

> **Tabel Prod Tercakup:** `laporan_perjadins` (82), `field_photos` (0), `media` (0).

```mermaid
flowchart TD
    subgraph PWA["Dokter V Mobile (PWA)"]
        P1["/kamera\nFoto GPS + Offline IndexedDB"] --> P2["Upload / Sync Foto\n(/api/pwa/field-photos -> field_photos C)"]
        P2 --> P3["/foto-lapangan\nPilih & Hubungkan ke ST"]
        P3 --> P4["/penugasan/:id/laporan\nAutosave Draf Lokal + Klarifikasi AI"]
    end

    subgraph WEB["Dokter V Web (Legacy Bridge — Opsi C)"]
        W1["/a/laporan-perjadin/{penugasanId?}\nBanner Jembatan PWA (dismiss 14 hari)"]
        W2["Strip Foto Lapangan Tersinkron\n(field_photos + foto_dokumentasi)"]
        W3["Optimistic Concurrency Guard\n(loadedUpdatedAt vs DB)"]
        W1 --> W2 --> W3
    end

    P4 --> API["PATCH/POST /api/pwa/penugasan/{id}/laporan-perjadin\n(IF-Match ETag -> laporan_perjadins C/U)"]
    W3 --> DB["Simpan ke laporan_perjadins\n(computeSyncedFotoDokumentasi)"]
    API --> DB
    DB --> OUT["Cetak Laporan PDF F4 & SPTJM\n(/cetak/laporan-perjadin/{id}, .../sptjm)"]
```

## Pengaman Transisi
- **Tidak ada penghapusan foto diam-diam** (`array_merge` zombie bug sudah diperbaiki via `computeSyncedFotoDokumentasi()`).
- **Konflik simpan Web ↔ PWA** dicegah dengan `ETag` / `If-Match` di PWA (`412`) dan `loadedUpdatedAt` di Web.
- **Sesi `401` di PWA** menjaga draf ketikan (`dv_laporan_draft_v1:<id>`) & menjeda antrean foto IndexedDB tanpa menghapus apa pun.
