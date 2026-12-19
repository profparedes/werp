# WERP — Contexto do Projeto

> **Fonte de verdade para agentes de IA.** Leia este arquivo (versão mais recente) antes de iniciar qualquer ticket em `scrum/tickets`. Ao finalizar um ticket, atualize este arquivo com o que foi implementado, decisões tomadas, arquivos/endpoints criados e pendências, e **marque os critérios de aceite atendidos no arquivo do ticket (`- [x]`)**.

- **Última atualização:** 2026-12-19
- **Estado:** **WERP-004 concluído.** RLS habilitada nas 4 tabelas de núcleo (`tenants`, `users`, `tenant_module_settings`, `audit_log`) com policies `*_tenant_isolation`, função `SECURITY DEFINER` `werp_auth_lookup_user(email)`, `TenantContext` (scoped, `set_config` local em transações), trait/global scope `BelongsToTenant`, serviço `AuditService`, base `DomainModel` com `SoftDeletes`/UUID e script de role de runtime `werp_app`; a migration 000005 foi aplicada no projeto Supabase real (PostgreSQL 17.12) e a RLS foi validada com a role `werp_app` em PostgreSQL 16 (Docker). Testes rodam por padrão em SQLite em memória (testes exclusivos de PostgreSQL são ignorados/skip). O front-end em `apps/web` permanece um placeholder React 19. O próximo ticket é **WERP-005** (autenticação Sanctum, login e sessão).
- **Documento de arquitetura alvo:** [`architecture.md`](./architecture.md)

## 1. Visão do produto

WERP é um ERP de soldagem industrial (referências: ASME IX, AWS D1.1 e ISO 3834) com:

- Catálogo de módulos pré-definidos do domínio de soldagem (não são tabelas livres criadas pelo cliente).
- Multi-tenant com isolamento por `tenant_id` (aplicação + global scopes no Eloquent) e Row-Level Security (RLS) no PostgreSQL.
- Configuração por tenant: ativar/desativar módulos e ocultar colunas opcionais.
- Rastreabilidade de registros técnicos (RQS, RQPS, EPS, IEIS, Juntas, Inspeções), soft delete e auditoria.
- Central de arquivos com pastas, upload em Object Storage e vínculo bidirecional a qualquer registro.
- Custo R$ 0/mês no MVP, com plano de migração para infraestrutura paga após investimento.

## 2. Stack alvo decidida

| Camada | Tecnologia |
| --- | --- |
| **Back-end** | PHP 8.3+ + **Laravel** (última estável), API REST em `routes/api.php` com prefixo `/api`, Eloquent, Migrations, Form Requests, API Resources, Policies, SoftDeletes, Scheduler/Artisan |
| **Autenticação** | **Laravel Sanctum** (tokens Bearer; senhas com hash). Supabase Auth NÃO é usado no MVP |
| **Banco** | PostgreSQL 16+ no **Supabase** ou **Neon** (free; projeto Supabase atual em PostgreSQL 17.12), conexão via PDO `pgsql`; runtime usa Session Pooler (ou conexão direta) com SSL obrigatório (`sslmode=require`); migrations usam credencial/role proprietária separada (`DB_MIGRATION_*`); RLS com role de runtime sem `BYPASSRLS` + `app.current_tenant_id` |
| **Arquivos** | **Supabase Storage** (S3-compatible) ou **Cloudflare R2** via Laravel Filesystem S3 + URLs assinadas |
| **Front-end** | React 19 + TypeScript + Vite 8, Tailwind CSS, Shadcn/UI, TanStack Table v8, TanStack Query, Zustand, React Router, React Hook Form |
| **Hospedagem** | Render free tier (API Laravel via Docker) + Vercel/Cloudflare Pages (web) |
| **Jobs/Alertas** | Endpoint protegido (`/api/jobs/expiration-alerts`) + comando Artisan; cron diário no GitHub Actions |
| **Qualidade** | PHPUnit/Pest + Laravel Pint (back); ESLint + Prettier + TypeScript strict (front) |
| **Observabilidade** | Logs JSON do Laravel (Monolog) + Sentry (`sentry-laravel` / `@sentry/react`) |

### Decisões importantes

- **`architecture.md` é a fonte de verdade** para o produto alvo.
- **Validação no servidor é a fonte de verdade:** Form Requests/Services do Laravel retornam erros `422`; o front valida apenas o básico usando metadados do catálogo e mapeia erros do servidor para os campos.
- **Catálogo oficial dos 12 módulos fica no Laravel** (`app/Support/Catalog`) e é exposto via `GET /api/catalog` e `GET /api/settings/modules`. `packages/shared-types` guarda apenas tipos TypeScript do contrato para o front-end.
- **`packages/dynamic-schema` foi removido em WERP-001** junto com o esqueleto Node/Fastify. Não haverá motor de schema dinâmico/JSONB.
- **`apps/api` não é workspace npm**: é um app Laravel gerenciado por Composer. O npm workspaces ficou apenas com `apps/web` e `packages/shared-types`.
- **Envelope de erro da API (definido em WERP-001):** `{ error: { code, message, details? } }`. Códigos usados: `VALIDATION_ERROR` (422, `details` = erros por campo), `UNAUTHENTICATED` (401), `FORBIDDEN` (403), `NOT_FOUND` (404), `METHOD_NOT_ALLOWED` (405), `CONFLICT` (409), `TOO_MANY_REQUESTS` (429), `INTERNAL_ERROR` (500) e `HTTP_ERROR` (demais status HTTP). Erros `500` não expõem stack trace; em produção a mensagem é genérica.
- **CORS:** origens permitidas vêm de `FRONTEND_URL` (aceita lista separada por vírgula), aplicadas a `api/*`, com `supports_credentials = false` (tokens Bearer).
- **Locale e fuso:** locale padrão `pt_BR` com traduções em `apps/api/lang/pt_BR` (validação, auth, senhas e paginação), fallback `en`; timezone `UTC`.
- **RLS:** a role de runtime da aplicação não pode ser dona das tabelas nem ter `BYPASSRLS`. Migrations usam role proprietária (credencial separada ou execução controlada). Login usa função `SECURITY DEFINER` restrita para lookup por e-mail; após autenticar, o `TenantContext` define `app.current_tenant_id`.
- **Conexão de banco (WERP-002):** conexão default `pgsql` (runtime) e conexão `pgsql_migration` (role proprietária) em `config/database.php`. Ambas usam `sslmode=require` por padrão, `search_path=public` e `timezone=UTC` (o `PostgresConnector` aplica `set time zone` e `set search_path` na sessão). Migrations são executadas com `php artisan migrate --database=pgsql_migration`. O `Transaction Pooler` do Supabase (porta 6543) **não é usado** (limitação de prepared statements e de estado de sessão exigido por `search_path`/`timezone`/`set_config`); usar o **Session Pooler** (porta 5432) ou conexão direta. No Neon, usar a conexão direta (host sem `-pooler`) para runtime/migrations. No Session Pooler o TLS é terminado no pooler, então `pg_stat_ssl` pode indicar `SSL no backend = inativo` mesmo com `DB_SSLMODE=require` (o trecho cliente→pooler continua criptografado); em conexão direta o backend aparece `ativo`.
- **Testes (WERP-002):** `phpunit.xml` mantém `DB_CONNECTION=sqlite` e `DB_DATABASE=:memory:`; testes automatizados não dependem de PostgreSQL externo. A validação real do PostgreSQL/Supabase é feita manualmente com `php artisan werp:db-check` e `php artisan werp:db-check --database=pgsql_migration`.
- **Toda tabela de domínio** segue o padrão: `id` UUID, `tenant_id`, colunas tipadas, `deleted_at` (SoftDeletes), `created_at`, `updated_at`. Todo novo model de domínio deve herdar de `App\Models\DomainModel` (UUID + `BelongsToTenant` + `SoftDeletes`) e toda nova migration de tabela de domínio deve habilitar RLS com policy de isolamento por tenant.
- **Testes (WERP-004):** testes de RLS/função `SECURITY DEFINER`/`set_config` no PostgreSQL são condicionais (`markTestSkipped` quando o driver é SQLite); o padrão continua SQLite em memória.

### Módulos do catálogo (12)

1. Empresas (clientes, fornecedores, parceiros)
2. Projetos / Ordens de Serviço
3. Soldadores
4. RQS — Qualificação de Soldadores
5. Inspetores
6. Equipamentos
7. Consumíveis
8. RQPS
9. EPS
10. IEIS
11. Juntas / Mapa de Solda
12. Inspeções / END

Cada módulo terá colunas obrigatórias (não ocultáveis) e opcionais (ocultáveis por tenant em `tenant_module_settings.hidden_columns`).

## 3. Estado atual do repositório (código)

```text
werp/
├── apps/
│   ├── api/                    # Laravel 13 API-only (PHP 8.3+, Composer)
│   │   ├── app/
│   │   │   ├── Casts/TextArray.php
│   │   │   ├── Console/Commands/DbCheck.php  # php artisan werp:db-check
│   │   │   ├── Enums/{UserRole,AuditAction}.php
│   │   │   ├── Models/
│   │   │   │   ├── {Tenant,User,TenantModuleSetting,AuditLog,DomainModel}.php
│   │   │   │   └── Concerns/BelongsToTenant.php
│   │   │   └── Services/{TenantContext,AuditService}.php
│   │   ├── database/
│   │   │   ├── migrations/       # cache, jobs + núcleo (WERP-003) + RLS/auth lookup (WERP-004)
│   │   │   └── sql/setup_runtime_role.sql  # runbook da role werp_app
│   │   └── tests/Feature/{CoreSchema,DbCheckCommand,TenantContext,BelongsToTenant,AuditService,RlsMigration}Test.php
│   └── web/                    # React 19 + Vite 8 + TS (página placeholder)
├── packages/
│   └── shared-types/           # Placeholder: exporta apenas PACKAGE_NAME
├── scrum/tickets/              # Backlog WERP-001 a WERP-037
├── architecture.md             # Arquitetura alvo (Laravel + Supabase + React)
├── CONTEXT.md                  # Este arquivo
└── README.md
```

### O que existe hoje no código (após WERP-004)

- **API Laravel (`apps/api`):** Laravel 13 (`laravel/framework` 13.x), PHP `^8.3`, API-only sem rotas web/Blade/Vite.
  - `routes/api.php` com prefixo `/api`; rota `GET /api/health` (`HealthController`) retornando `{ status: "ok", app: "werp-api", timestamp: ISO-8601 }`.
  - Tratamento de exceções em `app/Exceptions/ApiErrorRenderer.php`, registrado em `bootstrap/app.php`, garantindo JSON padronizado em todas as rotas `/api` (404, 405, 422, 500 etc.), mesmo sem header `Accept: application/json`.
  - CORS em `config/cors.php` baseado em `FRONTEND_URL`.
  - `config/app.php` com timezone `UTC` e locale padrão `pt_BR`; traduções em `lang/pt_BR/`.
  - `.env.example` com variáveis da aplicação, CORS, logs, banco (runtime `DB_*` e migrations `DB_MIGRATION_*`, com `DB_SSLMODE=require`, `DB_SEARCH_PATH=public`, `DB_TIMEZONE=UTC`) e mail.
  - `config/database.php` com conexão `pgsql` (runtime, SSL, search_path `public`, timezone `UTC`) e conexão `pgsql_migration` (role proprietária, `DB_MIGRATION_*`/`DB_MIGRATION_URL`).
  - `phpunit.xml` usa `DB_CONNECTION=sqlite` e `DB_DATABASE=:memory:`; testes de feature em `tests/Feature/HealthTest.php`, `ApiErrorHandlingTest.php`, `DbCheckCommandTest.php` e `CoreSchemaTest.php`.
  - Laravel Pint configurado como dependência de desenvolvimento; scripts Composer `test`, `format` (`pint`) e `lint` (`pint --test`).
  - Comando `php artisan werp:db-check [--database=conexão]` (`app/Console/Commands/DbCheck.php`): executa `select 1` e exibe driver, host, banco, versão do PostgreSQL/SQLite, role atual, schema, `search_path`, timezone, SSL configurado e SSL no backend, sem expor senha/URL com credenciais; retorna código 1 e mensagem sanitizada em falha.
  - **Núcleo multi-tenant (WERP-003):** migrations das 4 tabelas, enums `App\Enums\UserRole` e `App\Enums\AuditAction`, cast `App\Casts\TextArray`, models `Tenant`, `User`, `TenantModuleSetting`, `AuditLog`, factories `TenantFactory`, `TenantModuleSettingFactory`, `UserFactory` (atualizada) e `DatabaseSeeder` como placeholder (seed fica para o WERP-027).
  - **Isolamento multi-tenant e auditoria (WERP-004):** migration `2026_12_19_000005_enable_rls_and_auth_lookup` (RLS + policies `tenants_tenant_isolation`, `users_tenant_isolation`, `tenant_module_settings_tenant_isolation`, `audit_log_tenant_isolation` + função `werp_auth_lookup_user(TEXT)`); `App\Services\TenantContext` (bind `scoped` em `AppServiceProvider`), `App\Services\AuditService`, trait `App\Models\Concerns\BelongsToTenant` (aplicado a `User`, `TenantModuleSetting` e `AuditLog`), base abstrata `App\Models\DomainModel` (UUID + `BelongsToTenant` + `SoftDeletes`), script `database/sql/setup_runtime_role.sql` (role `werp_app` e grants) e testes `TenantContextTest`, `BelongsToTenantTest`, `AuditServiceTest`, `RlsMigrationTest`.
- **Raiz do monorepo:** npm workspaces restritos a `apps/web` e `packages/*`; scripts `dev:api`, `dev:web`, `build`, `build:web`, `test:api`, `format:api`, `lint`, `format`, `format:check`. ESLint/Prettier ignoram `apps/api`.
- **Web:** Vite + React 19, página única com placeholder; sem Tailwind/router/query/auth. Dependência e import de `@werp/dynamic-schema` removidos.
- **Obsoleto removido:** esqueleto Node/Fastify de `apps/api` (`package.json`, `src/`, `dist/`, `tsconfig.json`) e pacote `packages/dynamic-schema`.

### O que ainda NÃO existe (será criado pelos próximos tickets)

- Realização de login/tokens (Sanctum, WERP-005), middleware de tenant na request autenticada, migrations/models das tabelas de negócio e seed (WERP-015+).
- Catálogo oficial no Laravel, endpoints de configuração de módulos, CRUD dos 12 módulos.
- Tailwind, Shadcn/UI, Router, TanStack Query/Table, Zustand, login no front.
- Central de Arquivos, Storage, jobs/alertas, Data Book, deploy, CI e observabilidade.

### Schema do núcleo (WERP-003)

Tabelas criadas no schema `public` (migrations `2026_12_19_000001` a `000004`, aplicadas no Supabase):

- **`tenants`:** `id` UUID PK (default `gen_random_uuid()` no PostgreSQL), `name` varchar(150), `cnpj` varchar(20) nullable, `plan` varchar(50) default `mvp`, `storage_limit_bytes` bigint default `1073741824` (1 GiB), `storage_used_bytes` bigint default `0`, `created_at`/`updated_at` timestamptz NOT NULL default `CURRENT_TIMESTAMP`.
- **`users`:** `id` UUID PK (default `gen_random_uuid()`), `tenant_id` UUID NOT NULL FK → `tenants(id)` ON DELETE CASCADE (index `users_tenant_id_index`), `name` varchar(150), `email` varchar(150) UNIQUE, `password` varchar(255), `role` varchar(30) CHECK (`admin`, `engineer`, `inspector`, `viewer`), `is_active` boolean NOT NULL default true, `remember_token` varchar(100) nullable, `created_at`/`updated_at` timestamptz NOT NULL default `CURRENT_TIMESTAMP`.
- **`tenant_module_settings`:** `tenant_id` UUID FK → `tenants(id)` ON DELETE CASCADE, `module_key` varchar(50), `is_enabled` boolean NOT NULL default true, `hidden_columns` `TEXT[]` NOT NULL default `'{}'` no PostgreSQL (SQLite: JSON default `'[]'` para testes), `updated_at` timestamptz NOT NULL default `now()`, PK composta (`tenant_id`, `module_key`).
- **`audit_log`:** `id` BIGSERIAL PK, `tenant_id` UUID NOT NULL FK → `tenants(id)` ON DELETE CASCADE, `user_id` UUID nullable FK → `users(id)` ON DELETE SET NULL, `entity_type` varchar(50), `entity_id` UUID nullable, `action` varchar(20) CHECK (`create`, `update`, `delete`, `job`), `diff` JSONB nullable, `created_at` timestamptz NOT NULL default `CURRENT_TIMESTAMP`; índice `idx_audit_log_entity` em (`tenant_id`, `entity_type`, `entity_id`).

Decisões/models:

- A migration default `0001_01_01_000000_create_users_table` foi removida (e com ela `password_reset_tokens`/`sessions`, não usadas no MVP API-only/Sanctum); as migrations do núcleo usam UUID/default `gen_random_uuid()` (nativo no PG 13+, sem necessidade da extensão `pgcrypto`) com `HasUuids` nos models.
- **`App\Enums\UserRole`:** `admin`, `engineer`, `inspector`, `viewer`. **`App\Enums\AuditAction`:** `create`, `update`, `delete`, `job`.
- **`App\Models\Tenant`:** `HasUuids`, `$incrementing=false`, relations `users()`, `moduleSettings()`, `auditLogs()`.
- **`App\Models\User`:** `Authenticatable`, `HasUuids`, `$incrementing=false`, casts `role` → `UserRole`, `is_active` → boolean, `password` → `hashed`; relations `tenant()`, `auditLogs()`.
- **`App\Models\TenantModuleSetting`:** `$incrementing=false`, PK mapeada para `tenant_id` com overrides de `setKeysForSaveQuery`/`setKeysForSelectQuery` incluindo `module_key` (Eloquent não tem PK composta nativa; usar sempre o par tenant+module); cast `hidden_columns` → `App\Casts\TextArray` (converte array PHP ↔ `text[]` no PG e JSON no SQLite); relation `tenant()`.
- **`App\Models\AuditLog`:** tabela explícita `audit_log`, sem `updated_at` (`UPDATED_AT = null`), casts `action` → `AuditAction`, `diff` → array, `created_at` → datetime; relations `tenant()`, `user()`.

### RLS, TenantContext, auditoria e roles (WERP-004)

- **Migration `2026_12_19_000005_enable_rls_and_auth_lookup` (PostgreSQL apenas; no-op em SQLite):**
  - `ALTER TABLE ... ENABLE ROW LEVEL SECURITY` em `tenants`, `users`, `tenant_module_settings` e `audit_log`, com policy `FOR ALL` `USING`/`WITH CHECK` usando `NULLIF(current_setting('app.current_tenant_id', true), '')::uuid` (`tenants.id` nas próprias tenants; `tenant_id` nas demais) e nomes `<tabela>_tenant_isolation`.
  - `FORCE ROW LEVEL SECURITY` **não** é usado: a role de runtime `werp_app` não é proprietária das tabelas nem tem `BYPASSRLS`; a role proprietária (migrations/seed controlado) precisa conseguir operar sem contexto. Se em algum ambiente runtime e migrations compartilharem o owner, não confie na RLS — use a role separada (ou adicione `FORCE` ciente de que seed/administração precisarão de contexto/bypass).
  - Função `public.werp_auth_lookup_user(p_email TEXT)` `LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public, pg_temp`, comparando `lower(email)` e retornando apenas `id, tenant_id, name, email, password, role, is_active` (`LIMIT 1`), para login antes de existir `TenantContext`; `REVOKE ALL ... FROM PUBLIC` e `GRANT EXECUTE ... TO werp_app` quando a role já existir na execução da migration. O WERP-005 deve chamar essa função (não fazer `SELECT` direto em `users` sem contexto) e validar `is_active` + `Hash::check`.
- **Runbook de roles/credenciais (runtime vs migrations):**
  1. Aplicar migrations sempre com a role proprietária: `php artisan migrate --database=pgsql_migration` (credenciais `DB_MIGRATION_*`/`DB_MIGRATION_URL`).
  2. Executar `apps/api/database/sql/setup_runtime_role.sql` com a role proprietária (psql ou SQL Editor do Supabase, fora de transação): cria/ajusta `werp_app` como `LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOINHERIT NOBYPASSRLS` (idempotente), revoga `CREATE` no schema `public` de `PUBLIC`, concede `USAGE` no schema, DML (`SELECT/INSERT/UPDATE/DELETE`) nas 4 tabelas de núcleo, `USAGE/SELECT` nas sequências, `EXECUTE` em `werp_auth_lookup_user(TEXT)` e `ALTER DEFAULT PRIVILEGES` para futuras tabelas/sequências criadas pelo owner.
  3. Definir a senha da role fora do Git/fora deste repositório: `ALTER ROLE werp_app WITH LOGIN PASSWORD '<senha-forte>';` (e rotacionar periodicamente).
  4. Configurar o runtime (`DB_*`) com `DB_USERNAME=werp_app` (no Session Pooler do Supabase: `werp_app.<project-ref>`), mantendo `DB_MIGRATION_*` com a role proprietária; validar com `php artisan werp:db-check` e `php artisan werp:db-check --database=pgsql_migration`.
  5. Em produção/CI, nunca usar a role proprietária em `DB_*`. No Supabase real, a migration 000005 já foi aplicada; a criação da role `werp_app` e a troca da credencial de runtime ficam para o provisionamento/deploy (executar o passo 2–4).
- **`App\Services\TenantContext` (bind `scoped`):** `set(string $tenantId)` (rejeita string vazia, define o tenant em memória e aplica `select set_config('app.current_tenant_id', ?, true)` no PostgreSQL), `id(): ?string`, `clear()` (limpa e aplica string vazia) e `run(string $tenantId, callable $callback)` que abre `DB::transaction`, aplica o tenant, executa o callback e restaura o contexto anterior (ou limpa) em `finally`, inclusive em exceção/aninhamento. Em SQLite (testes) o `set_config` é ignorado; o escopo Eloquent continua funcionando.
- **`App\Models\Concerns\BelongsToTenant`:** adiciona o global scope `tenant` filtrando `qualifyColumn('tenant_id') = TenantContext::id()` quando há contexto e preenche `tenant_id` no evento `creating` quando ausente e há contexto (valor explícito é preservado). Aplicado a `User`, `TenantModuleSetting` e `AuditLog`. Escape explícito documentado para jobs/seed/administração: `Model::withoutGlobalScope('tenant')` (preferir encapsular em `TenantContext::run($tenantId, ...)`).
- **`App\Models\DomainModel`:** classe abstrata base para futuras tabelas de domínio com `HasUuids`, `$incrementing=false`, `$keyType='string'`, `BelongsToTenant` e `SoftDeletes` (a migration da tabela de domínio deve incluir `deleted_at TIMESTAMPTZ` e habilitar RLS com o mesmo padrão de policy).
- **`App\Services\AuditService`:** `record(string $entityType, ?string $entityId, AuditAction|string $action, ?array $diff = null): AuditLog` grava em `audit_log` com `tenant_id` do `TenantContext`, `user_id` de `Auth::id()` (nullable em jobs) e `action`/`diff` (aceita enum ou string). Lança `LogicException` se não houver tenant no contexto; jobs/seed devem usar `TenantContext::run()`.
- **Testes (WERP-004):** `TenantContextTest`, `BelongsToTenantTest`, `AuditServiceTest` rodam em SQLite; `RlsMigrationTest` e o teste de `set_config` no `TenantContextTest` são condicionais ao PostgreSQL. Validação manual em PostgreSQL 16 (Docker) com `werp_app`: sem `app.current_tenant_id` as consultas retornam 0 linhas; com o tenant A só linhas de A; `INSERT` cruzado rejeitado por RLS; `werp_auth_lookup_user` retornou somente as colunas de autenticação; 3/3 testes `RlsMigrationTest` passaram no PostgreSQL.

### Variáveis de ambiente da API (`apps/api/.env.example`)

- **Aplicação:** `APP_NAME`, `APP_ENV`, `APP_KEY`, `APP_DEBUG`, `APP_URL`, `APP_LOCALE`, `APP_FALLBACK_LOCALE`, `APP_FAKER_LOCALE`, `APP_MAINTENANCE_DRIVER`.
- **CORS/front:** `FRONTEND_URL` (default `http://localhost:5173`; lista separada por vírgula para múltiplas origens).
- **Logs/segurança:** `LOG_CHANNEL`, `LOG_STACK`, `LOG_DEPRECATIONS_CHANNEL`, `LOG_LEVEL`, `BCRYPT_ROUNDS`.
- **Banco — runtime (`DB_*`):** `DB_CONNECTION=pgsql`, `DB_HOST`, `DB_PORT` (5432), `DB_DATABASE`, `DB_USERNAME` (role de aplicação, ex.: `werp_app.<project-ref>` no Session Pooler), `DB_PASSWORD`, `DB_SSLMODE=require`, `DB_SEARCH_PATH=public`, `DB_TIMEZONE=UTC`; `DB_URL` opcional.
- **Banco — migrations (`DB_MIGRATION_*`):** `DB_MIGRATION_HOST`, `DB_MIGRATION_PORT` (5432), `DB_MIGRATION_DATABASE`, `DB_MIGRATION_USERNAME` (role proprietária, ex.: `postgres.<project-ref>`), `DB_MIGRATION_PASSWORD`, `DB_MIGRATION_SSLMODE=require`; `DB_MIGRATION_URL` opcional (sobrescreve host/porta/banco/usuário/senha). `DB_MIGRATION_SEARCH_PATH`/`DB_MIGRATION_TIMEZONE` existem com fallback para `public`/`UTC`.
- **Sessão/cache/fila/filesystem/mail:** `SESSION_DRIVER`, `SESSION_LIFETIME`, `SESSION_ENCRYPT`, `SESSION_PATH`, `SESSION_DOMAIN`, `CACHE_STORE`, `QUEUE_CONNECTION`, `BROADCAST_CONNECTION`, `FILESYSTEM_DISK`, `MAIL_MAILER`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME`.

### Comandos atuais

```bash
# API Laravel (apps/api)
cd apps/api
composer install
cp .env.example .env && php artisan key:generate
php artisan werp:db-check                          # testa a conexão runtime (DB_*)
php artisan werp:db-check --database=pgsql_migration  # testa a role proprietária (DB_MIGRATION_*)
php artisan migrate --database=pgsql_migration     # aplica as migrations (role proprietária), incluindo RLS/auth lookup
php artisan migrate:fresh --database=pgsql_migration --force  # recria o schema do zero (apenas em projeto vazio/dev)
# Role de runtime werp_app (executar uma vez com a role proprietária; depois definir a senha via ALTER ROLE fora do Git):
psql "<DB_MIGRATION_URL>" -f database/sql/setup_runtime_role.sql
php artisan serve              # http://localhost:8000 (rotas em /api)
php artisan test               # usa SQLite em memória; não exige banco externo
./vendor/bin/pint
./vendor/bin/pint --test

# Ou pela raiz do monorepo
npm run dev:api                # php artisan serve em apps/api
npm run test:api
npm run format:api

# Front-end (apps/web)
npm install
npm run dev:web                # http://localhost:5173
npm run build:web
npm run lint
```

### Provisionamento do banco gratuito (Supabase ou Neon)

1. **Criar o projeto:** no [Supabase](https://supabase.com) (free, sem cartão) ou [Neon](https://neon.tech) (free), criar um projeto PostgreSQL 16+ na região mais próxima do Render (ex.: `sa-east-1`/`us-east-1`) e guardar a senha do banco em gerenciador de senhas/variáveis de ambiente (nunca commitar `.env`).
2. **Copiar a conexão:** no Supabase, usar **Project Settings → Database → Connection string**: preferir o **Session Pooler** (porta `5432`, host `aws-0-<region>.pooler.supabase.com`, usuário `<role>.<project-ref>`) para runtime e migrations; a conexão direta (`db.<project-ref>.supabase.co:5432`) também funciona. **Não usar o Transaction Pooler (porta `6543`)**. No Neon, usar a conexão **direta** (host sem `-pooler`; o pooler do Neon é transaction mode e tem as mesmas limitações). O banco padrão é `postgres`; SSL é obrigatório (`sslmode=require`; `verify-full` com CA é opcional).
3. **Configurar `apps/api/.env`:** preencher `DB_*` com a role de runtime `werp_app` (criada pelo runbook `database/sql/setup_runtime_role.sql`; sem `BYPASSRLS` e sem posse das tabelas) e `DB_MIGRATION_*` com a role proprietária (`postgres` no Supabase/Neon). Em ambientes ainda sem a role provisionada, runtime e migrations podem apontar temporariamente para a role proprietária para rodar migrations, mas a RLS só protege o runtime quando `DB_*` usa `werp_app`.
4. **Validar:** executar `php artisan werp:db-check` e `php artisan werp:db-check --database=pgsql_migration`; ambos devem exibir `SELECT 1 = OK`, versão do PostgreSQL, role atual, `search_path=public`, `Timezone=UTC` e `SSL configurado=require` (em conexão direta `SSL no backend=ativo`; no Session Pooler o TLS termina no pooler e o backend aparece `inativo`), sem mostrar senha. Em produção (Render), definir as mesmas variáveis no painel de Environment; `APP_KEY` e segredos não vão para o Git.
5. **Migrations e role de runtime:** rodar `php artisan migrate --database=pgsql_migration` (a role proprietária cria/altera tabelas, policies RLS e a função `werp_auth_lookup_user`). Em seguida executar `database/sql/setup_runtime_role.sql` com a role proprietária, definir a senha de `werp_app` via `ALTER ROLE` (fora do Git) e apontar `DB_*` do runtime para `werp_app`.

## 4. Convenções do projeto

- **Tickets:** `scrum/tickets/WERP-NNN-slug.md`, numeração sequencial, escopo pequeno o suficiente para uma solicitação de agente de IA.
- **Idioma:** documentação, tickets, mensagens de UI e mensagens de erro para o usuário em português do Brasil; código/identificadores em inglês.
- **Backend (Laravel):** PHP 8.3+ com tipagem estrita quando possível, Form Requests para validação, API Resources para serialização, Policies/Gates para autorização, Services para lógica de domínio, Eloquent com UUIDs e SoftDeletes, testes de feature para regras críticas.
- **Frontend (React/TS):** strict, sem `any` desnecessário, Prettier (aspas duplas, `;`, `printWidth: 100`), componentes reutilizáveis, TanStack Query para dados.
- **API:** prefixo `/api`, respostas de lista `{ data, meta: { page, pageSize, total } }`, item `{ data }`, erros `{ error: { code, message, details? } }`, erros de validação `422` mapeáveis por campo em `error.details`.
- **Segurança:** nunca expor credenciais/segredos; toda query de domínio filtrada por tenant; RLS habilitada; validar referências contra o tenant.

## 5. Fluxo obrigatório para agentes

1. Ler a versão mais recente de `CONTEXT.md`, o ticket atual e as seções relevantes de `architecture.md`.
2. Verificar se os tickets listados em "Depende de" foram concluídos (conforme histórico deste arquivo).
3. Implementar somente o escopo do ticket, sem antecipar tickets futuros.
4. Atualizar `CONTEXT.md` ao finalizar: estado atual, decisões, arquivos/endpoints, variáveis de ambiente, histórico e próximo ticket.
5. Atualizar os critérios de aceite no arquivo do ticket em `scrum/tickets`: marcar como `- [x]` cada critério efetivamente atendido (e manter `- [ ]` os não atendidos, explicando a pendência no `CONTEXT.md`), para que o estado de conclusão de cada ticket fique rastreável.
6. Executar as validações aplicáveis (`php artisan test`/Pint no back; `npm run build` e `npm run lint` no front, conforme o ticket) e registrar o resultado.

## 6. Histórico de progresso

| Data | Ticket | Resumo |
| --- | --- | --- |
| 2026-12-18 | — | Criação do `CONTEXT.md` e backlog inicial (WERP-001 a WERP-037) com backend Fastify/TS. |
| 2026-12-18 | — | **Decisão de arquitetura alterada:** backend migrado para **Laravel + Supabase PostgreSQL/Storage + Sanctum**. `architecture.md`, `CONTEXT.md`, README e todos os tickets WERP-001 a WERP-037 foram atualizados. Nenhum ticket de implementação executado ainda; código atual permanece o esqueleto Node/Fastify até WERP-001. |
| 2026-12-19 | WERP-001 | Bootstrap do Laravel 13 API-only em `apps/api` (rotas em `/api`), `GET /api/health`, envelope JSON de erros (`ApiErrorRenderer`), CORS por `FRONTEND_URL`, locale `pt_BR`/timezone `UTC`, `.env.example`, Pint e testes de feature. Removidos esqueleto Node/Fastify e `packages/dynamic-schema`; npm workspaces/scripts e README ajustados. **Validações:** `php artisan test` → 8 testes, 26 asserções, todos passando; `./vendor/bin/pint` → 33 arquivos formatados (PASS); `npm run build` e `npm run lint` → PASS; `npm run format:check` ainda acusa arquivos pré-existentes fora do escopo de WERP-001. |
| 2026-12-19 | WERP-002 | `config/database.php` com `pgsql` (runtime: `sslmode=require`, `search_path=public`, `timezone=UTC`) e `pgsql_migration` (role proprietária via `DB_MIGRATION_*`/`DB_MIGRATION_URL`); `.env.example` documentado (Session Pooler 5432 vs Transaction Pooler 6543, runtime vs migrations); comando `php artisan werp:db-check [--database=...]` com sanitização de senha/URL e saída de versão, role, schema, search_path, timezone e SSL; `tests/Feature/DbCheckCommandTest.php`; `CONTEXT.md`/README atualizados com provisionamento Supabase/Neon. **Validações:** `php artisan test` → 13 testes, 52 asserções, todos passando (SQLite em memória; executado em container Docker PHP 8.5 pois o vendor instalado exige PHP >= 8.4.1, embora `composer.json` declare `^8.3`); `./vendor/bin/pint --test` → 35 arquivos, PASS; validação real em PostgreSQL 16.15 via Docker com SSL ativo: `werp:db-check` exibiu `SELECT 1 = OK`, `PostgreSQL 16.15`, role `werp_app` (runtime) e role `werp_owner` (migrations via `--database=pgsql_migration`), `search_path=public`, `Timezone=UTC`, `SSL=ativo`, sem vazar segredos. Também validado no projeto Supabase real (Session Pooler `aws-0-us-east-2.pooler.supabase.com:5432`, PostgreSQL 17.12): `SELECT 1 = OK`, role `postgres`, `search_path=public`, `Timezone=UTC`; `SSL configurado=require` e `SSL no backend=inativo` (TLS terminado no pooler). |

| 2026-12-19 | — | Critérios de aceite de WERP-002 e WERP-003 marcados como atendidos nos respectivos tickets; `CONTEXT.md` atualizado para exigir a marcação dos critérios de aceite no arquivo do ticket ao finalizar cada ticket. |
| 2026-12-19 | WERP-004 | Migration `2026_12_19_000005_enable_rls_and_auth_lookup`: RLS + policies `*_tenant_isolation` nas 4 tabelas de núcleo, função `SECURITY DEFINER` `werp_auth_lookup_user(TEXT)` com `search_path` fixo/revoke de PUBLIC e grant condicional a `werp_app`; `TenantContext` (scoped, `set_config` local, `run` transacional com restauração), trait `BelongsToTenant` (global scope + preenchimento de `tenant_id` em `User`/`TenantModuleSetting`/`AuditLog`), base `DomainModel` (UUID + SoftDeletes + tenant), `AuditService`, script `database/sql/setup_runtime_role.sql` e testes `TenantContextTest`, `BelongsToTenantTest`, `AuditServiceTest`, `RlsMigrationTest`. Migration aplicada no Supabase real. **Validações:** `php artisan test` → 32 passaram, 4 skip (exclusivos de PostgreSQL), 139 asserções, SQLite em memória; `./vendor/bin/pint --test` → 56 arquivos, PASS; PostgreSQL 16 local (Docker) com `migrate:fresh` + script de role + smoke RLS como `werp_app` (0 linhas sem contexto, isolamento por tenant, `INSERT` cross-tenant rejeitado, lookup de auth retornando só colunas permitidas) e `RlsMigrationTest` 3/3 PASS; role `werp_app` no Supabase real e troca de credencial de runtime ficam para o provisionamento/deploy. **Próximo:** WERP-005. |
| 2026-12-19 | WERP-003 | Migrations do núcleo (`tenants`, `users`, `tenant_module_settings` com `hidden_columns TEXT[]`, `audit_log` com `diff JSONB`), enums `UserRole`/`AuditAction`, cast `TextArray` (PG array/JSON SQLite), models `Tenant`, `User`, `TenantModuleSetting` (PK composta via overrides), `AuditLog`, factories e `CoreSchemaTest`; migration default de `users`/sessions/password_reset removida. **Validações:** `php artisan test` → 19 testes, 93 asserções, PASS; `./vendor/bin/pint --test` → 47 arquivos, PASS; `migrate --database=pgsql_migration` (depois `migrate:fresh`) aplicado no Supabase (6 migrations em batch 1) e schema conferido via `information_schema`/`pg_constraint` (`text[]`, `jsonb`, checks de `role`/`action`, FKs, índice `idx_audit_log_entity`); smoke test Eloquent em transação com rollback (tenant/user casts, roundtrip `text[]` com aspas/barra/vírgula, update da PK composta, `jsonb`, cascade delete) → 9/9 PASS; tabelas de negócio permanecem vazias (0 registros) e o `.env` não foi commitado. **Próximo:** WERP-004. |

## 7. Próximo passo recomendado

Executar **WERP-005** (autenticação Sanctum, endpoint de login usando `werp_auth_lookup_user`, emissão/revogação de tokens Bearer e middleware que abre o `TenantContext`), seguindo a ordem do backlog em [`scrum/tickets/README.md`](./scrum/tickets/README.md). Antes do deploy, provisionar a role `werp_app` no Supabase real (`database/sql/setup_runtime_role.sql` + senha via `ALTER ROLE`) e configurar `DB_*` do runtime para ela. As migrations continuam sendo executadas com `php artisan migrate --database=pgsql_migration`.
