# WERP-004 — RLS, contexto de tenant, soft delete e auditoria no Laravel

- **Fase:** 1 — Fundação
- **Depende de:** WERP-003
- **Bloqueia:** WERP-005, WERP-007, WERP-015, WERP-016, WERP-017, WERP-019, WERP-027
- **Prioridade:** Alta

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (princípios 3 e 4, seções 5.4 e 6.1).
- Implemente apenas o escopo deste ticket.
- Ao finalizar, **atualize `CONTEXT.md`** com policies, serviços, traits, runbook de roles e limitações.
- Execute `php artisan test` e Pint e registre o resultado.

## Objetivo

Implementar a defesa em profundidade multi-tenant no Laravel/PostgreSQL: policies RLS, `TenantContext`, global scope/trait de tenant, SoftDeletes e serviço de auditoria.

## Escopo

- Criar migration SQL de RLS para as tabelas de núcleo:
  - Habilitar RLS e criar policies de isolamento usando `NULLIF(current_setting('app.current_tenant_id', true), '')::uuid`.
  - Documentar/automatizar (script SQL ou runbook) criação da role de runtime `werp_app` (`NOSUPERUSER NOBYPASSRLS`, grants necessários) e garantia de que a migration use role proprietária; avaliar `FORCE ROW LEVEL SECURITY` se o app compartilhar owner.
  - Criar função `SECURITY DEFINER` restrita para lookup de autenticação por e-mail (ex.: `werp_auth_lookup_user(email)` retornando apenas `id`, `tenant_id`, `name`, `email`, `password`, `role`, `is_active`), com `search_path` seguro, para permitir login antes de existir `TenantContext`.
- Criar serviço `App\Services\TenantContext` (singleton/scoped) com `set(string $tenantId)`, `id()`, `clear()` e helper `run(string $tenantId, callable $callback)` que executa em transação e aplica `select set_config('app.current_tenant_id', ?, true)`.
- Criar trait/global scope `BelongsToTenant` para models de domínio (filtrar por `tenant_id` e preencher automaticamente em criação quando houver contexto). Garantir escape explícito documentado para jobs/seed.
- Usar `SoftDeletes` nas tabelas de domínio (já previsto nos models de domínio futuros) e fornecer trait/base model padrão.
- Criar serviço `App\Services\AuditService` com `record(entityType, entityId, action, diff)` gravando em `audit_log` com tenant/user atuais; criar observer/trait opcional para models ou uso explícito nos controllers/services.
- Adicionar testes de unidade/feature para `TenantContext`, scope de tenant e gravação de auditoria (com banco de teste; se RLS exigir Postgres real, documentar e usar testes condicionais ou Postgres de CI).

## Fora de escopo

- Sanctum/login (WERP-005).
- Endpoints CRUD (WERP-019+).
- Aplicar RLS nas tabelas de domínio (cada ticket de schema/tabela deve seguir o padrão documentado; ou criar helper de migration para reutilizar).

## Critérios de aceite

- [ ] Policies RLS existem para tabelas de núcleo e bloqueiam acesso entre tenants com role de runtime.
- [ ] `TenantContext` aplica `set_config` local e é usado em transações.
- [ ] Trait/scope `BelongsToTenant` filtra e preenche `tenant_id` corretamente.
- [ ] `AuditService` grava `audit_log` com tenant/user/action/diff.
- [ ] Função de lookup de autenticação criada e documentada.
- [ ] Runbook de roles/credenciais documentado no `CONTEXT.md`.
- [ ] Testes e Pint passam.
- [ ] `CONTEXT.md` atualizado.

## Arquivos/áreas esperadas

- `apps/api/database/migrations/*` (RLS + função auth), `apps/api/app/Services/TenantContext.php`, `apps/api/app/Services/AuditService.php`, `apps/api/app/Models/Concerns/*` (ou similar), `apps/api/tests/**`, `CONTEXT.md`.
