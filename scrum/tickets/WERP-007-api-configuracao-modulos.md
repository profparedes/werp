# WERP-007 — API de configuração de módulos e colunas por tenant

- **Fase:** 1 — Fundação
- **Depende de:** WERP-003, WERP-004, WERP-005, WERP-006
- **Bloqueia:** WERP-011, WERP-012, WERP-024, WERP-026
- **Prioridade:** Alta

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seção 6.2).
- Implemente apenas o escopo deste ticket.
- Ao finalizar, **atualize `CONTEXT.md`** com endpoints, payloads, regras de validação e pendências.
- Execute `php artisan test` e Pint e registre o resultado.

## Objetivo

Expor endpoints autenticados Laravel para o tenant consultar e atualizar quais módulos estão ativos e quais colunas opcionais estão ocultas, usando o catálogo oficial e `tenant_module_settings`.

## Escopo

- Criar controller `SettingsModuleController` (ou similar) em `app/Http/Controllers/Api/` e rotas em `routes/api.php`:
  - `GET /api/settings/modules`: retorna todos os módulos do catálogo mesclados com a configuração efetiva do tenant (default: `is_enabled = true`, `hidden_columns = []`), sem exigir linhas prévias.
  - `PUT /api/settings/modules/{moduleKey}`: atualiza `is_enabled` e `hidden_columns` de um módulo do tenant.
  - `PUT /api/settings/modules` (lote) **ou** `PATCH /api/settings/modules/{moduleKey}`: escolher e documentar uma forma de salvar múltiplas alterações da tela de configurações; implementar apenas a escolhida além das acima.
- Criar Form Requests com validação:
  - `moduleKey` deve existir no `ModuleCatalog`.
  - `hidden_columns` deve ser array de chaves existentes no módulo, opcionais/hideable e nunca obrigatórias.
- Usar `TenantContext`, `auth:sanctum`, `ResolveTenant`, `updateOrCreate` em `tenant_module_settings` e `AuditService` (entity_type `tenant_module_settings`).
- Restringir escrita a perfil `admin` via Policy/Gate (retornar `403` para outros perfis); leitura permitida a usuários autenticados.
- Criar API Resource para resposta consistente (módulo + colunas do catálogo + estado do tenant).
- Criar testes de feature: GET retorna 12 módulos; PUT persiste e audita; coluna obrigatória/inexistente retorna 422; não-admin recebe 403; isolamento entre tenants.

## Fora de escopo

- Tela de configurações no front (WERP-012).
- Ocultação de campos em tabelas/formulários (WERP-013/014/024).

## Critérios de aceite

- [x] `GET /api/settings/modules` retorna os 12 módulos com estado efetivo do tenant.
- [x] Atualização persiste em `tenant_module_settings` e gera auditoria.
- [x] Tentativa de ocultar coluna obrigatória ou inexistente retorna `422`.
- [x] Usuário não-admin recebe `403` ao tentar alterar configurações.
- [x] Testes de feature e Pint passam.
- [x] `CONTEXT.md` atualizado.

## Arquivos/áreas esperadas

- `apps/api/app/Http/Controllers/Api/SettingsModuleController.php` (ou similar), `apps/api/app/Http/Requests/Settings/*`, `apps/api/app/Http/Resources/*`, `apps/api/app/Policies/*` (se necessário), `apps/api/routes/api.php`, `apps/api/tests/Feature/Settings/*`, `CONTEXT.md`.
