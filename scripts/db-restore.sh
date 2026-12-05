#!/usr/bin/env bash
# Kembalikan database COPM ke isi file snapshot (schema kreatif dihapus lalu dibuat ulang).
# Pakai: DB_PASSWORD=... ./scripts/db-restore.sh database/backups/snapshot-xxxx.sql
set -euo pipefail
cd "$(dirname "$0")/.."

: "${DB_HOST:=127.0.0.1}"
: "${DB_PORT:=5432}"
: "${DB_NAME:=copm}"
: "${DB_USER:=postgres}"
: "${DB_PASSWORD:?DB_PASSWORD belum diisi}"

file="${1:?sebutkan file snapshot, contoh: ./scripts/db-restore.sh database/backups/snapshot-20261204-1922.sql}"
[ -f "$file" ] || { echo "file tidak ditemukan: $file" >&2; exit 1; }
dir=$(cd "$(dirname "$file")" && pwd)
base=$(basename "$file")

echo "Target : $DB_USER@$DB_HOST:$DB_PORT/$DB_NAME"
echo "File   : $file"
echo "Isi schema kreatif di target akan DIHAPUS dan diganti isi file di atas."
read -r -p "Lanjut? ketik 'ya': " answer
[ "$answer" = "ya" ] || { echo "dibatalkan."; exit 1; }

docker run --rm -i -e PGPASSWORD="$DB_PASSWORD" -v "$dir:/in:ro" postgres:18-alpine \
  psql -h "$DB_HOST" -p "$DB_PORT" -U "$DB_USER" -d "$DB_NAME" -q -v ON_ERROR_STOP=1 -f "/in/$base"

echo "restore selesai. Verifikasi: select count(*) from kreatif.proyek; (harus 136 untuk baseline)"
