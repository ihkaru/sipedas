# 003. Standar 1 Link Google Drive & Checklist Slot Upload Eksternal

> [!NOTE] **Metadata Modul**
> - **ID Modul**: `PLN-P014-003`
> - **Fase**: [Fase 014](README.md)
> - **Prioritas**: `P1`
> - **Status**: `PROPOSED`
> - **Dependensi**: `PLN-P014-001`

---

## 1. Sasaran Modul

Mempertahankan **1 Link Google Drive** sebagai arsip SPJ tunggal (sesuai permintaan Bendahara — nol *dual-storage* dengan `s3-core`) dan menampilkan checklist jelas mengenai dokumen eksternal/volume rendah mana yang cukup diunggah manual sebagai PDF ke folder tersebut.

---

## 2. Masalah yang Diselesaikan

- Tanpa checklist konvensi yang seragam, pegawai baru bingung dokumen mana yang dihasilkan Dokter-V vs mana yang diunduh dari portal lain (INAPROC, BOS, SAKTI, CMS Bank) lalu dimasukkan ke folder Google Drive.
- Membangun *auto-bundle* di `s3-core` untuk SPJ akan menduplikasi penyimpanan karena Bendahara tetap mewajibkan tautan Google Drive.

---

## 3. Spesifikasi Teknis & Berkas Terdampak

### Berkas yang Ditambah / Diubah
- `app/Services/Sipancong/GdriveChecklistService.php` — menyusun daftar penamaan standar file & checklist sumber untuk setiap jenis belanja (mis. `01_FP_BOS.pdf`, `02_KAK_dan_AK.pdf`, `03_Surat_Pesanan_INAPROC.pdf`, `04_Laporan_INDA.pdf`, `05_Notulensi_Rapat.pdf`, `06_Rekap_BBM.pdf`, `99_SPBy_atau_SP2D_dan_Transfer.pdf`).
- `app/Filament/Resources/Sipancong/PengajuanResource/Forms/PengajuanForms.php` — validasi format URL `link_folder_dokumen` + panel salin nama file/checklist standar & tautan template opsional (mis. template `Laporan INDA` Pusdiklat).
- `docs/SOP_DOKTER-V.md` — panduan ringkas konvensi penamaan folder Google Drive per pengajuan.

---

## 4. Aturan Bisnis & *Edge Cases*

- **Nol *dual-storage*:** `s3-core` hanya dipakai untuk foto lapangan PWA (`Phase 012`), bukan untuk bundel SPJ pembayaran.
- **Opsional masa depan:** Tombol *auto-create* folder Google Drive via Google API dicatat sebagai ekstensi opsional jika volume 2027 mengharuskan, tidak menjadi prasyarat Fase 014.

---

## 5. Kriteria Penerimaan (*Acceptance Criteria*)

- [ ] Setiap pengajuan menampilkan checklist dokumen yang dihasilkan Dokter-V vs dokumen yang wajib diunggah manual ke folder Google Drive.
- [ ] Validasi `link_folder_dokumen` menolak URL tidak valid namun tetap menerima tautan folder/file Drive standar.
- [ ] Tidak ada bundel PDF SPJ yang ditulis ke `s3-core`.

---

## 6. Perintah Verifikasi

```bash
php artisan test --filter=GdriveChecklistServiceTest
./vendor/bin/phpstan analyse --memory-limit=2G --no-progress
./vendor/bin/pint --test
```
