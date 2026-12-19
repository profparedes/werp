# WERP — Contexto do Projeto

> **Fonte de verdade para agentes de IA.** Leia este arquivo (versão mais recente) antes de iniciar qualquer ticket em `scrum/tickets`. Ao finalizar um ticket, atualize este arquivo com o que foi implementado, decisões tomadas, arquivos/endpoints criados e pendências.

- **Última atualização:** 2026-12-19
- **Estado:** **WERP-001 concluído.** O backend em `apps/api` agora é uma aplicação **Laravel 13 API-only** (PHP 8.3+), com rotas em `/api`, envelope padrão de erros JSON, CORS configurável e locale `pt_BR`. O front-end em `apps/web` permanece um placeholder React 19. O próximo ticket é **WERP-002** (PostgreSQL/Supabase).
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
| **Banco** | PostgreSQL 16 no **Supabase** ou **Neon** (free), conexão via PDO `pgsql`; RLS com role de runtime sem `BYPASSRLS` + `app.current_tenant_id` |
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
- **Toda tabela de domínio** segue o padrão: `id` UUID, `tenant_id`, colunas tipadas, `deleted_at` (SoftDeletes), `created_at`, `updated_at`.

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
│   └── web/                    # React 19 + Vite 8 + TS (página placeholder)
├── packages/
│   └── shared-types/           # Placeholder: exporta apenas PACKAGE_NAME
├── scrum/tickets/              # Backlog WERP-001 a WERP-037
├── architecture.md             # Arquitetura alvo (Laravel + Supabase + React)
├── CONTEXT.md                  # Este arquivo
└── README.md
```

### O que existe hoje no código (após WERP-001)

- **API Laravel (`apps/api`):** Laravel 13 (`laravel/framework` 13.x), PHP `^8.3`, API-only sem rotas web/Blade/Vite.
  - `routes/api.php` com prefixo `/api`; rota `GET /api/health` (`HealthController`) retornando `{ status: "ok", app: "werp-api", timestamp: ISO-8601 }`.
  - Tratamento de exceções em `app/Exceptions/ApiErrorRenderer.php`, registrado em `bootstrap/app.php`, garantindo JSON padronizado em todas as rotas `/api` (404, 405, 422, 500 etc.), mesmo sem header `Accept: application/json`.
  - CORS em `config/cors.php` baseado em `FRONTEND_URL`.
  - `config/app.php` com timezone `UTC` e locale padrão `pt_BR`; traduções em `lang/pt_BR/`.
  - `.env.example` com variáveis da aplicação, CORS, logs, banco (placeholders PostgreSQL) e mail.
  - Testes de feature em `tests/Feature/HealthTest.php` e `tests/Feature/ApiErrorHandlingTest.php`.
  - Laravel Pint configurado como dependência de desenvolvimento; scripts Composer `test`, `format` (`pint`) e `lint` (`pint --test`).
- **Raiz do monorepo:** npm workspaces restritos a `apps/web` e `packages/*`; scripts `dev:api`, `dev:web`, `build`, `build:web`, `test:api`, `format:api`, `lint`, `format`, `format:check`. ESLint/Prettier ignoram `apps/api`.
- **Web:** Vite + React 19, página única com placeholder; sem Tailwind/router/query/auth. Dependência e import de `@werp/dynamic-schema` removidos.
- **Obsoleto removido:** esqueleto Node/Fastify de `apps/api` (`package.json`, `src/`, `dist/`, `tsconfig.json`) e pacote `packages/dynamic-schema`.

### O que ainda NÃO existe (será criado pelos próximos tickets)

- Conexão real com Supabase/PostgreSQL, Sanctum, migrations/models de domínio, RLS, seed.
- Catálogo oficial no Laravel, endpoints de configuração de módulos, CRUD dos 12 módulos.
- Tailwind, Shadcn/UI, Router, TanStack Query/Table, Zustand, login no front.
- Central de Arquivos, Storage, jobs/alertas, Data Book, deploy, CI e observabilidade.

### Variáveis de ambiente da API (`apps/api/.env.example`)

- **Aplicação:** `APP_NAME`, `APP_ENV`, `APP_KEY`, `APP_DEBUG`, `APP_URL`, `APP_LOCALE`, `APP_FALLBACK_LOCALE`, `APP_FAKER_LOCALE`, `APP_MAINTENANCE_DRIVER`.
- **CORS/front:** `FRONTEND_URL` (default `http://localhost:5173`; lista separada por vírgula para múltiplas origens).
- **Logs/segurança:** `LOG_CHANNEL`, `LOG_STACK`, `LOG_DEPRECATIONS_CHANNEL`, `LOG_LEVEL`, `BCRYPT_ROUNDS`.
- **Banco (placeholders até WERP-002):** `DB_CONNECTION=pgsql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`.
- **Sessão/cache/fila/filesystem/mail:** `SESSION_DRIVER`, `SESSION_LIFETIME`, `SESSION_ENCRYPT`, `SESSION_PATH`, `SESSION_DOMAIN`, `CACHE_STORE`, `QUEUE_CONNECTION`, `BROADCAST_CONNECTION`, `FILESYSTEM_DISK`, `MAIL_MAILER`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME`.

### Comandos atuais

```bash
# API Laravel (apps/api)
cd apps/api
composer install
cp .env.example .env && php artisan key:generate
php artisan serve              # http://localhost:8000 (rotas em /api)
php artisan test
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
5. Executar as validações aplicáveis (`php artisan test`/Pint no back; `npm run build` e `npm run lint` no front, conforme o ticket) e registrar o resultado.

## 6. Histórico de progresso

| Data | Ticket | Resumo |
| --- | --- | --- |
| 2026-12-18 | — | Criação do `CONTEXT.md` e backlog inicial (WERP-001 a WERP-037) com backend Fastify/TS. |
| 2026-12-18 | — | **Decisão de arquitetura alterada:** backend migrado para **Laravel + Supabase PostgreSQL/Storage + Sanctum**. `architecture.md`, `CONTEXT.md`, README e todos os tickets WERP-001 a WERP-037 foram atualizados. Nenhum ticket de implementação executado ainda; código atual permanece o esqueleto Node/Fastify até WERP-001. |
| 2026-12-19 | WERP-001 | Bootstrap do Laravel 13 API-only em `apps/api` (rotas em `/api`), `GET /api/health`, envelope JSON de erros (`ApiErrorRenderer`), CORS por `FRONTEND_URL`, locale `pt_BR`/timezone `UTC`, `.env.example`, Pint e testes de feature. Removidos esqueleto Node/Fastify e `packages/dynamic-schema`; npm workspaces/scripts e README ajustados. **Validações:** `php artisan test` → 8 testes, 26 asserções, todos passando; `./vendor/bin/pint` → 33 arquivos formatados (PASS); `npm run build` e `npm run lint` → PASS; `npm run format:check` ainda acusa arquivos pré-existentes fora do escopo de WERP-001. |

## 7. Próximo passo recomendado

Executar **WERP-002** (configuração do PostgreSQL do Supabase/Neon e ambiente de dados no Laravel), seguindo a ordem do backlog em [`scrum/tickets/README.md`](./scrum/tickets/README.md).
