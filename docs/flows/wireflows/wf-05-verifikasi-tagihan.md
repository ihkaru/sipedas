# WF-05: Pengajuan & Verifikasi Pembayaran (`sp_*`)

> **Tabel Prod Tercakup:** `sp_pengajuan` (1.251), `sp_aturan_jenis_belanjas` (16), `sp_status_pembayaran` (7), `sp_posisi_dokumen` (6), `sp_sub_fungsi` (6), `sp_status_pengajuan` (5), `sp_jenis_dokumen` (2), `sp_pengajuan_penugasan` (0), `sp_pengajuan_alokasi_honor` (0).

```mermaid
flowchart TD
    A["Pengajuan Baru\n(Menu: Pembayaran -> Pengajuan\n/a/pembayaran/pengajuans)"] --> B["Pilih Jenis Belanja & Subfungsi\n(sp_aturan_jenis_belanjas R, sp_sub_fungsi R, sp_jenis_dokumen R)"]
    B --> C["Tautkan Sumber Hulu Opsional\n(sp_pengajuan_penugasan / sp_pengajuan_alokasi_honor)"]
    C --> D["Cetak Kelengkapan Berkas\n(/keuangan/analisis-kebutuhan, /nominatif, /kuitansi)"]
    D --> E["Verifikasi & Pergerakan Posisi\n(sp_posisi_dokumen R, sp_status_pengajuan R)"]
    E --> F["Pembayaran / SP2D\n(sp_status_pembayaran R -> sp_pengajuan U)"]
```

## Kompatibilitas URL & Istilah
- URL lama `/a/sipancong/*` tetap otomatis *redirect* ke `/a/pembayaran/*`.
- Istilah UI resmi yang digunakan: **Pengajuan & Verifikasi Pembayaran** / **Pengujian & Verifikasi Tagihan**.
