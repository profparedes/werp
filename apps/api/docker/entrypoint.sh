#!/bin/sh
set -eu

PORT="${PORT:-10000}"
echo "WERP API starting on port ${PORT}..."

# O template é uma configuração completa do Nginx (main context), compatível
# com o pacote Alpine (que não usa /etc/nginx/conf.d para server blocks).
sed "s/__PORT__/${PORT}/g" /etc/nginx/templates/werp.conf.template > /etc/nginx/nginx.conf

mkdir -p \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache

chown -R www-data:www-data storage bootstrap/cache 2>/dev/null || true

# Aplica migrations pendentes usando a role proprietária (conexão pgsql_migration,
# configurada por DB_MIGRATION_*). Nunca usa a role de runtime DB_*.
if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
    echo "Running pending migrations with the pgsql_migration connection..."
    php artisan migrate --database=pgsql_migration --force
fi

# Cacheia config/rotas/eventos em runtime (as variáveis do Render só existem aqui).
if [ "${RUN_OPTIMIZE:-false}" = "true" ]; then
    php artisan optimize
fi

exec /usr/bin/supervisord -c /etc/supervisor/conf.d/werp.conf
