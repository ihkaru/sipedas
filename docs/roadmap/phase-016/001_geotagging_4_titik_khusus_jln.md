# 001. Geotagging 4 Titik Khusus `JLN` / `524111` (PMK 119/2023)

> [!NOTE] **Metadata Modul**
> - **ID Modul**: `PLN-P016-001`
> - **Fase**: [Fase 016](README.md)
> - **Prioritas**: `P2`
> - **Status**: `PROPOSED`
> - **Dependensi**: `PLN-P011-001`, `Phase 012` (`field-photos` S3 PWA)

---

## 1. Sasaran Modul

Membatasi kewajiban *geotagging* 4 titik (berangkat, tiba tujuan, kegiatan, kembali) hanya untuk perjalanan dinas **`JLN` / `524111` (SPD)** agar patuh PMK 119/2023 tanpa membebani petugas **`TRANSLOK [Biasa]` (`524113`)** yang cukup **1 foto GPS lapangan + foto Visum**.

---

## 2. Masalah yang Diselesaikan

- Memaksa 4 titik koordinat pada ribuan OK `TRANSLOK [Biasa]` di area perdesaan rawan sinyal akan membuat petugas menolak memakai PWA.
- Sebaliknya, bukti perjalanan `JLN`/`524111` memerlukan jejak lokasi yang lebih lengkap untuk pemeriksaan BPK/PPSPM.

---

## 3. Spesifikasi Teknis & Berkas Terdampak

### Berkas yang Ditambah / Diubah
- `app/Services/LaporanPerjadinService.php` — tambahkan evaluator aturan jumlah titik GPS berdasarkan `requires_spd` / `jenis_surat_tugas` (`>= 4` titik berlabel utk `JLN`/`524111`, `>= 1` titik utk `TRANSLOK [Biasa]`).
- `app/Http/Controllers/Api/Pwa/` (endpoint detail penugasan/laporan) — kembalikan flag `geotag_policy` (`STANDARD_1_POINT` vs `SPD_4_POINTS`) dari backend sebagai *single source of truth*.
- `docs/pwa-handoff/contracts/openapi.yaml` & `docs/PWA_API.md` — sinkronkan atribut `geotag_policy` & label titik (`berangkat`, `tiba`, `kegiatan`, `kembali`).

---

## 4. Aturan Bisnis & *Edge Cases*

- Memanfaatkan penyimpanan foto S3 yang sudah ada dari `Phase 012` (tidak membuat bucket atau tabel foto baru).
- Mode *offline* tetap aman: bila salah satu titik gagal terkirim sementara, status tetap tersimpan di IndexedDB dan tidak menghapus titik lain.

---

## 5. Kriteria Penerimaan (*Acceptance Criteria*)

- [ ] API mengembalikan `geotag_policy = SPD_4_POINTS` hanya untuk `JLN` / `524111`.
- [ ] API mengembalikan `geotag_policy = STANDARD_1_POINT` untuk `TRANSLOK [Biasa]` (`524113`).
- [ ] Kontrak `openapi.yaml` dan `PWA_API.md` selaras.

---

## 6. Perintah Verifikasi

```bash
php artisan test --filter=GeotagPolicyTest
./vendor/bin/phpstan analyse --memory-limit=2G --no-progress
./vendor/bin/pint --test
```
