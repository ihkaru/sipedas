# Alur End-to-End Dokter V (Desktop ↔ PWA) & Skenario Uji (`QA-01`–`QA-14`)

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
        H0 --> V1["requires_visum=true<br/>(SPPD & NON_SPPD Ber-Translok):<br/>1-Tap Visum Dicap (/jadwal-translok/:id)<br/>(Hentikan Reminder H-0 Siang)"]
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
        CL --> FIN["Backend Atomik:<br/>Isi diajukan_pencairan_at (jika kosong) & Status ST -> DIKUMPULKAN<br/>(Lanjut Verifikasi Pembayaran di Desktop)"]
    end
```

---

## 2. Perbedaan Fokus PWA: Saat di Lapangan vs Pasca Lapangan

| Fase di Lapangan | Kebutuhan Utama Pengguna | Layar & Fitur PWA yang Diprioritaskan |
| :--- | :--- | :--- |
| **Saat di Lapangan** *(sinyal terbatas, butuh cepat)* | Bukti kehadiran fisik & cap desa/instansi tidak tertinggal tanpa beban administrasi. | **FAB Foto (`1 tap`) → `/kamera`** (foto ber-timestamp & GPS otomatis → antrean offline IndexedDB → S3 bucket `dokterv`; tanpa memilih ST dulu) & **1-Tap Visum Dicap** (`/jadwal-translok/:id`, khusus `requires_visum=true`). |
| **Pasca Lapangan** *(di kantor/rumah, fokus kelengkapan)* | Menghubungkan foto ke ST, menyusun narasi kegiatan, mencetak laporan, & memastikan pencairan sebelum batas 1 bulan. | **Inbox Foto (`/foto-lapangan`)** (link foto S3 ke ST dengan saran tanggal/wilayah) → **Tab Laporan (`/laporan`)** → **Form Laporan** (harian/periodik, AI *polish*, PDF F4) → **Pencairan & SPTJM** → **PJ Collect** (`/jadwal?scope=pj`) → **PPK Dispensasi** (`/dispensasi`). |

---

## 3. Matriks Perilaku per Jenis ST & Jalur di PWA

| Jenis Kegiatan / ST | Pintu Masuk | Muncul di Beranda PWA (`/` ) | Visum (`requires_visum`) | SPD (`requires_spd`) | Transportasi | Laporan di PWA (`/laporan`) | PDF Cetak |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| **PDK Matriks** (`has_translok=Ya`) | PWA `/alokasi-translok/:id` | Ya (`upcoming_jadwals`) | **Ya (`true`)** | **Ya (`true`)** | Wajib (kecuali `TANPA_LOKASI`) | **Ya** (1 laporan per ST) | `/cetak/penugasan/{id}` |
| **PDK ST Bersama** (`has_translok=Ya/Tidak`) | Desktop `Ajukan ST Bersama` | Ya (`upcoming_penugasans` jika non-jadwal) | **Ya (`true`)** | **Ya (`true`)** | Sesuai pilihan saat pengajuan | **Ya** (**1 laporan per Pegawai**) | `url_cetak_efektif` (`penugasan-bersama`) |
| **Paket Meeting (Hotel)** | Desktop `Ajukan ST Bersama` | Ya (`upcoming_penugasans`) | **Ya (`true`)** | **Ya (`true`)** | Wajib (default `KENDARAAN_UMUM`) | **Ya** (**1 laporan per Pegawai**) | `url_cetak_efektif` (`penugasan-bersama`) |
| **Perjadin Luar Kota** | Desktop `Pengajuan` / `ST Bersama` | Ya (`upcoming_penugasans`) | **Ya (`true`)** | **Ya (`true`)** | Wajib | **Ya** (1 laporan per Pegawai) | `url_cetak_efektif` |
| **`NON_SPPD` Ber-Translok** (`has_translok=Ya`) | PWA `/alokasi-translok/:id` | Ya (`upcoming_jadwals`) | **Ya (`true`)** | **Tidak (`false`)** *(tanpa `nomor_spd`/frasa SPD)* | **`null`** (disembunyikan) | **Ya** (template tanpa frasa `"visum SPPD"`) | `url_cetak_efektif` |
| **`NON_SPPD` Tanpa Translok** *(Zoom/Rapat)* | Desktop `ST Bersama` / `Pengajuan` | Tidak (hanya perjadin/translok di Beranda) | **Tidak (`false`)** | **Tidak (`false`)** | **`null`** | Tersembunyi default; muncul jika toggle **Tampilkan Non-SPPD** aktif | `url_cetak_efektif` |
| **Hybrid (Zoom + Hotel)** | 2 `Kegiatan` dalam 1 `Rangkaian` | Hanya sesi Hotel / ber-translok | Mengikuti jenis & `has_translok` per sesi | Mengikuti jenis ST per sesi | Mengikuti jenis ST per sesi | Sesi Hotel muncul di `perjadin_only=true` | Terpisah per sesi kegiatan |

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

## 5. Peta Lengkap Pengingat WhatsApp → Deep-Link PWA & Fallback Desktop

### A. Event Surat Tugas Real-Time (`SuratTugasNotificationService`)

| Event | Pemicu | Toggle & Mode | Target & Konsolidasi | Tautan Tujuan |
| :--- | :--- | :--- | :--- | :--- |
| **Pengajuan ST Baru** | `ajukan()` / submit jadwal | `whatsapp_notify_st_baru`; menghormati `st_approval_mode` & `st_non_sppd_mode` (`auto_approve_notify`, `follow_global`, `auto_approve_silent`) | Pimpinan/Approval; **1 pesan konsolidasi per `grup_id`** (ST Bersama tidak spam) | Tautan *Quick Approval* `/surat-tugas/quick-approve/{grup_id}` (bila butuh approval) |
| **ST Disetujui** | Approval (manual / *auto-approve* / quick WA) | `whatsapp_notify_st_disetujui` | Pegawai / Pengaju | Tautan cetak ST (`/cetak/penugasan/{id}` atau `/cetak/penugasan-bersama/{id}`) |
| **ST Perlu Revisi** | Arahkan Revisi | `whatsapp_notify_st_revisi` | Pengaju | Halaman pengajuan Desktop |
| **ST Ditolak** | Tolak ST | `whatsapp_notify_st_ditolak` | Pengaju | Halaman pengajuan Desktop |

### B. Pengingat Terjadwal & Manual (`T1`–`T9`)

> [!NOTE] **Default Opt-In (`WhatsappNotifier::DEFAULT_DISABLED_EVENTS`)**
> Event `whatsapp_notify_perjadin_deadline`, `whatsapp_notify_perjadin_visum`, dan `whatsapp_notify_perjadin_pj_digest` **nonaktif secara default** pada instalasi baru sampai diaktifkan admin di menu **Pengaturan**.

| Kode | Pemicu / Jadwal | Cakupan Data | Toggle & Cooldown | Target | Deep-Link PWA (`PWA_ENABLED=true`) | Fallback Desktop (`PWA_ENABLED=false`) |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| `T1` | Tombol batch PJ di Matriks Alokasi | `AlokasiTranslok` (Pegawai) | `whatsapp_notify_perjadin_deadline` | Pegawai | `/alokasi-translok/:id` | `/a/jadwal-transloks` |
| `T2` | Digest pagi `08:00` hari kerja (`perjadin:remind-deadlines`) | `AlokasiTranslok` (kuota belum penuh) | `whatsapp_notify_perjadin_deadline`, cooldown **`3` hari** (`REMINDER_COOLDOWN_DAYS`), prioritas `urgent_days_threshold=3` hari | Pegawai | `/alokasi-translok/:id` | `/a/jadwal-transloks` |
| `T3` | `H-1` `15:30` hari kerja terakhir sebelum tugas (`perjadin:remind-field-check --window=h1`) | `JadwalTranslok` (Pegawai) | `whatsapp_notify_perjadin_visum`, 1× per jadwal (`reminded_h1_at`); `requires_spd=true` menyebut `"Surat Tugas / SPD"`, `requires_visum=true && requires_spd=false` menyebut `"Surat Tugas"` + visum | Pegawai | `requires_visum=true` & terhubung ST → `/cetak/penugasan[-bersama]/{id}`; `requires_visum=false` → `/penugasan/:id/laporan`; belum terhubung → `/jadwal-translok/:id` | `/cetak/penugasan[-bersama]/{id}`, `/a/laporan-perjadin/{id}`, atau `/a/jadwal-transloks` |
| `T4a` | `H-0` `07:00` hari kerja (`--window=h0_pagi`) | `JadwalTranslok` (Pegawai) | `whatsapp_notify_perjadin_visum`, 1× per jadwal (`reminded_h0_pagi_at`) | Pegawai | Terhubung ST → `/penugasan/:id/laporan?tab=foto`; belum terhubung → `/jadwal-translok/:id` *(untuk 1-tap Visum Dicap: kartu Beranda `/` atau `/jadwal-translok/:id`)* | `/a/laporan-perjadin/{id}` atau `/a/jadwal-transloks` |
| `T4b` | `H-0` `14:00` hari kerja (`--window=h0_siang`) | `JadwalTranslok` (Pegawai) | `whatsapp_notify_perjadin_visum`, 1× (`reminded_h0_siang_at`), **dilewati bila `requires_visum=true && visum_dicap_at !== null`** | Pegawai | Sama dengan `T4a` | `/a/laporan-perjadin/{id}` atau `/a/jadwal-transloks` |
| `T5`, `T6` | Digest pagi `08:00` hari kerja (`H+1` & `H+3+` belum kumpul, `overdue_start_days=3`) | `JadwalTranslok` aktif belum kumpul | `whatsapp_notify_perjadin_deadline`, cooldown **`3` hari** | Pegawai / Mitra (`T6`) | Terhubung ST → `/penugasan/:id/laporan`; belum terhubung → `/jadwal-translok/:id` | `/a/laporan-perjadin/{id}` atau `/a/jadwal-transloks` |
| `T8` | Digest pagi `08:00` hari kerja (`H-7`/`H-3`/`H-1` tenggat 1 bulan) | **Seluruh `Penugasan`** (`PerjadinDeadlineService`) | `whatsapp_notify_perjadin_deadline`, deduplikasi per tahap | Pegawai / Mitra | `/penugasan/:id/laporan` | `/a/laporan-perjadin/{id}` |
| `T7` *(jadwal)* | Scheduler `08:30` hari kerja (`perjadin:remind-pj-summary`); dikirim **Senin & Kamis** atau saat `H-3`/`H-1`/`H-0` mendekati `target_pengumpulan_at` | Kegiatan `has_translok=true` (`AlokasiTranslok` + `JadwalTranslok`) | `whatsapp_notify_perjadin_pj_digest`, maks 1×/hari per kegiatan (`last_pj_digest_at`) | PJ Kegiatan | — *(tautan panel kelola)* | `/a/jadwal-transloks` |
| `T7` *(manual)* | Tombol **Ingatkan** PJ (`POST /alokasi-translok/{id}/remind` & `POST /jadwal-translok/{id}/remind`) | `AlokasiTranslok` / `JadwalTranslok` | `whatsapp_notify_perjadin_deadline`, cooldown **`24` jam** (`REMINDER_NUDGE_COOLDOWN_HOURS`) | Pegawai | `/alokasi-translok/:id` atau `/jadwal-translok/:id` | `/a/jadwal-transloks` |
| `T9` | Event pengajuan terlambat (`MENUNGGU_PPK`) & keputusan PPK (`LaporanPerjadinService`) | **Seluruh `Penugasan`** | `whatsapp_notify_perjadin_deadline` | PPK / Pegawai | `/dispensasi` (ke PPK) / `/penugasan/:id/laporan` (ke Pegawai) | `/a/laporan-perjadin` / `/a/laporan-perjadin/{id}` |

### C. Pengaman Transisi, Rollout, & Batasan Cakupan
- **Toggle `PWA_ENABLED=false`**: Saat PWA belum diaktifkan, endpoint login/exchange/SSO dan seluruh endpoint terproteksi `/api/pwa/*` mengembalikan `503` (sementara `GET /api/pwa/auth/config` tetap `200` dengan `pwa_enabled: false`) dan seluruh deep-link WhatsApp otomatis fallback ke rute Desktop `/a/...`.
- **Cutoff Pengingat (`REMINDER_DEADLINE_CUTOFF_DATE`)**: Penugasan berstatus `DICAIRKAN` atau sebelum tanggal cutoff dievaluasi sebagai `SELESAI_DIAJUKAN` sehingga data historis tidak memicu spam pengingat.
- **Batasan Cakupan Saat Ini**: Reminder lapangan `T3`/`T4a`/`T4b` (H-1 & H-0) saat ini hanya memindai `JadwalTranslok` (Matriks Translok, termasuk ST Bersama pada kegiatan `has_translok=true`), sedangkan `T8`, `T9`, dan Event ST real-time mencakup **seluruh `Penugasan`** (termasuk `Paket Meeting` dan `Luar Kota` non-Matriks).

---

## 6. Edge Cases Kritis & Catatan Perilaku Kontrak

1. **Invarian `1 Kegiatan = 1 Jenis ST`**: Jenis ST sudah dikunci pada level `Kegiatan` di Desktop; PWA **tidak** menyediakan dropdown pemilih jenis ST saat mengisi jadwal dan hanya menampilkan label read-only `jenis_surat_tugas_label` (+ `rangkaian_nama` bila ada).
2. **Isolasi `scope=mine` vs `scope=pj` pada `/api/pwa/penugasan`**: Secara default `scope=mine` hanya mengembalikan tugas dengan `nip = user` sehingga PJ yang mengajukan ST Bersama untuk 40+ Mitra/Pegawai lain **tidak** kebanjiran tugas orang lain di tab Laporan pribadinya. Gunakan `scope=pj` untuk memantau tim, atau `include_submitted=true` jika perlu melihat daftar pengajuan buatan sendiri.
3. **ST Bersama = 1 Laporan per Pegawai**: Meski 1 ST Bersama (`is_surat_tugas_bersama = true`, `grup_member_count > 1`) mencakup banyak orang dengan 1 PDF cetak (`dokumen.surat_tugas.url_cetak_efektif`), setiap Pegawai tetap mengisi & mengajukan laporan perjadin atas `penugasan.id` miliknya sendiri.
4. **Anti-Dobel-Translok Lintas Jenis**: Pegawai diblokir per tanggal kalender lintas semua ST SPPD dan `NON_SPPD` pada kegiatan ber-`has_translok=true`. Gunakan `disabled_dates`, `occupied_dates`, dan `libur_dates` dari `GET /api/pwa/alokasi-translok/{id}` — jangan menghitung hari libur secara manual di klien.
5. **Backdate Diizinkan**: Tanggal lampau dalam rentang `[tgl_awal_perjadin, tgl_akhir_perjadin]` valid selama tidak masuk `disabled_dates`.
6. **Mode Monitoring (`enforce_kuota_translok = false`)**: Tampilkan banner informasi bahwa kuota bersifat estimasi; jangan memblokir tampilan hanya karena kuota terlihat penuh.
7. **Aturan `NON_SPPD` & `TANPA_LOKASI` (`requires_visum` vs `requires_spd`)**:
   - Pada semua `NON_SPPD` (`is_non_sppd === true`), `libur_dates` bernilai `[]`, `nomor_spd` bernilai `null`, dan `requires_spd === false`.
   - **Visum (`requires_visum`)**: bernilai `true` untuk seluruh `SPPD` **dan** `NON_SPPD` ber-translok (`has_translok === true`); bernilai `false` hanya untuk `NON_SPPD` tanpa translok. Tombol **Visum Dicap** dan teks visum digate pada `requires_visum === true`, sedangkan label/field **SPD** digate pada `requires_spd === true`.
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

### Checklist Skenario `QA-01` s.d. `QA-21`

| Kode | Aktor | Skenario & Endpoint Kunci | Hasil yang Diharapkan |
| :--- | :--- | :--- | :--- |
| `QA-01` | Pegawai | Login di `/login` + cek `GET /api/pwa/dashboard` & `403` guard | `belum_dibuat=1`, `draft=1`, `mendekati_batas=1`, `terlambat=1`, `menunggu_dispensasi_ppk=1`; `scope=all` & `/dispensasi` diblokir `403`. |
| `QA-02` | Pegawai | Buka `/alokasi-translok/:id` kegiatan **Ubinan** | Banner mode monitoring tampil; dropdown Kecamatan terisi; `occupied_dates` berisi tanggal yang sudah dipakai di kegiatan lain; coba kirim tanggal bentrok memicu `422`. |
| `QA-03` | Pegawai | Ajukan 2 tanggal berurutan + 1 tanggal terpisah di **SPKRT** | Pratinjau klien & respons server membentuk **2 Surat Tugas** terpisah; kuota terpakai bertambah. |
| `QA-04` | Pegawai | Buka jadwal SPKRT berstatus `DIKIRIM` → **Ubah Tanggal** (`reschedule`) & **Batalkan** (`DELETE`) | Tombol muncul hanya saat `DIKIRIM`/`PERLU_REVISI` ST 1 hari; setelah dibatalkan kuota kembali. |
| `QA-05` | Pegawai | Buka jadwal SPKRT berstatus `DISETUJUI` hari ini → tap **Visum Dicap** *(lakukan sebelum `QA-08`)* | `visum_dicap_at` terisi, `permissions.can_mark_visum_stamped` berubah menjadi `false`. |
| `QA-06` | Pegawai | Buka jadwal **Simoppel (`NON_SPPD` ber-translok, `has_translok=true`)** belum kumpul, serta kontrol `NON_SPPD` tanpa translok | Pada Simoppel (`requires_visum=true`, `requires_spd=false`), tombol **Visum Dicap** tampil (`POST /visum-stamped` sukses `200`) sementara **SPD / `nomor_spd`** & dropdown **transportasi** disembunyikan dan badge `MENDEKATI_BATAS` tampil; pada `NON_SPPD` *tanpa* translok (`requires_visum=false`), tombol Visum Dicap maupun SPD sama-sama disembunyikan. |
| `QA-07` | Pegawai | Buka `/penugasan/:id/laporan?tab=foto` jadwal SPKRT `DICETAK` → upload foto GPS, rapikan AI (`use_ai`), simpan draf/final, cetak PDF | Foto terkompresi <1.5 MB terunggah dengan koordinat (`isi_kegiatan.items` terinisialisasi `[]`); jika AI gagal (`ai_used=false`), fallback manual tetap menyimpan draf & dapat di-AI-kan ulang (`use_ai=true`); hapus foto via `DELETE /photos`; link `/cetak/laporan-perjadin/{id}?format=pdf` terbuka. |
| `QA-08` | PJ | Login `qa.pj` → buka `/jadwal?scope=pj` & `/alokasi-translok` (`scope=mine` vs `scope=pj`) → tap **Ingatkan** & **Dikumpulkan** pada jadwal Simoppel | `scope=pj` menampilkan semua jadwal kegiatan yang dipimpinnya; `collect` menutup tunggakan dan memajukan status ST menjadi `DIKUMPULKAN`. |
| `QA-09` | Pegawai | Buka jadwal **SKLNP** yang `TERLAMBAT` & `status_dispensasi=NONE` → cetak SPTJM, isi alasan, unggah SPTJM, **Ajukan Pencairan** | Tanpa alasan/file ditolak `422`; setelah submit `status_dispensasi` menjadi `MENUNGGU_PPK`. |
| `QA-10` | PPK | Login `qa.ppk` → buka `/dispensasi` → lihat `sptjm_file_url` → putuskan **Setujui** / **Tolak** pada pengajuan SKLNP `MENUNGGU_PPK` | Antrean berkurang dari `Menunggu PPK` dan berpindah ke tab `Disetujui` / `Ditolak`. |
| `QA-11` | Pegawai | Buat ST Bersama `Paket Meeting` / `Luar Kota` (`has_translok=Tidak`) di Desktop → buka PWA Beranda & Laporan | Tugas muncul di `upcoming_penugasans` Beranda (tanpa duplikasi di `upcoming_jadwals`), badge `ST Bersama (N org)` tampil, tombol cetak mengarah ke `url_cetak_efektif`, dan laporan diisi mandiri per Pegawai. |
| `QA-12` | PJ | PJ mengajukan ST Bersama campuran (`Pegawai + Mitra`) di Desktop → buka tab `/laporan` (`scope=mine`) vs `/jadwal?scope=pj` | `scope=mine` hanya menampilkan baris milik PJ (`nip = PJ`) dan tidak membanjiri daftar dengan baris Mitra/Pegawai lain; `scope=pj` tetap menampilkan tim. |
| `QA-13` | Pegawai | *(Target Phase 012)* Matikan jaringan → buka FAB **Foto** (`/kamera`) → jepret 2 foto → nyalakan jaringan → buka `/foto-lapangan` → hubungkan ke ST `#6695` | Saat offline foto tersimpan di IndexedDB (`Menunggu Sinyal`); saat online otomatis terkirim ke S3 (`client_uuid` mencegah duplikat); di `/foto-lapangan` saran ST `#6695` tampil dan batch link melampirkan keduanya ke laporan `/penugasan/6695/laporan`. |
| `QA-14` | Pegawai | *(Target Phase 012)* Di `/kamera`, ketuk pill GPS/waktu **7×** → ubah marker & jam → ketuk **7×** lagi → jepret & cek payload | Panel `ManualOverrideSheet` terbuka tepat pada ketukan ke-7 dan tertutup pada ketukan ke-7 berikutnya (atau saat keluar halaman); request mengirim nilai asal (`device_latitude/longitude`, `captured_at`) **sekaligus** nilai efektif + `coord_source=MANUAL_ADJUSTED`, `time_source=MANUAL_ADJUSTED`, `is_manual_override=true`. |
| `QA-15` | Pegawai | Perjadin **luar Kab. Mempawah** (mis. Pontianak): isi 1 baris `07:00-18:00` → klik **Simpan & Rapikan AI** (`use_ai=true`, kirim eksplisit **`clarification_mode=auto`**) → jawab 1 sesi pertanyaan (atau tap **Lewati & Tetap Simpan**) | Respons pertama mengembalikan `clarification_required=true`, `clarification.status=needs_clarification`, `max_rounds=1`, `reason_code=coarse_time_block`, **draf tetap tersimpan** & `ai_used=false`. Saat dikirim ulang dengan `clarification_round=1` + `clarification_answers` (atau `skip_clarification=true`), `status=proceed`, AI dipanggil, dan jadwal dipecah kronologis tetap menjaga batas `07.00` s.d. `18.00`. |
| `QA-16` | Pegawai | Unggah foto dengan metadata `taken_at` jauh di luar rentang ST (mis. beda 14 hari), lalu isi rincian jam & uraian normal → cek `/check` & simpan dengan `use_ai=true` | `clarification.advisories` berisi `code=photo_date_mismatch`, `severity=info`, **`blocking=false`** (dan masuk `warnings[]` di `/check`). **`status` tetap `proceed`** (`clarification_required=false`) — foto tidak ditolak dan user tidak dipaksa mengganti foto. |
| `QA-17` | Pegawai (PWA Lama) | Kirim `POST/PUT .../laporan` dengan `use_ai=true` dan baris `07:00-18:00` **tanpa** mengirim `clarification_mode` (simulasi PWA lama ter-cache) | Server memakai default opt-in **`off`**: `clarification.status=proceed`, `clarification_required=false`, dan AI langsung berjalan tanpa diam-diam tertunda. |
| `QA-18` | Pegawai | Uji PWA di mode **Light**, **Dark**, dan **System** (`colorScheme: 'light' | 'dark'`), termasuk `/kamera`, `/foto-lapangan`, `/penugasan/:id/laporan` | Warna status bar (`<meta name="theme-color">`) & gesture handle bawah menyatu dengan latar `<Navbar>`/`<Toolbar>`; border adaptif (alpha) tidak tampak kasar; `axe-core` 0 pelanggaran kontras; tidak ada jargon teknis (`S3`, `Inbox`, `IndexedDB`, `ETag`) di UI; menu tabbar tidak diduplikasi sebagai tombol statis di Beranda. |
| `QA-19` | Pegawai | Buka `/penugasan/:id/laporan` → pindah tab → kembali; lalu ubah laporan dari perangkat lain dan simpan ulang di tab lama | Request `GET` kedua mengirim `If-None-Match` dan menerima **`304 Not Modified`** (header `ETag` & `X-Server-Time` terbaca via CORS); saat terjadi perubahan di perangkat lain, server membalas **`412 Precondition Failed`** dan UI menampilkan dialog **Muat Versi Terbaru** (bukan menimpa diam-diam). |
| `QA-20` | Pegawai | Uji viewport sempit (`320×640` & `360×800`) dengan nama kegiatan BPS panjang + kode ST tanpa spasi, serta cek `<input>`/`<select>`/autofill di mode Light & Dark | Nol horizontal overflow (`scrollWidth <= clientWidth`), flex text memakai `min-width: 0`, badge/tombol `flex-shrink: 0` tidak terpotong atau terwrap per huruf, dan warna latar `<input>`/`<select>`/autofill menyatu mulus dengan permukaan card induk di kedua tema. |
| `QA-21` | Pegawai | Audit kartu daftar `/jadwal`, `/laporan`, `/foto-lapangan` dan semua badge/banner berwarna di mode Light & Dark | Tidak ada teks enum/underscore mentah bocor (`MENDEKATI_BATAS`, `belum_dibuat`, `STATUS_PENGAJUAN_*`, `PERJALAN_DINAS_*`); tiap kartu memiliki **maks 1 badge status utama** (atribut sekunder di metadata row `·`); seluruh pasangan teks↔latar lolos kontras **WCAG 2.2 >= 4.5:1** (ikon/border kontrol >= 3:1). |

*Catatan Pemeliharaan Staging*: Admin staging dapat mereset seluruh data `[QA]` kapan saja dengan menjalankan ulang `StagingTranslokQaSeeder` di environment staging tanpa memengaruhi data pegawai atau kegiatan lain.
