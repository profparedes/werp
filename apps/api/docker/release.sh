#!/bin/sh
set -eu

# Safe API release: runs migrations with the owner role (DB_MIGRATION_*)
# and warms Laravel caches. Do not use the runtime role for migrations.
php artisan migrate --database=pgsql_migration --force
php artisan optimize
