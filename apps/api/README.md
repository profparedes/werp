# WERP API

Backend Laravel API-only do WERP (`apps/api`). Consulte o [`CONTEXT.md`](../../CONTEXT.md) e o [`README.md`](../../README.md) da raiz do monorepo para instruções completas.

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan serve       # http://localhost:8000
php artisan test
./vendor/bin/pint
```

Endpoints disponíveis neste momento:

- `GET /api/health` — retorna `{ "status": "ok", "app": "werp-api", "timestamp": "..." }`.
- `POST /api/auth/login` — login por e-mail/senha; retorna `{ data: { token, token_type: "Bearer", user, tenant } }` (rate limit 5/min por e-mail+IP).
- `GET /api/auth/me` — usuário autenticado + tenant (`Authorization: Bearer <token>`).
- `POST /api/auth/logout` — revoga o token atual (`Authorization: Bearer <token>`).

Detalhes de payloads, erros (`401`/`403`/`422`/`429`), fluxo de `TenantContext`/RLS e exemplos com `curl` estão no [`CONTEXT.md`](../../CONTEXT.md).
