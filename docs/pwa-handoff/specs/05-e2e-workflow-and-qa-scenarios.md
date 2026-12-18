# Alur End-to-End Dokter V (Desktop ↔ PWA) & Skenario Uji (`QA-01`–`QA-12`)

> [!NOTE] **Ringkasan Self-Contained untuk Pemeriksaan Alur & Tim Frontend**
> Dokumen ini merangkum alur operasional menyeluruh **Dokter V Desktop (Filament)** dan **PWA Mobile (`dokterv.dvlpid.my.id`)** dari perencanaan kegiatan hingga pencairan — mencakup **2 pintu masuk** (Matriks Translok vs ST Bersama/Non-Matriks) serta **4 fase waktu** (Pra-Lapangan, Saat di Lapangan, Pasca Lapangan, Verifikasi & Pencairan).

---

## 1. Alur End-to-End Menyeluruh (2 Pintu Masuk, 4 Fase Waktu)

```mermaid
flowchart TD
    subgraph F0["1. PRA-LAPANGAN — Perencanaan & Penerbitan ST"]
        D0["Desktop: PJ Buat Rangkaian & Kegiatan<br/>(Invarian 1 Kegiatan = 1 Jenis ST)"] --> D1{"Pilih Jalur Penugasan"}
        D1 -- "Jalur 1: Matriks Translok<br/>(has_translok=Ya)" --> M0["Desktop: Isi Matriks Kuota Pegawai/Mitra<br/>(Excel Paste / Tarik Manmit)"]
        M0 --> M1["Mitra: Desktop Ajukan ST Mitra<br/>(Per Mitra / ST Bersama per Lokasi)"]
        M0 --> P1["Pegawai: PWA /alokasi-translok/:id<br/>(Pilih Tanggal, Lokasi, Transportasi)"]
        D1 -- "Jalur 2: ST Bersama / Non-Matriks<br/>(Pelatihan Hotel, Luar Kota, Rapat, Zoom)" --> B1["Desktop: PJ Klik Ajukan ST Bersama<br/>(Matriks / Manmit / Paste Excel Campuran / Manual)"]
        P1 --> AP["Persetujuan ST<br/>(NON_SPPD Auto-Approve | SPPD: Setujui Grup / Quick WA)"]
        M1 --> AP
        B1 --> AP
    end

    subgraph F1["2. SAAT DI LAPANGAN — Aksi Cepat di HP (PWA)"]
        AP --> H0["Beranda PWA (/):<br/>upcoming_jadwals + upcoming_penugasans"]
        H0 --> V1["SPPD: 1-Tap Visum Dicap<br/>(/jadwal-translok/:id)<br/>(Hentikan Reminder H-0 Siang)"]
        H0 --> PH["Semua Perjadin/Translok:<br/>Ambil Foto GPS di Lokasi<br/>(/penugasan/:id/laporan?tab=foto)"]
    end

    subgraph F2["3. PASCA LAPANGAN — Laporan & Pengajuan Pencairan (PWA)"]
        V1 --> LP["Tab Laporan (/laporan -> /penugasan/:id/laporan)<br/>1 Laporan per Pegawai (Isi Harian/Periodik + AI Polish + PDF F4)"]
        PH --> LP
        LP --> DL{"Cek Tenggat 1 Bulan<br/>(No-Overflow dari tgl_akhir_tugas)"}
        DL -- "Tepat Waktu" --> SB["Ajukan Pencairan -> Catat diajukan_pencairan_at"]
        DL -- "Terlambat >1 Bulan" --> SP["Isi Alasan + Cetak & Upload SPTJM -> MENUNGGU_PPK"]
    end

    subgraph F3["4. VERIFIKASI & PENCAIRAN — PPK, PJ, & Keuangan"]
        SP --> PPK["PWA /dispensasi (atau Desktop):<br/>PPK Setujui / Tolak Dispensasi"]
        PPK --> CL["PWA / Desktop: PJ / Bendahara Tandai Dikumpulkan (collect)"]
        SB --> CL
        CL --> FIN["Backend Atomik:<br/>Isi diajukan_pencairan_at (jika kosong) & Status ST -> DIKUMPULKAN<br/>(Lanjut Verifikasi Sipancong di Desktop)"]
    end
```

---

## 2. Perbedaan Fokus PWA: Saat di Lapangan vs Pasca Lapangan

| Fase di Lapangan | Kebutuhan Utama Pengguna | Layar & Fitur PWA yang Diprioritaskan |
| :--- | :--- | :--- |
| **Saat di Lapangan** *(sinyal terbatas, butuh cepat)* | Bukti kehadiran fisik & cap desa/instansi tidak tertinggal. | **Beranda (`/`)** kartu hari ini → **1-Tap Visum Dicap** (`/jadwal-translok/:id`, khusus `requires_visum=true`) dan **Kamera Foto GPS** (`/penugasan/:id/laporan?tab=foto`) dengan kompresi otomatis `<1.5 MB`. |
| **Pasca Lapangan** *(di kantor/rumah, fokus kelengkapan)* | Menyusun narasi kegiatan, mencetak laporan, & memastikan pencairan sebelum batas 1 bulan. | **Tab Laporan (`/laporan`)** default `scope=mine&perjadin_only=true` → **Form Laporan** (Isi harian/periodik, AI *polish*, cetak PDF F4) → **Pencairan & SPTJM** → **PJ Collect** (`/jadwal?scope=pj`) → **PPK Dispensasi** (`/dispensasi`). |

---

## 3. Matriks Perilaku per Jenis ST & Jalur di PWA

| Jenis Kegiatan / ST | Pintu Masuk | Muncul di Beranda PWA (`/` ) | Visum & SPD | Transportasi | Laporan di PWA (`/laporan`) | PDF Cetak |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| **PDK Matriks** (`has_translok=Ya`) | PWA `/alokasi-translok/:id` | Ya (`upcoming_jadwals`) | **Ya** (`requires_visum=true`) | Wajib (kecuali `TANPA_LOKASI`) | **Ya** (1 laporan per ST) | `/cetak/penugasan/{id}` |
| **PDK ST Bersama** (`has_translok=Ya/Tidak`) | Desktop `Ajukan ST Bersama` | Ya (`upcoming_penugasans` jika non-jadwal) | **Ya** | Sesuai pilihan saat pengajuan | **Ya** (**1 laporan per Pegawai**) | `url_cetak_efektif` (`penugasan-bersama`) |
| **Paket Meeting (Hotel)** | Desktop `Ajukan ST Bersama` | Ya (`upcoming_penugasans`) | **Ya** | Wajib (default `KENDARAAN_UMUM`) | **Ya** (**1 laporan per Pegawai**) | `url_cetak_efektif` (`penugasan-bersama`) |
| **Perjadin Luar Kota** | Desktop `Pengajuan` / `ST Bersama` | Ya (`upcoming_penugasans`) | **Ya** | Wajib | **Ya** (1 laporan per Pegawai) | `url_cetak_efektif` |
| **`NON_SPPD` Ber-Translok** | PWA `/alokasi-translok/:id` | Ya (`upcoming_jadwals`) | **Tidak** (`requires_visum=false`, tanpa SPD/teks visum) | **`null`** (disembunyikan) | **Ya** (template tanpa teks visum) | `url_cetak_efektif` |
| **`NON_SPPD` Tanpa Translok** *(Zoom/Rapat)* | Desktop `ST Bersama` / `Pengajuan` | Tidak (hanya perjadin/translok di Beranda) | **Tidak** | **`null`** | Tersembunyi default; muncul jika toggle **Tampilkan Non-SPPD** aktif | `url_cetak_efektif` |
| **Hybrid (Zoom + Hotel)** | 2 `Kegiatan` dalam 1 `Rangkaian` | Hanya sesi Hotel / ber-translok | Mengikuti jenis ST per sesi | Mengikuti jenis ST per sesi | Sesi Hotel muncul di `perjadin_only=true` | Terpisah per sesi kegiatan |

---

## 4. Siklus Status & Sinkronisasi

| Entitas | Kolom / Nilai Status | Makna Operasional |
| :--- | :--- | :--- |
| `riwayat_pengajuans` | `DIKIRIM` → `PERLU_REVISI` / `DITOLAK` / `DISETUJUI` → `DICETAK` → `DIKUMPULKAN` → `DICAIRKAN` | Siklus hidup resmi Surat Tugas & SPPD. |
| `jadwal_transloks` | `sudah_dikumpulkan` (`false` / `true`) | Status penerimaan berkas fisik per tanggal translok oleh PJ/Bendahara. |
| `laporan_perjadins` | `status` (`belum_dibuat` / `draft` / `selesai`) | Kesiapan isi laporan & dokumentasi foto GPS. |
| `kepatuhan_tenggat` | `status_tenggat` (`AMAN` / `MENDEKATI_BATAS` / `TERLAMBAT` / `SELESAI_DIAJUKAN`) | Kepatuhan batas 1 bulan (*no-overflow*) dari `tgl_akhir_tugas`. |
| `laporan_perjadins` | `status_dispensasi` (`NONE` / `MENUNGGU_PPK` / `DISETUJUI` / `DITOLAK`) | Status persetujuan PPK untuk pengajuan yang melewati batas 1 bulan. |

---

## 5. Peta Ringkas Pengingat WhatsApp (`T1`–`T9`) → Deep-Link PWA

| Kode | Pemicu / Jadwal | Target Penerima | Rute PWA Tujuan |
| :--- | :--- | :--- | :--- |
| `T1` | Tombol batch PJ di Matriks Alokasi | Pegawai | `/alokasi-translok/:id` |
| `T2` | Digest pagi `08:00` hari kerja (kuota belum penuh) | Pegawai | `/alokasi-translok/:id` |
| `T3` | `H-1` `15:30` hari kerja terakhir sebelum tugas | Pegawai | `/jadwal-translok/:id` |
| `T4a` | `H-0` `07:00` ceklist pagi sebelum berangkat | Pegawai | `/jadwal-translok/:id` |
| `T4b` | `H-0` `14:00` ceklist siang (dilewati bila `visum_dicap_at` terisi) | Pegawai | `/penugasan/:id/laporan?tab=foto` |
| `T5`, `T6`, `T8` | Digest `08:00` hari kerja (`H+1`, `H+3+`, `H-7/H-3/H-1` tenggat 1 bulan) | Pegawai | `/penugasan/:id/laporan` |
| `T7` | Rekap PJ (`08:30` Senin/Kamis) & tombol **Ingatkan** manual (`cooldown` 24 jam) | PJ / Pegawai | `/jadwal-translok/:id` |
| `T9` | Event pengajuan terlambat (`MENUNGGU_PPK`) & keputusan PPK | PPK / Pegawai | `/dispensasi` / `/penugasan/:id/laporan` |

---

## 6. Edge Cases Kritis & Catatan Perilaku Kontrak

1. **Invarian `1 Kegiatan = 1 Jenis ST`**: Jenis ST sudah dikunci pada level `Kegiatan` di Desktop; PWA **tidak** menyediakan dropdown pemilih jenis ST saat mengisi jadwal dan hanya menampilkan label read-only `jenis_surat_tugas_label` (+ `rangkaian_nama` bila ada).
2. **Isolasi `scope=mine` vs `scope=pj` pada `/api/pwa/penugasan`**: Secara default `scope=mine` hanya mengembalikan tugas dengan `nip = user` sehingga PJ yang mengajukan ST Bersama untuk 40+ Mitra/Pegawai lain **tidak** kebanjiran tugas orang lain di tab Laporan pribadinya. Gunakan `scope=pj` untuk memantau tim, atau `include_submitted=true` jika perlu melihat daftar pengajuan buatan sendiri.
3. **ST Bersama = 1 Laporan per Pegawai**: Meski 1 ST Bersama (`is_surat_tugas_bersama = true`, `grup_member_count > 1`) mencakup banyak orang dengan 1 PDF cetak (`dokumen.surat_tugas.url_cetak_efektif`), setiap Pegawai tetap mengisi & mengajukan laporan perjadin atas `penugasan.id` miliknya sendiri.
4. **Anti-Dobel-Translok Lintas Jenis**: Pegawai diblokir per tanggal kalender lintas semua ST SPPD dan `NON_SPPD` pada kegiatan ber-`has_translok=true`. Gunakan `disabled_dates`, `occupied_dates`, dan `libur_dates` dari `GET /api/pwa/alokasi-translok/{id}` — jangan menghitung hari libur secara manual di klien.
5. **Backdate Diizinkan**: Tanggal lampau dalam rentang `[tgl_awal_perjadin, tgl_akhir_perjadin]` valid selama tidak masuk `disabled_dates`.
6. **Mode Monitoring (`enforce_kuota_translok = false`)**: Tampilkan banner informasi bahwa kuota bersifat estimasi; jangan memblokir tampilan hanya karena kuota terlihat penuh.
7. **Aturan `NON_SPPD` & `TANPA_LOKASI`**:
   - Bila `requires_visum === false` (`NON_SPPD`), `libur_dates` bernilai `[]`, `nomor_spd` bernilai `null`, `permissions.can_mark_visum_stamped` selalu `false`, dan UI **dilarang** menampilkan kata `"visum"`, `"cap desa"`, atau `"SPD"`.
   - Bila `requires_transportasi === false` (`NON_SPPD` atau `level_lokasi_pegawai === LEVEL_PENUGASAN_TANPA_LOKASI`), sembunyikan dropdown transportasi dan kirim `null` (default `level_lokasi_pegawai` adalah `LEVEL_PENUGASAN_KECAMATAN`).
8. **ST Multi-Hari Dikumpulkan Sebagian**: `POST /jadwal-translok/{id}/collect` pada 1 tanggal tidak memajukan status ST sampai seluruh tanggal aktif pada ST tersebut berstatus `sudah_dikumpulkan = true`.
9. **Batas 1 Bulan No-Overflow & SPTJM**: Saat `kepatuhan_tenggat.is_terlambat === true`, form pengajuan pencairan wajib meminta `alasan_keterlambatan` dan lampiran `sptjm_file` (dengan tombol cetak template `/cetak/laporan-perjadin/{id}/sptjm`).
10. **Catatan Perilaku Kontrak API Saat Ini**:
    - `PATCH /api/pwa/jadwal-translok/{id}/reschedule` hanya mengubah `tanggal` (lokasi & transportasi tetap).
    - `POST /api/pwa/jadwal-translok/{id}/visum-stamped` bersifat satu arah (belum ada endpoint *undo*).
    - `DELETE /api/pwa/penugasan/{id}/laporan-perjadin/photos` membaca JSON body `{"path": "..."}`.

---

## 7. Skenario Uji End-to-End Staging (`https://admin-stg.dvlpid.my.id`)

Environment staging sudah diisi data dummy terisolasi berawalan **`[QA]`** (merujuk master wilayah & koordinat Kabupaten Mempawah, dengan notifikasi WhatsApp dimatikan):

- **3 Akun Uji Khusus Staging** *(password dikelola terpisah oleh admin staging dan **tidak** disimpan di repositori ini)*:
  - `qa.pegawai@stg.dokterv.local` — Pegawai (`is_pj_kegiatan=false`, `is_global_monitor=false`, `can_approve_dispensasi=false`)
  - `qa.pj@stg.dokterv.local` — PJ Kegiatan (`is_pj_kegiatan=true`, `is_global_monitor=false`, `can_approve_dispensasi=false`)
  - `qa.ppk@stg.dokterv.local` — PPK (`is_global_monitor=true`, `can_approve_dispensasi=true`)
  - *Catatan SSO rIDM*: Ketiga akun `qa.*@stg.dokterv.local` adalah akun **login email/password lokal staging** (tidak terdaftar di rIDM). Untuk menguji tombol **Masuk dengan SSO BPS (rIDM)**, gunakan akun rIDM BPS pribadi yang email-nya sudah terdaftar di Dokter V.
- **4 Kegiatan `[QA]`**:
  1. `[QA] Identifikasi Rumah Tangga Sampel SPKRT 2027 Triwulan I` (SPPD Dalam Kota, level Desa/Kelurahan, `enforce_kuota_translok=true`)
  2. `[QA] Pengawasan Updating Ubinan Palawija SR 1 - 2027` (SPPD Dalam Kota, level Kecamatan, `enforce_kuota_translok=false`)
  3. `[QA] Pemeriksaan Lapangan Angkutan Laut Simoppel 2026 (Non-SPPD)` (`NON_SPPD`, level Nama Tempat)
  4. `[QA] Pendataan Survei Khusus Lembaga Non Profit (SKLNP) 2026` (SPPD Dalam Kota, periode >1 bulan lalu untuk uji SPTJM & PPK)

### Checklist Skenario `QA-01` s.d. `QA-12`

| Kode | Aktor | Skenario & Endpoint Kunci | Hasil yang Diharapkan |
| :--- | :--- | :--- | :--- |
| `QA-01` | Pegawai | Login di `/login` + cek `GET /api/pwa/dashboard` & `403` guard | `belum_dibuat=1`, `draft=1`, `mendekati_batas=1`, `terlambat=1`, `menunggu_dispensasi_ppk=1`; `scope=all` & `/dispensasi` diblokir `403`. |
| `QA-02` | Pegawai | Buka `/alokasi-translok/:id` kegiatan **Ubinan** | Banner mode monitoring tampil; dropdown Kecamatan terisi; `occupied_dates` berisi tanggal yang sudah dipakai di kegiatan lain; coba kirim tanggal bentrok memicu `422`. |
| `QA-03` | Pegawai | Ajukan 2 tanggal berurutan + 1 tanggal terpisah di **SPKRT** | Pratinjau klien & respons server membentuk **2 Surat Tugas** terpisah; kuota terpakai bertambah. |
| `QA-04` | Pegawai | Buka jadwal SPKRT berstatus `DIKIRIM` → **Ubah Tanggal** (`reschedule`) & **Batalkan** (`DELETE`) | Tombol muncul hanya saat `DIKIRIM`/`PERLU_REVISI` ST 1 hari; setelah dibatalkan kuota kembali. |
| `QA-05` | Pegawai | Buka jadwal SPKRT berstatus `DISETUJUI` hari ini → tap **Visum Dicap** *(lakukan sebelum `QA-08`)* | `visum_dicap_at` terisi, `permissions.can_mark_visum_stamped` berubah menjadi `false`. |
| `QA-06` | Pegawai | Buka jadwal **Simoppel (`NON_SPPD`)** belum kumpul | UI tidak menampilkan kata visum/SPD/tombol Visum Dicap & menyembunyikan transportasi; badge `MENDEKATI_BATAS` tampil. |
| `QA-07` | Pegawai | Buka `/penugasan/:id/laporan?tab=foto` jadwal SPKRT `DICETAK` → upload foto GPS, rapikan AI (`use_ai`), simpan draf/final, cetak PDF | Foto terkompresi <1.5 MB terunggah dengan koordinat; hapus foto via `DELETE /photos`; link `/cetak/laporan-perjadin/{id}?format=pdf` terbuka. |
| `QA-08` | PJ | Login `qa.pj` → buka `/jadwal?scope=pj` & `/alokasi-translok` (`scope=mine` vs `scope=pj`) → tap **Ingatkan** & **Dikumpulkan** pada jadwal Simoppel | `scope=pj` menampilkan semua jadwal kegiatan yang dipimpinnya; `collect` menutup tunggakan dan memajukan status ST menjadi `DIKUMPULKAN`. |
| `QA-09` | Pegawai | Buka jadwal **SKLNP** yang `TERLAMBAT` & `status_dispensasi=NONE` → cetak SPTJM, isi alasan, unggah SPTJM, **Ajukan Pencairan** | Tanpa alasan/file ditolak `422`; setelah submit `status_dispensasi` menjadi `MENUNGGU_PPK`. |
| `QA-10` | PPK | Login `qa.ppk` → buka `/dispensasi` → lihat `sptjm_file_url` → putuskan **Setujui** / **Tolak** pada pengajuan SKLNP `MENUNGGU_PPK` | Antrean berkurang dari `Menunggu PPK` dan berpindah ke tab `Disetujui` / `Ditolak`. |
| `QA-11` | Pegawai | Buat ST Bersama `Paket Meeting` / `Luar Kota` (`has_translok=Tidak`) di Desktop → buka PWA Beranda & Laporan | Tugas muncul di `upcoming_penugasans` Beranda (tanpa duplikasi di `upcoming_jadwals`), badge `ST Bersama (N org)` tampil, tombol cetak mengarah ke `url_cetak_efektif`, dan laporan diisi mandiri per Pegawai. |
| `QA-12` | PJ | PJ mengajukan ST Bersama campuran (`Pegawai + Mitra`) di Desktop → buka tab `/laporan` (`scope=mine`) vs `/jadwal?scope=pj` | `scope=mine` hanya menampilkan baris milik PJ (`nip = PJ`) dan tidak membanjiri daftar dengan baris Mitra/Pegawai lain; `scope=pj` tetap menampilkan tim. |

*Catatan Pemeliharaan Staging*: Admin staging dapat mereset seluruh data `[QA]` kapan saja dengan menjalankan ulang `StagingTranslokQaSeeder` di environment staging tanpa memengaruhi data pegawai atau kegiatan lain.
