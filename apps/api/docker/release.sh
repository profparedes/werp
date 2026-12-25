#!/bin/sh
set -eu

# Release seguro da API: aplica migrations com a role proprietária (DB_MIGRATION_*)
# e aquece os caches do Laravel. Não usar a role de runtime para migrations.
php artisan migrate --database=pgsql_migration --force
php artisan optimize
