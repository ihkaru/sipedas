# Peta Transisi Pengguna Lama (*Dulu → Sekarang*) & Strategi Dual-Path

Panduan transisi bagi pengguna lama **Dokter V Web** yang sudah memiliki *muscle memory* di Filament versi sebelumnya agar nyaman berpindah ke antarmuka baru (**Filament v5 + Dokter V Mobile PWA**) tanpa bingung atau kehilangan pekerjaan.

## 1. Prinsip Transisi (Januari 2027)

1. **Dual-Path Onboarding:** Jangan perlakukan pengguna lama seperti pengguna baru. Sajikan *delta-onboarding* (**"Apa yang berubah / pindah ke mana?"**), bukan tutorial dasar panjang.
2. **Zero Forced Cutover saat Masa Transisi:** Pertahankan jalur web yang sudah akrab (`LaporanPerjadinPage`, redirect `/a/sipancong/*` → `/a/pembayaran/*`, redirect `/a/integrasi-manmit` → `/a/sinkronisasi-data-bps`) sambil menawarkan jalur lebih cepat di **Dokter V Mobile**.
3. **Jaga Data & URL Lama Tetap Hidup:** Link WhatsApp lama (`/approve/{token}`, `/surat-tugas/quick-approve/{grup_id}`, `/cetak/penugasan/{id}`) wajib tetap berfungsi 100%.
4. **Pantau via Telemetry Nyata (`pwa_telemetry_events`):** Ukur seberapa sering user membuka halaman web vs PWA, dan identifikasi layar dengan friksi tinggi sebelum memensiunkan jalur web.

## 2. Tabel Peta *"Dulu → Sekarang"* (Where Did It Go?)

| Kebiasaan Lama (Web) | Jalur Sekarang (Web / URL Baru) | Jalur Mobile (PWA `dokterv.dvlpid.my.id`) | Status Transisi |
| --- | --- | --- | --- |
| Menu **Sipancong** (`/a/sipancong/*`) | Menu **Pembayaran** (`/a/pembayaran/pengajuans`) — *URL lama otomatis redirect* | - (Desktop-first) | Aktif + redirect permanen |
| Menu **Integrasi Manmit** (`/a/integrasi-manmit`) | **Integrasi & API → Sinkronisasi Data BPS** (`/a/sinkronisasi-data-bps`) — *URL lama otomatis redirect* | - (Desktop-first) | Aktif + redirect permanen |
| **Pengajuan ST** (`Surat Tugas → Pengajuan`) | Kini berlabel **`Surat Tugas → Pengajuan ST`** (URL `/a/penugasans` tetap, dukung ST Bersama atomik & paste Excel) | Lihat jadwal & status ST saya di `/` & `/jadwal` | Kontinu (tanpa putus) |
| **Approval ST 1-klik lewat WA** (`/approve/{token}`) | Tetap jalan 100% (plus `/surat-tugas/quick-approve/{grup_id}` untuk ST Bersama) | Deep-link dari WA ke detail tugas & dispensasi | Kontinu (tanpa putus) |
| **Isi Laporan Perjadin + upload foto** (`/a/laporan-perjadin`) | Tetap bisa dipakai! Kini dilengkapi banner jembatan ke PWA, strip **Foto Lapangan Tersinkron**, & proteksi konflik simpan bersamaan | **Rekomendasi utama lapangan:** `/kamera` (foto GPS offline), `/foto-lapangan`, `/penugasan/:id/laporan` (draf autosave + AI + PDF F4) | **Dual-Path (Opsi C aktif)** |
| **Penjadwalan Translok manual** (chat / Excel terpisah) | `Kegiatan → Alokasi Translok` & `Surat Tugas → Monitoring Translok` | Pilih tanggal/lokasi anti-dobel di `/alokasi-translok/:id` & tandai visum di `/jadwal-translok/:id` | Baru dirilis (0 baris prod) |
| **Ubah warna/font/tema** (tidak tersedia) | Tombol **Tampilan** di topbar kanan Filament (tersimpan di `users.appearance_prefs`) | Menu **Profil → Tampilan** (12 font + tema + aksen warna) | Baru dirilis |
| **Kelola Nomor Surat / Agenda** | Tetap di `Surat Tugas → Nomor Surat` (`18.037` baris) | - | Kontinu |
| **Honor Mitra, SPK, BAST** | Tetap di `Honor Mitra` & `Manajemen Mitra` (`5.159` alokasi) + generator Nominatif/Kuitansi/KAK/SK/DPR | - | Kontinu |
| **Hapus/tutup `LaporanPerjadinPage`? (keputusan)** | **TIDAK dulu.** Evaluasi ulang setelah adopsi PWA (`field_photos` + `personal_access_tokens`) dan telemetry stabil | - | Ditahan s.d. adopsi stabil |

## 3. Rencana Pemanduan Bertahap ke Pengguna Lama (Checklist Rollout)

- [x] **Tahap 1 (Sudah Live):** Jembatan Opsi C di `/a/laporan-perjadin` (banner *dismissible* 14 hari ke PWA, strip foto tersinkron, proteksi konflik versi).
- [x] **Tahap 2 (Sudah Live):** Redirect aman untuk rute lama (`/a/sipancong/*` & `/a/integrasi-manmit`) + penggantian istilah *Sipancong* menjadi **Pengajuan & Verifikasi Pembayaran**.
- [x] **Tahap 3 (Sudah Live):** Penanganan sesi kedaluwarsa (`401`) di PWA tanpa membuang draf laporan atau foto lokal (`SessionExpiredSheet` + `laporanDraft` autosave + pause antrean foto).
- [x] **Tahap 4 (Sudah Diimplementasikan):** Kartu ringkas *"Yang Baru di Dokter V — Peta Perpindahan Menu"* (`TransitionGuideWidget`) di dashboard web yang dapat ditutup (`localStorage`) dan dibuka kembali kapan saja, plus pemisahan label menu kembar (`Pengajuan ST` vs `Pengajuan Pembayaran`, `Pengaturan Sistem` vs `Konfigurasi Kunci`).
- [x] **Tahap 4B (Sudah Diimplementasikan):** Sinkronisasi 3 file *spec drift* dari `sipedas/docs/pwa-handoff/specs/` ke `dokterv-pwa/specs/`.
- [ ] **Tahap 5 (Setelah ≥ 30 hari telemetry):** Audit `pwa_telemetry_events` & `laporan_perjadins` untuk memutuskan fitur web mana yang masih dipakai berat vs siap disederhanakan.
