# WERP-006 — Catálogo oficial de módulos e colunas no Laravel e contrato TS

- **Fase:** 1 — Fundação
- **Depende de:** WERP-005
- **Bloqueia:** WERP-007, WERP-012, WERP-013, WERP-014, WERP-024
- **Prioridade:** Alta

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seções 4 e 6.2).
- Implemente apenas o escopo deste ticket.
- Ao finalizar, **atualize `CONTEXT.md`** com o contrato do catálogo, endpoint e como consumir no front.
- Execute `php artisan test`, Pint e `npm run build` (shared-types) e registre o resultado.

## Objetivo

Definir no backend Laravel o catálogo estático oficial dos 12 módulos de soldagem (colunas obrigatórias x opcionais, tipos e referências), expô-lo via API autenticada e criar os tipos TypeScript do contrato em `packages/shared-types` para uso exclusivo do front-end.

## Escopo

- Criar em `apps/api/app/Support/Catalog/`:
  - Enum `ModuleKey` (ou constantes) com os 12 módulos: `companies`, `projects`, `welders`, `rqs`, `inspectors`, `equipments`, `consumables`, `rqps`, `eps`, `ieis`, `joints`, `inspections`.
  - Estrutura de definição de módulo/coluna com `key`, `label`, `description`, `icon` (nome lógico), `columns[]` onde cada coluna tem `key`, `label`, `type` (`text`, `textarea`, `date`, `number`, `select`, `boolean`, `reference`), `required` e `hideable` (obrigatórias nunca ocultáveis), `options?`, `reference_module?`, `default_hidden?`.
  - Definição completa dos 12 módulos com colunas obrigatórias mínimas coerentes com `architecture.md` (ex.: Soldadores: nome/sinete obrigatórios; RQS: código/processo/datas obrigatórios; etc.).
  - Serviço `ModuleCatalog` com helpers: `all()`, `get(ModuleKey|string)`, `exists(string)`, `hideableColumnKeys(string)`, `columnKeys(string)`.
- Criar endpoint `GET /api/catalog` (autenticado via `auth:sanctum`) retornando `{ data: [...módulos] }` em formato consistente.
- Criar testes de feature/unit garantindo 12 módulos, colunas obrigatórias válidas e endpoint autenticado.
- Atualizar `packages/shared-types` para exportar tipos TS do contrato (`ModuleKey`, `ModuleDefinition`, `ModuleColumnDefinition`, `ModuleColumnType`, helpers de tipo) alinhados ao JSON da API. **Não** duplicar regras de validação do Laravel no front.
- Atualizar `CONTEXT.md` com o contrato e exemplos resumidos.

## Fora de escopo

- Persistência/configuração por tenant (WERP-007).
- Schemas/validações de CRUD (tickets 020–023).
- Componentes de UI.

## Critérios de aceite

- [ ] Os 12 módulos estão definidos no Laravel com colunas obrigatórias e opcionais coerentes.
- [ ] `GET /api/catalog` autenticado retorna o catálogo completo.
- [ ] `packages/shared-types` exporta tipos TS alinhados ao contrato e compila.
- [ ] Testes e Pint passam.
- [ ] `CONTEXT.md` atualizado.

## Arquivos/áreas esperadas

- `apps/api/app/Support/Catalog/*`, `apps/api/app/Http/Controllers/Api/CatalogController.php`, `apps/api/routes/api.php`, `apps/api/tests/**`, `packages/shared-types/src/**`, `packages/shared-types/package.json` (se necessário), `CONTEXT.md`.
