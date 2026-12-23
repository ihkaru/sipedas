# 002. Vision Verifier *Soft Warning* Foto Visum & Pre-Flight Auditor 6/6

> [!NOTE] **Metadata Modul**
> - **ID Modul**: `PLN-P016-002`
> - **Fase**: [Fase 016](README.md)
> - **Prioritas**: `P2`
> - **Status**: `PROPOSED`
> - **Dependensi**: `PLN-P013-002`, `PLN-P014-001`, `PLN-P016-001`

---

## 1. Sasaran Modul

Memanfaatkan gateway `ai.dvlpid.my.id` sebagai asisten pemeriksa **lunak (*soft warning*)** untuk foto Visum lapangan (TTD, cap, jabatan, nama responden) dan cross-check 6 checklist Sipancong sebelum berkas dikirim ke meja PPSPM.

---

## 2. Masalah yang Diselesaikan

- Temuan klasik PPSPM yang berulang: Visum lupa ditulis Nama Responden, cap buram, atau selisih tanggal/nominal antara FP BOS, ST, dan Nominatif.
- Namun pemblokiran keras oleh Vision AI di area perdesaan dengan pencahayaan rendah berisiko menghambat pengiriman laporan sah.

---

## 3. Spesifikasi Teknis & Berkas Terdampak

### Berkas yang Ditambah / Diubah
- `app/Services/AI/VisumSoftVerifierService.php` — memanggil `ai.dvlpid.my.id` secara opsional untuk mengembalikan JSON boolean + alasan ringkas (`has_signature`, `has_stamp`, `has_official_title`, `has_respondent_name`, `warnings[]`).
- `app/Services/AI/PreFlightSpjAuditorService.php` — pemeriksaan deterministik (tanggal surat ≥ tgl ST, konsistensi nominal & jenis belanja, kelengkapan checklist 6 item Sipancong) + ringkasan bahasa ramah via AI bila diminta.
- `app/Filament/Resources/Sipancong/PengajuanResource/` — tombol **Cek Pra-PPSPM** menampilkan daftar *soft warning* tanpa memblokir pengiriman.
- `tests/Feature/AI/SoftGuardrailsTest.php` — pengujian menggunakan `Http::fake()`.

---

## 4. Aturan Bisnis & *Edge Cases*

- **Selalu *soft warning*:** Gagal baca AI, timeout, atau hasil *false* **tidak pernah** menonaktifkan tombol *Submit*/*Kirim ke PPSPM*.
- **Tanpa OCR Struk SPBU:** Sesuai keputusan terkunci `K5`, fitur tidak membaca struk thermal SPBU.
- **Copilot `aina-wa` opsional:** Panduan pegawai baru di WhatsApp tidak menjadi syarat keberhasilan modul ini.

---

## 5. Kriteria Penerimaan (*Acceptance Criteria*)

- [ ] Foto Visum tanpa nama responden menghasilkan *soft warning* yang jelas namun user tetap bisa melanjutkan *submit*.
- [ ] Saat `ai.dvlpid.my.id` mati/timeout, alur *submit* tetap berjalan normal tanpa error 500.
- [ ] Cek Pra-PPSPM mendeteksi ketidakcocokan tanggal surat FP vs tanggal ST secara deterministik.

---

## 6. Perintah Verifikasi

```bash
php artisan test --filter=SoftGuardrailsTest
./vendor/bin/phpstan analyse --memory-limit=2G --no-progress
./vendor/bin/pint --test
```
