# WF-04: Honor Mitra, Kemitraan, SPK, BAST, & Sinkronisasi Manmit

> **Tabel Prod Tercakup:** `alokasi_honors` (5.159), `kemitraans` (1.360), `honors` (885), `mitras` (705), `kegiatan_manmits` (642), `kegiatan_manmit_kak_revisions` (0), `manmit_kegiatans` (0), `manmit_pesertas` (0), `manmit_sync_runs` (0).

```mermaid
flowchart TD
    A["Registrasi / Sinkronisasi Mitra\n(MitraResource -> mitras C/U, kemitraans C)"] --> B["Rangkaian Kegiatan Manmit\n(KegiatanManmitResource -> kegiatan_manmits C)"]
    M["Sinkronisasi Data BPS\n(/a/sinkronisasi-data-bps -> manmit_* C)"] --> B
    B --> C["Input Honor & SBM\n(HonorResource -> honors C/U)"]
    C --> D["Alokasi Honor per Mitra\n(AlokasiHonorResource -> alokasi_honors C/U)"]
    D --> E["Monitor & Detail Honor Mitra\n(MonitorHonorMitra, DetailHonorMitra, ProgressRangkaian)"]
    E --> F["Terbitkan Dokumen Resmi\n(/cetak/kontrak, /cetak/kontrak/lampiran, /cetak/bast)"]
    F --> G["Dokumen Keuangan Honor\n(/keuangan/nominatif/honor, /sk-kpa/honor, /kak-induk/rangkaian)"]
```

## Catatan Data Produksi
- `alokasi_honors` (5.159), `kemitraans` (1.360), `honors` (885), `mitras` (705), dan `kegiatan_manmits` (642) adalah domain **desktop-first** yang sangat matang dan aktif — tidak dipindahkan ke PWA lapangan.
