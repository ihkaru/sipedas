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

1. **4 Mode Penomoran (`AgendaSuratService`)**:
   - `auto`: urut kronologis, atau **sisipan otomatis (`.1`, `.2`)** bila tanggal lebih awal dari nomor terakhir.
   - `reserve`: **Tag / Booking slot** pada tanggal tertentu (`status = RESERVED`).
   - `claim_reserved`: mengklaim slot `RESERVED` menjadi `TERPAKAI` dengan jejak pengklaim & waktu klaim.
   - `manual`: input nomor manual / nomor lama GSheet dengan validasi anti-duplikat.
2. **AI-Assisted Klasifikasi Arsip & Unit (`KlasifikasiSuratAdvisorService`)**:
   - Mengambil top-20 kandidat resmi dari tabel `klasifikasi_surats` lalu meminta AI memilih via *strict JSON Schema `enum`* (mustahil mengarang kode fiktif), dengan fallback deterministik.
3. **Pembatalan Aman Audit (*Soft Cancel*)**:
   - Nomor yang batal ditandai `status = BATAL` beserta alasannya — **tidak dihapus** agar urutan buku agenda utuh.
4. **Sinkronisasi Idempoten Google Sheet (`agenda-surat:sync-gsheet`)**:
   - Perintah CLI: `php artisan agenda-surat:sync-gsheet --year=2026 [--dry-run] [--json]`
   - Atau tombol **`Sync GSheet Agenda`** pada halaman *Agenda & Nomor Surat* Filament.
   - Menggunakan `external_ref = gsheet:<tab>:row:<n>` sehingga aman dijalankan berulang tanpa duplikasi dan tanpa menyentuh baris asli Dokter V.
5. **Integrasi End-to-End (`ProgressRangkaian` & `SkKpaHonorService`)**:
   - Tombol **`Ambil / Tag Nomor Surat`** di header Alur End-to-End (tertaut ke `kegiatan_manmit_id`).
   - Tombol **`+ No. SK KPA` / `Ganti No. SK`** di kartu Honor Mitra (`honor_id`). PDF SK KPA otomatis menarik nomor dan tanggal penetapan dari register tersebut.
