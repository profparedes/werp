#!/bin/sh
set -eu

PORT="${PORT:-10000}"
echo "WERP API starting on port ${PORT}..."

# The template is a complete Nginx configuration (main context), compatible
# with the Alpine package (which does not use /etc/nginx/conf.d for server blocks).
sed "s/__PORT__/${PORT}/g" /etc/nginx/templates/werp.conf.template > /etc/nginx/nginx.conf

mkdir -p \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache

chown -R www-data:www-data storage bootstrap/cache 2>/dev/null || true

# Applies pending migrations using the owner role (pgsql_migration connection,
# configured via DB_MIGRATION_*). Never uses the DB_* runtime role.
if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
    echo "Running pending migrations with the pgsql_migration connection..."
    php artisan migrate --database=pgsql_migration --force
fi

# Caches config/routes/events at runtime (Render variables only exist here).
if [ "${RUN_OPTIMIZE:-false}" = "true" ]; then
    php artisan optimize
fi

exec /usr/bin/supervisord -c /etc/supervisor/conf.d/werp.conf
