# 001. Sipancong Lean & Relasi Hulu–Hilir

> [!NOTE] **Metadata Modul**
> - **ID Modul**: `PLN-P013-001`
> - **Fase**: [Fase 013](README.md)
> - **Prioritas**: `P0`
> - **Status**: `PROPOSED`
> - **Dependensi**: `PLN-P011`

---

## 1. Sasaran Modul

Menghubungkan tabel `sp_pengajuan` ke entitas hulu (`kegiatan_manmits`, `kegiatans`) secara *nullable/non-breaking*, memangkas kolom serta opsi Sipancong yang terbukti mati ≥ 1 tahun pada audit DB 2025–2026, dan menyinkronkan Klik Cair Massal Bendahara kembali ke status hulu.

---

## 2. Masalah yang Diselesaikan

- `sp_pengajuan` tidak memiliki FK ke `kegiatan_manmits` maupun `kegiatans`, sehingga status pencairan tidak bisa kembali ke Matriks Translok/`Penugasan` maupun diagregasi per survei.
- Audit DB produksi 2025 (575 baris) & 2026 (676 baris) membuktikan field mati:
  - `jenis_dokumen_id` & `nomor_dokumen` (`SPM`/`SPBY`): **`0/676`** di 2026 (terakhir dipakai 23 Jun 2025).
  - `status_pembayaran_id` kode `3, 4, 5, 6`: **`0`** di 2026 (hanya `1: Sudah CMS`, `2: Sudah LS`, `7: Sudah Tunai` yang aktif — 99–100% Mei–Okt 2026).
  - `nominal_dibayarkan != nominal_pengajuan` & `nominal_dikembalikan > 0`: **`0`** selama 2 tahun penuh.
  - `tanggapan_pengaju_ke_ppk`/`bendahara`: **`0`–`1`** baris di 2026; `catatan_ppk` manual **`2/576`** (99,7% robot); `catatan_bendahara` manual **`5/442`** (98,9% klik massal).
  - `Spatie MediaLibrary` (`media` untuk `Pengajuan`): **`0`** file sepanjang masa.
  - Salah ketik tahun pada `tanggal_pembayaran` (contoh 2025: `2027-04-02`).

---

## 3. Spesifikasi Teknis & Berkas Terdampak

### Berkas yang Ditambah / Diubah
- `database/migrations/xxxx_add_hulu_links_to_sp_pengajuan_table.php` — tambah kolom *nullable* `kegiatan_manmit_id` (string FK → `kegiatan_manmits.id`), `kegiatan_id` (string FK → `kegiatans.id`), `jenis_belanja_kode` (string 32 nullable), `sumber_ref_type` & `sumber_ref_id` (opsional utk tautan `Honor`/`Penugasan` batch).
- `app/Models/Sipancong/Pengajuan.php` — relasi `kegiatanManmit()`, `kegiatan()`; evaluasi pelepasan trait `HasMedia` yang `0` pemakaian.
- `app/Filament/Resources/Sipancong/PengajuanResource/Forms/PengajuanForms.php` — sembunyikan/hapus input manual `jenis_dokumen_id`, `nomor_dokumen`, `nominal_dibayarkan`, `nominal_dikembalikan`, `tanggapan_pengaju_ke_ppk`, dan `tanggapan_pengaju_ke_bendahara`; batasi opsi `status_pembayaran_id` hanya `1/2/7`; tambah rule `before_or_equal:today` pada `tanggal_pembayaran`.
- `app/Filament/Resources/Sipancong/PengajuanResource.php` & `Pages/ListPengajuans.php` — selaraskan modal **Cairkan Terpilih** / **Pencairan Massal Bendahara** ke 3 opsi nyata, validasi `tanggal_pembayaran <= today`, dan jadikan default toggle `kirim_wa` dapat diatur via `pengaturan`.
- `app/Services/Sipancong/PengajuanServices.php` — set otomatis `nominal_dibayarkan = nominal_pengajuan` & `nominal_dikembalikan = 0` saat cair; picu hook sinkronisasi status `DICAIRKAN` ke `Penugasan`/Matriks bila `kegiatan_id` atau referensi tertaut.

---

## 4. Aturan Bisnis & *Edge Cases*

- **Non-breaking terhadap data historis:** Tidak melakukan `DROP COLUMN` pada kolom lama agar riwayat 2025 tetap utuh saat audit; cukup sembunyikan dari UI form aktif dan nonaktifkan opsi `3/4/5/6` di dropdown baru (data lama tetap terbaca di tabel/ekspor).
- **1 Gerbang Substantif:** Pertahankan mode `ppk_instant_auto_approve` dan pemeriksaan substantif tunggal di **PPSPM**; Bendahara tetap menggunakan aksi **Klik Cair Massal**.
- **Anti salah ketik tanggal:** `tanggal_pembayaran` menolak tanggal masa depan (`before_or_equal:today`).

---

## 5. Kriteria Penerimaan (*Acceptance Criteria*)

- [ ] Pengajuan baru dapat menyimpan `kegiatan_manmit_id`, `kegiatan_id`, dan `jenis_belanja_kode` secara opsional tanpa memaksa pengajuan umum (seperti listrik/ATK kantor) memilih `Kegiatan`.
- [ ] Dropdown `status_pembayaran_id` pada form & aksi cair massal hanya menampilkan `Sudah CMS`, `Sudah LS`, dan `Sudah Tunai`.
- [ ] Input `jenis_dokumen_id`, `nomor_dokumen`, `nominal_dibayarkan`, dan `nominal_dikembalikan` tidak lagi membebani form Bendahara; nilai cair otomatis `= nominal_pengajuan`.
- [ ] Tanggal pembayaran masa depan ditolak validasi.
- [ ] Klik Cair Massal memperbarui status `Penugasan`/Matriks yang tertaut secara atomik.

---

## 6. Perintah Verifikasi

```bash
php artisan test --filter=SipancongLeanAndHuluLinkTest
./vendor/bin/phpstan analyse --memory-limit=2G --no-progress
./vendor/bin/pint --test
```
