# AGENTS.md — Architecture Standards, Development Protocol & Quality Gates

> [!NOTE] **Repository Ground Truth & Naming Taxonomy**
> - **Official Application Name**: **Dokter V** — Nama resmi dari keseluruhan aplikasi dan platform ini.
> - **Repository Codename**: **SiPEDAS** — Nama historis yang hanya berfungsi sebagai codename repositori Git (`ihkaru/sipedas`).
> - **Modul Pembayaran**: Gunakan istilah resmi **Pengajuan & Verifikasi Pembayaran** (rute `/a/pembayaran`; namespace legacy tetap `app/Models/Sipancong/` demi kompatibilitas — jangan tampilkan nama lama di UI/teks pengguna).
> - **Domain**: Tata Kelola Penugasan, Perjalanan Dinas (SPPD & Translok), Verifikasi Berkas Pembayaran Keuangan, dan Pembayaran Honor Mitra Statistik (PMK SBM 2026) di lingkungan Badan Pusat Statistik (BPS).
> - **Rujukan Inti**: [Roadmap Pengembangan](docs/ROADMAP.md) | [Katalog Fase & Modul](docs/roadmap/README.md) | [Alur End-to-End Translok & Perjadin](docs/WORKFLOW_TRANSLOK_PERJADIN.md) | [REST API PWA](docs/PWA_API.md)
> - **Portability Contract**: File ini 100% portabel; seluruh tautan wajib relatif terhadap akar repositori, tanpa path mesin lokal maupun kredensial.
> - **SSOT Agent Instructions**: `AGENTS.md` adalah sumber kebenaran tunggal standar terbuka bagi seluruh coding agent; `GEMINI.md` adalah wrapper tipis penunjuk ke berkas ini (jangan duplikasi aturan ke dalamnya).

---

## 1. Arsitektur Inti: Pemisahan Invarian vs. Varian

Aplikasi Dokter-V dirancang agar dapat diadopsi oleh seluruh Satuan Kerja BPS di Indonesia melalui pemisahan tegas berikut:

### 1.1 Komponen Invarian (*Core Framework*)
1. **Workflows & State Machines**:
   - Siklus hidup Surat Tugas: `DRAFT` -> `DIKIRIM` -> `DISETUJUI` / `PERLU_REVISI` / `DITOLAK` -> `DICETAK` -> `DIKUMPULKAN` -> `DICAIRKAN` / `DIBATALKAN`.
   - Alur pengujian & verifikasi tagihan pembayaran: Bendahara Pengeluaran -> PPSPM -> PPK -> Pencairan.
   - Mode delegasi approval pimpinan (`st_approval_mode`) dan kebijakan Non-SPPD (`st_non_sppd_mode`: `auto_approve_notify`, `follow_global`, `auto_approve_silent`).
2. **Aturan Bisnis, Translok, & *Single Source of Truth***:
   - Validasi batas honor bulanan mitra sesuai PMK SBM 2026, konsolidasi kontrak bulanan survei vs per-kegiatan sensus, dan *Date Anchoring* pada tanggal akhir penugasan.
   - **SSOT Translok & Perjadin**: `jadwal_transloks` adalah *pointer* jadwal ringan (tanpa kolom foto/GPS); `laporan_perjadins` adalah satu-satunya penyimpanan foto, GPS aktual, laporan, tenggat 1 bulan, SPTJM, dan dispensasi PPK.
   - **Anti-Dobel-Translok Pegawai**: pemblokiran keras per tanggal kalender lintas seluruh jenis SPPD dan `NON_SPPD` ber-translok *(Mitra dikecualikan sampai mekanisme verifikasi tanggal visum Mitra ditetapkan)*.
   - **Invarian `1 Kegiatan = 1 Jenis ST` & ST Bersama (`grup_id`)**: setiap `Kegiatan` baru memiliki tepat 1 `jenis_surat_tugas_default` yang diwarisi otomatis saat pengajuan & dikunci setelah ada ST aktif (kegiatan legacy `jenis_surat_tugas_default = null` tetap didukung); pengelompokan lintas kegiatan memakai `kegiatan_manmits` (`Rangkaian`), penerbitan ST Bersama Mitra per lokasi menggunakan `grup_id` yang sama, dan ST Mitra/campuran manual otomatis tersinkron ke `alokasi_transloks.penugasan_mitra_id`.
3. **API Isolation & Notifikasi**:
   - `/api/pwa/*` memakai Sanctum ber-ability `['pwa']` dengan otorisasi kepemilikan NIP/peran ketat dan **ditolak (`403`)** pada `/api/v1/*` (yang khusus integrasi/agent).
   - Gateway `WhatsappNotifier` (teks + *deep link*, normalisasi `628...`, preferensi opt-out, *toggle* per event, serta pemisahan `requires_visum` (`SPPD` + `NON_SPPD` ber-translok) vs `requires_spd` (hanya `SPPD`) agar `NON_SPPD` ber-translok tetap diingatkan lembar visum tanpa menyinggung SPD, dan `NON_SPPD` tanpa translok tidak menyinggung visum maupun SPD).
   - Defensive bootstrapping (`class_exists()` untuk library opsional) dan rotasi log `daily` dengan pemangkasan otomatis file >50MB.

### 1.2 Komponen Varian (*Konfigurasi Satker via `config/satker.php` & DB*)
- Identitas satker (`SATKER_KODE`, nama, level `kako`/`provinsi`, ibu kota, kop surat), pejabat definitif & PLH, master wilayah & preset rute lokal, serta master pegawai & mitra.

---

## 2. Struktur Repositori & Peta Kode

```text
├── .agents/skills/              # Agent Skills standar terbuka (SKILL.md, progressive disclosure)
├── app/
│   ├── Console/Commands/        # CLI & scheduled tasks (satker:init, perjadin:remind-deadlines)
│   ├── Filament/                # Antarmuka Admin & Dashboard (Filament v5)
│   │   ├── Pages/               # Pengaturan, LaporanPerjadinPage, dll.
│   │   └── Resources/           # Kegiatan, Penugasan, JadwalTranslok, Mitra, Honor, Pembayaran
│   ├── Http/
│   │   ├── Controllers/Api/     # REST API Agent (/api/v1/*) & Mobile Companion (/api/pwa/*)
│   │   ├── Middleware/          # Auth, ApiKeyMiddleware, EnsurePwaToken, SAML
│   │   └── Resources/Api/       # JsonResource untuk /api/v1 dan /api/pwa
│   ├── Models/                  # Eloquent Entities (Penugasan, JadwalTranslok, LaporanPerjadin, Sipancong/, dll.)
│   ├── Services/                # Domain Logic (SuratTugas/, LaporanPerjadinService, PerjadinDeadlineService, WhatsappNotifier)
│   └── Supports/Constants.php   # Konstanta global status, jenis tugas, & peran
├── config/                      # satker.php, dokter_v.php, pwa.php, cors.php, sanctum.php
├── database/                    # Migrasi, factories, dan seeders
├── docs/
│   ├── ROADMAP.md               # Indeks eksekutif roadmap multi-fase
│   ├── WORKFLOW_TRANSLOK_PERJADIN.md # Panduan alur E2E Translok, Laporan, & PWA
│   ├── PWA_API.md               # Kontrak REST API /api/pwa/*
│   ├── roadmap/                 # Paket fase bernomor 3 digit (phase-001/..phase-999/, templates/)
│   └── architecture/            # Dokumentasi arsitektur arc42 (01_ s.d. 12_)
├── routes/                      # web.php, api.php, console.php
└── tests/                       # Unit & Feature test suite (Laravel 13 + PHPUnit)
```

---

## 3. Protokol Alur Kerja Pengembangan (*Roadmap-First* — Wajib)

Setiap pengembang dan agen AI **wajib** mengikuti alur kerja berikut saat merencanakan atau mengerjakan fitur baru:

1. **Mulai dari Roadmap**: Baca [docs/ROADMAP.md](docs/ROADMAP.md) dan [docs/roadmap/README.md](docs/roadmap/README.md) sebelum merancang atau mengubah kode fitur besar.
2. **Rencanakan dalam Fase & Modul Bernomor 3 Digit**:
   - Gunakan format `docs/roadmap/phase-NNN/` (`001`–`999`) dan berkas modul `MMM_<slug>.md` (`001`–`999`) memakai template di `docs/roadmap/templates/`.
   - *Pengecualian*: perbaikan bug terisolasi atau typo kecil tidak perlu membuat fase baru, cukup merujuk modul/dokumen terkait bila ada.
3. **Jaga Hierarki Tunggal (*No Duplication*)**:
   - Spesifikasi teknis detail hanya ditulis di `phase-NNN/MMM_<slug>.md`.
   - Ringkasan fase dan matriks modul hanya di `phase-NNN/README.md`.
   - Indeks eksekutif lintas fase hanya di `docs/ROADMAP.md`.
   - Aturan arsitektur permanen hanya di `AGENTS.md`.
4. **Nomor Fase Imutabel**: Jangan pernah mengubah atau menggeser nomor `phase-NNN/` yang sudah ada; gunakan kolom **Prioritas Eksekusi** untuk mengatur urutan pengerjaan.
5. **Sinkronkan Dokumen Operasional & Kontrak**: Bila perubahan memengaruhi alur kerja atau API, perbarui [docs/WORKFLOW_TRANSLOK_PERJADIN.md](docs/WORKFLOW_TRANSLOK_PERJADIN.md), [docs/PWA_API.md](docs/PWA_API.md), atau [docs/BUSINESS_RULES.md](docs/BUSINESS_RULES.md) dalam pekerjaan yang sama.
6. **Perbarui Status Siklus Hidup**: Setelah lulus *Verification Gauntlet*, perbarui status modul/fase (`PROPOSED` -> `ACCEPTED` -> `IN_PROGRESS` -> `COMPLETED`).
7. **Portabilitas Dokumen**: Di dalam `AGENTS.md` dan `docs/`, gunakan hanya tautan relatif repositori; dilarang keras menulis `file:///...` atau menyertakan kredensial.

---

## 4. Standar Rekayasa Perangkat Lunak

1. **SOLID & Single Responsibility (SRP)**: Pisahkan logika bisnis dari controller dan Livewire/Filament ke dalam `app/Services/`.
2. **Fail-Fast & Zero Silent Fallbacks**: Lemparkan typed exception eksplisit untuk kondisi tidak valid; hindari *silent fake*.
3. **Stateless & Hermetic Testing**: Seluruh test di `tests/` harus berjalan terisolasi di SQLite `:memory:` tanpa menyentuh data produksi. Jika versi PHP host berbeda dari requirement `composer.json` (`^8.3|^8.4`), jalankan `php`/`artisan`/`phpstan`/`pint` di dalam container `app` (`docker compose -f docker-compose.dev.yml exec -T app ...`).
4. **Storage Safety & Scheduler**: Gunakan `LOG_STACK=daily` (`LOG_DAILY_DAYS=14`) dengan auto-truncate log >50MB, dan pastikan lingkungan produksi (Coolify) menjalankan `php artisan schedule:run` setiap menit.
5. **Invarian Build Docker & Coolify (SLA <= 10 Menit)**:
   - Pertahankan `COMPOSER_CACHE_DIR=/tmp/cache` selaras dengan `--mount=type=cache,target=/tmp/cache` di Stage 1 (`composer-builder`).
   - Tangguhkan autoloader di Stage 1 (`--no-autoloader`), pangkas `vendor/google/apiclient-services/src` (sisakan `Sheets*` & `Drive*`), dan generate autoloader tunggal di Stage 5 (`prod`).
   - Gunakan retry fallback untuk `composer install` dan pin versi statis `install-php-extensions` (hindari `/releases/latest/`).

---

## 5. Gerbang Kualitas & Perintah Verifikasi (*Verification Gauntlet*)

```bash
# Seluruh unit & feature test
php artisan test

# Pengujian fokus Translok, API PWA, & Approval
php artisan test tests/Feature/Api/PwaApiTest.php tests/Feature/Api/LaporanPerjadinApiTest.php tests/Feature/Api/PenugasanApiTest.php tests/Unit/SuratTugasApprovalDelegationTest.php

# Pemeriksaan statis tipe data (PHPStan Level 5)
./vendor/bin/phpstan analyse --memory-limit=2G --no-progress

# Kerapian kode (Laravel Pint)
./vendor/bin/pint --test

# Lingkungan pengembangan lokal
docker compose -f docker-compose.dev.yml up -d
```

---

## 6. Rujukan Dokumen Penting

- [Roadmap Pengembangan Dokter-V](docs/ROADMAP.md)
- [Katalog Fase & Modul Bernomor](docs/roadmap/README.md)
- [Alur Kerja End-to-End Translok & Perjadin](docs/WORKFLOW_TRANSLOK_PERJADIN.md)
- [Spesifikasi REST API PWA](docs/PWA_API.md)
- [Arsitektur Sistem arc42](docs/architecture/01_introduction_and_goals.md)
- [Aturan Bisnis & Kontrak Keuangan](docs/BUSINESS_RULES.md)
- [Panduan Produksi & Deployment](PRODUCTION_GUIDE.md)
- [Agent Skill REST API /api/v1/*](.agents/skills/dokter-v-contract-bast-agent/SKILL.md)
- [Paket Handoff Frontend PWA (dokterv.dvlpid.my.id)](docs/pwa-handoff/README.md)
