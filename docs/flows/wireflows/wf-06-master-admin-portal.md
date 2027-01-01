# WF-06: Master Data, RBAC, Portal Publik, Integrasi API, & Telemetry

> **Tabel Prod Tercakup:** `master_sls` (1.328), `api_audit_logs` (148), `pwa_telemetry_events` (147), `microsite_links` (127), `users` (38), `pegawais` (36), `microsites` (22), `pengaturans` (8), `custom_pages` (8), `settings` (8), `riwayat_ppks` (2), `api_keys` (1), `backoffice_pok_*` (0), `riwayat_pengembangans` (0), `unified_metrics` (0), `unified_milestones` (0), `personal_access_tokens` (0), Spatie RBAC, `sessions`, `cache`.

```mermaid
flowchart LR
    subgraph ADMIN["Administrasi & Master Data"]
        U["UserResource / PegawaiResource\n(users, pegawais)"] --> AUTH["SSO SAML / Sanctum Token\n(sessions, personal_access_tokens)"]
        A1["MasterSlsResource\n(master_sls)"]
        A2["RiwayatPpkResource\n(riwayat_ppks)"]
        A3["PengaturanResource + Pages/Pengaturan\n(pengaturans, settings)"]
    end

    subgraph PORTAL["Portal Konten Publik"]
        M1["MicrositeResource\n(microsites, microsite_links)"]
        M2["CustomPageResource\n(/p/{slug} -> custom_pages)"]
    end

    subgraph INTEG["Integrasi, Audit & Observabilitas"]
        I1["ApiKeyResource\n(api_keys)"] --> I2["AuditLogResource\n(api_audit_logs + rollback)"]
        I3["SinkronisasiDataBps\n(backoffice_pok_*)"]
        I4["Telemetry Web & PWA\n(/a/telemetry/events, /api/pwa/telemetry/events\n-> pwa_telemetry_events)"]
    end
```

## Temuan Risiko Navigasi
- Terdapat dua menu bernama **Pengaturan** (`PengaturanResource` untuk tabel `pengaturans` dan `Pages\Pengaturan` untuk `settings` / konfigurasi aplikasi). Diusulkan membedakan label keduanya pada sprint UX berikutnya.
