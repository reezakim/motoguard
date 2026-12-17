#!/usr/bin/env bash
# Unduh Tesseract.js (OCR KTP di browser) lalu salin ke public/assets/vendor/tesseract/.
# Butuh Docker saja; repo tidak menyimpan package.json atau node_modules.
# Hanya varian core LSTM: tesseract.js memilih salah satu dari tiga sesuai dukungan SIMD browser.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
DEST="$ROOT/public/assets/vendor/tesseract"
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT

docker run --rm -u "$(id -u):$(id -g)" -e HOME=/tmp -v "$TMP":/w -w /w node:24-alpine \
  npm i --no-audit --no-fund --ignore-scripts \
  tesseract.js@7.0.0 tesseract.js-core@7.0.0 @tesseract.js-data/ind@1.0.0

M="$TMP/node_modules"
mkdir -p "$DEST"
cp "$M/tesseract.js/dist/tesseract.min.js" \
   "$M/tesseract.js/dist/worker.min.js" \
   "$M/tesseract.js-core/tesseract-core-lstm.wasm.js" \
   "$M/tesseract.js-core/tesseract-core-simd-lstm.wasm.js" \
   "$M/tesseract.js-core/tesseract-core-relaxedsimd-lstm.wasm.js" \
   "$M/@tesseract.js-data/ind/4.0.0_best_int/ind.traineddata.gz" \
   "$DEST/"
cp "$M/tesseract.js/LICENSE.md" "$DEST/LICENSE-tesseract.js.md"
cp "$M/tesseract.js-core/LICENSE" "$DEST/LICENSE-tesseract.js-core"
echo "Tesseract.js 7.0.0 + data ind tersalin ke public/assets/vendor/tesseract/"
