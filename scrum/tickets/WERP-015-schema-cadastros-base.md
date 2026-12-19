# WERP-015 — Migrations e models dos cadastros base

- **Fase:** 2 — Dados e CRUD
- **Depende de:** WERP-003, WERP-004
- **Bloqueia:** WERP-016, WERP-017, WERP-018, WERP-020, WERP-021
- **Prioridade:** Alta

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seções 4, 5.2 e 6.2).
- Implemente apenas o escopo deste ticket.
- Ao finalizar, **atualize `CONTEXT.md`** com tabelas, colunas, constraints, models e decisões.
- Execute `php artisan test` e Pint e registre o resultado.

## Objetivo

Criar as migrations, policies RLS e models Eloquent dos módulos de cadastro base: `companies`, `projects`, `welders`, `inspectors`, `equipments` e `consumables`.

## Escopo

- Criar migrations Laravel seguindo o padrão `id` UUID, `tenant_id` FK, colunas tipadas, `deleted_at`, `created_at`, `updated_at` e o padrão de RLS de WERP-004:
  - `companies`: tipo (cliente/fornecedor/parceiro), nome/razão social, CNPJ/documento, contato/email/telefone, endereço/observações opcionais.
  - `projects`: código, nome, cliente/empresa (FK opcional para `companies`), status, data início/previsão, descrição/observações.
  - `welders`: nome, sinete (único por tenant), matrícula, status, observações.
  - `inspectors`: nome, modalidade/nível de certificação, registro/certificado, data de validade, status, observações.
  - `equipments`: nome/identificação, tipo, nº de série, fabricante/modelo, data da última calibração, data de validade da calibração, status, observações.
  - `consumables`: nome/descrição, tipo (eletrodo/arame/gás), classificação AWS, lote, certificado, data de validade (se aplicável), status/observações.
- Definir checks/enums Postgres quando fizer sentido; garantir índices em `tenant_id` e uniques por tenant (ex.: `welders(tenant_id, sinete)`, `projects(tenant_id, code)` quando aplicável).
- Criar Enums PHP backed para tipos/status de domínio relevantes.
- Criar models Eloquent (`Company`, `Project`, `Welder`, `Inspector`, `Equipment`, `Consumable`) com `HasUuids`, `BelongsToTenant`, `SoftDeletes`, `$casts` corretos (datas, booleanos, enums) e relacionamentos (`Company->projects`, `Project->company`, etc.).
- Aplicar RLS nas novas tabelas na migration (seguindo padrão/helper de WERP-004).
- Criar testes básicos de models/relacionamentos (se banco de teste permitir).

## Fora de escopo

- Seed final (WERP-018).
- Form Requests, Controllers, Resources e rotas (WERP-020/021).
- Tabelas de documentos técnicos e rastreabilidade (WERP-016/017).

## Critérios de aceite

- [ ] As 6 tabelas existem via migrations com FKs, defaults, timestamps, soft delete e RLS.
- [ ] Campos obrigatórios do catálogo estão representados e tipados.
- [ ] Uniques e índices essenciais definidos.
- [ ] Models com UUID, tenant scope, SoftDeletes, casts e relacionamentos funcionando.
- [ ] Testes básicos e Pint passam.
- [ ] `CONTEXT.md` atualizado.

## Arquivos/áreas esperadas

- `apps/api/database/migrations/*`, `apps/api/app/Models/Company.php`, `Project.php`, `Welder.php`, `Inspector.php`, `Equipment.php`, `Consumable.php`, `apps/api/app/Enums/*`, `apps/api/tests/**`, `CONTEXT.md`.
