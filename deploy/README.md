# Deploy EduLock CBT ke VPS (Docker Compose)

## Diagram layanan

```
Internet ──▶ Caddy (80/443, auto-HTTPS) ──▶ nginx (statis + FastCGI)
                                              │
                                              ▼
                                       app (php:8.3-fpm)
                                              │
                          ┌───────────────────┼───────────────────┐
                          ▼                   ▼                   ▼
                      MySQL 8.4          scheduler            volume app-storage
                      (volume db-data)   (schedule:work)      (gambar soal, log)
```

- **Caddy** satu-satunya yang mengekspos port 80/443 (auto-HTTPS Let's Encrypt).
- **nginx** melayani aset statis + meneruskan PHP ke `app:9000`.
- **app** container php-fpm; entrypoint menunggu DB lalu `migrate --force` (tanpa seed).
- **scheduler** menjalankan `schedule:work` (kritikal CBT: `exam:enforce-idle` tiap menit).
- Backup of truth env: `.env` di root repo; komposisi env dibaca `env_file: ${ENV_FILE:-.env}`.

## Prasyarat VPS

- Docker Engine ≥ 24 + plugin Compose v2 (`docker compose version`).
- Domain + DNS A/AAAA menunjuk ke IP VPS (untuk auto-HTTPS).
- Port 80 & 443 terbuka di firewall.

## Runbook (satu kali / per update)

```bash
# 1. Ambil kode
git clone <repo-url> /opt/edulock && cd /opt/edulock

# 2. Buat .env produksi lalu isi — JANGAN commit file ini
cp .env.example .env

# Wajib diisi di .env:
#   APP_ENV=production
#   APP_DEBUG=false
#   APP_URL=https://ujian.domain.example
#   SITE_ADDRESS=ujian.domain.example        (dipakai Caddy)
#   DB_DATABASE=..., DB_USERNAME=..., DB_PASSWORD=..., DB_ROOT_PASSWORD=...
#   SESSION_SECURE_COOKIE=true
#   MAIL_* (opsional, sesuai kebutuhan)

# 3. Generate APP_KEY sekali, lalu tempelkan ke .env:
docker compose run --rm app php artisan key:generate --show
#   -> APP_KEY=base64:...   (tempel ke .env)

# 4. Build & nyalakan seluruh layanan
docker compose up -d --build

# 5. Verifikasi
docker compose ps                  # semua "running" (db "healthy")
curl -sSf https://ujian.domain.example/up   # -> 200 OK

# 6. Seed admin — SEKALI SAJA (kebijakan repo: seed terpisah dari migrate)
docker compose run --rm app php artisan db:seed --force

# 7. Backup volume database secara berkala:
docker compose exec db sh -c 'MYSQL_PWD=$MYSQL_ROOT_PASSWORD mysqldump -uroot --all-databases' > backup-$(date +%F).sql
```

### Update aplikasi ke versi baru

```bash
cd /opt/edulock
git pull
docker compose up -d --build        # migrate baru otomatis di entrypoint
```

### Catatan penting

- **Schema URL HTTPS sudah ditangani**: `bootstrap/app.php` memakai
  `trustProxies(at: '*')` dan nginx menimpa `X-Forwarded-Proto: $scheme`
  sebelum diteruskan ke PHP, jadi semua URL yang digenerate (redirect,
  `route()`) selalu HTTPS dan cookie sesi otomatis `secure`.
- **APP_KEY harus permanen.** Bila kosong, entrypoint membuat fallback di dalam
  container yang **hilang saat container dibuat ulang** → semua pengguna
  ter-logout. Selalu set `APP_KEY` di `.env` (langkah 3).
- **Migrate ≠ seed.** Entrypoint hanya menjalankan `migrate --force`.
  Seed admin manual satu kali (langkah 6). Ulangi seed hanya jika sengaja.
- **Backup**: volume `db-data` (database) + `app-storage` (gambar soal, log).
  Sertifikat TLS di `caddy-data` — jangan dihapus bila tak mau request ulang.
- **Cache produksi**: entrypoint menjalankan `php artisan optimize` (config,
  routes, view) tiap start. `opcache.validate_timestamps=0` → perubahan kode
  butuh rebuild/restart image (normal untuk produksi).
- **Ukuran unggah** (Catatan Teknis № 61): PHP 8M/16M, nginx `client_max_body_size 16m`.
  Impor massal uji 5.000 baris lolos dengan konfigurasi ini.
- **Penjadwalan**: `schedule:work` berjalan di service `scheduler`; jangan
  matikan. `exam:enforce-idle` (kunci ujian idle) butuh service ini.

## Uji lokal tanpa menyentuh .env dev

```bash
# Buat file env tes (di luar repo, mis. ~/edulock-env.test), isi spt .env,
# lalu:
docker compose --env-file ~/edulock-env.test up -d --build
# SITE_ADDRESS kosong -> Caddy default "localhost", akses http://localhost
```

## Struktur file

```
Dockerfile                    # multi-stage: node build -> composer -> php-fpm
.dockerignore
compose.yaml                  # 5 service + 4 volume
deploy/
  nginx/default.conf          # statis + FastCGI, client_max_body_size 16m
  php/zz-docker.ini           # php.ini produksi (8M/16M/512M/120, opcache)
  php/entrypoint.sh           # wait DB -> migrate -> storage:link -> optimize
  caddy/Caddyfile             # auto-HTTPS, {$SITE_ADDRESS:localhost}
  README.md                   # dokumen ini
```