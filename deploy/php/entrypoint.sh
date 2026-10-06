#!/bin/sh
# ---------------------------------------------------------------------------
# deploy/php/entrypoint.sh — entrypoint container app & scheduler EduLock.
#
# Urutan:
#   1. chown storage bootstrap/cache (volume baru milik root)
#   2. APP_KEY fallback bila kosong (warning: hanya bertahan di container)
#   3. [php-fpm saja] tunggu DB -> migrate --force (TANPA seed) -> storage:link
#   4. [php-fpm saja] optimasi produksi (config/route/view cache)
#   5. exec perintah (php-fpm atau schedule:work)
#
# Migrate dipisah dari seed: seed admin dijalankan MANUAL satu kali di VPS
# (docker compose run --rm app php artisan db:seed --force). Kebijakan repo:
# jangan sembarangan migrate --seed / migrate:fresh.
# ---------------------------------------------------------------------------
set -eu

cd /var/www/html

echo "[entrypoint] chown storage & bootstrap/cache ..."
chown -R www-data:www-data storage bootstrap/cache 2>/dev/null || true

# --- 2. APP_KEY ---
if [ -z "${APP_KEY:-}" ]; then
    [ -f .env ] || cp .env.example .env
    if ! grep -q '^APP_KEY=base64:' .env; then
        php artisan key:generate --force --ansi
        echo "[entrypoint][!] APP_KEY di-generate otomatis & tersimpan di container." >&2
        echo "                Key ini HILANG saat container dibuat ulang (semua" >&2
        echo "                pengguna akan ter-logout). Tetapkan APP_KEY permanen" >&2
        echo "                di .env produksi (lihat deploy/README.md)." >&2
    fi
fi

# --- 3 & 4: hanya untuk service app (php-fpm), bukan scheduler ---
if [ "${1:-php-fpm}" = "php-fpm" ]; then
    # Regenerasi manifest paket: vendor image adalah --no-dev, sedangkan
    # bootstrap/cache/packages.php bawaan repo berasal dari vendor dev lokal.
    php artisan package:discover --ansi

    echo "[entrypoint] menunggu database & migrate --force (tanpa seed) ..."
    i=0
    until php artisan migrate --force --no-interaction; do
        i=$((i + 1))
        if [ "$i" -ge 60 ]; then
            echo "[entrypoint] migrate gagal setelah 60 percobaan (~2 menit)." >&2
            exit 1
        fi
        echo "[entrypoint] DB belum siap, percobaan ${i}/60 ..." >&2
        sleep 2
    done

    echo "[entrypoint] storage:link ..."
    rm -f public/storage
    php artisan storage:link

    if [ "${APP_ENV:-production}" = "production" ]; then
        echo "[entrypoint] optimasi produksi (optimize) ..."
        php artisan optimize --ansi
    fi
fi

echo "[entrypoint] exec: $*"
exec "$@"