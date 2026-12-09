#!/bin/sh
# Referensi; disesuaikan di S0-02. Migrasi hanya dijalankan oleh service app (RUN_MIGRATIONS=true).
set -e
if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
  php bin/migrate.php --wait-db=60
fi
exec "$@"
