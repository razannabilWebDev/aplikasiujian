#!/bin/sh
# ---------------------------------------------------------------------------
# deploy/backup.sh — backup MySQL EduLock dari host (cron / manual).
#
# Jalankan dari root repo (script otomatis pindah ke root):
#   sh deploy/backup.sh
#
# Variabel opsional:
#   BACKUP_DIR=/var/backups/edulock   (default: ./backups)
#   RETENTION_DAYS=14                 (default: 14)
#
# Catatan:
#   - Butuh akses Docker di host (user cron harus bisa `docker compose`).
#   - dump dijalankan di dalam container db, jadi password tidak tampil di
#     daftar proses host dan tidak perlu client MySQL di host.
#   - Ini backup LOKAL. Salin hasilnya ke disk/objek storage lain; backup di
#     VPS yang sama tidak menolong bila disk VPS rusak.
# ---------------------------------------------------------------------------
set -eu

umask 077

cd "$(dirname "$0")/.."

BACKUP_DIR="${BACKUP_DIR:-./backups}"
RETENTION_DAYS="${RETENTION_DAYS:-14}"
STAMP="$(date -u +%Y%m%dT%H%M%SZ)"
FILE="$BACKUP_DIR/edulock-$STAMP.sql.gz"
TMP="$FILE.tmp"

command -v docker >/dev/null 2>&1 || {
    echo "backup: docker tidak ditemukan di PATH" >&2
    exit 1
}

mkdir -p "$BACKUP_DIR"

# Bersihkan file sementara/arsip rusak bila dump/gzip gagal di tengah jalan.
trap 'rm -f "$TMP" "$FILE"' EXIT HUP INT TERM

echo "[backup] dump database ke $TMP ..."
docker compose exec -T db sh -c \
    'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysqldump -uroot \
        --single-transaction --quick \
        --routines --triggers --events \
        --no-tablespaces \
        --default-character-set=utf8mb4 \
        "$MYSQL_DATABASE"' > "$TMP"

if [ ! -s "$TMP" ]; then
    echo "backup: hasil dump kosong; file tidak disimpan" >&2
    exit 1
fi

gzip -9 -c "$TMP" > "$FILE"
rm -f "$TMP"

# Pastikan arsip benar-benar bisa dibaca sebelum rotasi menghapus backup lama.
gzip -t "$FILE"
trap - EXIT HUP INT TERM

find "$BACKUP_DIR" -type f -name 'edulock-*.sql.gz' \
    -mtime +"$RETENTION_DAYS" -delete

echo "[backup] OK: $FILE ($(du -h "$FILE" | cut -f1))"
