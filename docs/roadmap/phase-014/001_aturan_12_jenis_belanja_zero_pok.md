# 001. Tabel Statis Aturan 12 Jenis Belanja (*Opsi B — Zero POK Table*)

> [!NOTE] **Metadata Modul**
> - **ID Modul**: `PLN-P014-001`
> - **Fase**: [Fase 014](README.md)
> - **Prioritas**: `P1`
> - **Status**: `PROPOSED`
> - **Dependensi**: `PLN-P013-001`

---

## 1. Sasaran Modul

Menanamkan ~12–15 baris aturan statis untuk seluruh jenis belanja satker sehingga pegawai baru langsung mendapatkan panduan Tipe Form BOS, aturan `Blok Presensi`, ambang PBJ, dan peringatan SAKTI (`521811`/`53xxxx`) tanpa menduplikasi tabel POK di Dokter-V.

---

## 2. Masalah yang Diselesaikan

- Memelihara mirror tabel POK di Dokter-V memicu *split-brain* tiap kali ada revisi POK di BOS/SAKTI.
- Modul lama `PLN-P002-008` (`MakAnggaran` dengan `pagu_anggaran`/`realisasi_anggaran`) berisiko menumpuk *integration debt* dan resmi digantikan oleh pendekatan *rule table* ini.

---

## 3. Spesifikasi Teknis & Berkas Terdampak

### Berkas yang Ditambah / Diubah
- `database/migrations/xxxx_create_sp_aturan_jenis_belanjas_table.php` — skema ringan: `kode`, `nama`, `akun_prefix`, `tipe_form_bos`, `blok_presensi` (`WAJIB`/`DILARANG`/`TIDAK_BERLAKU`), `jalur_sakti_default`, `checklist_json`, `banner_warning_sakti`, `is_active`.
- `database/seeders/AturanJenisBelanjaSeeder.php` — seed idempoten 12 kasus riil (`1A`–`12`, termasuk varian `TRANSLOK [Biasa]` vs `JLN >8 Jam` / `524111`).
- `app/Models/Sipancong/AturanJenisBelanja.php` — model & helper `checklistFor(?string $kode, ?float $nominal)` (menyisipkan ambang PBJ `≤10jt` Nota, `≤50jt` Kuitansi, `>50jt` SPK, E-Purchasing `Surat Pesanan`).
- `app/Filament/Resources/Sipancong/PengajuanResource/Forms/PengajuanForms.php` — dropdown `jenis_belanja_kode` + panel ringkas *live* menampilkan Tipe Form BOS, status `Blok Presensi`, checklist berkas, & banner keras `521811`/`53xxxx`.

---

## 4. Aturan Bisnis & *Edge Cases*

- **Zero POK Table:** Tidak menyimpan `pagu_sisa`, `pagu_booked`, maupun detail baris POK. Cek saldo tetap dilakukan di BOS saat mencetak FP.
- **Kasus 11 (`53xxxx`), Kasus 12 (`51xxxx`), & `Outsourcing (522191)`:** Hanya menampilkan checklist & banner pengingat (tanpa modul/integrasi khusus).
- **Keterbacaan Sipancong:** `jenis_belanja_kode` bersifat *nullable* sehingga 1.251 baris historis 2025–2026 tetap valid tanpa migrasi paksa.

---

## 5. Kriteria Penerimaan (*Acceptance Criteria*)

- [ ] Seeder `AturanJenisBelanjaSeeder` idempoten menghasilkan seluruh aturan 12 kasus pembayaran.
- [ ] Memilih `TRANSLOK [Biasa]` menampilkan peringatan tegas **`DILARANG Blok Presensi`**; memilih `JLN` menampilkan **`WAJIB Blok Presensi`**.
- [ ] Memilih `521811` atau `53xxxx` menampilkan banner wajib pendetailan Modul Persediaan / Aset Tetap SAKTI.
- [ ] Ambang PBJ otomatis menyesuaikan checklist berdasarkan `nominal_pengajuan`.

---

## 6. Perintah Verifikasi

```bash
php artisan test --filter=AturanJenisBelanjaTest
./vendor/bin/phpstan analyse --memory-limit=2G --no-progress
./vendor/bin/pint --test
```
