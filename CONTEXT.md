# WERP — Contexto do Projeto

> **Fonte de verdade para agentes de IA.** Leia este arquivo (versão mais recente) antes de iniciar qualquer ticket em `scrum/tickets`. Ao finalizar um ticket, atualize este arquivo com o que foi implementado, decisões tomadas, arquivos/endpoints criados e pendências, e **marque os critérios de aceite atendidos no arquivo do ticket (`- [x]`)**.

- **Última atualização:** 2026-12-20
- **Estado:** **WERP-009 concluído.** O front-end em `apps/web` ganhou React Router 7 (`react-router`), TanStack Query 5, Zustand 5 e cliente HTTP centralizado (`src/lib/api.ts`) com Bearer token injetável, timeout/abort, JSON/FormData e erros tipados (`ApiError`) no envelope Laravel. Rotas placeholder (`/`, `/configuracoes`, `/arquivos`, `/modulos/:moduleKey`, `/entrar` e `*` 404) montadas em `App.tsx` com layout mínimo (`RootLayout` + `Outlet`), `QueryClientProvider` em `main.tsx`, convenções de query keys em `src/lib/query-client.ts`, store de UI (sidebar + pilha de drawers) em `src/store/ui-store.ts`, `.env.example` e `src/vite-env.d.ts` com `VITE_API_URL`. A base visual de WERP-008 (Tailwind v4, Shadcn/UI e tokens) foi preservada nos componentes `src/components/ui`. O backend permanece em WERP-007 (catálogo de 12 módulos, configuração por tenant, autenticação Sanctum e RLS com runtime `werp_app` provisionado no Supabase real; tenant de teste `WERP Teste` / `admin@werp.test`). Testes da API rodam por padrão em SQLite em memória. O próximo ticket é **WERP-010** (front-end: login e guarda de sessão com Sanctum).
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
- **Contrato do catálogo (WERP-006):** `GET /api/catalog` (autenticado) retorna `{ "data": [ModuleDefinition, ...] }` com os 12 módulos na ordem oficial (`companies`, `projects`, `welders`, `rqs`, `inspectors`, `equipments`, `consumables`, `rqps`, `eps`, `ieis`, `joints`, `inspections`). Cada `ModuleDefinition` tem `{ key, label, description, icon, columns }`; cada `ModuleColumnDefinition` tem sempre `{ key, label, type, required, hideable, options, reference_module, default_hidden }`, com `type` em `text | textarea | date | number | select | boolean | reference`, `options` como lista `{ value, label }` (vazia fora de `select`), `reference_module` como chave de módulo ou `null` (somente em `reference`). Invariantes garantidos no construtor: coluna `required` nunca é `hideable` nem `default_hidden`; colunas opcionais são `hideable`; `select` exige opções; `reference` exige `reference_module`. O backend continua sendo a única fonte das regras de negócio/validação; o front usa o contrato apenas para renderizar e validar o básico.
- **Contrato de configuração de módulos (WERP-007):** `GET /api/settings/modules` (autenticado, qualquer perfil) retorna `{ "data": [ModuleSetting, ...] }` com os 12 módulos na ordem do catálogo; cada item é o `ModuleDefinition` (`key, label, description, icon, columns`) acrescido de `is_enabled` (bool, default `true`) e `hidden_columns` (lista de chaves de coluna, default `[]`), efetivos do tenant autenticado (módulos sem linha em `tenant_module_settings` usam os defaults). `PUT /api/settings/modules/{moduleKey}` atualiza um módulo: `moduleKey` deve existir no catálogo e o corpo aceita ao menos um de `is_enabled` (bool) e `hidden_columns` (lista de chaves ocultáveis do módulo; campo omitido preserva o estado efetivo atual); retorna `{ "data": ModuleSetting }`. `PUT /api/settings/modules` (lote) recebe `{ "modules": [{ "module_key": "...", "is_enabled"?: bool, "hidden_columns"?: [...] }, ...] }` (1 a 12 entradas, `module_key` distintos, ao menos um campo por item), aplica tudo em transação e retorna `{ "data": [ModuleSetting, ...] }` com os 12 módulos atualizados. Erros de validação retornam `422 VALIDATION_ERROR` com `error.details` (`module_key`, `hidden_columns.N`, `modules.N.hidden_columns.N`, `modules.N`, etc.) para módulo inexistente, coluna obrigatória/inexistente/não ocultável ou duplicada e tipos inválidos. Escrita exige perfil `admin` (Gate `manage-module-settings`); os demais perfis recebem `403 FORBIDDEN` (`Acesso negado.`). Escritas usam `updateOrCreate` em `tenant_module_settings` (tenant do `TenantContext`) e gravam `audit_log` com `entity_type = "tenant_module_settings"`, `entity_id = null`, `action = "create"` (primeira linha do par tenant+módulo) ou `"update"`, e `diff = { module_key, before, after }`; o lote grava uma entrada por módulo. Isolamento por tenant via `TenantContext` + `BelongsToTenant` + RLS.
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
- **Autenticação (WERP-005):** tokens Bearer do Sanctum sem expiração por padrão (`sanctum.expiration = null`); o logout revoga apenas o token atual. No PostgreSQL o guard `auth:sanctum` precisa carregar o usuário `users` antes do `ResolveTenant`; para não abrir exceção na RLS, o middleware `EstablishTenantContext` roda **antes** do `auth:sanctum` (prioridade registrada em `bootstrap/app.php`), resolve o `tenant_id` do token com a função `SECURITY DEFINER` `werp_auth_lookup_tenant_id(UUID)` e executa a requisição dentro de `TenantContext::run()` (transação + `set_config` local). O `ResolveTenant` roda depois do `auth:sanctum`, rejeita usuário inativo (`403`) e garante o contexto do tenant autenticado. `personal_access_tokens` não tem RLS (o lookup do token acontece antes do tenant) e recebe grants para `werp_app` na migration/runbook. Erros de auth usam o envelope padrão: `401 UNAUTHENTICATED` (token ausente/inválido/expirado e credenciais inválidas), `403 FORBIDDEN` (`Usuário inativo.`), `422 VALIDATION_ERROR` com `error.details` por campo e `429 TOO_MANY_REQUESTS`. Rate limit de login: `throttle:login` (5 tentativas/minuto por `lower(email)|IP`, `AppServiceProvider`).

- **Infraestrutura do front-end (WERP-009):** React Router 7 (`react-router` ^7.18.8), TanStack Query (`@tanstack/react-query` ^5.108.9) e Zustand (`zustand` ^5.1.0). Rotas em `apps/web/src/App.tsx`: `/` (`DashboardPage`), `/configuracoes` (`SettingsPage`), `/arquivos` (`FilesPage`), `/modulos/:moduleKey` (`ModulePage`), `/entrar` (`LoginPage`, fora do layout) e `*` (`NotFoundPage`); as rotas internas usam `RootLayout` (`src/components/layout/RootLayout.tsx`) com cabeçalho/navegação mínimos e `Outlet` (o AppShell completo fica para WERP-011). `QueryClientProvider` envolve o app em `src/main.tsx` usando `queryClient` de `src/lib/query-client.ts` (`staleTime` 30s, `gcTime` 5min, sem retry em erros 4xx/`TIMEOUT` e máximo 2 tentativas em falhas de rede/5xx, `refetchOnWindowFocus: false`, `refetchOnReconnect: true`, mutations sem retry), que também exporta `queryKeys` (`auth`, `catalog`, `settings`, `modules`, `files`, `dashboard`). Cliente HTTP em `src/lib/api.ts`: base `VITE_API_URL` (fallback `http://localhost:8000/api`, barras finais removidas), `api.get/post/put/patch/delete/request`, query string, JSON automático ou corpo bruto/`FormData`, `Accept: application/json`, timeout padrão de 15s combinado com `AbortSignal` externo, e `ApiError` (`status`, `code`, `message`, `details`, getters `isValidationError`/`isUnauthenticated`/`fieldErrors`/`firstFieldError`) parseando o envelope `{ error: { code, message, details? } }` (com fallback por status HTTP) e códigos locais `TIMEOUT`/`NETWORK_ERROR` (`status = 0`). O token Bearer é injetado via provedor configurável `setAuthTokenProvider(() => token)` (síncrono ou assíncrono; `resetAuthTokenProvider()` limpa; WERP-010 conectará ao store de sessão) e pode ser omitido com `skipAuth: true` (login). Store de UI em `src/store/ui-store.ts` (`useUiStore`): `sidebarOpen`/`setSidebarOpen`/`toggleSidebar` e pilha `drawers` com `pushDrawer` (retorna id), `popDrawer`, `closeDrawer(id)` e `closeAllDrawers`, sem lógica de negócio.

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
│   │   │   ├── Http/
│   │   │   │   ├── Controllers/Api/{HealthController,CatalogController,SettingsModuleController}.php
│   │   │   │   ├── Controllers/Api/Auth/{Login,Me,Logout}Controller.php
│   │   │   │   ├── Middleware/{EstablishTenantContext,ResolveTenant}.php
│   │   │   │   ├── Requests/Auth/LoginRequest.php
│   │   │   │   ├── Requests/Settings/{UpdateModuleSetting,UpdateModuleSettings}Request.php
│   │   │   │   └── Resources/{User,Tenant,ModuleSetting}Resource.php
│   │   │   ├── Models/
│   │   │   │   ├── {Tenant,User,TenantModuleSetting,AuditLog,DomainModel}.php
│   │   │   │   └── Concerns/BelongsToTenant.php
│   │   │   ├── Services/{TenantContext,AuditService,AuthLookupService}.php
│   │   │   └── Support/Catalog/{ModuleKey,ModuleColumnType,ModuleColumnOption,ModuleColumnDefinition,ModuleDefinition,ModuleCatalog}.php
│   │   ├── config/sanctum.php
│   │   ├── database/
│   │   │   ├── migrations/       # cache, jobs, núcleo (WERP-003), RLS/auth lookup (WERP-004), Sanctum (WERP-005)
│   │   │   └── sql/setup_runtime_role.sql  # runbook da role werp_app
│   │   └── tests/Feature/{CoreSchema,DbCheckCommand,TenantContext,BelongsToTenant,AuditService,RlsMigration,CatalogEndpoint}Test.php + Feature/Auth/AuthTest.php + Feature/Settings/ModuleSettingsTest.php + Unit/Catalog/ModuleCatalogTest.php
│   │   └── web/                    # React 19 + Vite 8 + TS 6 + Tailwind v4 + Shadcn/UI + Router/Query/Zustand (WERP-009)
│   │       ├── .env.example
│   │       └── src/
│   │           ├── App.tsx         # definição das rotas
│   │           ├── main.tsx        # QueryClientProvider
│   │           ├── vite-env.d.ts   # tipagem de ImportMetaEnv
│   │           ├── components/{layout,ui}/  # RootLayout mínimo + componentes Shadcn/UI
│   │           ├── lib/{api,query-client,utils}.ts  # cliente HTTP, QueryClient/queryKeys, cn
│   │           ├── pages/          # placeholders Dashboard/Settings/Files/Module/Login/NotFound
│   │           └── store/ui-store.ts  # Zustand: sidebar + pilha de drawers
├── packages/
│   └── shared-types/           # Contrato TS do catálogo (@werp/shared-types): tipos + helpers puros
├── scrum/tickets/              # Backlog WERP-001 a WERP-037
├── architecture.md             # Arquitetura alvo (Laravel + Supabase + React)
├── CONTEXT.md                  # Este arquivo
└── README.md
```

### O que existe hoje no código (após WERP-009)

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
  - **Autenticação Sanctum (WERP-005):** `laravel/sanctum` v4.5 no `composer.json`/`composer.lock`, `config/sanctum.php` publicado, migrations `2026_12_19_000006_create_personal_access_tokens_table` (`tokenable_id` UUID via `uuidMorphs`, grants condicionais a `werp_app`) e `2026_12_19_000007_add_auth_tenant_lookup_function` (`werp_auth_lookup_tenant_id(UUID)` `SECURITY DEFINER` com `search_path = public, pg_temp`, `REVOKE PUBLIC`, grant condicional a `werp_app`); `User` usa `HasApiTokens`; rotas `/api/auth/login` (`LoginController` + `LoginRequest` + `throttle:login`), `/api/auth/me` (`MeController`) e `/api/auth/logout` (`LogoutController`) protegidas por `EstablishTenantContext` + `auth:sanctum` + `ResolveTenant`; `AuthLookupService` (PG: `werp_auth_lookup_user`; SQLite/testes: consulta equivalente em `users`), `UserResource`, `TenantResource`, rate limiter `login` em `AppServiceProvider` e `tests/Feature/Auth/AuthTest.php` (12 testes). `setup_runtime_role.sql` atualizado com grants de `personal_access_tokens` e `EXECUTE` na nova função. `SANCTUM_TOKEN_PREFIX` documentado em `.env.example`.
- **Raiz do monorepo:** npm workspaces restritos a `apps/web` e `packages/*`; scripts `dev:api`, `dev:web`, `build`, `build:web`, `test:api`, `format:api`, `lint`, `format`, `format:check`. ESLint/Prettier ignoram `apps/api`.
- **Catálogo de módulos e contrato TS (WERP-006):** `app/Support/Catalog/{ModuleKey,ModuleColumnType,ModuleColumnOption,ModuleColumnDefinition,ModuleDefinition,ModuleCatalog}.php` com os 12 módulos oficiais, colunas obrigatórias/opcionais, tipos, opções, referências e helpers (`all`, `get`, `exists`, `columnKeys`, `hideableColumnKeys`); `CatalogController` + rota autenticada `GET /api/catalog`; testes `tests/Unit/Catalog/ModuleCatalogTest.php` e `tests/Feature/CatalogEndpointTest.php`; `packages/shared-types/src/catalog.ts` reexportado por `src/index.ts`.
- **Configuração de módulos/colunas por tenant (WERP-007):** `app/Http/Controllers/Api/SettingsModuleController.php` (`index`, `update`, `batchUpdate`), Form Requests `app/Http/Requests/Settings/{UpdateModuleSettingRequest,UpdateModuleSettingsRequest}.php`, `app/Http/Resources/ModuleSettingResource.php`, Gate `manage-module-settings` em `AppServiceProvider` (somente `admin`), rotas autenticadas `GET /api/settings/modules`, `PUT /api/settings/modules/{moduleKey}` e `PUT /api/settings/modules` (lote) sob `EstablishTenantContext` + `auth:sanctum` + `ResolveTenant`; persistência via `TenantModuleSetting::updateOrCreate` e auditoria via `AuditService` (`entity_type = tenant_module_settings`); testes `tests/Feature/Settings/ModuleSettingsTest.php` (13 testes).
- **Base visual do front-end (WERP-008):** `apps/web` com Tailwind CSS v4 (`@tailwindcss/vite`), `components.json` (Shadcn/UI, estilo `new-york`, base `slate`, CSS variables), alias `@/` em `tsconfig.app.json` e `vite.config.ts`, utilitário `src/lib/utils.ts` (`cn` com `clsx` + `tailwind-merge`), dependências `class-variance-authority`, `lucide-react`, `@radix-ui/react-dialog`, `@radix-ui/react-slot` e `tw-animate-css`. Tokens em `src/index.css` (CSS variables em `oklch`, tema claro padrão e `.dark`, cores semânticas `success`/`warning`/`info`, gráficos, sidebar e raio base `--radius: 0.625rem`). Componentes base em `src/components/ui/`: `button.tsx`, `input.tsx`, `card.tsx`, `badge.tsx`, `dialog.tsx` e `sheet.tsx`. A página inicial de demonstração de WERP-008 em `src/App.tsx` foi substituída pela definição de rotas de WERP-009; os estilos e componentes base permanecem disponíveis para as páginas placeholder e próximos tickets.
- **Infraestrutura do front-end (WERP-009):** dependências `react-router` ^7.18.8, `@tanstack/react-query` ^5.108.9 e `zustand` ^5.1.0 adicionadas ao workspace `@werp/web`; `src/main.tsx` configura `QueryClientProvider` com `queryClient` (`src/lib/query-client.ts`, defaults de retry/refetch e `queryKeys`); `src/App.tsx` define as rotas `/`, `/configuracoes`, `/arquivos`, `/modulos/:moduleKey`, `/entrar` e `*` (404) com `RootLayout` (`src/components/layout/RootLayout.tsx`, cabeçalho mínimo + `Outlet`); `src/pages/{Dashboard,Settings,Files,Module,Login,NotFound}Page.tsx` são placeholders estilizados; cliente HTTP em `src/lib/api.ts` (`api`, `request`, `ApiError`, `setAuthTokenProvider`/`resetAuthTokenProvider`, `getApiBaseUrl`) com Bearer token injetável, `AbortSignal` + timeout, JSON/FormData e tratamento do envelope de erro Laravel; store de UI Zustand em `src/store/ui-store.ts` (sidebar e pilha de drawers); `src/vite-env.d.ts` tipa `ImportMetaEnv.VITE_API_URL` e `apps/web/.env.example` documenta a variável. Ainda sem login/guardas de rota, AppShell/sidebar dinâmica, páginas reais, DataTable ou formulários (WERP-010+).
- **Obsoleto removido:** esqueleto Node/Fastify de `apps/api` (`package.json`, `src/`, `dist/`, `tsconfig.json`) e pacote `packages/dynamic-schema`.

### O que ainda NÃO existe (será criado pelos próximos tickets)

- Login no front-end e guardas de rota (WERP-010).
- AppShell completo, sidebar dinâmica e header (WERP-011), além das páginas reais de Configurações (WERP-012), Dashboard (WERP-026), Central de Arquivos (WERP-030) e módulos (WERP-024).
- DataTable com TanStack Table (WERP-013) e formulário CRUD padrão (WERP-014).
- Migrations/models das tabelas de negócio e seed (WERP-015+; seed de demonstração em WERP-018).
- CRUD dos 12 módulos.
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

### Autenticação, sessão e endpoints `/api/auth` (WERP-005)

- **Fluxo de login (`POST /api/auth/login`, público, `throttle:login`):**
  - Payload JSON: `{ "email": "admin@example.com", "password": "senha", "device_name": "navegador" }` (`device_name` é opcional, default `api`; `token_name` é aceito como alias). Validação em `LoginRequest` (e-mail válido com trim, senha obrigatória, `device_name`/`token_name` até 100 chars); erros `422` no envelope `{ error: { code: "VALIDATION_ERROR", message, details: { campo: [...] } } }`.
  - `AuthLookupService::findByEmail()` chama `select * from werp_auth_lookup_user(?)` no PostgreSQL (SECURITY DEFINER de WERP-004, antes de existir `TenantContext`); em SQLite/testes faz consulta equivalente em `users` com `lower(email) = lower(trim(?))`.
  - Valida `Hash::check`; credenciais inválidas/usuário inexistente → `401` `{ error: { code: "UNAUTHENTICATED", message: "As credenciais informadas não correspondem aos nossos registros." } }`. Usuário com `is_active = false` → `403` `{ error: { code: "FORBIDDEN", message: "Usuário inativo." } }` (sem emitir token).
  - Em sucesso, abre `TenantContext::run($tenant_id)` (necessário para `Tenant` sob RLS), carrega `User`/`Tenant`, emite token Sanctum com nome do dispositivo e retorna `200`:
    `{ "data": { "token": "<id>|<plainTextToken>", "token_type": "Bearer", "user": { id, tenant_id, name, email, role, is_active, created_at, updated_at }, "tenant": { id, name, cnpj, plan, storage_limit_bytes, storage_used_bytes, created_at, updated_at } } }` — sem `password`/`remember_token`.
- **Rotas protegidas (`EstablishTenantContext` → `auth:sanctum` → `ResolveTenant`):**
  - Header `Authorization: Bearer <token>`. Token ausente/inválido/expirado → `401` `UNAUTHENTICATED` (via `ApiErrorRenderer`).
  - `EstablishTenantContext` (prioridade antes de `AuthenticatesRequests` em `bootstrap/app.php`; ativo apenas em PostgreSQL): usa `PersonalAccessToken::findToken()`, ignora token expirado, valida `tokenable_type`, chama `werp_auth_lookup_tenant_id(tokenable_id)` e executa o restante da requisição dentro de `TenantContext::run()` (transação + `set_config` local) para que o `auth:sanctum` consiga carregar o `User` sob RLS. Em SQLite é no-op.
  - `ResolveTenant` (após `auth:sanctum`): exige `User` autenticado (`401`), rejeita `is_active = false` (`403` `Usuário inativo.`), valida que o tenant do contexto (quando já aberto) é o mesmo do usuário (`403`) e garante `TenantContext` aplicado (`set` dentro da transação existente ou `run` em SQLite).
  - `GET /api/auth/me`: retorna `200` `{ "data": { "user": { id, tenant_id, name, email, role, is_active, created_at, updated_at }, "tenant": { id, name, cnpj, plan, storage_limit_bytes, storage_used_bytes, created_at, updated_at } } }` (sem token/senha) dentro do `TenantContext`.
  - `POST /api/auth/logout`: revoga somente o token atual (`currentAccessToken()->delete()`), limpa guards (`Auth::forgetGuards()`) e retorna `200` `{ "data": null }`; o token revogado passa a responder `401` em `/me`.
- **Rate limit:** `throttle:login` = `Limit::perMinute(5)->by(strtolower(trim(email)) . '|' . ip)`; ao exceder retorna `429` `{ error: { code: "TOO_MANY_REQUESTS", message: "Muitas requisições. Tente novamente mais tarde." } }` (headers `X-RateLimit-*` do Laravel).
- **Tokens:** Sanctum v4.5, `personal_access_tokens` com `tokenable_id UUID` (`uuidMorphs`), sem RLS (lookup pré-tenant), grants `SELECT/INSERT/UPDATE/DELETE` e sequence para `werp_app`; sem expiração padrão no MVP (WERP-010 documenta o risco); prefixo opcional via `SANCTUM_TOKEN_PREFIX`.
- **Como criar usuário de teste/seed manual (seed oficial fica para WERP-018):** com a conexão proprietária/de migrations (a role de runtime `werp_app` não pode inserir sem `TenantContext`/RLS), rode por exemplo `php artisan tinker --execute="\$t = App\Models\Tenant::create(['name' => 'Demo']); App\Models\User::create(['tenant_id' => \$t->id, 'name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'secret-password', 'role' => 'admin', 'is_active' => true]);"` usando temporariamente `DB_CONNECTION=pgsql`/`DB_*` da role proprietária ou via `psql "$DB_MIGRATION_URL"` (hash bcrypt gerado por `Hash::make`). Nunca commitar credenciais/senhas. O `DatabaseSeeder` continua placeholder até WERP-018.
- **Como testar via curl (servidor local `php artisan serve`, porta 8000):**
  ```bash
  # Login (guarde o token retornado em data.token)
  curl -s -X POST http://localhost:8000/api/auth/login \
    -H 'Accept: application/json' -H 'Content-Type: application/json' \
    -d '{"email":"admin@example.com","password":"secret-password","device_name":"curl"}'

  # Usuário atual + tenant
  curl -s http://localhost:8000/api/auth/me \
    -H 'Accept: application/json' -H 'Authorization: Bearer <TOKEN>'

  # Logout (revoga o token atual)
  curl -s -X POST http://localhost:8000/api/auth/logout \
    -H 'Accept: application/json' -H 'Authorization: Bearer <TOKEN>'
  ```
  Testar também: sem token → `401`; token revogado/inválido/expirado → `401`; usuário inativo → `403` no login e em `/me`; payload inválido → `422` com `error.details`; 6ª tentativa de login em 1 minuto para o mesmo e-mail/IP → `429`.
- **Testes/validações (WERP-005):** `php artisan test` → 44 passaram, 4 skip (exclusivos de PostgreSQL), 204 asserções, SQLite em memória; `./vendor/bin/pint --test` → 69 arquivos, PASS; smoke real em PostgreSQL 16 (Docker) com `migrate --database=pgsql_migration`, `setup_runtime_role.sql` e runtime `werp_app` (sem `BYPASSRLS`): login (e-mail com maiúsculas/espaços) → `200` com token, `/api/auth/me` → `200` com user+tenant, `/api/auth/logout` → `200`, `/api/auth/me` com token revogado → `401`. As migrations 000006/000007 e o rerun do script de role no Supabase real ficam para o provisionamento/deploy (aplicar com a role proprietária).
- **Arquivos WERP-005:** `app/Http/Controllers/Api/Auth/{LoginController,MeController,LogoutController}.php`, `app/Http/Requests/Auth/LoginRequest.php`, `app/Http/Resources/{UserResource,TenantResource}.php`, `app/Http/Middleware/{EstablishTenantContext,ResolveTenant}.php`, `app/Services/AuthLookupService.php`, `bootstrap/app.php`, `routes/api.php`, `app/Providers/AppServiceProvider.php`, `app/Models/User.php`, `config/sanctum.php`, `database/migrations/2026_12_19_000006_create_personal_access_tokens_table.php`, `database/migrations/2026_12_19_000007_add_auth_tenant_lookup_function.php`, `database/sql/setup_runtime_role.sql`, `.env.example`, `tests/Feature/Auth/AuthTest.php`.

### Catálogo oficial de módulos e colunas (WERP-006)

- **Serviço `App\Support\Catalog\ModuleCatalog`:** define os 12 módulos em memória (sem banco). Helpers: `all(): list<ModuleDefinition>`, `get(ModuleKey|string): ModuleDefinition` (lança `InvalidArgumentException` para chave desconhecida), `exists(string): bool`, `columnKeys(string): list<string>` e `hideableColumnKeys(string): list<string>`. `ModuleKey` é o enum backed (`companies`, `projects`, `welders`, `rqs`, `inspectors`, `equipments`, `consumables`, `rqps`, `eps`, `ieis`, `joints`, `inspections`) com `ModuleKey::values()`; `ModuleColumnType` cobre os 7 tipos do contrato; `ModuleDefinition`/`ModuleColumnDefinition`/`ModuleColumnOption` são value objects `readonly` com `toArray()` e validações de invariantes no construtor.
- **Colunas por módulo (obrigatórias em negrito no resumo; demais opcionais/ocultáveis, `notes` com `default_hidden: true`):**
  - `companies` (Empresas): **type** (customer/supplier/partner), **name**; document, contact_name, email, phone, address, notes.
  - `projects` (Projetos / OS): **code**, **name**, **status** (planned/in_progress/on_hold/completed/cancelled); company_id → `companies`, start_date, end_date, description, notes.
  - `welders` (Soldadores): **name**, **sinete**; registration_code, status (active/inactive/suspended), notes.
  - `rqs` (RQS): **welder_id** → `welders`, **code**, **process** (tig/mig_mag/er/fcaw/saw/ofw), **issue_date**, **expiration_date**; standard (asme_ix/aws_d1_1/api_1104/iso_9606/other), position (1g…6gr), thickness_range, diameter_range, status, notes.
  - `inspectors` (Inspetores): **name**, **certification_level** (level_1/2/3), **expiration_date**; modality (evs/lp/pm/us/rx/vt), registration_code, status, notes.
  - `equipments` (Equipamentos): **name**, **type** (welding_machine/oven/instrument/other), **serial_number**; manufacturer, model, last_calibration_date, calibration_expiration_date, status, notes.
  - `consumables` (Consumíveis): **name**, **type** (electrode/wire/gas/other); aws_classification, batch_number, certificate_number, expiration_date, status, notes.
  - `rqps` (RQPS): **code**, **title**, **process**, **issue_date**; standard, thickness_range, revision, expiration_date, status, notes.
  - `eps` (EPS): **rqps_id** → `rqps`, **code**, **revision**, **process**; description, essential_parameters, status, notes.
  - `ieis` (IEIS): **eps_id** → `eps`, **project_id** → `projects`, **code**, **revision**; description, status, notes.
  - `joints` (Juntas / Mapa de Solda): **project_id** → `projects`, **code**, **welder_id** → `welders`, **eps_id** → `eps`; joint_type (butt/fillet/tee/corner/lap), position, consumable_id → `consumables`, equipment_id → `equipments`, weld_date, inspection_date, status (pending/welded/approved/rejected), notes.
  - `inspections` (Inspeções / END): **joint_id** → `joints`, **inspector_id** → `inspectors`, **type** (evs/lp/pm/us/rx/vt), **code**, **inspection_date**, **result** (approved/rejected/pending); notes.
- **Endpoint `GET /api/catalog`:** mesmo grupo protegido das rotas autenticadas (`EstablishTenantContext` → `auth:sanctum` → `ResolveTenant`); sem token/inválido → `401 UNAUTHENTICATED`; autenticado → `200` `{ "data": [ ...12 módulos... ] }` (sem dados de tenant; o estado do tenant virá de `GET /api/settings/modules` em WERP-007).
- **Exemplo resumido de resposta:**
  ```json
  {
    "data": [
      {
        "key": "welders",
        "label": "Soldadores",
        "description": "Cadastro base de soldadores e identificação por sinete.",
        "icon": "hard-hat",
        "columns": [
          { "key": "name", "label": "Nome", "type": "text", "required": true, "hideable": false, "options": [], "reference_module": null, "default_hidden": false },
          { "key": "sinete", "label": "Sinete", "type": "text", "required": true, "hideable": false, "options": [], "reference_module": null, "default_hidden": false },
          { "key": "notes", "label": "Observações", "type": "textarea", "required": false, "hideable": true, "options": [], "reference_module": null, "default_hidden": true }
        ]
      }
    ]
  }
  ```
- **Como consumir no front-end (`@werp/shared-types`):** importar de `@werp/shared-types` os tipos `ModuleKey`, `ModuleColumnType`, `ModuleColumnDefinition`, `ModuleDefinition`, `ModuleColumnOption`, `CatalogResponse`, `ModuleColumnKey`, `RequiredColumnKey`, `HideableColumnKey` e os helpers puros `MODULE_KEYS`, `MODULE_COLUMN_TYPES`, `isModuleKey`, `moduleColumnKeys`, `hideableColumnKeys`. Exemplo: `const res: CatalogResponse = await api.get("/catalog");` e `const module = res.data.find((m) => m.key === "welders");`. O catálogo não traz regras de validação de negócio do Laravel; o front apenas usa `required`/tipos para renderização e validação básica. `npm run build --workspace=packages/shared-types` compila `src/` para `dist/`.
- **Testes/validações (WERP-006):** `php artisan test` (PHP 8.5 via Docker `werp-php:8.5`) → 58 passaram, 4 skip (exclusivos de PostgreSQL), 1998 asserções; `./vendor/bin/pint --test` → 78 arquivos, PASS; `npm run build --workspace=packages/shared-types` → PASS.
- **Correção de API-only (junto ao WERP-006):** `bootstrap/app.php` sobrescreve `redirectGuestsTo` para requisições `api/*` retornarem `null`, evitando o redirect padrão para a rota web `login` (inexistente). Assim `GET /api/catalog` (e qualquer rota autenticada) responde `401 UNAUTHENTICATED` em JSON mesmo sem header `Accept: application/json` (ex.: aberto direto no navegador/curl).
- **Arquivos WERP-006:** `app/Support/Catalog/{ModuleKey,ModuleColumnType,ModuleColumnOption,ModuleColumnDefinition,ModuleDefinition,ModuleCatalog}.php`, `app/Http/Controllers/Api/CatalogController.php`, `routes/api.php`, `bootstrap/app.php`, `tests/Unit/Catalog/ModuleCatalogTest.php`, `tests/Feature/CatalogEndpointTest.php`, `packages/shared-types/src/{catalog.ts,index.ts}`, `packages/shared-types/dist/*`, `CONTEXT.md`.

### Configuração de módulos e colunas por tenant (WERP-007)

- **Rotas (todas autenticadas com `EstablishTenantContext` → `auth:sanctum` → `ResolveTenant`):**
  - `GET /api/settings/modules` (`api.settings.modules.index`): liberado a qualquer usuário autenticado. Lê `tenant_module_settings` do tenant atual; retorna os 12 módulos na ordem oficial mesclados com o estado efetivo (`is_enabled` default `true`, `hidden_columns` default `[]` quando não há linha). Não exige linhas prévias nem cria registros; resposta `200` `{ "data": [ModuleSetting, ...] }`, onde cada item é `{ key, label, description, icon, columns, is_enabled, hidden_columns }` (colunas iguais ao catálogo de `GET /api/catalog`).
  - `PUT /api/settings/modules/{moduleKey}` (`api.settings.modules.update`): somente `admin` via Gate `manage-module-settings` (demais perfis → `403 FORBIDDEN` `Acesso negado.`). Corpo JSON com ao menos um de `is_enabled` (booleano) e `hidden_columns` (array de strings); campo omitido mantém o estado efetivo atual. Retorna `200` `{ "data": ModuleSetting }` do módulo atualizado.
  - `PUT /api/settings/modules` (`api.settings.modules.batch-update`, forma escolhida para salvar múltiplas alterações da tela de configurações): somente `admin`. Corpo `{ "modules": [{ "module_key": "...", "is_enabled"?: bool, "hidden_columns"?: ["..."] }, ...] }`, com 1 a 12 itens, `module_key` distintos e ao menos um campo de estado por item. Aplica tudo em transação e retorna `200` `{ "data": [ModuleSetting, ...] }` com os 12 módulos já atualizados (mesmo formato do GET).
- **Validação (`UpdateModuleSettingRequest` e `UpdateModuleSettingsRequest`):**
  - `module_key`/`moduleKey` precisa existir no `ModuleCatalog` (`Rule::in(ModuleKey::values())`); chave desconhecida → `422 VALIDATION_ERROR` com `error.details.module_key` (ou `modules.N.module_key`).
  - `hidden_columns` (e `modules.N.hidden_columns`) é array de strings distintas; cada valor precisa estar em `ModuleCatalog::hideableColumnKeys($moduleKey)` — ou seja, existir no módulo e ser opcional/ocultável. Coluna obrigatória, inexistente ou duplicada → `422` com detalhes em `hidden_columns.N` / `modules.N.hidden_columns.N`.
  - `is_enabled` deve ser booleano; payload sem `is_enabled` e sem `hidden_columns` → `422` (`is_enabled` ou `modules.N`).
- **Persistência e auditoria:** usa `TenantModuleSetting::query()->updateOrCreate(['tenant_id' => <TenantContext>, 'module_key' => ...], ['is_enabled' => ..., 'hidden_columns' => ...])` dentro de `DB::transaction`. Cada módulo alterado gera uma entrada em `audit_log` via `AuditService::record('tenant_module_settings', null, $action, ['module_key' => ..., 'before' => ['is_enabled' => ..., 'hidden_columns' => [...]], 'after' => [...]])` com `action = create` na primeira linha do par tenant+módulo e `update` nas seguintes; `entity_id` é `null` porque a tabela tem PK composta (`tenant_id`, `module_key`). O lote grava uma entrada por módulo.
- **Exemplos:**
  ```json
  // GET /api/settings/modules (trecho)
  { "data": [ { "key": "companies", "label": "Empresas", "description": "...", "icon": "building-2", "columns": [ ... ], "is_enabled": false, "hidden_columns": ["email", "notes"] } ] }

  // PUT /api/settings/modules/welders
  { "is_enabled": false, "hidden_columns": ["registration_code"] }

  // PUT /api/settings/modules (lote)
  { "modules": [
    { "module_key": "companies", "is_enabled": false, "hidden_columns": ["phone"] },
    { "module_key": "welders", "is_enabled": true, "hidden_columns": ["registration_code"] }
  ] }
  ```
- **Testes/validações (WERP-007):** `tests/Feature/Settings/ModuleSettingsTest.php` (13 testes: autenticação, defaults em 12 módulos, merge do tenant, isolamento entre tenants, atualização com auditoria, preservação de campo omitido, 422 para obrigatória/inexistente/módulo inválido/tipos/payload vazio, 403 para engineer/inspector/viewer, lote com auditoria e validação atômica). `php artisan test` (Docker `werp-php:8.5`) → 71 passaram, 4 skip (exclusivos de PostgreSQL), 3086 asserções; `./vendor/bin/pint --test` → 83 arquivos, PASS.
- **Arquivos WERP-007:** `apps/api/app/Http/Controllers/Api/SettingsModuleController.php`, `apps/api/app/Http/Requests/Settings/{UpdateModuleSettingRequest,UpdateModuleSettingsRequest}.php`, `apps/api/app/Http/Resources/ModuleSettingResource.php`, `apps/api/app/Providers/AppServiceProvider.php`, `apps/api/routes/api.php`, `apps/api/tests/Feature/Settings/ModuleSettingsTest.php`, `CONTEXT.md`, `README.md`, `scrum/tickets/WERP-007-api-configuracao-modulos.md`.

### Infraestrutura do front-end, cliente HTTP e rotas (WERP-009)

- **Dependências:** `react-router` ^7.18.8 (pacote único com Router DOM para React 19), `@tanstack/react-query` ^5.108.9 e `zustand` ^5.1.0 em `apps/web/package.json`/`package-lock.json`.
- **Rotas (`apps/web/src/App.tsx`, `BrowserRouter`):**
  - `/` → `DashboardPage`; `/configuracoes` → `SettingsPage`; `/arquivos` → `FilesPage`; `/modulos/:moduleKey` → `ModulePage` (lê `moduleKey` via `useParams`); todas dentro de `RootLayout`.
  - `/entrar` → `LoginPage` (fora do layout, preparada para o fluxo de WERP-010).
  - `*` → `NotFoundPage` (404 dentro de `RootLayout`).
  - `RootLayout` (`src/components/layout/RootLayout.tsx`) traz cabeçalho mínimo com marca e links (`Início`, `Configurações`, `Arquivos`, `Entrar`), `<Outlet />` e rodapé; não implementa sidebar/AppShell (WERP-011).
- **Providers (`apps/web/src/main.tsx`):** `StrictMode` → `QueryClientProvider` com `queryClient` de `src/lib/query-client.ts`.
- **QueryClient e query keys (`src/lib/query-client.ts`):** `staleTime: 30_000`, `gcTime: 5 * 60_000`, `refetchOnWindowFocus: false`, `refetchOnReconnect: true`, mutations sem retry; queries sem retry para `ApiError` 4xx ou `TIMEOUT` e até 2 tentativas para rede/5xx. `queryKeys` centraliza convenções: `auth.me()`, `catalog.all`, `settings.modules()`, `modules.root(moduleKey)`, `modules.list(moduleKey, params)`, `modules.detail(moduleKey, id)`, `files.all`, `files.list(params)`, `files.detail(id)`, `dashboard.all`, `dashboard.indicators()`.
- **Cliente HTTP (`src/lib/api.ts`):**
  - `getApiBaseUrl()` lê `import.meta.env.VITE_API_URL` com fallback `http://localhost:8000/api` e remove barras finais. `VITE_API_URL` deve incluir o prefixo `/api` (ex.: `http://localhost:8000/api`).
  - `request<T>(path, options)` e atalhos `api.get/post/put/patch/delete`: `method`, `body`, `query`, `headers`, `signal`, `timeoutMs` (default `15_000`), `skipAuth`, além de opções nativas de `fetch`. Objetos/arrays em `body` são serializados como JSON com `Content-Type: application/json`; `FormData`/`Blob`/`URLSearchParams`/string/`ArrayBuffer` são enviados sem alterar o `Content-Type`; arrays em `query` viram parâmetros repetidos e valores `null`/`undefined` são omitidos.
  - `Accept: application/json` por padrão; `Authorization: Bearer <token>` é adicionado quando `skipAuth` não é `true`, não há header `Authorization` manual e o provedor configurado retorna token não vazio.
  - Token: `setAuthTokenProvider(() => token | Promise<token>)` registra o provedor (WERP-010 ligará ao store de sessão); `resetAuthTokenProvider()` limpa.
  - Respostas: `204`/`205` ou corpo vazio retornam `undefined`; JSON é parseado (fallback para texto); `fetch` usa `AbortController` interno combinado com o `AbortSignal` externo (abort do chamador é repassado) e timer de timeout.
  - Erros: `ApiError` (`status`, `code`, `message`, `details`) lê o envelope `{ error: { code, message, details? } }` com fallback de código/mensagem por status (`400 BAD_REQUEST`, `401 UNAUTHENTICATED`, `403 FORBIDDEN`, `404 NOT_FOUND`, `405 METHOD_NOT_ALLOWED`, `409 CONFLICT`, `422 VALIDATION_ERROR`, `429 TOO_MANY_REQUESTS`, `5xx INTERNAL_ERROR`, demais `HTTP_ERROR`); falhas locais usam `status = 0` e códigos `TIMEOUT`/`NETWORK_ERROR`. `error.isValidationError` identifica `422`, `error.fieldErrors` normaliza `details` em `Record<string, string[]>` e `firstFieldError(campo)` retorna a primeira mensagem do campo.
- **Store de UI (`src/store/ui-store.ts`):** `useUiStore` (Zustand) mantém `sidebarOpen` (default `true`), `setSidebarOpen`, `toggleSidebar` e `drawers: DrawerEntry[]` com `pushDrawer({ type, payload?, id? })` (retorna o id gerado `drawer-N` se omitido), `popDrawer`, `closeDrawer(id)` e `closeAllDrawers`. Sem persistência nem lógica de negócio; pronta para AppShell/drawers.
- **Variáveis de ambiente do front-end (`apps/web/.env.example`):** apenas `VITE_API_URL` (ex.: `http://localhost:8000/api`). Tipada em `apps/web/src/vite-env.d.ts` (`ImportMetaEnv.VITE_API_URL?: string`). O `.env.local`/`.env` não é commitado (gitignored).
- **Validações (WERP-009):** `npm run build` → PASS (`@werp/shared-types` + `tsc -b && vite build`, JS 335,02 kB / CSS 35,74 kB); `npm run lint` → PASS sem erros/warnings; `prettier --write` nos arquivos criados/alterados → PASS.
- **Arquivos WERP-009:** `apps/web/package.json`, `apps/web/.env.example`, `apps/web/src/vite-env.d.ts`, `apps/web/src/main.tsx`, `apps/web/src/App.tsx`, `apps/web/src/lib/api.ts`, `apps/web/src/lib/query-client.ts`, `apps/web/src/store/ui-store.ts`, `apps/web/src/components/layout/RootLayout.tsx`, `apps/web/src/pages/{DashboardPage,SettingsPage,FilesPage,ModulePage,LoginPage,NotFoundPage}.tsx`, `CONTEXT.md`, `scrum/tickets/WERP-009-frontend-infra-http.md`.
- **Pendências:** conectar `setAuthTokenProvider` ao store de sessão e limpar `queryClient` no logout (WERP-010); substituir placeholders por AppShell/sidebar dinâmica (WERP-011), páginas reais (WERP-012/024/026/030) e guardas de rota (WERP-010).

### Variáveis de ambiente da API (`apps/api/.env.example`)

- **Aplicação:** `APP_NAME`, `APP_ENV`, `APP_KEY`, `APP_DEBUG`, `APP_URL`, `APP_LOCALE`, `APP_FALLBACK_LOCALE`, `APP_FAKER_LOCALE`, `APP_MAINTENANCE_DRIVER`.
- **CORS/front:** `FRONTEND_URL` (default `http://localhost:5173`; lista separada por vírgula para múltiplas origens).
- **Logs/segurança:** `LOG_CHANNEL`, `LOG_STACK`, `LOG_DEPRECATIONS_CHANNEL`, `LOG_LEVEL`, `BCRYPT_ROUNDS`.
- **Sanctum (WERP-005):** `SANCTUM_TOKEN_PREFIX` opcional (default vazio; ex.: `werp_` para secret scanning). Config em `config/sanctum.php`; sem variável de expiração no MVP (`expiration = null`).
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
cp apps/web/.env.example apps/web/.env.local  # ajuste VITE_API_URL se necessário
npm run dev:web                # http://localhost:5173
npm run build:web
npm run lint
```

### Provisionamento do banco gratuito (Supabase ou Neon)

1. **Criar o projeto:** no [Supabase](https://supabase.com) (free, sem cartão) ou [Neon](https://neon.tech) (free), criar um projeto PostgreSQL 16+ na região mais próxima do Render (ex.: `sa-east-1`/`us-east-1`) e guardar a senha do banco em gerenciador de senhas/variáveis de ambiente (nunca commitar `.env`).
2. **Copiar a conexão:** no Supabase, usar **Project Settings → Database → Connection string**: preferir o **Session Pooler** (porta `5432`, host `aws-0-<region>.pooler.supabase.com`, usuário `<role>.<project-ref>`) para runtime e migrations; a conexão direta (`db.<project-ref>.supabase.co:5432`) também funciona. **Não usar o Transaction Pooler (porta `6543`)**. No Neon, usar a conexão **direta** (host sem `-pooler`; o pooler do Neon é transaction mode e tem as mesmas limitações). O banco padrão é `postgres`; SSL é obrigatório (`sslmode=require`; `verify-full` com CA é opcional).
3. **Configurar `apps/api/.env`:** preencher `DB_*` com a role de runtime `werp_app` (criada pelo runbook `database/sql/setup_runtime_role.sql`; sem `BYPASSRLS` e sem posse das tabelas) e `DB_MIGRATION_*` com a role proprietária (`postgres` no Supabase/Neon). Em ambientes ainda sem a role provisionada, runtime e migrations podem apontar temporariamente para a role proprietária para rodar migrations, mas a RLS só protege o runtime quando `DB_*` usa `werp_app`.
4. **Validar:** executar `php artisan werp:db-check` e `php artisan werp:db-check --database=pgsql_migration`; ambos devem exibir `SELECT 1 = OK`, versão do PostgreSQL, role atual, `search_path=public`, `Timezone=UTC` e `SSL configurado=require` (em conexão direta `SSL no backend=ativo`; no Session Pooler o TLS termina no pooler e o backend aparece `inativo`), sem mostrar senha. Em produção (Render), definir as mesmas variáveis no painel de Environment; `APP_KEY` e segredos não vão para o Git.
5. **Migrations e role de runtime:** rodar `php artisan migrate --database=pgsql_migration` (a role proprietária cria/altera tabelas, policies RLS, funções `werp_auth_lookup_user`/`werp_auth_lookup_tenant_id` e `personal_access_tokens`). Em seguida executar `database/sql/setup_runtime_role.sql` com a role proprietária (inclui grants de `personal_access_tokens` e `EXECUTE` da função de lookup de tenant do WERP-005), definir a senha de `werp_app` via `ALTER ROLE` (fora do Git) e apontar `DB_*` do runtime para `werp_app`. Em ambientes onde o script já foi executado antes do WERP-005, rodar novamente as migrations e o script (ou aplicar os grants condicionais da migration 000006/000007).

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
| 2026-12-19 | WERP-005 | Sanctum v4.5 (`composer.json`/`config/sanctum.php`), migration `2026_12_19_000006_create_personal_access_tokens_table` (`uuidMorphs('tokenable')`, grants condicionais a `werp_app`) e `2026_12_19_000007_add_auth_tenant_lookup_function` (`werp_auth_lookup_tenant_id(UUID)` SECURITY DEFINER); `HasApiTokens` em `User`; endpoints `POST /api/auth/login`, `GET /api/auth/me`, `POST /api/auth/logout` com `LoginRequest`, `AuthLookupService`, `UserResource`, `TenantResource`, `LoginController`/`MeController`/`LogoutController`; middlewares `EstablishTenantContext` (pré-auth RLS no PG, prioridade antes de `AuthenticatesRequests`) e `ResolveTenant` (pós-auth, tenant ativo/contexto), rate limiter `login` 5/min por e-mail+IP; respostas 401/403/422/429 no envelope padrão; `setup_runtime_role.sql` e `.env.example` atualizados; `tests/Feature/Auth/AuthTest.php` (12 testes). **Validações:** `php artisan test` → 44 passaram, 4 skip, 204 asserções; `./vendor/bin/pint --test` → 69 arquivos, PASS; PostgreSQL 16 (Docker) com `migrate --database=pgsql_migration`, `setup_runtime_role.sql` e runtime `werp_app` (RLS ativa): fluxo curl login → me → logout → me revogado = 200/200/200/401. Migrations 000006/000007 e grants no Supabase real ficam para o deploy. **Próximo:** WERP-006. |
| 2026-12-19 | WERP-006 | Catálogo estático oficial em `apps/api/app/Support/Catalog` (`ModuleKey`, `ModuleColumnType`, `ModuleColumnOption`, `ModuleColumnDefinition`, `ModuleDefinition`, `ModuleCatalog`) com os 12 módulos, colunas obrigatórias (nunca ocultáveis) e opcionais, tipos, opções, referências entre módulos e helpers (`all`, `get`, `exists`, `columnKeys`, `hideableColumnKeys`); `GET /api/catalog` autenticado via `CatalogController`; contrato TypeScript em `packages/shared-types/src/catalog.ts` reexportado por `src/index.ts` (`ModuleKey`, `ModuleDefinition`, `ModuleColumnDefinition`, `ModuleColumnType`, helpers de tipo e funções puras); testes `ModuleCatalogTest` (10) e `CatalogEndpointTest` (4); `bootstrap/app.php` passou a não redirecionar convidados de `api/*` para a rota web `login` (401 JSON mesmo sem `Accept`). **Validações:** `php artisan test` (Docker `werp-php:8.5`) → 58 passaram, 4 skip, 1998 asserções; `./vendor/bin/pint --test` → 78 arquivos, PASS; `npm run build --workspace=packages/shared-types` → PASS. **Próximo:** WERP-007. |
| 2026-12-20 | WERP-007 | API de configuração de módulos/colunas por tenant: `SettingsModuleController` (`index`, `update`, `batchUpdate`) com rotas autenticadas `GET /api/settings/modules`, `PUT /api/settings/modules/{moduleKey}` e `PUT /api/settings/modules` (lote escolhido para salvar múltiplas alterações); Form Requests `UpdateModuleSettingRequest`/`UpdateModuleSettingsRequest` validando `moduleKey`, `is_enabled` e `hidden_columns` (somente chaves existentes e ocultáveis do módulo; obrigatórias/inexistentes/duplicadas → 422); `ModuleSettingResource` mesclando catálogo + estado efetivo (`is_enabled` default true, `hidden_columns` default []); Gate `manage-module-settings` restrito a `admin` (leitura para autenticados, escrita 403 para demais perfis); persistência via `updateOrCreate` em `tenant_module_settings` dentro de `TenantContext` e auditoria `AuditService` (`entity_type = tenant_module_settings`, `entity_id = null`, `action = create/update`, diff before/after por módulo); testes `tests/Feature/Settings/ModuleSettingsTest.php` (13). **Validações:** `php artisan test` (Docker `werp-php:8.5`) → 71 passaram, 4 skip (exclusivos de PostgreSQL), 3086 asserções; `./vendor/bin/pint --test` → 83 arquivos, PASS. Migrations pendentes no Supabase real seguem as mesmas de WERP-005 (000006/000007 + rerun do script de role); WERP-007 não criou migration nova. **Próximo:** WERP-008. |
| 2026-12-20 | — | Provisionamento operacional concluído no Supabase real (PostgreSQL 17.12, Session Pooler): migrations `000006_create_personal_access_tokens_table` e `000007_add_auth_tenant_lookup_function` aplicadas com `migrate --database=pgsql_migration` (batch 3); `database/sql/setup_runtime_role.sql` executado via `psql` (role `werp_app` `LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOINHERIT NOBYPASSRLS`, grants nas 4 tabelas de núcleo + `personal_access_tokens` + sequences + `EXECUTE` nas funções de lookup); senha da `werp_app` gerada e definida via `ALTER ROLE` fora do Git; runtime `DB_*` trocado para `werp_app.<project-ref>` e validado com `werp:db-check` (role `werp_app`, `SELECT 1 = OK`, `search_path=public`, timezone `UTC`); grants/funções conferidos via SQL (`prosecdef=true`, `search_path=public, pg_temp`, `rolbypassrls=false`); tenant de teste `WERP Teste` / `admin@werp.test` (role admin) criado no banco; smoke test real via API: login 200, `/api/auth/me` 200, `/api/catalog` 200 (12 módulos), `GET/PUT /api/settings/modules` 200 (persistiu `companies` com `is_enabled=false` e `hidden_columns=["email","notes"]`), logout 200, `/me` com token revogado 401; auditoria e setting confirmados no banco. Senha de runtime/teste não foi commitada; `.env` permanece gitignored. |
| 2026-12-20 | WERP-008 | Base visual do front-end: Tailwind CSS v4 (`tailwindcss`/`@tailwindcss/vite` ^4.3.5) com `tw-animate-css`, Shadcn/UI configurado via `apps/web/components.json` (`style: new-york`, `baseColor: slate`, `iconLibrary: lucide`, aliases `@/components`, `@/lib`, `@/hooks`, `@/components/ui`), alias `@/` em `tsconfig.app.json` e `vite.config.ts`, `src/lib/utils.ts` (`cn` com `clsx` + `tailwind-merge`). Tokens de design em `src/index.css` (CSS variables `oklch`, tema claro padrão e escuro via classe `.dark`, primária azul-aço industrial + destaque âmbar de solda, estados `success`/`warning`/`info`, tokens de gráficos/sidebar e raio base `0.625rem`), fontes `Inter`/`JetBrains Mono` com fallback do sistema. Componentes base em `src/components/ui/`: `Button` (variantes default/destructive/outline/secondary/ghost/link/success e tamanhos), `Input`, `Card` (Header/Title/Description/Action/Content/Footer), `Badge`, `Dialog` e `Sheet` (Radix Dialog). Página inicial estilizada em `src/App.tsx` (hero, cards de recursos, prévia interativa de componentes, lista dos 12 módulos, toggle claro/escuro com persistência apenas em estado de UI) e remoção de `src/App.css`; `index.html` com `lang="pt-BR"` e meta description. **Validações:** `npm run build` → PASS (`packages/shared-types` + `tsc -b && vite build`, CSS 39,16 kB / JS 326,31 kB); `npm run lint` → PASS sem erros nem warnings; `prettier --check` nos arquivos alterados → PASS. Nenhuma dependência de backend adicionada ao workspace web. **Próximo:** WERP-009. |

| 2026-12-20 | WERP-009 | Infraestrutura do front-end: dependências `react-router` ^7.18.8, `@tanstack/react-query` ^5.108.9 e `zustand` ^5.1.0; rotas placeholder em `App.tsx` (`/`, `/configuracoes`, `/arquivos`, `/modulos/:moduleKey`, `/entrar`, `*` 404) com `RootLayout` mínimo (`Outlet` + cabeçalho); `QueryClientProvider` em `main.tsx`; `src/lib/query-client.ts` com defaults de retry/refetch e convenções `queryKeys`; cliente HTTP `src/lib/api.ts` (`api`, `request`, `ApiError` com `status/code/message/details`/`fieldErrors`, envelope Laravel + `422` por campo, timeout/`AbortSignal`, JSON/FormData, Bearer token via `setAuthTokenProvider`/`resetAuthTokenProvider`, erros locais `TIMEOUT`/`NETWORK_ERROR`); store Zustand `src/store/ui-store.ts` (sidebar + pilha de drawers); `.env.example` e `src/vite-env.d.ts` com `VITE_API_URL`; páginas placeholder em `src/pages/`. **Validações:** `npm run build` → PASS (JS 335,02 kB / CSS 35,74 kB); `npm run lint` → PASS; `prettier --write` nos arquivos alterados → PASS. **Próximo:** WERP-010. |

## 7. Próximo passo recomendado

Executar **WERP-010** (front-end: login e guarda de sessão com Sanctum), conectando o store de sessão ao `setAuthTokenProvider` de `src/lib/api.ts` e limpando o `queryClient` no logout. O banco Supabase real está provisionado e validado (migrations 000006/000007 aplicadas, role `werp_app` ativa no runtime); antes de deploys futuros, sempre rodar novas migrations com `php artisan migrate --database=pgsql_migration` e reexecutar `database/sql/setup_runtime_role.sql` quando houver novas tabelas/funções, mantendo a senha da role fora do Git.
