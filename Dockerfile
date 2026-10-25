# syntax=docker/dockerfile:1.7

###############################################################################
# Multi-stage build untuk EduLock (aplikasi ujian digital, Laravel 13 / PHP 8.5)
#
#   stage base   -> php:8.5-fpm-alpine + ekstensi (gd, zip, mbstring, ...)
#   stage assets -> build aset Vite (npm ci + vite build)
#   stage deps   -> composer install --no-dev memakai base (ext-gd dll. tersedia,
#                   image composer:2 tidak punya ext-gd sehingga TIDAK dipakai
#                   sebagai base deps; binary composer saja yang di-copy)
#   stage runtime-> base + kode + vendor + aset ter-build + entrypoint
#
# Versi PHP dari composer.lock: laravel/framework v13.33 & symfony 8.x butuh
# php >= 8.4.1 (lock dibuat di PHP 8.5 lokal) -> image php:8.5-fpm-alpine.
#
# Konfigurasi produksi yang WAJIB (Catatan Teknis № 61) diinjeksi lewat
# deploy/php/zz-docker.ini: upload_max_filesize=8M, post_max_size=16M,
# memory_limit=512M, max_execution_time=120.
###############################################################################

########################## Stage 1: base php-fpm + ekstensi ###################
FROM php:8.5-fpm-alpine AS base

# Ekstensi yang sudah ADA di php:8.5-fpm-alpine (tidak di-install ulang —\
# docker-php-ext-install pada ekstensi ter-compile memicu bug "can't stat
# 'modules/*'", lihat docker-library/php#1049):
#   mbstring, fileinfo, Zend OPcache, dom, xml, dll.
# Yang benar-benar PERLU dibuild: pdo_mysql (DB), gd + zip + xml* (sumber
# phpoffice/phpspreadsheet & phpword), exif (metadata gambar, opsional).
# intl TIDAK di-install: tidak diwajibkan composer.json, hemat ~40MB.
#
# Pola: library runtime di-install eksplisit dulu, dev header lewat virtual
# package sehingga `apk del .build-deps` tidak menyentuh library runtime.
RUN apk add --no-cache \
        freetype libpng libjpeg-turbo libzip \
    && apk add --no-cache --virtual .build-deps \
        freetype-dev libpng-dev libjpeg-turbo-dev libzip-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install \
        pdo_mysql gd zip exif \
    && apk del .build-deps

########################## Stage 2: aset frontend ############################
FROM node:22-alpine AS assets

WORKDIR /app

# npm ci butuh package-lock.json; salin dulu untuk memanfaatkan cache layer.
COPY package.json package-lock.json ./
RUN npm ci

COPY . .
RUN npm run build

########################## Stage 3: dependensi PHP ############################
FROM base AS deps

# composer:2 tidak punya ext-gd; ambil binary composer-nya saja dan jalankan
# composer install di atas base (ext lengkap) supaya platform sama (PHP 8.5).
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

# --no-scripts: package:discover butuh bootstrap & env, dijalankan nanti di
# entrypoint runtime. --no-dev: image produksi tanpa phpunit/dusk/pint.
COPY composer.json composer.lock ./
RUN composer install --no-dev --prefer-dist --no-scripts --no-interaction \
        --optimize-autoloader --no-progress

########################## Stage 4: runtime ###################################
FROM base AS runtime

WORKDIR /var/www/html

# Vendor dari stage Composer (tanpa source aplikasi -> layer kecil).
COPY --from=deps /app/vendor ./vendor

# Aset Vite dari stage assets.
COPY --from=assets /app/public/build ./public/build

# Seluruh source aplikasi. .dockerignore menyaring node_modules, .env, dst.
COPY . .

# php.ini produksi + entrypoint.
COPY deploy/php/zz-docker.ini "$PHP_INI_DIR/conf.d/zz-docker.ini"
COPY deploy/php/entrypoint.sh /usr/local/bin/entrypoint
RUN chmod +x /usr/local/bin/entrypoint \
    && mkdir -p storage/app/public storage/app/private \
        storage/framework/cache/data storage/framework/sessions \
        storage/framework/testing storage/framework/views \
        storage/logs bootstrap/cache \
    # buang manifest provider hasil build dev (mereferensikan paket --dev seperti
    # laravel/dusk yang TIDAK ada di vendor image); artisan pertama di container
    # meregenerasinya dari vendor/composer/installed.json (--no-dev)
    && rm -f bootstrap/cache/packages.php bootstrap/cache/services.php

# Container berjalan sebagai root (default image php-fpm): entrypoint butuh
# chown storage; pekerja php-fpm turun ke www-data via pool bawaan.
ENTRYPOINT ["entrypoint"]
CMD ["php-fpm"]