# WF-07: Belanja Konsumsi, Barang (`521211`–`521811`), & Kuitansi Rekanan

> **Tabel Prod Tercakup:** `sp_pengajuan` (54 konsumsi, 75 ATK/persediaan, 24 percetakan, 62 pemeliharaan — **215 pengajuan/tahun**), `sp_aturan_jenis_belanjas` (`9_KONSUMSI`, `8A_PERSEDIAAN`, `8B_PERCETAKAN`, `10_PEMELIHARAAN_LANGGANAN`).
> **Prinsip Utama:** **TIDAK wajib membuat Surat Tugas (ST)** dan **TIDAK perlu tabel master rekanan/katering baru** (minim klik, *zero-data-entry first*).

```mermaid
flowchart TD
    A["Pengajuan di Menu Pembayaran\n(sp_pengajuan — data FP BOS, FA, nominal)"] --> B["Klik Cetak Kuitansi\n(Inferensi otomatis: MAK 521211/521811/523121,\nTahun Anggaran, detail FA, PPh 23 2% untuk konsumsi)"]
    B --> C["Audit Cepat 1 Modal\n• Nama Penerima / Katering (autocomplete cache terakhir)\n• Nominal bruto + preview netto otomatis\n• Opsi pajak/NPWP (progressive disclosure)"]
    C --> D["Generate PDF Kuitansi Standar APBN\n(/keuangan/kuitansi/pengajuan/{id})\n• Baris ST disembunyikan otomatis bila non-ST\n• Catatan meterai otomatis bila >= Rp5jt"]
    D --> E["Lengkapi & Upload ke Folder GDrive\n(Undangan, Daftar Hadir, Notulensi, Foto Konsumsi, Nota, NTPN)"]
    E --> F["Verifikasi PPK -> PPSPM -> Bendahara\n(SPBy / CMS / Setor Pajak)"]
```

## Aturan Resmi yang Dijaga
- **`9_KONSUMSI` (`521211`):** Wajib Undangan + Daftar Hadir Asli + Notulensi + Foto Konsumsi + Nota/Kuitansi Katering + KTP/NPWP + PPh 23 (2%) / NTPN. Surat Tugas bersifat **opsional** (hanya untuk legalitas peserta/panitia bila pelatihan formal atau ada translok).
- **Autocomplete Hemat Input:** Rekanan terakhir disimpan ringan di cache (`keuangan:kuitansi_recent_payees_v1`, maks 25 entri) sehingga tidak perlu membangun dan merawat tabel master toko/katering terpisah.
