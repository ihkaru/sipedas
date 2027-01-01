# WF-03: Matriks Translok, Anti-Dobel, Visum, & Dispensasi PPK

> **Tabel Prod Tercakup:** `alokasi_transloks` (0 — baru dirilis), `jadwal_transloks` (0 — baru dirilis), `preset_rute_perjadins` (9).

```mermaid
flowchart TD
    A["PJ: Susun Alokasi Translok\n(KegiatanResource RM -> alokasi_transloks C)"] --> B["Gunakan Preset Rute\n(preset_rute_perjadins R)"]
    B --> C["Pegawai: Pilih Tanggal & Lokasi\n(PWA /alokasi-translok/:id | JadwalTerpadu)"]
    C --> D{"Cek Anti-Dobel\n(jadwal_transloks R)"}
    D -->|"Bentrok"| C
    D -->|"Aman"| E["Simpan Jadwal & Terbitkan ST\n(jadwal_transloks C, penugasans C)"]
    E --> F["Monitoring Translok\n(JadwalTranslokResource -> jadwal_transloks R/U)"]
    F --> G["Turun Lapangan & Tandai Visum\n(PWA /jadwal-translok/:id -> jadwal_transloks U)"]
    G --> H{"Lewat Tenggat?"}
    H -->|"Ya"| I["Ajukan / Setujui Dispensasi PPK\n(PWA /dispensasi -> laporan_perjadins U)"]
    H -->|"Tidak"| J["Lanjut WF-02 Laporan Perjadin"]
    I --> J
```

## Catatan Adopsi
- Karena `alokasi_transloks` dan `jadwal_transloks` masih `0` baris di produksi, alur ini perlu panduan singkat saat pertama kali PJ membuka tab **Alokasi Translok**.
