# Deploy EduLock CBT ke VPS (Docker Compose)

## Diagram layanan

```
Internet ──▶ Caddy (80/443, auto-HTTPS) ──▶ nginx (statis + FastCGI)
                                              │
                                              ▼
                                       app (php:8.5-fpm)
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

# Pastikan redirect memakai HTTPS, bukan http:// (mixed content).
curl -sSI https://ujian.domain.example/dashboard | grep -i '^location:'
#   -> Location: https://ujian.domain.example/login

# Setelah membuka halaman login dari browser, pastikan log nginx mencatat
# IP klien, bukan IP container Caddy.
docker compose logs --tail=5 nginx

# 6. Seed admin — SEKALI SAJA (kebijakan repo: seed terpisah dari migrate)
docker compose run --rm app php artisan db:seed --force

# 7. Backup database (manual dulu; pasang cron setelah restore diuji)
BACKUP_DIR=/var/backups/edulock sh deploy/backup.sh
```

### Update aplikasi ke versi baru

```bash
cd /opt/edulock
git pull
docker compose up -d --build        # migrate baru otomatis di entrypoint
```

### Catatan penting

- **URL HTTPS**: Caddy menghentikan TLS dan mengirim `X-Forwarded-Proto: https`;
  nginx meneruskan header itu (bukan `$scheme`, karena koneksi Caddy→nginx
  selalu HTTP) dan menetapkan `X-Forwarded-Port: 443`. Tanpa ini Laravel membuat
  URL `http://` dan `fetch()` autosave bisa diblokir sebagai mixed content.
  Verifikasi dengan perintah `curl` di langkah 5: `Location` harus `https://`.
- **IP klien**: nginx memulihkan IP siswa dari `X-Forwarded-For` Caddy lewat
  `real_ip`, jadi `exam_sessions.ip_address`/`violations.ip_address` dan log
  akses mencatat IP siswa, bukan IP container proxy.
- **APP_KEY harus permanen.** Di produksi entrypoint **berhenti** bila
  `APP_KEY` kosong atau `APP_DEBUG=true`; fallback key otomatis hanya berlaku
  untuk non-produksi. Key fallback **hilang saat container dibuat ulang** →
  semua pengguna ter-logout. Selalu set `APP_KEY` di `.env` (langkah 3).
- **Migrate ≠ seed.** Entrypoint hanya menjalankan `migrate --force`.
  Seed admin manual satu kali (langkah 6). Ulangi seed hanya jika sengaja.
- **Backup**: `deploy/backup.sh` mendump database (retensi default 14 hari).
  Gambar soal di volume `app-storage` dicadangkan terpisah; sertifikat TLS di
  `caddy-data` jangan dihapus bila tak mau request ulang. Lihat bagian
  "Backup & restore" di bawah.
- **Log container**: `compose.yaml` memakai json-file `max-size: 10m` dan
  `max-file: 3` untuk semua service, supaya disk VPS tidak penuh.
- **Cache produksi**: entrypoint menjalankan `php artisan optimize` (config,
  routes, view) tiap start. `opcache.validate_timestamps=0` → perubahan kode
  butuh rebuild/restart image (normal untuk produksi).
- **Ukuran unggah** (Catatan Teknis № 61): PHP 8M/16M, nginx `client_max_body_size 16m`.
  Impor massal uji 5.000 baris lolos dengan konfigurasi ini.
- **Penjadwalan**: `schedule:work` berjalan di service `scheduler`; jangan
  matikan. `exam:enforce-idle` (kunci ujian idle) butuh service ini.

## Backup & restore

Script `deploy/backup.sh` menjalankan `mysqldump` di container `db`,
mengompres hasilnya, menguji integritas gzip, lalu menghapus backup yang lebih
lama dari `RETENTION_DAYS` (default 14 hari). Hasil default ada di `./backups`
dengan permission 600.

```bash
# Manual
BACKUP_DIR=/var/backups/edulock sh deploy/backup.sh

# Otomatis tiap hari 02:00 (cron user yang bisa docker compose)
0 2 * * * cd /opt/edulock && BACKUP_DIR=/var/backups/edulock sh deploy/backup.sh >> /var/log/edulock-backup.log 2>&1
```

Backup lokal tidak cukup bila disk VPS rusak: salin `BACKUP_DIR` ke disk atau
objek storage lain secara berkala.

### Uji restore (wajib sebelum ujian)

```bash
# 1. Buat database scratch
docker compose exec -T db sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot -e "DROP DATABASE IF EXISTS restore_test; CREATE DATABASE restore_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"'

# 2. Impor backup ke database scratch (bukan database produksi)
gunzip -c /var/backups/edulock/edulock-....sql.gz | \
  docker compose exec -T db sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot restore_test'

# 3. Cek jumlah data
docker compose exec -T db sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot -N -e "SELECT COUNT(*) FROM restore_test.users;"'

# 4. Bersihkan
docker compose exec -T db sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot -e "DROP DATABASE restore_test;"'
```

Gambar soal di volume `app-storage` tidak termasuk dump database. Cadangkan
terpisah, misalnya:

```bash
docker compose exec -T app tar czf - -C /var/www/html/storage . > /var/backups/edulock/app-storage-$(date +%F).tgz
```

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
  php/entrypoint.sh           # guard APP_KEY -> wait DB -> migrate -> optimize
  backup.sh                   # dump MySQL + retensi (host cron)
  caddy/Caddyfile             # auto-HTTPS, {$SITE_ADDRESS:localhost}
  README.md                   # dokumen ini
```