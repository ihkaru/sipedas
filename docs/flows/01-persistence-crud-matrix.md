# Matriks Backtracking Persistensi DB Produksi → CRUD → UI → Wireflow

> Snapshot jumlah baris **eksak** diambil secara *read-only* dari DB produksi `sikendis` (`h139vp1fyu5dz7sgnq6wg984`) pada **2027-01-01**.
> Kolom `Model` & `Surface` diverifikasi otomatis oleh [`scripts/audit_flows_matrix.py`](../../scripts/audit_flows_matrix.py).

## 1. Tabel Inti & Bisnis (47 Model Eloquent)

| Tabel DB (`sikendis`) | Baris Prod | Model | CRUD | Surface Web (Filament / Route) | Kanal PWA / API | Wireflow |
| --- | ---: | --- | --- | --- | --- | --- |
| `nomor_surats` | 18.037 | `NomorSurat` | C,R,U,D | `NomorSuratResource` (Surat Tugas → Nomor Surat) | - | `WF-01` |
| `tujuan_surat_tugas` | 6.981 | `TujuanSuratTugas` | C,R,U,D | Relasi di `PenugasanResource` & cetak ST | Read di `/api/pwa/penugasan` | `WF-01` |
| `riwayat_pengajuans` | 6.745 | `RiwayatPengajuan` | C,R,U,D | `RiwayatPengajuanResource` (Surat Tugas → Riwayat Pengajuan) | Read status riwayat | `WF-01` |
| `penugasans` | 5.933 | `Penugasan` | C,R,U,D | `PenugasanResource` (Surat Tugas → Pengajuan), `MatriksPerjadinPegawai`, `KalenderPerjadin`, `RekapPerjadin`, `/cetak/penugasan/{id}`, `/cetak/penugasan-bersama/{id}` | `/api/pwa/penugasan` | `WF-01` |
| `alokasi_honors` | 5.159 | `AlokasiHonor` | C,R,U,D | `AlokasiHonorResource`, `KegiatanManmitResource` (RM) | `/api/alokasi` | `WF-04` |
| `action_tokens` | 2.123 | `ActionToken` | C,R,U | `/approve/{token}`, `/surat-tugas/quick-approve/{grup_id}` | WA one-click approval | `WF-01` |
| `kemitraans` | 1.360 | `Kemitraan` | C,R,U,D | `MitraResource` (`KemitraansRelationManager`) | - | `WF-04` |
| `master_sls` | 1.328 | `MasterSls` | C,R,U,D | `MasterSlsResource` | `/api/pwa/master/*` | `WF-06` |
| `sp_pengajuan` | 1.251 | `Sipancong\Pengajuan` | C,R,U,D | `Sipancong\PengajuanResource` (`pembayaran/pengajuans`) | `/keuangan/*/pengajuan/{pengajuan}` | `WF-05` |
| `honors` | 885 | `Honor` | C,R,U,D | `HonorResource`, `/cetak/kontrak`, `/cetak/bast`, `/keuangan/nominatif/honor/{honor}`, `/keuangan/sk-kpa/honor/{honor}` | `/api/honors` | `WF-04` |
| `kegiatans` | 853 | `Kegiatan` | C,R,U,D | `KegiatanResource`, `KegiatanManmitResource` (RM) | `/api/kegiatan` | `WF-01` |
| `mitras` | 705 | `Mitra` | C,R,U,D | `MitraResource`, `MonitorHonorMitra`, `DetailHonorMitra` | `/api/mitras` | `WF-04` |
| `kegiatan_manmits` | 642 | `KegiatanManmit` | C,R,U,D | `KegiatanManmitResource` (`kegiatan-manmit`), `ProgressRangkaian` | `/api/kegiatan-manmit` | `WF-04` |
| `api_audit_logs` | 148 | `ApiAuditLog` | R (+rollback) | `AuditLogResource` (Integrasi & API → Audit Log API) | `/api/audit-logs/{id}/rollback` | `WF-06` |
| `pwa_telemetry_events` | 147 | `PwaTelemetryEvent` | C,R | `/a/telemetry/events`, `/a/telemetry/summary` | `/api/pwa/telemetry/events` | `WF-06` |
| `microsite_links` | 127 | `MicrositeLink` | C,R,U,D | Relasi di `MicrositeResource` | Portal publik microsite | `WF-06` |
| `plhs` | 108 | `Plh` | C,R,U,D | `PlhResource` (Surat Tugas → PLH) | Dipakai saat cetak ST & approval | `WF-01` |
| `laporan_perjadins` | 82 | `LaporanPerjadin` | C,R,U,D | `LaporanPerjadinPage` (`/a/laporan-perjadin`), `/cetak/laporan-perjadin/{id}`, `/cetak/laporan-perjadin/{id}/sptjm` | `/api/pwa/penugasan/{id}/laporan-perjadin` | `WF-02` |
| `users` | 38 | `User` | C,R,U,D | `UserResource`, `/a/appearance` | `/api/pwa/auth/*` | `WF-06` |
| `pegawais` | 36 | `Pegawai` | C,R,U,D | `PegawaiResource` | `/api/pegawais`, `/api/pwa/master/*` | `WF-06` |
| `microsites` | 22 | `Microsite` | C,R,U,D | `MicrositeResource` (Content Management) | Portal publik | `WF-06` |
| `sp_aturan_jenis_belanjas` | 16 | `Sipancong\AturanJenisBelanja` | R (seeded) | Aturan 12 jenis belanja & checklist dokumen | - | `WF-05` |
| `preset_rute_perjadins` | 9 | `PresetRutePerjadin` | C,R,U | Referensi rute perjadin di `Pengaturan` / Translok | `/api/pwa/master/*` | `WF-03` |
| `pengaturans` | 8 | `Pengaturan` | C,R,U | `PengaturanResource` & `Pages\Pengaturan` *(duplikat nama menu — lihat audit)* | - | `WF-06` |
| `custom_pages` | 8 | `CustomPage` | C,R,U,D | `CustomPageResource`, `/p/{slug}` | Portal publik | `WF-06` |
| `settings` | 8 | `Setting` | R,U | `Pages\Pengaturan` (Sistem → Pengaturan) | - | `WF-06` |
| `sp_status_pembayaran` | 7 | `Sipancong\StatusPembayaran` | C,R,U,D | `Sipancong\StatusPembayaranResource` (`pembayaran/status-pembayarans`) | - | `WF-05` |
| `sp_posisi_dokumen` | 6 | `Sipancong\PosisiDokumen` | C,R,U,D | `Sipancong\PosisiDokumenResource` (`pembayaran/posisi-dokumens`) | - | `WF-05` |
| `sp_sub_fungsi` | 6 | `Sipancong\Subfungsi` | R | Referensi subfungsi di `Sipancong\PengajuanResource` | - | `WF-05` |
| `sp_status_pengajuan` | 5 | `Sipancong\StatusPengajuan` | C,R,U,D | `Sipancong\StatusPengajuanResource` (`pembayaran/status-pengajuans`) | - | `WF-05` |
| `riwayat_ppks` | 2 | `RiwayatPpk` | C,R,U,D | `RiwayatPpkResource` (Sistem → Riwayat PPK) | Dipakai cetak SPK/BAST/Kuitansi | `WF-06` |
| `sp_jenis_dokumen` | 2 | `Sipancong\JenisDokumen` | C,R,U,D | `Sipancong\JenisDokumenResource` (`pembayaran/jenis-dokumens`) | - | `WF-05` |
| `api_keys` | 1 | `ApiKey` | C,R,U,D | `ApiKeyResource` (Integrasi & API → API Keys) | Auth API eksternal | `WF-06` |
| `alokasi_transloks` | 0 | `AlokasiTranslok` | C,R,U,D | `KegiatanResource` (`AlokasiTranslokRelationManager`), `JadwalTerpadu` | `/api/pwa/alokasi-translok` | `WF-03` |
| `jadwal_transloks` | 0 | `JadwalTranslok` | C,R,U,D | `JadwalTranslokResource` (Monitoring Translok) | `/api/pwa/jadwal-translok` | `WF-03` |
| `field_photos` | 0 | `FieldPhoto` | C,R,U,D | Strip "Foto Lapangan Tersinkron" di `LaporanPerjadinPage`, `/media/field-photos/...` | `/api/pwa/field-photos` | `WF-02` |
| `kegiatan_manmit_kak_revisions` | 0 | `KegiatanManmitKakRevision` | C,R | Generator KAK Induk `/keuangan/kak-induk/rangkaian/{manmit}` | - | `WF-04` |
| `backoffice_pok_items` | 0 | `BackofficePokItem` | C,R | `SinkronisasiDataBps` | `/api/integrations/backoffice/pok/*` | `WF-06` |
| `backoffice_pok_snapshots` | 0 | `BackofficePokSnapshot` | C,R | `SinkronisasiDataBps` | `/api/integrations/backoffice/pok/*` | `WF-06` |
| `backoffice_pok_sync_runs` | 0 | `BackofficePokSyncRun` | C,R | `SinkronisasiDataBps` | `/api/integrations/backoffice/pok/*` | `WF-06` |
| `manmit_kegiatans` | 0 | `ManmitKegiatan` | C,R | `SinkronisasiDataBps` | `/api/integrations/manmit/*` | `WF-04` |
| `manmit_pesertas` | 0 | `ManmitPeserta` | C,R | `SinkronisasiDataBps` | `/api/integrations/manmit/*` | `WF-04` |
| `manmit_sync_runs` | 0 | `ManmitSyncRun` | C,R | `SinkronisasiDataBps` | `/api/integrations/manmit/*` | `WF-04` |
| `riwayat_pengembangans` | 0 | `RiwayatPengembangan` | C,R,U,D | `RiwayatPengembanganResource` | - | `WF-06` |
| `unified_metrics` | 0 | `UnifiedMetric` | C,R | Fondasi KPI terpadu (belum ada UI khusus) | - | `WF-06` |
| `unified_milestones` | 0 | `UnifiedMilestone` | C,R | Fondasi milestone terpadu (belum ada UI khusus) | - | `WF-06` |
| `klasifikasi_surats` | 0 | `KlasifikasiSurat` | C,R,U | Referensi klasifikasi di `NomorSuratResource` | - | `WF-01` |

## 2. Tabel Pivot, Framework, & Infrastruktur (Non-Model)

| Tabel DB (`sikendis`) | Baris Prod | Peran | Wireflow / Catatan |
| --- | ---: | --- | --- |
| `permissions` / `roles` / `model_has_roles` / `role_has_permissions` / `model_has_permissions` | 38 / 7 / 34 / 26 / 0 | Spatie RBAC (`FilamentShield`) | `WF-06` |
| `cache` / `cache_locks` | 195 / 0 | Laravel cache & SSO short-lived codes (`pwa_sso_code:*`) | `WF-06` |
| `sessions` | 10 | Sesi web Filament / SAML SSO | `WF-06` |
| `migrations` | 48 | Catatan migrasi DB (sekarang 67 file migrasi termasuk fase baru) | Infra |
| `sp_pengajuan_penugasan` | 0 | Pivot baru relasi tagihan ↔ Surat Tugas (`WF-05` ↔ `WF-01`) | `WF-05` |
| `sp_pengajuan_alokasi_honor` | 0 | Pivot baru relasi tagihan ↔ Alokasi Honor (`WF-05` ↔ `WF-04`) | `WF-05` |
| `media` | 0 | Spatie MediaLibrary (belum aktif di prod; foto PWA memakai `field_photos` + S3) | `WF-02` |
| `personal_access_tokens` | 0 | Token Sanctum PWA (`dokterv_pwa_token`) — terisi saat user login PWA | `WF-06` |
| `jobs` / `job_batches` / `failed_jobs` / `password_reset_tokens` / `table_settings` | 0 | Infrastruktur Laravel & preferensi tabel | Infra |

## 3. Interpretasi Strategis dari Data Produksi

1. **Jangan pernah memutus alur `nomor_surats` (18.037), `penugasans` (5.933), `action_tokens` (2.123), `alokasi_honors` (5.159), dan `sp_pengajuan` (1.251).** Ini 5 tulang punggung kebiasaan pengguna lama.
2. **Alur `laporan_perjadins` (82 baris) adalah titik persimpangan paling sensitif** karena dipakai baik di web (`/a/laporan-perjadin`) maupun PWA (`/penugasan/:id/laporan`). Jembatan Opsi C sudah terpasang di produksi.
3. **Tabel baru yang masih `0` baris (`alokasi_transloks`, `jadwal_transloks`, `field_photos`, `personal_access_tokens`)** menandakan **adopsi PWA & Matriks Translok baru dimulai** — panduan transisi dual-path sangat penting saat ini!
