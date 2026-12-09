#!/bin/sh
# Migrasi (dan seed demo idempoten) hanya dijalankan oleh service app (RUN_MIGRATIONS=true).
set -e
if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
  php bin/migrate.php --wait-db=60
  if [ "${DEMO_MODE:-false}" = "true" ]; then
    php bin/seed.php
  fi
fi
exec "$@"
