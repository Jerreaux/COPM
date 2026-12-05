#!/usr/bin/env bash
# Simpan snapshot database COPM ke database/backups/<label>-<waktu>.sql
# Pakai: DB_PASSWORD=... ./scripts/db-snapshot.sh [label]
set -euo pipefail
cd "$(dirname "$0")/.."

: "${DB_HOST:=127.0.0.1}"
: "${DB_PORT:=5432}"
: "${DB_NAME:=copm}"
: "${DB_USER:=postgres}"
: "${DB_PASSWORD:?DB_PASSWORD belum diisi}"

label="${1:-snapshot}"
stamp=$(date +%Y%m%d-%H%M)
base="${label}-${stamp}.sql"
mkdir -p database/backups

docker run --rm -e PGPASSWORD="$DB_PASSWORD" -v "$PWD/database/backups:/out" postgres:18-alpine \
  pg_dump -h "$DB_HOST" -p "$DB_PORT" -U "$DB_USER" -d "$DB_NAME" \
  --no-owner --no-privileges --clean --if-exists -f "/out/$base"

echo "snapshot tersimpan: database/backups/$base ($(du -h "database/backups/$base" | cut -f1))"
