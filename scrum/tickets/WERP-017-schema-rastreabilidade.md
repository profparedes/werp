# WERP-017 — Migrations e models de rastreabilidade (juntas e inspeções)

- **Fase:** 2 — Dados e CRUD
- **Depende de:** WERP-015, WERP-016
- **Bloqueia:** WERP-018, WERP-023, WERP-035
- **Prioridade:** Alta

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seções 4, 5.2 e 6.2).
- Implemente apenas o escopo deste ticket.
- Ao finalizar, **atualize `CONTEXT.md`** com tabelas, relacionamentos e regras de integridade.
- Execute `php artisan test` e Pint e registre o resultado.

## Objetivo

Criar migrations, policies RLS e models Eloquent de rastreabilidade `joints` (Juntas / Mapa de Solda) e `inspections` (Inspeções / END), conectando projeto, soldador, EPS, consumível, equipamento e inspetor.

## Escopo

- Criar migration/model `joints`:
  - `tenant_id`, `project_id` FK (`projects`), `code` (identificação da junta, único por tenant/projeto), descrição/tipo de junta, posição.
  - Vínculos: `welder_id` FK (`welders`), `eps_id` FK (`eps`), `consumable_id` FK (`consumables`, opcional conforme regra), `equipment_id` FK (`equipments`, opcional).
  - Datas relevantes (soldagem, inspeção), status, observações, timestamps, `deleted_at`.
- Criar migration/model `inspections`:
  - `tenant_id`, `joint_id` FK (`joints`), `inspector_id` FK (`inspectors`), tipo de ensaio/END (`EVS`, `LP`, `PM`, `US`, `RX` etc.), `code`/número do laudo (único por tenant), data, resultado (`aprovado`, `reprovado`, `pendente` etc.), observações.
  - Timestamps, soft delete.
- Definir checks/enums PHP + Postgres, índices em `tenant_id` e FKs, uniques necessários (ex.: `joints(tenant_id, project_id, code)`).
- Criar Enums PHP backed (`InspectionType`, `InspectionResult`, status de junta etc. se aplicável).
- Criar models `Joint` e `Inspection` com `HasUuids`, `BelongsToTenant`, `SoftDeletes`, casts e relacionamentos (`Project->joints`, `Joint->inspections`, `Joint->welder`, `Joint->eps`, `Inspection->inspector`, etc.).
- Aplicar RLS nas novas tabelas na migration conforme padrão de WERP-004.

## Fora de escopo

- Seed final (WERP-018).
- Form Requests, Controllers, Resources e rotas (WERP-023).
- Regras de UI e fluxo de inspeção (WERP-025).

## Critérios de aceite

- [x] Tabelas `joints` e `inspections` criadas com FKs, checks e RLS.
- [x] Constraints de integridade e unicidade adequadas.
- [x] Soft delete e timestamps presentes.
- [x] Models com UUID, tenant scope, casts e relacionamentos funcionando.
- [x] Testes básicos e Pint passam.
- [x] `CONTEXT.md` atualizado.

## Arquivos/áreas esperadas

- `apps/api/database/migrations/*`, `apps/api/app/Models/Joint.php`, `Inspection.php`, `apps/api/app/Enums/*`, `apps/api/tests/**`, `CONTEXT.md`.
