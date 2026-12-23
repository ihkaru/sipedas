# 003. Generator Daftar Nominatif Bersih, Kuitansi, & Non-Randis

> [!NOTE] **Metadata Modul**
> - **ID Modul**: `PLN-P013-003`
> - **Fase**: [Fase 013](README.md)
> - **Prioritas**: `P0`
> - **Status**: `PROPOSED`
> - **Dependensi**: `PLN-P013-001`

---

## 1. Sasaran Modul

Menyediakan 3 generator dokumen bervolume tertinggi langsung dari data Dokter-V yang sudah ada (`alokasi_honors`, `penugasans`, `alokasi_transloks`): **Daftar Nominatif bersih**, **Kuitansi**, dan **Surat Pernyataan Tidak Menggunakan Kendaraan Dinas (Non-Randis)**.

---

## 2. Masalah yang Diselesaikan

- Lebih dari 300+ pengajuan/tahun (Honor Mitra, Translok, Supervisi, Responden, Paket Data) masih mengetik ulang daftar nama, tarif, PPh 21, nominal terbilang, dan nomor ST/SPD di Word/Excel terpisah.
- Mengetik ulang di Excel kerap memicu selisih Nominal Nominatif vs FP BOS yang ditolak PPSPM.

---

## 3. Spesifikasi Teknis & Berkas Terdampak

### Berkas yang Ditambah / Diubah
- `app/Services/Keuangan/NominatifExportService.php` — menyusun **Daftar Nominatif bersih** (`Nama`, `NIP/ID Sobat`, `Jabatan/Peran`, `Volume`, `Tarif`, `Bruto`, `PPh 21`, `Netto`) ke format PDF F4 & Excel (`.xlsx`) siap lampiran BOS.
- `app/Services/Keuangan/KuitansiDocumentService.php` — menghasilkan PDF Kuitansi F4 (nominal, terbilang otomatis, akun/kegiatan, penandatangan PPK dinamis via `getPpkByDate()`).
- `app/Services/Keuangan/NonRandisDocumentService.php` — menghasilkan PDF Surat Pernyataan Non-Randis otomatis memakai `No. ST` (kasus `TRANSLOK [Biasa]`) atau `No. SPD` (kasus `JLN`).
- `resources/views/pdf/keuangan/{nominatif,kuitansi,non_randis}.blade.php` — template Blade PDF ramah cetak kertas F4/A4.
- Aksi ekspor kontekstual di `Honor`/`AlokasiHonor` & `Penugasan`/`Kegiatan`.

---

## 4. Aturan Bisnis & *Edge Cases*

- **Tanpa rekening & tanpa NPWP:** Sesuai keputusan terkunci `K1`, Daftar Nominatif **sengaja tidak** memuat kolom rekening bank atau NPWP, dan tidak menghasilkan `CSV SPP 237` maupun `Batch CMS`. Data rekening tetap hanya dikelola di SAKTI `Supplier Tipe 3/6` & CMS Bank.
- **PPh 21 konsisten:** Tarif PPh 21 ditarik dari parameter berversi di pengaturan/config (bukan *hardcode* angka magis di view Blade).
- **ST Bersama / Multi-peserta:** Untuk ST Bersama (`grup_id`), 1 klik menghasilkan 1 Nominatif kolektif & Non-Randis per orang/kelompok sesuai urutan nama di ST.

---

## 5. Kriteria Penerimaan (*Acceptance Criteria*)

- [ ] Operator dapat mengunduh Daftar Nominatif bersih (PDF & `.xlsx`) tanpa kolom rekening/NPWP dari `Honor` dan `Penugasan`/`Kegiatan`.
- [ ] Kuitansi menampilkan terbilang akurat dan nama PPK sesuai tanggal dokumen.
- [ ] Non-Randis otomatis mencantumkan `No. ST` untuk `TRANSLOK [Biasa]` dan `No. SPD` untuk `JLN`.
- [ ] Total `Netto` & `Bruto` tervalidasi konsisten antara PDF dan Excel.

---

## 6. Perintah Verifikasi

```bash
php artisan test --filter=KeuanganQuickGeneratorTest
./vendor/bin/phpstan analyse --memory-limit=2G --no-progress
./vendor/bin/pint --test
```
