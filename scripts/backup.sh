#!/usr/bin/env bash
# Backup terenkripsi MotoGuard (database MySQL + private document storage) menggunakan `age`.
# - Wajib umask 077 dan fail-closed bila `age` atau `BACKUP_AGE_RECIPIENT` tidak tersedia.
# - Streaming langsung ke `age`: TIDAK pernah menulis file `.sql`, `.sql.gz`, atau `.tar.gz` plaintext ke disk.
# - Simpan private identity key `age` secara offline/terpisah dari VPS dan media backup.
#
# Pemakaian:
#   BACKUP_AGE_RECIPIENT=age1... scripts/backup.sh
#   COMPOSE_FILES="-f compose.yaml -f compose.dev.yaml" BACKUP_AGE_RECIPIENT=age1... scripts/backup.sh
set -euo pipefail
umask 077

cd "$(dirname "$0")/.."
KEEP="${KEEP:-7}"
DIR="${BACKUP_DIR:-backups}"
RECIPIENT="${BACKUP_AGE_RECIPIENT:-}"
PRIVATE_DIR="${PRIVATE_STORAGE_DIR:-}"
read -r -a CF <<< "${COMPOSE_FILES:--f compose.yaml}"

if ! command -v age >/dev/null 2>&1; then
  echo "backup GAGAL (fail-closed): biner 'age' tidak terpasang." >&2
  exit 1
fi
if [[ -z "$RECIPIENT" ]]; then
  echo "backup GAGAL (fail-closed): BACKUP_AGE_RECIPIENT (public key age1...) wajib diset." >&2
  exit 1
fi

mkdir -p "$DIR"
chmod 700 "$DIR"
STAMP="$(date -u +%Y%m%d-%H%M%S)"
DB_OUT="$DIR/motoguard-db-$STAMP.sql.gz.age"
DB_TMP="$DB_OUT.part"
DOCS_OUT="$DIR/motoguard-docs-$STAMP.tar.gz.age"
DOCS_TMP="$DOCS_OUT.part"

cleanup() {
  rm -f "$DB_TMP" "$DOCS_TMP"
}
trap cleanup EXIT ERR INT TERM

# 1. Stream mysqldump -> gzip -> age (tanpa file plaintext di disk)
docker compose "${CF[@]}" exec -T db sh -c \
  'exec mysqldump --single-transaction --quick --no-tablespaces --routines --triggers \
     -u"$MYSQL_USER" -p"$MYSQL_PASSWORD" "$MYSQL_DATABASE" 2>/dev/null' \
  | gzip -9 \
  | age -r "$RECIPIENT" -o "$DB_TMP"

if [[ ! -s "$DB_TMP" ]] || ! head -n 1 "$DB_TMP" | grep -q "^age-encryption.org/v1"; then
  echo "backup GAGAL: hasil enkripsi age untuk DB tidak valid." >&2
  exit 1
fi
chmod 600 "$DB_TMP"
mv "$DB_TMP" "$DB_OUT"
echo "backup db terenkripsi ok: $DB_OUT ($(du -h "$DB_OUT" | cut -f1))"

# 2. Stream private document storage -> tar.gz -> age (jika volume/dir tersedia)
if [[ -n "$PRIVATE_DIR" && -d "$PRIVATE_DIR" ]]; then
  tar -C "$PRIVATE_DIR" -czf - . | age -r "$RECIPIENT" -o "$DOCS_TMP"
else
  docker compose "${CF[@]}" exec -T app sh -c \
    'D="${PRIVATE_STORAGE_DIR:-/var/lib/motoguard/private}"; mkdir -p "$D"; tar -C "$D" -czf - .' \
    | age -r "$RECIPIENT" -o "$DOCS_TMP"
fi

if [[ ! -s "$DOCS_TMP" ]] || ! head -n 1 "$DOCS_TMP" | grep -q "^age-encryption.org/v1"; then
  echo "backup GAGAL: hasil enkripsi age untuk dokumen privat tidak valid." >&2
  exit 1
fi
chmod 600 "$DOCS_TMP"
mv "$DOCS_TMP" "$DOCS_OUT"
echo "backup dokumen terenkripsi ok: $DOCS_OUT ($(du -h "$DOCS_OUT" | cut -f1))"

# 3. Rotasi: simpan $KEEP arsip terbaru untuk masing-masing jenis.
for pattern in "motoguard-db-*.sql.gz.age" "motoguard-docs-*.tar.gz.age"; do
  ls -1t "$DIR"/$pattern 2>/dev/null | tail -n +"$((KEEP + 1))" | while read -r f; do
    rm -f -- "$f" && echo "rotasi: hapus $f"
  done
done
