# 002. Generator 1× KAK Induk, Analisis Kebutuhan, SK KPA Dinamis, Perincian Biaya & DPR

> [!NOTE] **Metadata Modul**
> - **ID Modul**: `PLN-P014-002`
> - **Fase**: [Fase 014](README.md)
> - **Prioritas**: `P1`
> - **Status**: `PROPOSED`
> - **Dependensi**: `PLN-P013-003`, `PLN-P014-001`

---

## 1. Sasaran Modul

Menghilangkan pengetikan berulang 5 artefak inti pengajuan menggunakan kombinasi template Blade PDF dan *drafting* AI (`ai.dvlpid.my.id`), sambil memangkas duplikasi (`1× KAK Induk` dipakai ulang lintas pengajuan) serta membatasi generator `SK KPA` khusus untuk kasus dinamis massal.

---

## 2. Masalah yang Diselesaikan

- Saat ini `KAK`, `Analisis Kebutuhan`, `SK KPA + Lampiran 1`, `Perincian Biaya`, dan `DPR` semuanya diketik manual di Word/Excel, memicu salah diktum SK KPA (temuan riil PPSPM) dan pengulangan pembuatan KAK puluhan kali untuk survei yang sama.

---

## 3. Spesifikasi Teknis & Berkas Terdampak

### Berkas yang Ditambah / Diubah
- `database/migrations/xxxx_add_kak_induk_to_kegiatan_manmits_table.php` — simpan JSON draf terstruktur `kak_induk_json` & `kak_induk_updated_at` pada `kegiatan_manmits` (dan opsional `kegiatans`) agar **dibuat 1× dan dipakai ulang**.
- `app/Services/Keuangan/KakDanAnalisisService.php` — AI-drafting `KAK Induk` (1× per `Kegiatan`/`Rangkaian`) & `Analisis Kebutuhan` ringkas 1 halaman per FP BOS (dengan opsi gabung ke KAK bila disetujui Bendahara/PPSPM).
- `app/Services/Keuangan/SkKpaHonorService.php` — generator `SK KPA + Lampiran 1` **khusus Honor Mitra massal dinamis** (menjamin konsistensi nomor diktum antara batang tubuh SK dan Lampiran 1 dari `alokasi_honors`).
- `app/Services/Keuangan/PerincianDanDprService.php` — generator PDF `Perincian Biaya` (UH, BBM Pertamax 1:10, 30% Lumpsum Hotel PMK 119/2023) & `DPR` (`Supervisi` 3A).
- `resources/views/pdf/keuangan/{kak_induk,analisis_kebutuhan,sk_kpa,perincian_biaya,dpr}.blade.php`.

---

## 4. Aturan Bisnis & *Edge Cases*

- **1× KAK Induk:** Tidak boleh membuat draf KAK terpisah untuk setiap pengajuan di bawah survei yang sama — gunakan `kak_induk_json` dari induk.
- **SK KPA rutin/tahunan** (mis. Pengelola Anggaran, BMN, SAI, PPBJ): **tidak** digenerate dinamis; cukup unggah PDF referensi 1×/tahun.
- **Di luar scope (pangkas `K3` & `K5`):** Tidak membuat generator `Surat Pesanan`, `Laporan INDA`, `Notulensi Rapat`, maupun `Rekap BBM`.

---

## 5. Kriteria Penerimaan (*Acceptance Criteria*)

- [ ] `KAK Induk` dapat di-generate 1× per `Rangkaian`/`Kegiatan`, diedit, lalu dicetak ulang tanpa memanggil AI berulang kali.
- [ ] `Analisis Kebutuhan` ringkas 1 halaman siap diunggah ke BOS.
- [ ] `SK KPA + Lampiran 1` selalu memiliki nomor diktum yang sinkron antara SK dan Lampiran 1.
- [ ] `Perincian Biaya` & `DPR` menghitung otomatis komponen UH, transport/BBM 1:10, dan 30% hotel.

---

## 6. Perintah Verifikasi

```bash
php artisan test --filter=CoreArtifactGeneratorsTest
./vendor/bin/phpstan analyse --memory-limit=2G --no-progress
./vendor/bin/pint --test
```
