# WERP-019 — Camada base de CRUD na API Laravel

- **Fase:** 2 — Dados e CRUD
- **Depende de:** WERP-004, WERP-005, WERP-006
- **Bloqueia:** WERP-020, WERP-021, WERP-022, WERP-023, WERP-029
- **Prioridade:** Alta

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seções 1, 5 e 6).
- Implemente apenas o escopo deste ticket.
- Ao finalizar, **atualize `CONTEXT.md`** com contrato das rotas, query params, formato de resposta e decisões.
- Execute `php artisan test` e Pint e registre o resultado.

## Objetivo

Construir uma camada reutilizável e idiomática no Laravel para os CRUDs dos módulos: paginação/filtros/ordenação seguros, resposta padronizada, autorização por perfil, auditoria e soft delete, para que os tickets de módulos apenas registrem model, Form Requests, Resource, Policy e configuração de filtros.

## Escopo

- Criar base reutilizável em `apps/api/app/Http/Controllers/Api/Concerns/` ou `app/Http/Controllers/Api/BaseCrudController.php` e/ou `app/Services/CrudService`:
  - Index: paginação (`page`, `pageSize` com limites, default e máximo), busca textual configurável (`search`), filtros por query configuráveis (`?status=active`, etc.) e ordenação segura por allowlist de colunas (`sort`, `direction`).
  - Show/store/update/destroy (destroy = soft delete via Eloquent, sem hard delete).
  - Resposta padrão: `{ data, meta: { page, pageSize, total } }` para listas e `{ data }` para item; erros no envelope de WERP-001.
  - Sempre filtrar `tenant_id` e `deleted_at IS NULL` (scopes/SoftDeletes) e executar dentro do `TenantContext`.
  - Validação via Form Requests fornecidos pelo módulo (create/update).
  - Tratamento de `404` (não encontrado/outro tenant), `422` (validação), `409` (conflito/unicidade/FK) e `403` (autorização).
  - Registrar `audit_log` em create/update/delete via `AuditService` com diff resumido before/after.
- Criar mecanismo de autorização por perfil baseado em Laravel Policies/Gates (ex.: `viewer` somente leitura; escrita para `admin`/`engineer`/`inspector` conforme recurso; permitir override no módulo).
- Definir helper/base de Form Request para validar referências `exists` restritas ao tenant (ex.: `Rule::exists('welders', 'id')->where('tenant_id', $tenantId)->whereNull('deleted_at')`) e regra de unicidade por tenant.
- Definir API Resource base/helper e exemplos de uso.
- Criar teste de feature demonstrando o funcionamento da camada base com um recurso de teste ou o primeiro módulo preparado.
- Documentar no `CONTEXT.md` como registrar um novo módulo CRUD no Laravel.

## Fora de escopo

- Implementar os endpoints finais dos 12 módulos (tickets 020–023).
- Filtros avançados específicos ou exportação.
- Front-end.

## Critérios de aceite

- [ ] Camada base de CRUD reutilizável, tipada e testável em Laravel.
- [ ] Listagem com paginação/busca/filtros/ordenação seguras.
- [ ] Tenant, soft delete, validação, erros e auditoria aplicados de forma centralizada.
- [ ] Autorização por perfil via Policies/Gates aplicada.
- [ ] Teste de feature da camada base e Pint passam.
- [ ] `CONTEXT.md` atualizado com o contrato.

## Arquivos/áreas esperadas

- `apps/api/app/Http/Controllers/Api/BaseCrudController.php` (ou trait/concern), `apps/api/app/Http/Requests/*` (helpers), `apps/api/app/Http/Resources/*`, `apps/api/app/Policies/*`, `apps/api/app/Services/AuditService.php` (integração), `apps/api/tests/**`, `CONTEXT.md`.
