#!/usr/bin/env bash
# Tampilkan URL publik quick tunnel (*.trycloudflare.com) dari log container tunnel-quick.
# Pakai: scripts/tunnel-url.sh   (tunggu maks 30 dtk)
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
COMPOSE=(docker compose -f "$ROOT/compose.yaml" -f "$ROOT/compose.dev.yaml" --profile quick)
for _ in $(seq 1 30); do
  url="$("${COMPOSE[@]}" logs tunnel-quick 2>/dev/null | grep -oE 'https://[a-z0-9-]+\.trycloudflare\.com' | tail -1 || true)"
  if [[ -n "$url" ]]; then
    echo "$url"
    echo "Catatan: URL ini publik selama container jalan. Matikan: docker compose -f compose.yaml -f compose.dev.yaml --profile quick stop tunnel-quick" >&2
    exit 0
  fi
  sleep 1
done
echo "URL belum muncul. Cek: docker compose -f compose.yaml -f compose.dev.yaml --profile quick logs --tail=30 tunnel-quick" >&2
exit 1
