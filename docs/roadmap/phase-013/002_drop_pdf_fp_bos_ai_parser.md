# 002. Drop-PDF AI Parser Khusus FP BOS

> [!NOTE] **Metadata Modul**
> - **ID Modul**: `PLN-P013-002`
> - **Fase**: [Fase 013](README.md)
> - **Prioritas**: `P0`
> - **Status**: `PROPOSED`
> - **Dependensi**: `PLN-P013-001`

---

## 1. Sasaran Modul

Menghilangkan *double-entry* saat membuat pengajuan Sipancong dengan menyediakan **1 titik Drop-PDF** khusus **Form Permintaan (FP) BOS** yang diekstrak oleh `ai.dvlpid.my.id` menjadi JSON terstruktur untuk mengisi otomatis form Sipancong.

---

## 2. Masalah yang Diselesaikan

- `nomor_form_pembayaran` (`No. FP`), `nomor_detail_fa` (`Detail FA`), `uraian_pengajuan`, dan `nominal_pengajuan` dipakai **100% (676/676 baris)** di TA 2026, namun seluruhnya masih diketik ulang dari PDF FP BOS.
- Beberapa pengajuan riil menggabungkan **multi-FP** dalam 1 pengajuan (mis. `FP=1021, 1022` dan `FA=282, 286` pada pencetakan kuesioner Susenas September), sehingga parser harus mendukung format array/multi-nilai.

---

## 3. Spesifikasi Teknis & Berkas Terdampak

### Berkas yang Ditambah / Diubah
- `app/Services/Sipancong/FpBosParserService.php` — layanan ekstraksi 1-PDF FP BOS via gateway OpenAI-compatible `ai.dvlpid.my.id` (`config('services.ai.*')`), dengan skema JSON ketat dan validasi tipe.
- `app/Filament/Resources/Sipancong/PengajuanResource/Pages/CreatePengajuan.php` & `Forms/PengajuanForms.php` — komponen upload *ephemeral* "Drop PDF FP BOS (Auto-Isi)" yang memanggil parser lalu mengisi field form tanpa menyimpan file PDF permanen ke `s3-core` (arsip tetap di Google Drive).
- `tests/Feature/Sipancong/FpBosParserServiceTest.php` — uji unit & integrasi memakai `Http::fake()` (single-FP, multi-FP, PDF non-FP, timeout gateway).

### Skema Output JSON Ketat
- `nomor_form_pembayaran`: string (angka belakang, dukung multi-FP mis. `"1021, 1022"`)
- `nomor_detail_fa`: string (dukung multi-FA mis. `"282, 286"`)
- `uraian_pengajuan`: string
- `nominal_pengajuan`: integer (Rupiah penuh tanpa titik/desimal)
- `tanggal_surat`: string `YYYY-MM-DD` nullable
- `confidence`: float `0..1` + `warnings`: array string

---

## 4. Aturan Bisnis & *Edge Cases*

- **Hanya 1 jenis PDF (FP BOS):** Dilarang menambahkan parser `SPBy`, `Monitoring SP2D - BANK`, maupun 6 varian PDF SAKTI (`SPP16SEG`/`SPM16SEG`, dll.) sesuai keputusan audit DB 2025–2026.
- **Manusia tetap konfirmasi:** Hasil ekstraksi hanya melakukan *prefill* form (tidak langsung *auto-submit*); operator melihat badge peringatan bila `confidence < 0.8` atau gateway gagal/timeout, dan form manual tetap berfungsi 100%.
- **Zero persistent bloat:** File PDF sementara dihapus dari `tmp`/disk lokal setelah parsing selesai (tidak diduplikasi ke `s3-core`).

---

## 5. Kriteria Penerimaan (*Acceptance Criteria*)

- [ ] Drop PDF FP BOS tunggal mengisi `No. FP`, `Detail FA`, `Uraian`, `Nominal`, dan `Tanggal Surat` otomatis.
- [ ] Kasus multi-FP (seperti `"1021, 1022"` & `"282, 286"`) tergabung rapi dengan pemisah koma.
- [ ] Kegagalan AI gateway atau PDF rusak menampilkan pesan ramah tanpa menghalangi input manual.
- [ ] Tidak ada file PDF FP BOS yang tersimpan permanen di server atau `s3-core`.

---

## 6. Perintah Verifikasi

```bash
php artisan test --filter=FpBosParserServiceTest
./vendor/bin/phpstan analyse --memory-limit=2G --no-progress
./vendor/bin/pint --test
```
