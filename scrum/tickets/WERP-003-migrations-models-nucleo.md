# WERP-003 — Migrations e models do núcleo multi-tenant

- **Fase:** 1 — Fundação
- **Depende de:** WERP-002
- **Bloqueia:** WERP-004, WERP-005, WERP-007, WERP-015, WERP-027
- **Prioridade:** Alta

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seção 5.1).
- Implemente apenas o escopo deste ticket.
- Ao finalizar, **atualize `CONTEXT.md`** com tabelas, colunas, enums, models e comandos de migration.
- Execute `php artisan test` e Pint e registre o resultado.

## Objetivo

Criar as migrations e models Eloquent do núcleo multi-tenant: `tenants`, `users`, `tenant_module_settings` e `audit_log`.

## Escopo

- Criar migrations Laravel seguindo `architecture.md` (seção 5.1) e o PostgreSQL:
  - `tenants`: `id` UUID PK, `name`, `cnpj`, `plan` default `mvp`, `storage_limit_bytes` default 1 GiB, `storage_used_bytes` default 0, `created_at`, `updated_at`.
  - `users`: `id` UUID PK, `tenant_id` FK cascade, `name`, `email` único, `password` (hash), `role` check (`admin`, `engineer`, `inspector`, `viewer`), `is_active` boolean default true, `remember_token`, timestamps.
  - `tenant_module_settings`: PK composta (`tenant_id`, `module_key`), `is_enabled` default true, `hidden_columns` `text[]` default `{}`, `updated_at`.
  - `audit_log`: `id` BIGSERIAL PK, `tenant_id`, `user_id` nullable, `entity_type`, `entity_id` UUID nullable (para jobs), `action` (`create`, `update`, `delete`, `job`), `diff` JSONB, `created_at`; índices úteis (ex.: `(tenant_id, entity_type, entity_id)`).
- Criar Enums PHP backed (ex.: `App\Enums\UserRole`, `AuditAction`) e models Eloquent (`Tenant`, `User`, `TenantModuleSetting`, `AuditLog`) com:
  - UUID (`HasUuids`, `incrementing = false`, `keyType = string`) onde aplicável.
  - `$casts` corretos (`hidden_columns` => array, `diff` => array, booleanos, enums, datas).
  - `$fillable`/`$guarded` seguros e relacionamentos (`Tenant->users`, etc.).
- Incluir índices úteis em `users.tenant_id` e `audit_log(tenant_id, entity_type, entity_id)`.
- Criar testes de feature/unit básicos verificando criação/relacionamentos/casts do núcleo (usando banco de teste configurado).

## Fora de escopo

- RLS, policies, TenantContext, SoftDeletes e serviço de auditoria (WERP-004).
- Tabela `personal_access_tokens` e Sanctum (WERP-005).
- Endpoints de CRUD e seed.

## Critérios de aceite

- [x] As 4 tabelas existem via migrations Laravel com FKs, defaults, constraints e índices.
- [x] Models e enums criados com casts e relacionamentos funcionando.
- [x] Migration roda do zero em banco limpo (ex.: `refresh` em banco de teste).
- [x] Testes básicos e Pint passam.
- [x] `CONTEXT.md` atualizado com schema e models criados.

## Arquivos/áreas esperadas

- `apps/api/database/migrations/*`, `apps/api/app/Models/*`, `apps/api/app/Enums/*`, `apps/api/tests/**`, `CONTEXT.md`.
