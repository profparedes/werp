# WERP-040 — Backend: RQS como cadastro de soldadores e Juntas vinculadas à RQS

- **Fase:** 5 — Pós-MVP: Operacional, RQS e Juntas
- **Depende de:** WERP-039
- **Bloqueia:** WERP-041
- **Prioridade:** Alta

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seções 4 a 7).
- Implemente apenas o domínio de **RQS/Juntas e serviços consumidores**; a criação do módulo Operacional, a remoção do módulo/API/legado de Soldadores e o front-end ficam para WERP-041/042.
- Preserve o isolamento por tenant, RLS, soft delete, auditoria e o envelope de erros/CRUD existentes.
- Ao finalizar, **atualize `CONTEXT.md`** com contratos das APIs de RQS/Juntas, regras de exclusão, impacto em Dashboard/alertas/Data Book/seed e como testar.
- Execute `php artisan test` e `./vendor/bin/pint --test` e registre o resultado.

## Objetivo

Passar a API, o catálogo (metadados de RQS/Juntas) e os serviços do backend a tratar a **RQS** como o registro do soldador (nome, sinete e qualificação) e a **Junta** como vinculada a uma **RQS**, sem ainda substituir o módulo Soldadores por Operacional.

## Escopo

### Catálogo (somente RQS e Juntas)

- Em `ModuleCatalog` (`ModuleKey` permanece com `Welders` nesta etapa):
  - **RQS:** remover a coluna de referência `welder_id`; adicionar `welder_name` ("Nome do soldador", texto, obrigatório) e `sinete` ("Sinete", texto, obrigatório). Atualizar descrição, `sortable_columns` (trocar `welder_id` por `welder_name`/`sinete`) e `filterable_columns` (remover `welder_id`; manter status/processo/norma/posição). Manter as demais colunas e opções.
  - **Juntas / Mapa de Solda:** trocar a referência `welder_id` (`ModuleKey::Welders`) por `rqs_id` ("RQS / Soldador", referência a `ModuleKey::Rqs`, obrigatória); atualizar descrição, `sortable_columns` e `filterable_columns` trocando `welder_id` por `rqs_id`.
- Atualizar testes de catálogo/contrato (`CatalogEndpointTest`, `ModuleCatalogTest`, settings) para refletir as colunas de RQS/Juntas; a definição do módulo `welders` continua existindo temporariamente até WERP-041.

### API de RQS (`/api/rqs`)

- `StoreRqsRequest`/`UpdateRqsRequest`: remover `welder_id`; validar `welder_name` (`required`, string, máx. 150) e `sinete` (`required`, string, máx. 30) — **não** exigir sinete único (mesmo soldador pode ter várias RQS). Manter as validações existentes de código único por tenant, enums de processo/norma/posição, datas (`expiration_date >= issue_date`, inclusive no update parcial) e demais campos.
- `RqsController`: busca por `code`, `welder_name` e `sinete`; filtros sem `welder_id` (`status`, `process`, `standard`, `position` mais intervalos de validade já existentes); ordenação allowlist com `welder_name`/`sinete` no lugar de `welder_id`; default `code asc`.
- `RqsResource`: expor `welder_name` e `sinete`, remover `welder_id`; manter demais campos.
- Exclusão de RQS: bloquear com `409 CONFLICT` quando existirem Juntas não deletadas com `rqs_id` apontando para a RQS, retornando `dependents.joints` (contagem) e mensagem clara; permitir após soft delete das Juntas. Não impedir exclusão por vínculos de arquivos (comportamento atual da Central de Arquivos).
- Ajustar `RqsCrudTest` e adicionar cobertura para criação sem `welder_id`, múltiplas RQS com mesmo sinete, validações de identidade, busca/filtros/ordenação, atualização e bloqueio `409` por Juntas.

### API de Juntas (`/api/joints`)

- `StoreJointRequest`/`UpdateJointRequest`: substituir `welder_id` por `rqs_id` (`required`/`sometimes required`, `uuid`, existente no tenant e não deletada via `tenantExistsRule('rqs', 'id')`). Manter validações de projeto/código único por projeto/EPS/consumível/equipamento/datas/status.
- `JointController`: filtros e ordenação allowlist com `rqs_id` no lugar de `welder_id`.
- `JointResource`: expor `rqs_id`, remover `welder_id`; manter demais campos.
- Atualizar `JointCrudTest` (criação/edição com RQS, RQS de outro tenant/soft-deleted rejeitada, filtros/ordenação, show/delete, viewer, auditoria).

### Models e serviços consumidores

- `Rqs`/`Joint`: usar as novas relações (`Rqs::joints()`, `Joint::rqs()`); manter temporariamente as relações/colunas legadas apenas enquanto necessário para a transição.
- `ExpirationAlertService`: gerar alertas de RQS usando `welder_name`/`sinete` da própria RQS, sem eager load de `Welder`; manter contrato de `welder_name` (e incluir `welder_sinete` se útil), buckets/janela/ordenação e testes (`ExpirationAlertsTest`).
- `DashboardService`: manter os contadores atuais (inclusive `welders` até WERP-041), mas montar os itens de vencimento de RQS com `welder_name` da própria RQS; ajustar `DashboardSummaryTest`.
- `DataBookService`: remover a dependência de `Welder`; coletar RQS a partir de `joints.rqs_id`, carregar `joint.rqs` e usar `rqs.welder_name`, `rqs.sinete` e `rqs.code` no resumo/manifesto/PDF/checklist. Adaptar o checklist de RQS (por exemplo, `rqs_expired`/`rqs_expiring_soon`/`rqs_suspended` e ausência de RQS na junta, sem manter o conceito de "soldador sem RQS" desvinculado) e atualizar `DataBookExportTest` e o teste de coerência do seed demo.

### Seeders demo e factories

- Ajustar `DemoTechnicalDocumentsSeeder` para gravar `welder_name`/`sinete` diretamente nas RQS (usando os dados fictícios existentes dos soldadores demo durante a transição) e `DemoTraceabilitySeeder` para vincular cada Junta à RQS correta via `rqs_id` (mantendo temporariamente `welder_id` se necessário para a suíte legada).
- Atualizar `DemoSeederTest` para validar a coerência usando `joint.rqs`/RQS (RQS ativa do mesmo soldador/sinete, processo compatível com a EPS e validade cobrindo a data de solda), enquanto o módulo `welders` ainda existir.
- Ajustar factories/models se algum teste legado depender de `welder_id`; não remover ainda `Welder`, `WelderStatus` ou a tabela `welders`.

## Fora de escopo

- Criar `ModuleKey::Operational`, módulo/CRUD API de Operacional, renomear catalog/settings/files folder ou remover `/api/welders`.
- Remover a tabela `welders`, `rqs.welder_id`, `joints.welder_id` ou o model `Welder`.
- Migrar `file_links`/`folders`/`tenant_module_settings` de `welders` para `operational` (já tratado onde couber em WERP-039/041).
- Alterar front-end, `packages/shared-types` ou catálogo TS (WERP-042).
- Criar modal de detalhes ou Timeline.

## Critérios de aceite

- [ ] Catálogo de RQS expõe `welder_name`/`sinete` e não referencia mais `welder_id`; catálogo de Juntas referencia `rqs` por `rqs_id`.
- [ ] `/api/rqs` cria/edita RQS sem `welder_id`, aceita múltiplas RQS com o mesmo sinete, busca por nome/sinete/código, bloqueia exclusão com Juntas ativas (`409`) e mantém validações/auditoria/permissões.
- [ ] `/api/joints` exige `rqs_id` do tenant não deletado, filtra/ordena por `rqs_id` e não expõe `welder_id`.
- [ ] Dashboard, alertas de vencimento, Data Book, seed demo e testes continuam coerentes usando a identidade da RQS, sem regressões de tenant/RLS/soft delete.
- [ ] `php artisan test` e `./vendor/bin/pint --test` passam; `CONTEXT.md` atualizado.

## Arquivos/áreas esperadas

- `apps/api/app/Support/Catalog/ModuleCatalog.php`, `apps/api/app/Http/Controllers/Api/{RqsController,JointController}.php`, `apps/api/app/Http/Requests/Rqs/*`, `apps/api/app/Http/Requests/Joint/*`, `apps/api/app/Http/Resources/{RqsResource,JointResource}.php`, `apps/api/app/Models/{Rqs,Joint}.php`.
- `apps/api/app/Services/{ExpirationAlertService,DashboardService,DataBookService}.php`, `apps/api/database/seeders/{DemoTechnicalDocumentsSeeder,DemoTraceabilitySeeder}.php`, `apps/api/database/factories/{RqsFactory,JointFactory}.php`.
- `apps/api/tests/**` (Crud de RQS/Juntas, Dashboard, Jobs, DataBook, DemoSeeder, Catalog/Settings) e `CONTEXT.md`.
