# Konfigurasi Environment, PWA Manifest, & Deploy Coolify (`dokterv.dvlpid.my.id`)

---

## 1. Variabel Environment (`.env`)

Buat `.env.example` di repositori frontend:

```dotenv
# URL API Backend Dokter V (tanpa trailing slash)
# Staging : https://admin-stg.dvlpid.my.id
# Produksi: https://admin.dvlpid.my.id
# Lokal   : http://localhost:8200
VITE_API_BASE_URL=https://admin-stg.dvlpid.my.id

# URL Panel Filament Desktop (untuk fallback 503 & menu buka desktop)
VITE_ADMIN_URL=https://admin-stg.dvlpid.my.id

# Nama aplikasi tampilan PWA
VITE_APP_NAME="Dokter V Mobile"
```

*Catatan*: Seluruh whitelist di backend staging (`https://admin-stg.dvlpid.my.id`) sudah mengizinkan `https://dokterv.dvlpid.my.id`, `https://dokterv-stg.dvlpid.my.id`, dan `http://localhost:5173` pada `CORS_ALLOWED_ORIGINS` maupun `PWA_ALLOWED_REDIRECT_URLS`.

---

## 2. Konfigurasi `vite.config.ts` (Svelte) & `vite-plugin-pwa`

- Gunakan plugin `@sveltejs/vite-plugin-svelte` dan `VitePWA` di `vite.config.ts` dengan `base: '/'` agar aset JS/CSS tetap termuat benar saat membuka deep-link nested (seperti `/penugasan/123/laporan`).
- Pada opsi Workbox `vite-plugin-pwa`, set `navigateFallback: '/index.html'` dan `navigateFallbackDenylist: [/^\/api\//, /^\/pwa\/sso\//, /^\/saml\//, /^\/cetak\//]` agar Service Worker tidak mencegat rute backend/SSO/PDF.
- Gunakan ikon resmi dari `public/` (`logo.svg`, `android-chrome-192x192.png`, `android-chrome-512x512.png`, `apple-touch-icon.png`).
- `manifest`:
  - `name`: `"Dokter V Mobile — BPS"`
  - `short_name`: `"Dokter V"`
  - `theme_color`: `"#0D9488"`
  - `background_color`: `"#F8FAFC"`
  - `display`: `"standalone"`
  - `start_url`: `"/"`
- **Aturan Service Worker (Wajib)**:
  - `registerType: "autoUpdate"` agar pembaruan rilis cepat diterima petugas.
  - **Jangan pernah** men-cache request `/api/*`, `/pwa/sso/*`, `/saml/*`, atau `/cetak/*` dengan strategi `CacheFirst` (gunakan `NetworkOnly` untuk seluruh rute API/auth agar token & data kuota tidak basi).

---

## 3. Siap Deploy Coolify ThinkStation (`Dockerfile` + `nginx.conf`)

Repositori frontend dapat memakai `build_pack: dockerfile` di Coolify (`ports_exposes: "80"`, domain `https://dokterv.dvlpid.my.id`):

### `docker/nginx.conf`
```nginx
server {
    listen 80;
    server_name _;
    root /usr/share/nginx/html;
    index index.html;

    location = /healthz {
        access_log off;
        return 200 "ok\n";
        add_header Content-Type text/plain;
    }

    location = /index.html {
        add_header Cache-Control "no-store, no-cache, must-revalidate";
        try_files $uri =404;
    }

    location = /sw.js {
        add_header Cache-Control "no-store, no-cache, must-revalidate";
        try_files $uri =404;
    }

    location /assets/ {
        add_header Cache-Control "public, max-age=31536000, immutable";
        try_files $uri =404;
    }

    location / {
        try_files $uri $uri/ /index.html;
    }
}
```

### `Dockerfile` (Multi-Stage SPA Build)
```dockerfile
FROM node:22-alpine AS builder
WORKDIR /app

ARG VITE_API_BASE_URL=https://admin-stg.dvlpid.my.id
ARG VITE_ADMIN_URL=https://admin-stg.dvlpid.my.id
ARG VITE_APP_NAME="Dokter V Mobile"

ENV VITE_API_BASE_URL=$VITE_API_BASE_URL \
    VITE_ADMIN_URL=$VITE_ADMIN_URL \
    VITE_APP_NAME=$VITE_APP_NAME

COPY package.json package-lock.json* ./
RUN npm ci
COPY . .
RUN npm run build

FROM nginx:alpine AS prod
COPY docker/nginx.conf /etc/nginx/conf.d/default.conf
COPY --from=builder /app/dist /usr/share/nginx/html
EXPOSE 80
HEALTHCHECK --interval=20s --timeout=3s --start-period=10s --retries=3 \
    CMD wget -qO- http://localhost/healthz || exit 1
```

---

## 4. Checklist Aktivasi di Coolify (`dokterv.dvlpid.my.id`)

1. DNS wildcard `*.dvlpid.my.id` sudah mengarah ke Traefik Coolify di ThinkStation.
2. Buat aplikasi baru di Coolify pada project **DokterV**, pilih repositori frontend, `build_pack: Dockerfile`, domain `https://dokterv.dvlpid.my.id`, port `80`.
3. Isi **Build-Time & Runtime Env** `VITE_API_BASE_URL`, `VITE_ADMIN_URL`, `VITE_APP_NAME` sesuai target (Staging `https://admin-stg.dvlpid.my.id` saat pengembangan; ganti ke `https://admin.dvlpid.my.id` saat go-live produksi).
4. Saat go-live produksi di backend Dokter V (`https://admin.dvlpid.my.id`), set env backend:
   - `PWA_ENABLED=true`
   - `PWA_URL=https://dokterv.dvlpid.my.id`
   - `PWA_ALLOWED_REDIRECT_URLS=https://dokterv.dvlpid.my.id`
   - `CORS_ALLOWED_ORIGINS=https://dokterv.dvlpid.my.id`
