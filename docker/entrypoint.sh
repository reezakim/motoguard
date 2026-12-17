#!/bin/sh
# Migrasi otomatis hanya dijalankan oleh service app (RUN_MIGRATIONS=true).
# Seeding data demo TIDAK PERNAH dijalankan otomatis saat startup agar startup baru selalu bersih.
set -e
if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
  php bin/migrate.php --wait-db=60
fi
exec "$@"
