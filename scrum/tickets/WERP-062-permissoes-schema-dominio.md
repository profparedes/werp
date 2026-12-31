# WERP-062 — Permissões: schema, model e serviço de permissões efetivas (backend)

- **Fase:** 12 — Pós-MVP: Permissões e controle de acesso
- **Depende de:** WERP-061 (EPIC), WERP-004
- **Bloqueia:** WERP-063
- **Prioridade:** Alta

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo, do EPIC WERP-061 e de `architecture.md` (seções 4 a 7).
- Implemente apenas o backend de schema/domínio; **não** crie endpoints/rotas, não altere Policies/controllers e não mexa no front-end (esses escopos ficam em WERP-063/064/065+).
- Siga os padrões existentes de migrations/RLS/grants (`2026_12_22_000020_create_folders_table.php`, `setup_runtime_role.sql`), `BelongsToTenant`, `HasUuids`, casts, auditoria e compatibilidade SQLite (testes) + PostgreSQL (produção/Supabase).
- Ao finalizar, **atualize `CONTEXT.md`** com tabela, colunas, índices, RLS/grants, regras de resolução/normalização/backfill e como testar.
- Execute `php artisan test`, `./vendor/bin/pint --test` e registre o resultado.

## Objetivo

Criar a persistência e o domínio de permissões por usuário/recurso/ação, com resolução de permissões efetivas (admin = tudo; não-admin = matriz explícita), normalização (`view` obrigatório para escrita) e backfill que preserva exatamente o comportamento atual dos usuários existentes.

## Escopo

### Migration e model

- Criar migration idempotente/compatível (PostgreSQL e SQLite) para a tabela **`user_permissions`** (nome pode variar desde que documentado; sugestão):
  - `id` UUID (PK; `gen_random_uuid()` em pgsql, como nas demais tabelas);
  - `tenant_id` UUID (FK `tenants.id` cascade, index);
  - `user_id` UUID (FK `users.id` cascade, index);
  - `resource_key` string(50) — valores permitidos: os 12 `ModuleKey` (`companies`, `projects`, `operational`, `rqs`, `inspectors`, `equipments`, `consumables`, `rqps`, `eps`, `ieis`, `joints`, `inspections`) + `files`;
  - `can_view`, `can_create`, `can_update`, `can_delete` boolean com default `false`;
  - `created_at`/`updated_at` timestampTz;
  - índice único `(tenant_id, user_id, resource_key)`;
  - RLS por `tenant_id` (mesmo padrão das tabelas com `BelongsToTenant`) e grants para `werp_app` quando o role existir (incluir/ajustar `setup_runtime_role.sql` se necessário).
- Criar model `UserPermission` (UUID, `BelongsToTenant`, fillable/casts, relações com `User`/tenant) e relação `permissions()` em `User`; adicionar factory aplicável.
- Definir enum/constante de recursos (`PermissionResource` ou `PermissionCatalog`) com os 12 módulos + `files` e o mapeamento para labels via catálogo (sem hardcode duplicado), e constantes/helpers das ações (`view`, `create`, `update`, `delete`).

### Domínio: resolução, normalização e backfill

- Criar `App\Services\PermissionService` (ou equivalente) com API clara para:
  - `effectiveFor(User $user): array<resource, array{view: bool, create: bool, update: bool, delete: bool}>` (matriz completa e ordenada de todos os recursos);
  - `can(User $user, string $resource, string $action): bool` (atalho para policies/endpoints);
  - `sync(User $user, array $matrix): ...` para persistir a matriz completa de um não-admin em transação (será usado pela API em WERP-063), normalizando regras e registrando auditoria quando aplicável;
  - `defaultsForRole(UserRole $role): array` com o mapeamento legado (ver abaixo).
- Regras de resolução:
  - `admin` → todas as ações `true` em todos os recursos, independentemente de linhas persistidas (e não deve ser restringido);
  - não-admin com linhas em `user_permissions` → usar exatamente a matriz persistida (recurso ausente = tudo `false`);
  - não-admin sem **nenhuma** linha (ex.: factories/seeders/testes que criam usuário direto) → fallback para os defaults legados do `role`: `viewer` = `view: true, create/update/delete: false`; `engineer`/`inspector` = todas `true`;
  - isolamento: consultas sempre pelo `tenant_id` do usuário/contexto; nunca permitir linha de usuário de outro tenant.
- Regra de normalização: se `can_view = false`, forçar `can_create = false`, `can_update = false`, `can_delete = false`; `can_view` pode ser `true` com qualquer combinação de escrita; ações de escrita implicam `can_view = true` (decidir e documentar se `sync` normaliza/valida; recomendação: normalizar automaticamente no serviço e rejeitar `422` na API se entrada explícita contraditória — alinhar com WERP-063).
- Backfill na migration: para todo usuário existente **não-admin**, inserir as linhas dos recursos com os defaults legados do seu `role` (idempotente/`insertOrIgnore`/`upsert` seguro), garantindo que o comportamento em produção não mude ao aplicar a migration; admin não precisa de linhas (mas se existirem são ignoradas). Funcionar também com banco vazio (fresh install/testes).
- `sync` deve registrar auditoria (`AuditService`, ex.: `entity_type = user_permissions`, `entity_id = <target user id>`, `action = create`/`update`, `diff` com antes/depois por recurso, sem dados sensíveis); se a API preferir auditar no controller, deixar método/serviço pronto e documentar (evitar auditoria duplicada).

### Testes

- Criar testes de feature/unitários em `apps/api/tests/Feature/Permissions/` (ou pasta equivalente) cobrindo:
  - criação da tabela/unique/index/RLS quando aplicável e convivência com SQLite;
  - resolução: admin sempre tudo; viewer/engineer/inspector sem linhas caem nos defaults legados; usuário com linhas usa exatamente o persistido (inclusive negar tudo);
  - normalização (sem `view` zera escritas) e `sync` transacional/idempotente com auditoria;
  - backfill preservando comportamento dos usuários existentes (incluindo `viewer`, `engineer`, `inspector`, `admin`);
  - isolamento por tenant e cascata ao remover usuário/tenant;
  - relationship/model/factory.

## Fora de escopo

- Endpoints HTTP, Form Requests, Resources, Policies/controllers (WERP-063/064).
- Alterar `UserRole`/fluxo de login ou criar gestão de usuários.
- Front-end/menu/página de permissões (WERP-065–067).
- Permissões por registro/coluna ou novos idiomas.

## Critérios de aceite

- [ ] Migration cria `user_permissions` com UUID, FKs, unique por tenant/usuário/recurso, RLS e grants compatíveis com PostgreSQL/Supabase e SQLite nos testes.
- [ ] Model/relacionamentos e catálogo de recursos (12 módulos + `files`) implementados.
- [ ] `PermissionService` resolve permissões efetivas (admin = tudo; matriz explícita; fallback legado para usuário sem linhas), normaliza `view` × escrita e oferece `sync` com auditoria.
- [ ] Backfill preserva o comportamento atual dos usuários existentes e é seguro/idempotente.
- [ ] Testes de backend e Pint passam; `CONTEXT.md` atualizado com schema, regras e como testar.

## Arquivos/áreas esperadas

- `apps/api/database/migrations/*_create_user_permissions_table.php` (com backfill).
- `apps/api/app/Models/UserPermission.php`, `apps/api/app/Models/User.php`.
- `apps/api/app/Support/Permissions/*` ou `apps/api/app/Enums/*` (catálogo de recursos/ações) e `apps/api/app/Services/PermissionService.php`.
- `apps/api/database/factories/UserPermissionFactory.php` (se aplicável).
- `apps/api/setup_runtime_role.sql` (se necessário).
- `apps/api/tests/Feature/Permissions/**`.
- `CONTEXT.md`.
