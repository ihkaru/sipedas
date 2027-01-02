# WF-01: Penugasan, Agenda Nomor Surat, & Approval WhatsApp

> **Tabel Prod Tercakup:** `nomor_surats` (18.037), `tujuan_surat_tugas` (6.981), `riwayat_pengajuans` (6.745), `penugasans` (5.933), `action_tokens` (2.123), `kegiatans` (853), `plhs` (108), `klasifikasi_surats` (0).

```mermaid
flowchart TD
    A["PJ: Buat Kegiatan & Tentukan Jenis ST\n(KegiatanResource -> kegiatans C)"] --> Q{"Apakah Berkuota Translok?\n(has_translok = 1)"}
    Q -->|"Ya (Translok Pegawai)"| T["PJ Isi Matriks Kuota\n(alokasi_transloks C)\nPegawai Pilih Jadwal di Monitoring Translok / PWA"]
    Q -->|"Ya (Mitra / Tim)"| M["PJ Ajukan ST Bersama / ST Mitra\n(SuratTugasBersamaAction / AlokasiTranslokRM)"]
    Q -->|"Tidak / Non-Translok / Legacy"| B["Operator Umum / Pimpinan / Super Admin\n(PenugasanResource -> Pengajuan ST)"]
    T --> C["Catat Tujuan & Rute\n(tujuan_surat_tugas C)"]
    M --> C
    B --> C
    C --> D["Cek Bentrok & PLH Penandatangan\n(plhs R, NomorSuratResource -> nomor_surats R)"]
    D --> E["Terbitkan Token Approval WA\n(action_tokens C)"]
    E --> F{"Pejabat Setuju?\n(/approve/{token} | /surat-tugas/quick-approve/{grup_id})"}
    F -->|"Setuju"| G["Alokasi Nomor Surat Otomatis\n(nomor_surats C/U, klasifikasi_surats R)"]
    G --> H["Catat Riwayat Status\n(riwayat_pengajuans C)"]
    H --> I["Cetak ST & SPD\n(/cetak/penugasan/{id}, /cetak/penugasan-bersama/{id})"]
    F -->|"Tolak / Revisi"| H
```

## Pembagian Peran Pengaju (Evolusi & Fakta Produksi 2026)
- **Menu sidebar `Pengajuan ST` (`PenugasanResource`)** memang khusus `super_admin`, `kepala_satker`, dan `operator_umum` sejak Agu 2024 (`084602f`).
- **Tombol Dashboard `Pengajuan Surat Tugas` (`RiwayatPengajuanTable`)** tetap terbuka untuk **semua user** — fakta produksi 2026 menunjukkan **`19` pegawai** adalah pengaju utama (**`3.135` ST**).
- **Pembagian jalur yang tepat:**
  - **ST ber-translok (`has_translok = 1` + `enforce_kuota_translok = 1`):** pegawai menjadwalkan mandiri lewat **Monitoring Translok** (`/a/jadwal-transloks`) atau **Dokter V Mobile (`/alokasi-translok/:id`)** *setelah* PJ menyiapkan kuota di `alokasi_transloks`.
  - **ST `NON_SPPD` tanpa translok / INDA / tugas non-kuota:**
    - Dari **Progress E2E Rangkaian**, gunakan shortcut **`+ INDA (Non-SPPD)`** atau **`+ INDA`** pada baris sub-kegiatan pelatihan (otomatis mengisi `has_translok=0`, `jenis_surat_tugas_default=NON_SPPD`, dan tanggal kegiatan bila ada).
    - Pada form **Buat Kegiatan**, klik **`Simpan & Buat ST`** (create-and-issue handoff) agar langsung membuka modal **`Buat ST (Individu / Bersama)`** di halaman ubah tanpa langkah ekstra.
    - Di modal ST untuk `NON_SPPD` + `has_translok=0`, default lokasi otomatis `Tanpa Lokasi Tujuan`, tersedia shortcut **`Pilih Saya`**, `1 orang` otomatis mencetak PDF tunggal, dan `>1 orang` mencetak PDF ST Bersama.
    - Dari **Duplikat Kegiatan**, tersedia preset cepat **`INDA / Pengajar (Non-SPPD, Tanpa Translok)`** yang mewajibkan centang konfirmasi bebas translok dan langsung membuka modal ST.
    - Pegawai juga tetap dapat mengajukan mandiri lewat tombol **Pengajuan Surat Tugas** di Dashboard `/a` (terbit otomatis, tercatat & dinotifikasi ke PJ/PPSPM; dropdown disaring ke kegiatan tahun aktif).
  - **ST Bersama / ST Mitra:** diajukan PJ Kegiatan (role apa pun) langsung dari menu `Kegiatan`.

### Matriks 3-State untuk Wireflow INDA (Non-SPPD, Tanpa Translok)
| State | Perilaku UI |
|---|---|
| *Empty / Draft* | Prefill `NON_SPPD` + `has_translok=0` + tanggal; tombol split **`Simpan & Buat ST`** muncul; wajib centang pernyataan bebas translok. |
| *Issued / Auto-Approved* | Modal `Buat ST (Individu / Bersama)` ter-mount otomatis (`?buat_st=1`); 1 klik `Pilih Saya` atau pilih beberapa INDA; default `Tanpa Lokasi Tujuan`; langsung terbit nomor ST + tombol **`Cetak PDF`** / **`Cetak PDF Bersama`**. |
| *Error / Safeguard* | Tanpa centang bebas translok → ditolak sebelum simpan; nama kegiatan mirip → peringatan lunak anti-duplikat; tanpa peserta → pesan inline jelas tanpa kehilangan isian form. |

## Kasus Legacy 2026 yang Tidak Dipaksa ke Matriks Translok (Audit Prod `sikendis`)
Dari **3.175** ST tahun 2026 (`tanpa_kegiatan = 0`, sehingga 100% sudah terikat ke `Kegiatan`):
1. **33 kegiatan memiliki >1 jenis ST** (`kegiatan_multi_jenis = 33`) — sementara aturan baru mewajibkan 1 `Kegiatan` = 1 `jenis_surat_tugas_default`. Kegiatan lama dibiarkan `jenis_surat_tugas_default = NULL` (`853/853`) agar tidak terkunci; untuk kegiatan baru gunakan **Duplikat** di dalam 1 `Rangkaian` (`kegiatan_manmits`).
2. **ST `NON_SPPD` mencapai 70,5% (`2.239` ST)** — `TranslokQuotaService` otomatis **melewati** kewajiban kuota kecuali `has_translok = 1`.
3. **ST `LUAR_KOTA` (`38`), `PAKET_MEETING` (`179`), dan ST multi-hari (`1.735` / `54,6%`)** — biasanya *top-down* per undangan/tim; tetap gunakan jalur **ST Bersama** atau **Pengajuan ST** dengan `enforce_kuota_translok = false` bila tidak memakai kuota harian.
4. **51 ST tahun 2026 tanpa `tujuan_surat_tugas`** — didukung oleh opsi `tanpa_lokasi` (`LEVEL_PENUGASAN_TANPA_LOKASI`) tanpa perlu mengisi lokasi fiktif.

## Invarian Transisi (Jangan Sampai Putus)
- URL `/approve/{token}` dan `/surat-tugas/quick-approve/{grup_id}` tetap hidup 100% (`action_tokens` berisi 2.123 token historis).
- Nomor surat tidak boleh lompat atau terduplikasi terhadap `nomor_surats` (18.037 baris).
- PWA hanya **membaca** status ST melalui `/api/pwa/penugasan` dan mengajukan jadwal berkuota lewat `/api/pwa/alokasi-translok/{id}/jadwal`.
