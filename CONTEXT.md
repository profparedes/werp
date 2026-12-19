# WERP — Contexto do Projeto

> **Fonte de verdade para agentes de IA.** Leia este arquivo (versão mais recente) antes de iniciar qualquer ticket em `scrum/tickets`. Ao finalizar um ticket, atualize este arquivo com o que foi implementado, decisões tomadas, arquivos/endpoints criados e pendências.

- **Última atualização:** 2026-12-18
- **Estado:** Arquitetura e backlog migrados para **Laravel + Supabase + React**. O código ainda está no esqueleto inicial Node/Fastify + web placeholder; a substituição do backend por Laravel ocorre no ticket **WERP-001**.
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
- **`packages/dynamic-schema` é obsoleto** (não haverá motor de schema dinâmico/JSONB). Deve ser removido junto com o esqueleto Node da API em WERP-001.
- **`apps/api` deixa de ser workspace npm** e passa a ser um app Laravel gerenciado por Composer. O npm workspaces fica apenas para o front (`apps/web` e `packages/*` que permanecerem).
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

O código ainda NÃO foi migrado para Laravel; está no esqueleto inicial:

```text
werp/
├── apps/
│   ├── api/                    # ATUAL: Fastify 5 + TS (esqueleto, será substituído por Laravel em WERP-001)
│   └── web/                    # React 19 + Vite 8 + TS (página placeholder)
├── packages/
│   ├── shared-types/           # Placeholder: exporta apenas PACKAGE_NAME
│   └── dynamic-schema/         # Obsoleto: placeholder a remover em WERP-001
├── scrum/tickets/              # Backlog WERP-001 a WERP-037 (já adaptado para Laravel)
├── architecture.md             # Arquitetura alvo atualizada (Laravel + Supabase + React)
├── CONTEXT.md                  # Este arquivo
└── README.md
```

### O que existe hoje no código

- **Gerenciador:** `npm workspaces` (`apps/*`, `packages/*`) incluindo temporariamente `apps/api`.
- **API atual (a substituir):** Fastify 5 na porta `3333`, rota `GET /health`.
- **Web:** Vite + React 19, página única com placeholder; sem Tailwind/router/query/auth.
- **Qualidade:** ESLint 9 flat config + Prettier + TypeScript 6 strict; sem testes.

### O que ainda NÃO existe (será criado pelos tickets)

- App Laravel, Composer, Sanctum, migrations, models, RLS, seed.
- Catálogo oficial no Laravel, endpoints de configuração de módulos, CRUD dos 12 módulos.
- Tailwind, Shadcn/UI, Router, TanStack Query/Table, Zustand, login no front.
- Central de Arquivos, Storage, jobs/alertas, Data Book, deploy, CI e observabilidade.

### Comandos atuais (transitórios até WERP-001)

```bash
npm install          # instala workspaces atuais
npm run dev:api      # API Node atual em http://localhost:3333 (será removido em WERP-001)
npm run dev:web      # Front em http://localhost:5173
npm run build        # build atual (será ajustado em WERP-001)
npm run lint
npm run format
```

### Comandos alvo (após WERP-001)

```bash
# API Laravel (apps/api)
composer install
cp .env.example .env && php artisan key:generate
php artisan serve              # http://localhost:8000 (rotas em /api)
php artisan test               # quando testes forem adicionados
./vendor/bin/pint              # formatação PHP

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
- **API:** prefixo `/api`, respostas de lista `{ data, meta: { page, pageSize, total } }`, item `{ data }`, erros `{ error: { code, message, details? } }` (ou formato padrão definido em WERP-001), erros de validação `422` mapeáveis por campo.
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

## 7. Próximo passo recomendado

Executar **WERP-001** (bootstrap do backend Laravel substituindo o esqueleto Node/Fastify), seguindo a ordem do backlog em [`scrum/tickets/README.md`](./scrum/tickets/README.md).
