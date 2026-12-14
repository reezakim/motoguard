#!/usr/bin/env bash
# Restore drill untuk memverifikasi arsip backup terenkripsi `age` tanpa menyentuh DB produksi.
# Pemakaian:
#   AGE_IDENTITY_FILE=/path/to/offline-key.txt scripts/restore-drill.sh backups/motoguard-db-*.sql.gz.age [backups/motoguard-docs-*.tar.gz.age]
set -euo pipefail
umask 077

if [[ $# -lt 1 ]]; then
  echo "Pemakaian: AGE_IDENTITY_FILE=<key> $0 <db.sql.gz.age> [docs.tar.gz.age]" >&2
  exit 1
fi
DB_ARCHIVE="$1"
DOCS_ARCHIVE="${2:-}"
KEY_FILE="${AGE_IDENTITY_FILE:-}"
DRILL_DB="${DRILL_DB:-motoguard_restore_drill}"
read -r -a CF <<< "${COMPOSE_FILES:--f compose.yaml}"

if ! command -v age >/dev/null 2>&1; then
  echo "restore-drill GAGAL: biner 'age' tidak ditemukan." >&2
  exit 1
fi
if [[ -z "$KEY_FILE" || ! -f "$KEY_FILE" ]]; then
  echo "restore-drill GAGAL: AGE_IDENTITY_FILE wajib menunjuk ke berkas identity key age." >&2
  exit 1
fi
if [[ ! -f "$DB_ARCHIVE" ]]; then
  echo "restore-drill GAGAL: arsip DB tidak ditemukan: $DB_ARCHIVE" >&2
  exit 1
fi

TMP_DIR="$(mktemp -d)"
cleanup() {
  rm -rf "$TMP_DIR"
  docker compose "${CF[@]}" exec -T db sh -c \
    "mysql -uroot -p\"\$MYSQL_ROOT_PASSWORD\" -e 'DROP DATABASE IF EXISTS \`${DRILL_DB}\`;'" >/dev/null 2>&1 || true
}
trap cleanup EXIT ERR INT TERM

echo "[1/3] Membuat database sementara ${DRILL_DB} dan memulihkan arsip DB terenkripsi..."
docker compose "${CF[@]}" exec -T db sh -c \
  "mysql -uroot -p\"\$MYSQL_ROOT_PASSWORD\" -e 'DROP DATABASE IF EXISTS \`${DRILL_DB}\`; CREATE DATABASE \`${DRILL_DB}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;'"

age -d -i "$KEY_FILE" "$DB_ARCHIVE" \
  | gunzip -c \
  | docker compose "${CF[@]}" exec -T db sh -c "mysql -uroot -p\"\$MYSQL_ROOT_PASSWORD\" \"${DRILL_DB}\""

TABLES="$(docker compose "${CF[@]}" exec -T db sh -c \
  "mysql -N -uroot -p\"\$MYSQL_ROOT_PASSWORD\" -e 'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = \"${DRILL_DB}\";'")"
echo "[2/3] Verifikasi DB sementara: ${TABLES} tabel berhasil dipulihkan."
if [[ "${TABLES:-0}" -lt 5 ]]; then
  echo "restore-drill GAGAL: jumlah tabel hasil restore terlalu sedikit (${TABLES})." >&2
  exit 1
fi

if [[ -n "$DOCS_ARCHIVE" && -f "$DOCS_ARCHIVE" ]]; then
  mkdir -p "$TMP_DIR/docs"
  age -d -i "$KEY_FILE" "$DOCS_ARCHIVE" | tar -C "$TMP_DIR/docs" -xzf -
  DOC_COUNT="$(find "$TMP_DIR/docs" -type f | wc -l | tr -d ' ')"
  echo "[3/3] Verifikasi arsip dokumen privat: ${DOC_COUNT} berkas terenkripsi berhasil diekstrak ke direktori sementara."
else
  echo "[3/3] Arsip dokumen tidak diberikan; verifikasi DB selesai."
fi

echo "RESTORE DRILL LULUS (database & temp dir akan dibersihkan otomatis)."
