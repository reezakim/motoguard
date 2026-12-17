#!/usr/bin/env bash
# Smoke test end-to-end terhadap app operasional MotoGuard.
# Pakai: scripts/smoke.sh [BASE_URL]   (default http://localhost:8080)
# Kredensial: SMOKE_EMAIL + SMOKE_PASSWORD bila diberikan. Jika tidak, script membuat user
# sementara (sandi acak) lewat container app dan menghapusnya di akhir — tidak membaca .env.
set -euo pipefail
BASE="${1:-${BASE_URL:-http://localhost:8080}}"
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
COMPOSE=(docker compose -f "$ROOT/compose.yaml" -f "$ROOT/compose.dev.yaml")
[[ -n "${COMPOSE_FILES:-}" ]] && read -r -a COMPOSE <<<"docker compose $COMPOSE_FILES"
EMAIL="${SMOKE_EMAIL:-}"
PASS="${SMOKE_PASSWORD:-}"
JAR="$(mktemp)"
TEMP_USER=""
cleanup() {
  rm -f "$JAR"
  if [[ -n "$TEMP_USER" ]]; then
    "${COMPOSE[@]}" exec -T app php bin/create-user.php --email="$TEMP_USER" --delete >/dev/null || true
  fi
}
trap cleanup EXIT

if [[ -z "$EMAIL" || -z "$PASS" ]]; then
  EMAIL="smoke-$(date +%s)@motoguard.test"
  PASS="$(head -c 18 /dev/urandom | base64 | tr -d '/+=')"
  "${COMPOSE[@]}" exec -T -e NEW_USER_PASSWORD="$PASS" app \
    php bin/create-user.php --email="$EMAIL" --name="Smoke test" --role=petugas >/dev/null
  TEMP_USER="$EMAIL"
fi

fail=0
ok()   { printf '  ok    %s\n' "$1"; }
bad()  { printf '  GAGAL %s\n' "$1"; fail=1; }
check() { # nama, kode_harap, kode_nyata
  if [[ "$3" == "$2" ]]; then ok "$1 ($3)"; else bad "$1 (harap $2, dapat $3)"; fi
}

echo "Smoke → $BASE"
body="$(curl -s -w '\n%{http_code}' "$BASE/healthz")"
check "GET /healthz" 200 "${body##*$'\n'}"
if [[ "${body%$'\n'*}" == '{"ok":true,"db":true}' ]]; then ok "healthz db=true"; else bad "healthz body: ${body%$'\n'*}"; fi

check "GET /api/admin/renters tanpa sesi → 401" 401 "$(curl -s -o /dev/null -w '%{http_code}' "$BASE/api/admin/renters")"
check "POST reveal NIK tanpa sesi → 401" 401 "$(curl -s -o /dev/null -w '%{http_code}' -X POST -H 'Accept: application/json' "$BASE/api/admin/renters/1/reveal")"
check "GET /register dihapus → 404" 404 "$(curl -s -o /dev/null -w '%{http_code}' "$BASE/register")"
check "model OCR KTP tersaji lokal" 200 "$(curl -s -o /dev/null -w '%{http_code}' "$BASE/assets/vendor/tesseract/ind.traineddata.gz")"
asset="$(curl -s "$BASE/login" | grep -o '/assets/v-[0-9a-f]*/css/app\.css' | head -1 || true)"
check "aset berversi tersaji" 200 "$(curl -s -o /dev/null -w '%{http_code}' "$BASE${asset:-/tanpa-versi}")"
check "GET /rekap dihapus → 404" 404 "$(curl -s -o /dev/null -w '%{http_code}' "$BASE/rekap")"
check "ingest aktif, paket kosong → 400" 400 "$(curl -s -o /dev/null -w '%{http_code}' "$BASE/ingest/osmand")"
check "ingest perangkat tak dikenal → 404" 404 "$(curl -s -o /dev/null -w '%{http_code}' "$BASE/ingest/osmand?id=mg-tidakada&lat=-6.9&lon=107.6")"
check "perintah mesin sudah dihapus → 404" 404 "$(curl -s -o /dev/null -w '%{http_code}' "$BASE/api/commands/1")"

csrf="$(curl -s -c "$JAR" "$BASE/login" | grep -o 'name="_csrf" value="[^"]*"' | sed 's/.*value="//;s/"$//' || true)"
if [[ -n "$csrf" ]]; then ok "token CSRF di /login"; else bad "token CSRF tidak ditemukan"; fi

check "POST /login tanpa CSRF → 403" 403 "$(curl -s -o /dev/null -w '%{http_code}' -b "$JAR" \
  --data-urlencode "email=$EMAIL" --data-urlencode "password=$PASS" "$BASE/login")"

check "POST /login → 303" 303 "$(curl -s -o /dev/null -w '%{http_code}' -b "$JAR" -c "$JAR" \
  --data-urlencode "email=$EMAIL" --data-urlencode "password=$PASS" --data-urlencode "_csrf=$csrf" "$BASE/login")"

check "GET / dashboard dengan sesi petugas → 200" 200 "$(curl -s -o /dev/null -w '%{http_code}' -b "$JAR" "$BASE/")"
check "GET /api/admin/locations tanpa izin khusus → 403" 403 "$(curl -s -o /dev/null -w '%{http_code}' -b "$JAR" "$BASE/api/admin/locations")"

if [[ $fail -ne 0 ]]; then echo "SMOKE GAGAL"; exit 1; fi
echo "SMOKE HIJAU"
