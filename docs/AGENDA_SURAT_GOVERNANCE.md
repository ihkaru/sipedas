# Tata Kelola Agenda Surat, Nomor Sisipan & Kepatuhan Tanggal (PerBPS 1/2023)

> **Status:** Aktif | **Diperbarui:** 24 Desember 2026
> **Rujukan SSOT:** Tabel `nomor_surats` & `klasifikasi_surats` di Dokter V (menggantikan pencatatan manual terpisah di Google Sheet *Agenda Surat BPS Mempawah* `1kbvTnpEwlyt6HbtIlD7at-Eg7zgTUt7GUHP9uJx2wgA` secara bertahap & idempoten).

---

## 1. Landasan Aturan & Temuan Audit

| Aspek | Ketentuan Resmi | Implikasi di Dokter V |
|---|---|---|
| **Tata Naskah Dinas BPS** | **Peraturan BPS No. 1 Tahun 2023** (menggantikan PerBPS 5/2019): penomoran kronologis per tahun takwim memuat sifat (`B-`/`R-`), nomor urut, kode unit (`61040`–`61046`), kode klasifikasi arsip, dan tahun. | Seluruh register (`Surat Keluar`, `SK KPA`, `SK Kepala`, `Surat Pesanan/PL.200`, `ST`, `SPD`, `SPK`, `BAST`) memakai 1 mesin atomik (`AgendaSuratService`) dengan `lockForUpdate()`. |
| **SRIKANDI / ANRI & TTE BSrE** | Penomoran otomatis dikendalikan TU/Pejabat penandatangan. **TTE BSrE** menyematkan *timestamp* kriptografis yang tidak dapat dimundurkan. | Jika toggle **TTE BSrE / SRIKANDI** aktif dan tanggal < hari ini, sistem **memblokir tanggal mundur (*backdate*)** agar tidak terjadi inkonsistensi tanggal badan surat vs QR/TTE. |
| **BPK & DJPb Kemenkeu (KAK, SK KPA, SPK, BAST)** | *Backdating* dokumen keuangan/PBJ dilarang untuk menyamarkan keterlambatan. Kontrak SAKTI wajib didaftarkan maks **5 hari kerja** sejak tanggal TTD; tanggal mulai kerja tidak boleh mendahului tanggal kontrak. | Default alur Dokter V adalah **pra-kegiatan** melalui *Alur End-to-End*. Tanggal mundur hanya diizinkan pada penyelarasan register historis/TTD basah non-TTE dengan kolom **`alasan_tanggal_mundur` wajib diisi**. |

---

## 2. Audit Empiris Google Sheet *Agenda Surat BPS Mempawah* (TA 2026)

Data agregat hasil inspeksi workbook (tanpa memuat nama/PII):

| Tab Sheet | Baris Terisi | Sisipan (`.1`/`.2` / huruf) | Tanggal Kosong | Slot Kosong (Di-Tag) | Anomali Ditemukan |
|---|---:|---:|---:|---:|---|
| `Surat Keluar 2026` | 823 | 82 (`.1/.2`) + 3 (`a/b`) | 315 | 17 | 13 lompatan tanggal mundur, typo tahun `/2025` di tab 2026, format tidak lengkap (`B-71.2/61041`), teks `'4 Febuari'` |
| `SK_KPA_2026` | 145 | **68 (~47%)** + 1 huruf | 6 | 0 | 9 lompatan tanggal mundur, typo `019KPA/2026`; status `Baru` (100) & `Perubahan` (14) |
| `SK_Kepala 2026` | 35 | 0 | 20 | 6 | Banyak tanggal belum tercatat |
| `Klasifikasi` / `Klasifikasi_1` | 986 / 241 kode | — | — | — | Diimpor ke `klasifikasi_surats` sebagai referensi resmi & *enum* AI |

---

## 3. Fungsionalitas yang Dipindahkan ke Dokter V

1. **4 Mode Penomoran (`AgendaSuratService`)**: `auto` (urut / sisipan `.1/.2`), `reserve` (tag/booking slot tanggal tertentu), `claim_reserved` (klaim slot di-tag), dan `manual` (anti-duplikat).
2. **AI-Assisted Klasifikasi Arsip & Unit (`KlasifikasiSuratAdvisorService` + `KlasifikasiSuggestion`)**: memilih dari kode resmi `klasifikasi_surats` berbasis `perihal` + `tujuan` + `pembuat` dengan validasi ketat (*readonly DTO*) & fallback deterministik.
3. **Pembatalan Aman Audit (*Soft Cancel*)**: nomor batal ditandai `status = BATAL` beserta alasannya tanpa dihapus.
4. **Sinkronisasi Idempoten Arsip Google Sheet (`agenda-surat:sync-gsheet`)**: `php artisan agenda-surat:sync-gsheet --year=2026 [--dry-run] [--json]` (batch `upsert()` per 250 baris).
5. **Integrasi End-to-End**: `ST`/`SPD`/`SPK`/`BAST` terkunci `DB::transaction()` + `lockForUpdate()`, `SK KPA` dikunci lewat **`+ No. SK KPA`**, dan `Kuitansi`/`Daftar Nominatif` otomatis menarik nomor terdaftar.

---

## 4. Keputusan Cut-Off 1 Januari 2027 (SSOT Dokter V)

- **Mulai 1 Januari 2027** (`SATKER_AGENDA_CUTOFF_DATE=2027-01-01`), **Dokter V menjadi satu-satunya sumber nomor resmi (*Single Source of Truth*)** untuk seluruh register (`Surat Keluar Dinas`, `SK KPA`, `SK Kepala`, `Surat Pesanan`, `ST`, `SPD`, `SPK`, `BAST`).
- **Google Sheet `1kbvTnpEwlyt6HbtIlD7at-Eg7zgTUt7GUHP9uJx2wgA` dibekukan sebagai arsip historis s.d. TA 2026** (tidak ada *two-way sync* agar bebas konflik/duplikat nomor).
- **Aksi `Sync Arsip GSheet`** dibatasi untuk tahun arsip `< 2027` (mencegah tarikan GSheet menimpa operasional 2027+).
- **Aksi `Ekspor Excel`** disediakan langsung di menu *Agenda & Nomor Surat* agar Tata Usaha tetap bisa mengunduh rekap `.xlsx` per tahun kapan saja.
- Nomor mulai **`001`** otomatis reset pada `1 Januari 2027` (`where('tahun', 2027)`), sementara data TA 2026 tetap utuh sebagai arsip & referensi.

---

## 5. Checklist Go-Live 1 Januari 2027

1. Pastikan sinkronisasi akhir arsip GSheet TA 2026 sudah dijalankan (`php artisan agenda-surat:sync-gsheet --year=2026`).
2. Umumkan ke seluruh tim bahwa mulai 1 Januari 2027 booking nomor dilakukan di Dokter V (*Agenda & Nomor Surat* atau langsung dari *Alur End-to-End*).
3. Ubah izin Google Sheet TA 2026 menjadi *View Only* agar tidak ada penomoran ganda.
4. Perbarui SOP `procedures.md` Bagian 5 di repositori Knowledge Base sesuai cut-off.
