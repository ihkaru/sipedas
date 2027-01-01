# Production Deployment & Performance Guide (September 2026)

This guide explains the production architecture and performance optimizations implemented for Dokter V on Coolify.

## 1. High-Performance Runtime: FrankenPHP Worker Mode
We have enabled **Worker Mode** via FrankenPHP and Laravel Octane in Dockerfile.

- **Engine**: FrankenPHP on Debian Bookworm (ensuring robust glibc thread-stacking, stable JIT compiler, and reliable networking).
- **How it works**: Your application boots once into RAM and serves thousands of requests with zero bootstrap overhead.
- **Boot Tax**: ~0ms.
- **Latency**: Sub-millisecond.
- **Worker Recycling**: Default `--max-requests=1000` is enabled in `Dockerfile` to guard against potential memory leaks in long-lived workers.

## 2. Bytecode & Server Layer Excellence: OPcache, JIT & Caddyfile
- **OPcache**: Bytecode is cached in shared memory (`opcache.validate_timestamps=0` in production).
- **JIT**: Enabled in **Tracing Mode** for native CPU execution of hotspots.
- **Custom Caddyfile**: Configured with `encode zstd br gzip`, static asset caching (`max-age=31536000, immutable`), and security headers (`X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`).

## 3. Automated Production Framework Optimization
During startup (`docker-entrypoint.sh`), when `APP_ENV=production`, the container automatically warms:
- `php artisan optimize`: Caches configuration, routes, and views.
- `php artisan filament:optimize`: Specifically caches Filament resources, pages, widgets, and components.
- `php artisan icons:cache`: Pre-caches FluentUI SVG icons to eliminate disk I/O.

## 4. Coolify Deployment Recommendations (Zero-Downtime)

### Option A: Standard Application Deployment (RECOMMENDED for Zero-Downtime)
1. In Coolify, create a new resource: **Application** -> **Public/Private Repository** -> Select your repository.
2. Build Pack: **Dockerfile**.
3. Ports Exposes: `80`.
4. Domain: Set your domain (e.g. `https://admin.dvlpid.my.id`).
5. Coolify will manage Traefik SSL and use rolling updates (starts new container, waits for healthcheck `http://localhost/up`, shifts traffic, then removes old container).

### Option B: Docker Compose Deployment
1. If deploying via `docker-compose.yml`, ensure the server network `coolify` is attached.
2. Health check includes `start_period: 30s` to allow database migration and initial caching without premature failures.

## 5. Required Environment Variables on Coolify
Ensure these Environment Variables are set in Coolify:
- `APP_ENV`: `production`
- `APP_DEBUG`: `false`
- `APP_KEY`: *(Generated via artisan key:generate)*
- `APP_URL`: `https://admin.dvlpid.my.id`
- `DB_HOST`: *(Your database container/host name)*
- `DB_DATABASE`: *(Your database name)*
- `DB_USERNAME`: *(Your database username)*
- `DB_PASSWORD`: *(Your database password)*
- `REDIS_HOST`: *(Your redis container/host name)*
- `OCTANE_MAX_REQUESTS`: `1000`
- `PWA_ENABLED`, `PWA_URL`, `PWA_ALLOWED_REDIRECT_URLS`, & `CORS_ALLOWED_ORIGINS`: *(default `PWA_ENABLED=false` dan `PWA_URL=` kosong selama frontend PWA belum rilis; ubah ke `true` + URL PWA saat siap)*
- `REMINDER_H0_PAGI_TIME`, `REMINDER_DIGEST_PAGI_TIME`, `REMINDER_PJ_DIGEST_TIME`, `REMINDER_H0_SIANG_TIME`, `REMINDER_H1_SORE_TIME`: *(Opsional, default `07:00`, `08:00`, `08:30`, `14:00`, `15:30` WIB)*
- `REMINDER_DEADLINE_CUTOFF_DATE`: *(Opsional, format `YYYY-MM-DD`; membatasi pengingat `T8` dan evaluasi tenggat agar ST historis sebelum go-live tidak dianggap terlambat)*
- **Aktivasi Pengingat WA (*Opt-In*)**: Tiga toggle baru (`whatsapp_notify_perjadin_deadline`, `whatsapp_notify_perjadin_visum`, `whatsapp_notify_perjadin_pj_digest`) default-nya **mati** (`false`) saat deploy perdana dan dapat dinyalakan bertahap lewat menu **Pengaturan**.

## 6. Laravel Scheduler (Pengingat WhatsApp Otomatis)
Pastikan di Coolify ditambahkan **Scheduled Task** (atau cron host) yang berjalan setiap menit di dalam container `app` agar jadwal di `routes/console.php` dieksekusi:
```bash
php artisan schedule:run >> /dev/null 2>&1
```
Frekuensi: `* * * * *` (setiap menit). Jangan jalankan dua instance scheduler paralel untuk menghindari duplikasi pengiriman.

---
*Maintained by Antigravity AI - September 2026*
