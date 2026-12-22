# WERP

**WERP** is a modular ERP for managing the quality, technical documentation, and traceability of industrial welding processes. It is designed around common welding standards and practices such as **ASME IX**, **AWS D1.1**, and **ISO 3834**.

Instead of asking customers to build custom tables from scratch, WERP ships with a catalog of predefined welding-domain modules. Each tenant (company) can enable only the modules it needs, hide optional columns to keep the interface clean, and attach certificates, reports, and other files to any record through a built-in **File Center**.

> **Project status:** **WERP-024 is complete.** The backend under `apps/api` is a **Laravel (PHP 8.3+)** API-only application with PostgreSQL connections for runtime (`pgsql`) and migrations (`pgsql_migration`), multi-tenant RLS and auditing, Sanctum token authentication (`POST /api/auth/login`, `GET /api/auth/me`, `POST /api/auth/logout`), the official catalog of the 12 welding modules (`GET /api/catalog`) with shared TypeScript contracts (including `singular_label`, `api_endpoint`, `sortable_columns` and `filterable_columns`), per-tenant module/column settings, `php artisan werp:db-check`, schema/models for base registers, technical documents and traceability, an idempotent demo seed (**Solda Forte Engenharia**) with factories and the `php artisan werp:seed-demo` command, a reusable CRUD base layer (`BaseCrudController`, `CrudFormRequest`, `DomainResource`, `CrudPolicy`, `ConflictException`) with pagination, search, filters, safe sorting, soft delete, auditing, profile authorization and 404/409 error handling, and the authenticated CRUD endpoints for all 12 catalog modules — companies (`/api/companies`), projects (`/api/projects`), welders (`/api/welders`), inspectors (`/api/inspectors`), equipments (`/api/equipments`), consumables (`/api/consumables`), RQS (`/api/rqs`), RQPS (`/api/rqps`), EPS (`/api/eps`), IEIS (`/api/ieis`), joints (`/api/joints`) and inspections (`/api/inspections`) — with search/filters, validation, tenant-scoped links, auditing, `422` uniqueness/date-coherence errors and `409` conflicts when deleting records with active dependents. The frontend under `apps/web` is a **React 19 + TypeScript 6 + Vite 8** application with **Tailwind CSS v4**, **Shadcn/UI** components and light/dark design tokens, React Router, TanStack Query, Zustand, **TanStack Table v8** (reusable `DataTable` component integrated to the generic module page with search, sorting, pagination, column visibility, toolbar filters, loading/empty/error states and row slots), a centralized HTTP client, a Sanctum login/session guard (`/entrar`, `ProtectedRoute`, token persistence and logout with cache clearing), the authenticated **AppShell** with a dynamic sidebar (only tenant-enabled modules from `GET /api/settings/modules`, collapsible on desktop and a Sheet drawer on mobile), header with tenant/user context and centralized logout, the admin-only **Settings page** (`/configuracoes`) to enable/disable modules and choose hidden optional columns with immediate sidebar synchronization, and the generic **Module page** (`/modulos/:moduleKey`) with server-side listing, contextual `+ <Singular>` creation, edit/delete dialogs, role-aware actions, tenant hidden columns and disabled/invalid module guards. The next step is **WERP-025** (dynamic relationships and UI rules). See [`CONTEXT.md`](./CONTEXT.md) and [`architecture.md`](./architecture.md) for the full architecture and backlog.

## Table of Contents

- [Key Features](#key-features)
- [Predefined Modules](#predefined-modules)
- [Technology Stack](#technology-stack)
  - [Current State](#current-state)
  - [Target Architecture](#target-architecture)
- [Monorepo Structure](#monorepo-structure)
- [Getting Started](#getting-started)
- [Available Scripts](#available-scripts)
- [Development Roadmap](#development-roadmap)
- [Documentation](#documentation)
- [Conventions](#conventions)
- [License](#license)

## Key Features

- **Predefined module catalog** for the welding domain — no free-form dynamic tables.
- **Multi-tenant architecture** with `tenant_id` isolation in the application (Eloquent global scopes) and **Row-Level Security (RLS)** in PostgreSQL.
- **Per-tenant configuration**: enable or disable modules and hide optional columns.
- **Traceability and auditing** for technical records (RQS, RQPS, EPS, IEIS, joints, inspections), with soft deletes and audit logs.
- **File Center** with folders, object-storage uploads, signed URLs, and bidirectional links to any record.
- **Data Book generation** for projects and welding documentation packages.
- **Expiration alerts** for certificates, calibrations, and qualifications, automated through scheduled jobs.
- **Zero-cost MVP infrastructure** on free tiers, with a clear path to paid infrastructure after investment.

## Predefined Modules

WERP ships with 12 ready-to-use modules:

| #   | Module                        | Purpose                                                                          |
| --- | ----------------------------- | -------------------------------------------------------------------------------- |
| 1   | **Companies**                 | Customers, suppliers, and partners                                               |
| 2   | **Projects / Service Orders** | Projects, contracts, and scopes for Data Book generation                         |
| 3   | **Welders**                   | Base registry: name, registration number, stamp, status                          |
| 4   | **RQS**                       | Welder qualification records (process, position, thickness range, expiry date)   |
| 5   | **Inspectors**                | Registry, certification level/modality, and validity                             |
| 6   | **Equipment**                 | Welding machines, ovens, instruments, serial numbers, and calibration expiry     |
| 7   | **Consumables**               | Electrodes, wires, gases, AWS classification, batch number, and certificate      |
| 8   | **RQPS**                      | Welding Procedure Qualification Record                                           |
| 9   | **EPS**                       | Welding Procedure Specification, linked to RQPS                                  |
| 10  | **IEIS**                      | Welding Execution and Inspection Instruction, linked to EPS and project          |
| 11  | **Joints / Weld Map**         | Traceability core linking project, joint, welder, EPS, consumable, and equipment |
| 12  | **Inspections / NDT**         | Test reports (VT, PT, MT, UT, RT) linked to joints and inspectors                |

Each module has required columns (which cannot be hidden) and optional columns (which can be hidden per tenant in `tenant_module_settings.hidden_columns`).

## Technology Stack

### Current State

The repository now contains the foundation created by WERP-001:

| Layer               | Technology                                                                                      |
| ------------------- | ----------------------------------------------------------------------------------------------- |
| **Monorepo**        | npm workspaces for the frontend (`apps/web`, `packages/*`) + Composer-managed API in `apps/api` |
| **API**             | Laravel (PHP 8.3+) API-only, routes under `/api`, JSON error envelope, CORS by `FRONTEND_URL`   |
| **Web**             | React 19 + TypeScript 6 + Vite 8 + Tailwind CSS v4 + Shadcn/UI (base components and tokens)   |
| **Shared packages** | TypeScript workspace package `@werp/shared-types`                                               |
| **Code quality**    | PHPUnit + Laravel Pint (API); ESLint 9 (flat config) + Prettier + TypeScript strict mode (web)  |

### Target Architecture

The product architecture is documented in detail in [`architecture.md`](./architecture.md):

| Layer              | Technology                                                                                                                                                   |
| ------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| **Backend**        | PHP 8.3+ + **Laravel** (latest stable) — REST API under `/api`, Eloquent, Migrations, Form Requests, API Resources, Policies, SoftDeletes, Scheduler/Artisan |
| **Authentication** | **Laravel Sanctum** (Bearer tokens, hashed passwords). Supabase Auth is not used in the MVP                                                                  |
| **Database**       | **PostgreSQL 16** on **Supabase** or **Neon** (free tier), PDO `pgsql`, RLS with a runtime role without `BYPASSRLS` and `app.current_tenant_id`              |
| **File Storage**   | **Supabase Storage** (S3-compatible) or **Cloudflare R2** via Laravel Filesystem S3 and signed URLs                                                          |
| **Frontend**       | React 19 + TypeScript + Vite 8, Tailwind CSS, Shadcn/UI, TanStack Table v8, TanStack Query, Zustand, React Router, React Hook Form                           |
| **Hosting**        | Render free tier (Laravel API via Docker) + Vercel or Cloudflare Pages (web)                                                                                 |
| **Jobs / Alerts**  | Protected endpoint (`/api/jobs/expiration-alerts`) + Artisan command, triggered daily by GitHub Actions cron                                                 |
| **Quality**        | PHPUnit/Pest + Laravel Pint (API); ESLint + Prettier + TypeScript strict (web)                                                                               |
| **Observability**  | Laravel JSON logs (Monolog) + Sentry (`sentry-laravel` / `@sentry/react`)                                                                                    |

### Key Architectural Decisions

- **`architecture.md` is the source of truth** for the target product.
- **Server-side validation is authoritative:** Laravel Form Requests and Services return structured `422` errors; the frontend performs basic UX validation using catalog metadata and maps server errors to fields.
- **The official catalog of 12 modules lives in Laravel** (`app/Support/Catalog`) and is exposed through `GET /api/catalog` and `GET /api/settings/modules`. `packages/shared-types` only holds TypeScript contract types for the frontend.
- **`packages/dynamic-schema` was removed in WERP-001** together with the old Node API skeleton. There is no dynamic/JSONB schema engine.
- **`apps/api` is not an npm workspace**; it is a Composer-managed Laravel application. npm workspaces remain for the frontend (`apps/web` and `packages/shared-types`).
- **RLS defense in depth:** the application runtime database role does not own tables and cannot bypass RLS. Migrations use an owner role, and login uses restricted `SECURITY DEFINER` functions for e-mail lookup and resolving the tenant from a Bearer token before loading the user under RLS. After authentication, `TenantContext` sets `app.current_tenant_id`.
- **Every domain table** follows the pattern: UUID `id`, `tenant_id`, typed columns, `deleted_at` (SoftDeletes), `created_at`, and `updated_at`.
- **API conventions:** lists return `{ data, meta: { page, pageSize, total } }`, single items return `{ data }`, and errors return `{ error: { code, message, details? } }`.

## Monorepo Structure

Current repository layout:

```text
werp/
├── apps/
│   ├── api/                    # Laravel (PHP 8.3+) API-only application
│   └── web/                    # React 19 + Vite 8 + TypeScript frontend
├── packages/
│   └── shared-types/           # TypeScript API contract types (frontend)
├── scrum/tickets/              # Development backlog: WERP-001 to WERP-038
├── architecture.md             # Full target architecture (Portuguese)
├── CONTEXT.md                  # Current project context and progress log (Portuguese)
├── README.md                   # This file
├── eslint.config.mjs           # ESLint 9 flat configuration
├── tsconfig.base.json          # Shared TypeScript configuration
└── package.json                # Frontend workspace scripts and global tooling
```

## Getting Started

### Prerequisites

- **Node.js 20+** and **npm 10+** (frontend workspace and root tooling)
- **PHP 8.3+** and **Composer** (Laravel API in `apps/api`)
- A free **Supabase** or **Neon** account for PostgreSQL (connection configured in `apps/api/.env`, see [`CONTEXT.md`](./CONTEXT.md)), and **Supabase Storage** or **Cloudflare R2** for file storage

### Backend (Laravel API)

```bash
cd apps/api
composer install
cp .env.example .env
php artisan key:generate
# Fill DB_* (runtime) and DB_MIGRATION_* (migrations) in .env, then:
php artisan werp:db-check
php artisan werp:db-check --database=pgsql_migration
php artisan migrate --database=pgsql_migration
# Provision runtime role (setup_runtime_role.sql + ALTER ROLE password) per CONTEXT.md, then seed demo (idempotent):
php artisan werp:seed-demo
php artisan serve        # http://localhost:8000 (API routes under /api)
curl http://localhost:8000/api/health
```

The demo seed creates the fictitious tenant **Solda Forte Engenharia** with `admin`, `engineer`, `inspector` and `viewer` users and coherent welding data. Demo credentials and the complete PostgreSQL/Supabase runbook are documented in [`CONTEXT.md`](./CONTEXT.md).

The API exposes `GET /api/health`, which returns `{ "status": "ok", "app": "werp-api", "timestamp": "..." }`, plus the authentication endpoints:

- `POST /api/auth/login` — validates e-mail/password and returns `{ data: { token, token_type: "Bearer", user, tenant } }` (rate limited: 5 attempts/minute per e-mail+IP).
- `GET /api/auth/me` — returns `{ data: { user, tenant } }` for the Bearer token.
- `POST /api/auth/logout` — revokes the current Bearer token.

Errors under `/api` use the envelope `{ "error": { "code", "message", "details?" } }`; see [`CONTEXT.md`](./CONTEXT.md) for auth flows, payloads, RLS notes, and curl examples.

Tests and formatting:

```bash
cd apps/api
php artisan test
./vendor/bin/pint
```

Or from the repository root:

```bash
npm run test:api
npm run format:api
```

### Frontend

```bash
npm install
npm run dev:web          # http://localhost:5173
npm run build:web
npm run lint
```

## Available Scripts

From the repository root:

| Script                 | Description                                                  |
| ---------------------- | ------------------------------------------------------------ |
| `npm run dev:api`      | Start the Laravel API (`http://localhost:8000`)              |
| `npm run dev:web`      | Start the Vite frontend dev server (`http://localhost:5173`) |
| `npm run build`        | Build the shared types package and the web app               |
| `npm run build:web`    | Build only the web app                                       |
| `npm run test:api`     | Run the Laravel test suite                                   |
| `npm run format:api`   | Format PHP code with Laravel Pint                            |
| `npm run lint`         | Run ESLint across the frontend workspace                     |
| `npm run format`       | Format files with Prettier                                   |
| `npm run format:check` | Check formatting with Prettier                               |

Inside `apps/web`:

| Script            | Description                         |
| ----------------- | ----------------------------------- |
| `npm run dev`     | Start Vite                          |
| `npm run build`   | Type-check and build for production |
| `npm run lint`    | Lint the web app                    |
| `npm run preview` | Preview the production build        |

## Development Roadmap

The backlog is organized into 38 tickets (`WERP-001` through `WERP-038`) under [`scrum/tickets`](./scrum/tickets/README.md), covering:

1. **Foundation:** Laravel bootstrap, Supabase/PostgreSQL setup, core migrations and models, RLS and auditing, Sanctum authentication.
2. **Catalog and configuration:** module/column catalog, module configuration API, frontend infrastructure with Tailwind and Shadcn/UI, login, app shell, settings page.
3. **CRUD engine:** generic data table, standard CRUD form, schemas for base registries, technical documents, and traceability, demo seed, generic module pages, relationships, and dashboard.
4. **File Center:** folder schema, object storage and signed URLs, file API, file explorer page, inline attachments/PDF drawer, linked-record navigation, quotas and deletion rules, and drag-and-drop attachments in the module create/edit modal with automatic per-module folders.
5. **Operations and delivery:** expiration alerts via cron, Data Book export, deployment/CI/observability, and final demo polish and smoke tests.

See [`CONTEXT.md`](./CONTEXT.md) for the current state and the next recommended step (currently **WERP-025**).

## Documentation

- [`CONTEXT.md`](./CONTEXT.md) — up-to-date project context, decisions, and progress log (Portuguese).
- [`architecture.md`](./architecture.md) — complete technical architecture (Portuguese).
- [`scrum/tickets/README.md`](./scrum/tickets/README.md) — backlog overview and execution order (Portuguese).

> Project documentation, tickets, UI copy, and user-facing messages are written in Brazilian Portuguese; code identifiers are in English.

## Conventions

- **Tickets:** `scrum/tickets/WERP-NNN-slug.md`, sequentially numbered and scoped for a single implementation session.
- **Backend (Laravel):** PHP 8.3+ with strict typing where possible, Form Requests for validation, API Resources for serialization, Policies/Gates for authorization, Services for domain logic, Eloquent with UUIDs and SoftDeletes, and feature tests for critical rules.
- **Frontend (React/TS):** strict TypeScript, no unnecessary `any`, Prettier (double quotes, semicolons, `printWidth: 100`), reusable components, and TanStack Query for data fetching.
- **Security:** never expose credentials or secrets; every domain query is filtered by tenant; RLS is enabled; references are validated against the current tenant.

## License

This project is currently private/unlicensed. Add a `LICENSE` file if you intend to open-source it.
