# Alur End-to-End Matriks Translok & Skenario Uji Staging (`QA-01`–`QA-10`)

> [!NOTE] **Ringkasan Self-Contained untuk Tim Frontend**
> Dokumen ini merangkum alur operasional lengkap Matriks Translok (disinkronkan dari `docs/WORKFLOW_TRANSLOK_PERJADIN.md` pada repositori backend Dokter V) agar paket `docs/pwa-handoff/` dapat berdiri sendiri saat disalin ke repositori PWA terpisah.

---

## 1. Alur End-to-End 7 Tahap (Desktop Filament ↔ PWA Mobile)

```mermaid
flowchart TD
    T1["1. Desktop Filament: PJ Buat Kegiatan & Matriks Kuota Alokasi"] --> T2{"2. Jenis Petugas?"}
    T2 -- "Mitra" --> M1["2A. Desktop Filament: PJ Ajukan ST Mitra (Full Periode)"]
    T2 -- "Pegawai" --> P1["2B. PWA Mobile: Pegawai Pilih Tanggal, Lokasi, & Transportasi"]
    P1 --> T3["3. Backend Otomatis: Cek Kuota & Anti-Dobel per Tanggal; Berurutan Gabung 1 ST, Terpisah Pecah ST"]
    M1 --> T4["4. Approval: st_approval_mode (SPPD) / Auto-Approve (NON_SPPD)"]
    T3 --> T4
    T4 --> T5["5. PWA Mobile: Turun Lapangan -> 1-Tap Visum Dicap (SPPD), Foto GPS, & Laporan Perjadin"]
    T5 --> T6{"6. PWA Mobile: Ajukan Pencairan (Batas 1 Bulan No-Overflow)"}
    T6 -- "Tepat Waktu" --> C1["Catat diajukan_pencairan_at"]
    T6 -- "Terlambat >1 Bulan" --> L1["Wajib Alasan + Cetak/Upload SPTJM -> PPK Putuskan Dispensasi (/dispensasi)"]
    L1 --> T7["7. PWA / Desktop: PJ atau Bendahara Tandai Sudah Dikumpulkan (collect)"]
    C1 --> T7
    T7 --> FIN["Backend Otomatis: Isi diajukan_pencairan_at (jika kosong) & Status ST -> DIKUMPULKAN (Lanjut Sipancong Desktop)"]
```

---

## 2. Siklus Status & Sinkronisasi

| Entitas | Kolom / Nilai Status | Makna Operasional |
| :--- | :--- | :--- |
| `riwayat_pengajuans` | `DIKIRIM` → `PERLU_REVISI` / `DITOLAK` / `DISETUJUI` → `DICETAK` → `DIKUMPULKAN` → `DICAIRKAN` | Siklus hidup resmi Surat Tugas & SPPD. |
| `jadwal_transloks` | `sudah_dikumpulkan` (`false` / `true`) | Status penerimaan berkas fisik per tanggal translok oleh PJ/Bendahara. |
| `laporan_perjadins` | `status` (`belum_dibuat` / `draft` / `selesai`) | Kesiapan isi laporan & dokumentasi foto GPS. |
| `kepatuhan_tenggat` | `status_tenggat` (`AMAN` / `MENDEKATI_BATAS` / `TERLAMBAT` / `SELESAI_DIAJUKAN`) | Kepatuhan batas 1 bulan (*no-overflow*) dari `tgl_akhir_tugas`. |
| `laporan_perjadins` | `status_dispensasi` (`NONE` / `MENUNGGU_PPK` / `DISETUJUI` / `DITOLAK`) | Status persetujuan PPK untuk pengajuan yang melewati batas 1 bulan. |

---

## 3. Peta Ringkas Pengingat WhatsApp (`T1`–`T9`) → Deep-Link PWA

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

## 4. Edge Cases Kritis & Catatan Perilaku Kontrak

1. **Anti-Dobel-Translok Lintas Jenis**: Pegawai diblokir per tanggal kalender lintas semua ST SPPD dan `NON_SPPD` pada kegiatan ber-`has_translok=true`. Gunakan `disabled_dates`, `occupied_dates`, dan `libur_dates` dari `GET /api/pwa/alokasi-translok/{id}` — jangan menghitung hari libur secara manual di klien.
2. **Backdate Diizinkan**: Tanggal lampau dalam rentang `[tgl_awal_perjadin, tgl_akhir_perjadin]` valid selama tidak masuk `disabled_dates`.
3. **Mode Monitoring (`enforce_kuota_translok = false`)**: Tampilkan banner informasi bahwa kuota bersifat estimasi; jangan memblokir tampilan hanya karena kuota terlihat penuh.
4. **Aturan `NON_SPPD`**: `libur_dates` bernilai `[]`, `nomor_spd` bernilai `null`, `permissions.can_mark_visum_stamped` selalu `false`, dan UI **dilarang** menampilkan kata `"visum"`, `"cap desa"`, atau `"SPD"`.
5. **ST Multi-Hari Dikumpulkan Sebagian**: `POST /jadwal-translok/{id}/collect` pada 1 tanggal tidak memajukan status ST sampai seluruh tanggal aktif pada ST tersebut berstatus `sudah_dikumpulkan = true`.
6. **Batas 1 Bulan No-Overflow & SPTJM**: Saat `kepatuhan_tenggat.is_terlambat === true`, form pengajuan pencairan wajib meminta `alasan_keterlambatan` dan lampiran `sptjm_file` (dengan tombol cetak template `/cetak/laporan-perjadin/{id}/sptjm`).
7. **Catatan Perilaku Kontrak API Saat Ini**:
   - `PATCH /api/pwa/jadwal-translok/{id}/reschedule` hanya mengubah `tanggal` (lokasi & transportasi tetap).
   - `POST /api/pwa/jadwal-translok/{id}/visum-stamped` bersifat satu arah (belum ada endpoint *undo*).
   - `DELETE /api/pwa/penugasan/{id}/laporan-perjadin/photos` membaca JSON body `{"path": "..."}`.

---

## 5. Skenario Uji End-to-End Staging (`https://admin-stg.dvlpid.my.id`)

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

### Checklist Skenario `QA-01` s.d. `QA-10`

| Kode | Aktor | Skenario & Endpoint Kunci | Hasil yang Diharapkan |
| :--- | :--- | :--- | :--- |
| `QA-01` | Pegawai | Login di `/login` + cek `GET /api/pwa/dashboard` & `403` guard | `belum_dibuat=1`, `draft=1`, `mendekati_batas=1`, `terlambat=1`, `menunggu_dispensasi_ppk=1`; `scope=all` & `/dispensasi` diblokir `403`. |
| `QA-02` | Pegawai | Buka `/alokasi-translok/:id` kegiatan **Ubinan** | Banner mode monitoring tampil; dropdown Kecamatan terisi; `occupied_dates` berisi tanggal yang sudah dipakai di kegiatan lain; coba kirim tanggal bentrok memicu `422`. |
| `QA-03` | Pegawai | Ajukan 2 tanggal berurutan + 1 tanggal terpisah di **SPKRT** | Pratinjau klien & respons server membentuk **2 Surat Tugas** terpisah; kuota terpakai bertambah. |
| `QA-04` | Pegawai | Buka jadwal SPKRT berstatus `DIKIRIM` → **Ubah Tanggal** (`reschedule`) & **Batalkan** (`DELETE`) | Tombol muncul hanya saat `DIKIRIM`/`PERLU_REVISI` ST 1 hari; setelah dibatalkan kuota kembali. |
| `QA-05` | Pegawai | Buka jadwal SPKRT berstatus `DISETUJUI` hari ini → tap **Visum Dicap** *(lakukan sebelum `QA-08`)* | `visum_dicap_at` terisi, `permissions.can_mark_visum_stamped` berubah menjadi `false`. |
| `QA-06` | Pegawai | Buka jadwal **Simoppel (`NON_SPPD`)** belum kumpul | UI tidak menampilkan kata visum/SPD/tombol Visum Dicap; badge `MENDEKATI_BATAS` tampil. |
| `QA-07` | Pegawai | Buka `/penugasan/:id/laporan?tab=foto` jadwal SPKRT `DICETAK` → upload foto GPS, rapikan AI (`use_ai`), simpan draf/final, cetak PDF | Foto terkompresi <1.5 MB terunggah dengan koordinat; hapus foto via `DELETE /photos`; link `/cetak/laporan-perjadin/{id}?format=pdf` terbuka. |
| `QA-08` | PJ | Login `qa.pj` → buka `/jadwal?scope=pj` & `/alokasi-translok` (`scope=mine` vs `scope=pj`) → tap **Ingatkan** & **Dikumpulkan** pada jadwal Simoppel | `scope=pj` menampilkan semua jadwal kegiatan yang dipimpinnya; `collect` menutup tunggakan dan memajukan status ST menjadi `DIKUMPULKAN`. |
| `QA-09` | Pegawai | Buka jadwal **SKLNP** yang `TERLAMBAT` & `status_dispensasi=NONE` → cetak SPTJM, isi alasan, unggah SPTJM, **Ajukan Pencairan** | Tanpa alasan/file ditolak `422`; setelah submit `status_dispensasi` menjadi `MENUNGGU_PPK`. |
| `QA-10` | PPK | Login `qa.ppk` → buka `/dispensasi` → lihat `sptjm_file_url` → putuskan **Setujui** / **Tolak** pada pengajuan SKLNP `MENUNGGU_PPK` | Antrean berkurang dari `Menunggu PPK` dan berpindah ke tab `Disetujui` / `Ditolak`. |

*Catatan Pemeliharaan Staging*: Admin staging dapat mereset seluruh data `[QA]` kapan saja dengan menjalankan ulang `StagingTranslokQaSeeder` di environment staging tanpa memengaruhi data pegawai atau kegiatan lain.
