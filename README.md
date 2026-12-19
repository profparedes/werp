# WERP

**WERP** is a modular ERP for managing the quality, technical documentation, and traceability of industrial welding processes. It is designed around common welding standards and practices such as **ASME IX**, **AWS D1.1**, and **ISO 3834**.

Instead of asking customers to build custom tables from scratch, WERP ships with a catalog of predefined welding-domain modules. Each tenant (company) can enable only the modules it needs, hide optional columns to keep the interface clean, and attach certificates, reports, and other files to any record through a built-in **File Center**.

> **Project status:** the repository currently contains the initial monorepo skeleton (Fastify 5 + React 19 placeholder). The target backend is **Laravel (PHP 8.3+)** with **PostgreSQL/Supabase**, and the migration is planned as ticket **WERP-001**. See [`CONTEXT.md`](./CONTEXT.md) and [`architecture.md`](./architecture.md) for the full architecture and backlog.

## Table of Contents

- [Key Features](#key-features)
- [Predefined Modules](#predefined-modules)
- [Technology Stack](#technology-stack)
  - [Current Skeleton](#current-skeleton)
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

| # | Module | Purpose |
| --- | --- | --- |
| 1 | **Companies** | Customers, suppliers, and partners |
| 2 | **Projects / Service Orders** | Projects, contracts, and scopes for Data Book generation |
| 3 | **Welders** | Base registry: name, registration number, stamp, status |
| 4 | **RQS** | Welder qualification records (process, position, thickness range, expiry date) |
| 5 | **Inspectors** | Registry, certification level/modality, and validity |
| 6 | **Equipment** | Welding machines, ovens, instruments, serial numbers, and calibration expiry |
| 7 | **Consumables** | Electrodes, wires, gases, AWS classification, batch number, and certificate |
| 8 | **RQPS** | Welding Procedure Qualification Record |
| 9 | **EPS** | Welding Procedure Specification, linked to RQPS |
| 10 | **IEIS** | Welding Execution and Inspection Instruction, linked to EPS and project |
| 11 | **Joints / Weld Map** | Traceability core linking project, joint, welder, EPS, consumable, and equipment |
| 12 | **Inspections / NDT** | Test reports (VT, PT, MT, UT, RT) linked to joints and inspectors |

Each module has required columns (which cannot be hidden) and optional columns (which can be hidden per tenant in `tenant_module_settings.hidden_columns`).

## Technology Stack

### Current Skeleton

The code currently in the repository is the initial foundation (to be replaced or extended as tickets are implemented):

| Layer | Technology |
| --- | --- |
| **Monorepo** | npm workspaces (`apps/*`, `packages/*`) |
| **Current API** | Node.js + Fastify 5 + TypeScript, run with `tsx` |
| **Web** | React 19 + TypeScript 6 + Vite 8 |
| **Shared packages** | TypeScript workspace packages (`@werp/shared-types`, `@werp/dynamic-schema`) |
| **Code quality** | ESLint 9 (flat config) + Prettier + TypeScript strict mode |

### Target Architecture

The product architecture is documented in detail in [`architecture.md`](./architecture.md):

| Layer | Technology |
| --- | --- |
| **Backend** | PHP 8.3+ + **Laravel** (latest stable) — REST API under `/api`, Eloquent, Migrations, Form Requests, API Resources, Policies, SoftDeletes, Scheduler/Artisan |
| **Authentication** | **Laravel Sanctum** (Bearer tokens, hashed passwords). Supabase Auth is not used in the MVP |
| **Database** | **PostgreSQL 16** on **Supabase** or **Neon** (free tier), PDO `pgsql`, RLS with a runtime role without `BYPASSRLS` and `app.current_tenant_id` |
| **File Storage** | **Supabase Storage** (S3-compatible) or **Cloudflare R2** via Laravel Filesystem S3 and signed URLs |
| **Frontend** | React 19 + TypeScript + Vite 8, Tailwind CSS, Shadcn/UI, TanStack Table v8, TanStack Query, Zustand, React Router, React Hook Form |
| **Hosting** | Render free tier (Laravel API via Docker) + Vercel or Cloudflare Pages (web) |
| **Jobs / Alerts** | Protected endpoint (`/api/jobs/expiration-alerts`) + Artisan command, triggered daily by GitHub Actions cron |
| **Quality** | PHPUnit/Pest + Laravel Pint (API); ESLint + Prettier + TypeScript strict (web) |
| **Observability** | Laravel JSON logs (Monolog) + Sentry (`sentry-laravel` / `@sentry/react`) |

### Key Architectural Decisions

- **`architecture.md` is the source of truth** for the target product.
- **Server-side validation is authoritative:** Laravel Form Requests and Services return structured `422` errors; the frontend performs basic UX validation using catalog metadata and maps server errors to fields.
- **The official catalog of 12 modules lives in Laravel** (`app/Support/Catalog`) and is exposed through `GET /api/catalog` and `GET /api/settings/modules`. `packages/shared-types` only holds TypeScript contract types for the frontend.
- **`packages/dynamic-schema` is obsolete** and will be removed together with the Node API skeleton in WERP-001. There will be no dynamic/JSONB schema engine.
- **`apps/api` is no longer an npm workspace** in the target setup; it becomes a Composer-managed Laravel application. npm workspaces remain for the frontend (`apps/web` and remaining `packages/*`).
- **RLS defense in depth:** the application runtime database role does not own tables and cannot bypass RLS. Migrations use an owner role, and login uses a restricted `SECURITY DEFINER` function for email lookup. After authentication, `TenantContext` sets `app.current_tenant_id`.
- **Every domain table** follows the pattern: UUID `id`, `tenant_id`, typed columns, `deleted_at` (SoftDeletes), `created_at`, and `updated_at`.
- **API conventions:** lists return `{ data, meta: { page, pageSize, total } }`, single items return `{ data }`, and errors return `{ error: { code, message, details? } }`.

## Monorepo Structure

Current repository layout:

```text
werp/
├── apps/
│   ├── api/                    # Current: Fastify 5 + TypeScript skeleton
│   │                           # Target: Laravel (PHP 8.3+) REST API
│   └── web/                    # React 19 + Vite 8 + TypeScript frontend
├── packages/
│   ├── shared-types/           # TypeScript API contract types (frontend)
│   └── dynamic-schema/         # Obsolete placeholder, to be removed in WERP-001
├── scrum/tickets/              # Development backlog: WERP-001 to WERP-037
├── architecture.md             # Full target architecture (Portuguese)
├── CONTEXT.md                  # Current project context and progress log (Portuguese)
├── README.md                   # This file
├── eslint.config.mjs           # ESLint 9 flat configuration
├── tsconfig.base.json          # Shared TypeScript configuration
└── package.json                # Workspace scripts and global tooling
```

Target structure after the Laravel migration:

```text
apps/
├── api/              # Laravel (PHP 8.3+) — REST API
└── web/              # Vite + React 19 + TypeScript — frontend
packages/
└── shared-types/     # TypeScript types for the API contract
scrum/tickets/        # Backlog WERP-001 to WERP-037
```

## Getting Started

### Prerequisites

- **Node.js 20+** and **npm 10+** (current monorepo and frontend)
- **PHP 8.3+** and **Composer** (target Laravel API, after WERP-001)
- A free **Supabase** or **Neon** account for PostgreSQL, and **Supabase Storage** or **Cloudflare R2** for file storage

### Running the Current Skeleton

```bash
# Install workspace dependencies
npm install

# Start the current Node/Fastify API at http://localhost:3333
npm run dev:api

# Start the Vite/React frontend at http://localhost:5173
npm run dev:web

# Build all workspaces
npm run build

# Lint and format
npm run lint
npm run format
```

The current API exposes `GET /health`, which returns status information and the loaded internal packages.

### Target Backend (after WERP-001)

```bash
cd apps/api
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan serve        # http://localhost:8000 (API routes under /api)
curl http://localhost:8000/api/health
```

Tests and formatting:

```bash
cd apps/api
php artisan test
./vendor/bin/pint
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

| Script | Description |
| --- | --- |
| `npm run dev:api` | Start the current Fastify API in watch mode (`http://localhost:3333`) |
| `npm run dev:web` | Start the Vite frontend dev server (`http://localhost:5173`) |
| `npm run build` | Build the shared packages and both apps |
| `npm run lint` | Run ESLint across the repository |
| `npm run format` | Format files with Prettier |
| `npm run format:check` | Check formatting with Prettier |

Inside `apps/web`:

| Script | Description |
| --- | --- |
| `npm run dev` | Start Vite |
| `npm run build` | Type-check and build for production |
| `npm run lint` | Lint the web app |
| `npm run preview` | Preview the production build |

## Development Roadmap

The backlog is organized into 37 tickets (`WERP-001` through `WERP-037`) under [`scrum/tickets`](./scrum/tickets/README.md), covering:

1. **Foundation:** Laravel bootstrap, Supabase/PostgreSQL setup, core migrations and models, RLS and auditing, Sanctum authentication.
2. **Catalog and configuration:** module/column catalog, module configuration API, frontend infrastructure with Tailwind and Shadcn/UI, login, app shell, settings page.
3. **CRUD engine:** generic data table, standard CRUD form, schemas for base registries, technical documents, and traceability, demo seed, generic module pages, relationships, and dashboard.
4. **File Center:** folder schema, object storage and signed URLs, file API, file explorer page, inline attachments/PDF drawer, linked-record navigation, quotas, and deletion rules.
5. **Operations and delivery:** expiration alerts via cron, Data Book export, deployment/CI/observability, and final demo polish and smoke tests.

See [`CONTEXT.md`](./CONTEXT.md) for the current state and the next recommended step (currently **WERP-001**).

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
