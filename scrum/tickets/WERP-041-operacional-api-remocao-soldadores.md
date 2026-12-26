# WERP-041 — Backend: módulo Operacional, substituição de Soldadores e limpeza do legado

- **Fase:** 5 — Pós-MVP: Operacional, RQS e Juntas
- **Depende de:** WERP-040
- **Bloqueia:** WERP-042
- **Prioridade:** Alta

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seções 4 a 7).
- Implemente apenas o backend: módulo/API **Operacional**, remoção do módulo/API/legado **Soldadores** e adaptação final de serviços/seeders/testes. O front-end e `packages/shared-types` ficam para WERP-042.
- Preserve dados existentes sempre que houver equivalente; siga as decisões de migração descritas abaixo e registre-as no `CONTEXT.md`.
- Ao finalizar, **atualize `CONTEXT.md`** com o catálogo/endpoints de Operacional, mapa de migração de settings/pastas/vínculos, remoção do legado, decisões e como testar.
- Execute `php artisan test` e `./vendor/bin/pint --test` e registre o resultado.

## Objetivo

Substituir oficialmente o módulo **Soldadores** pelo módulo **Operacional** (pessoas em funções como esmerilhador, montador, caldeireiro etc.), mantendo a **RQS** como cadastro do soldador, e remover todo o legado de `welders` do backend.

## Escopo

### Catálogo oficial (backend)

- Em `ModuleKey`, substituir `Welders = 'welders'` por `Operational = 'operational'` na mesma posição da ordem oficial (12 módulos, sem adicionar/remover posições).
- Em `ModuleCatalog`, substituir a definição de Soldadores por **Operacional**:
  - `key: operational`, `label: Operacional`, `singular_label: Operacional`, descrição de cadastro de pessoas de apoio operacional (ex.: esmerilhadores, montadores, caldeireiros), `icon: hard-hat`, `api_endpoint: operational`, `files_folder: Operacional`.
  - Colunas: `name` ("Nome", texto, obrigatório), `function` ("Função", texto, obrigatório), `registration_code` ("Matrícula", texto, opcional), `status` ("Status", select `active`/`inactive`/`suspended` com labels Ativo/Inativo/Suspenso, opcional com default do banco) e `notes` ("Observações", textarea, opcional oculto por padrão).
  - `sortable_columns`: `name`, `function`, `registration_code`, `status`, `created_at`, `updated_at`; `filterable_columns`: `status`.
- Manter a definição de RQS/Juntas feita em WERP-040 e validar os 12 módulos no catálogo/testes.

### API CRUD de Operacional (`/api/operational`)

- `OperationalController` estendendo `BaseCrudController`: busca por `name`, `function` e `registration_code`; filtro `status`; ordenação allowlist com default `name asc`; auditoria em `operational`; isolamento tenant/soft delete padrão.
- `OperationalResource` expondo `name`, `function`, `registration_code`, `status`, `notes` (e envelope padrão `id`/`tenant_id`/timestamps).
- `StoreOperationalRequest`/`UpdateOperationalRequest`: `name` obrigatório string máx. 150; `function` obrigatório string máx. 100; `registration_code` nullable string máx. 50; `status` enum `OperationalStatus` (default banco no store); `notes` nullable; update com `sometimes` e `nullable` onde couber.
- `OperationalPolicy` no padrão do projeto (leitura autenticada; escrita `admin`/`engineer`/`inspector`; `viewer` somente leitura).
- Rota `apiResource('operational', ...)` autenticada em `routes/api.php`; remover rota `apiResource('welders', ...)`.
- Criar `OperationalCrudTest` cobrindo autenticação, envelope/paginação, busca/filtros/ordenação, show/404, criação/auditoria, validações/status, update com diff, destroy soft delete, viewer vs. escrita e isolamento entre tenants.

### Remoção do legado de Soldadores

- Remover `WelderController`, Form Requests `Welder/*`, `WelderResource`, `WelderPolicy`, model `Welder`, enum `WelderStatus`, fabrica `WelderFactory` e `WelderCrudTest`; remover `Tenant::welders()` e imports/relações legadas de `Rqs`/`Joint` que ainda restem do período de transição.
- Criar migration de limpeza (compatível com PostgreSQL/SQLite):
  - Remover as FKs/índices e as colunas `rqs.welder_id` e `joints.welder_id`, e então dropar a tabela `welders`.
  - Migrar `tenant_module_settings`: converter linhas `module_key = 'welders'` para `'operational'`, preservando `is_enabled` e filtrando `hidden_columns` para a interseção com as colunas ocultáveis válidas de `operational` (`registration_code`, `status`, `notes`; descartar chaves legadas como `sinete`). Se já existir linha `operational` no tenant, manter a existente e remover a linha `welders` (sem violar a PK composta).
  - Em `folders`, limpar `module_key` das pastas legadas `welders` (`module_key = NULL`), preservando pasta, nome (`Soldadores`), arquivos e vínculos; a pasta `Operacional` será criada de forma idempotente por `POST /api/folders/ensure-module`.
  - Remover eventuais `file_links` remanescentes com `entity_type = 'welders'` que não puderam ser remapeados em WERP-039 (welder sem RQS), pois o tipo deixará de existir; os vínculos já remapeados para `rqs` permanecem intactos. Documentar essa decisão no `CONTEXT.md`.
- Atualizar `FileLinkEntityResolver`: trocar `'welders' => Welder` por `'operational' => Operational`; manter `rqs`; label de `operational` pelo `name`; validar que `supportedTypes()` contém exatamente as 12 chaves do catálogo sem `welders`.
- Atualizar `Database\Seeders\SeedDemo::resetDemoTenant()` substituindo `welders` por `operational` na ordem de limpeza compatível com FKs.

### Serviços, seeders, RLS e testes

- `DashboardService`: substituir `welders` por `operational` no mapa de modelos/contadores; manter RQS/expirações usando identidade da RQS. Atualizar `DashboardSummaryTest`.
- `DemoBaseRegistersSeeder`: substituir o seed de 5 soldadores por 5 registros fictícios de **Operacional** com funções variadas (ex.: Esmerilhador, Montador, Caldeireiro, Ajudante de Produção, Operador de Máquina), matrículas/status/observações coerentes; manter contagem 5. Atualizar `DemoSeederTest` (contagem `operational`, ausência de vazamento entre tenants, coerência de RQS/Juntas via `rqs_id`/`rqs.welder_name`/`rqs.sinete`, idempotência, reset).
- `DemoTechnicalDocumentsSeeder`: manter as 5 RQS com `welder_name`/`sinete` fictícios (sem depender de `Welder`); `DemoTraceabilitySeeder`: selecionar RQS por sinete/código e gravar `rqs_id` nas 13 juntas; remover referências a `Welder`.
- Atualizar `FileLinkEntityResolver`/`FileLinkApiTest`/`ModuleFolderApiTest` para `operational` (`Operacional`) e regressões de vínculo com RQS; atualizar `ModuleSettingsTest`, `CatalogEndpointTest`, `ModuleCatalogTest`, `RlsMigrationTest` (adicionar `operational`, remover `welders`), `BaseRegistersSchemaTest`, `TechnicalDocumentsSchemaTest`, `TraceabilitySchemaTest`, `DomainFactoriesTest`, `BelongsToTenantTest` e `DemoSeederTest`.
- Atualizar `apps/api/database/sql/setup_runtime_role.sql`: remover `welders` e incluir `operational` nos grants de DML.
- Garantir que não restem referências de runtime a `Welder`, `welder_id` ou `'welders'` fora do histórico de migrations/tickets; `GET /api/welders` não existe mais e `GET /api/operational` funciona.

## Fora de escopo

- Alterar `packages/shared-types` ou qualquer arquivo do front-end (WERP-042).
- Recriar automaticamente uma pasta `Operacional` na migration (a criação é sob demanda via `ensure-module`).
- Modal de detalhes, Timeline e novas funcionalidades de UI.
- Deletar objetos físicos do Storage; apenas vínculos legados órfãos de `welders` são limpos no banco.
- Aplicar migrations no Supabase real.

## Critérios de aceite

- [ ] Catálogo oficial tem 12 módulos com `operational` no lugar de `welders`, colunas/filtros/ordenação e pasta `Operacional` corretos; `rqs`/`joints` permanecem como em WERP-040.
- [ ] `/api/operational` oferece CRUD completo com validações, auditoria, permissões e isolamento por tenant; `/api/welders` foi removido.
- [ ] Migration de limpeza remove `welder_id` de RQS/Juntas e a tabela `welders`, migra settings/pastas/vínculos legados conforme decisões documentadas e mantém RLS/grants coerentes.
- [ ] Dashboard, alertas, Data Book, seed demo, File Center e testes usam `operational` e identidade da RQS sem referências de runtime a `Welder`/`welders`.
- [ ] `php artisan test` e `./vendor/bin/pint --test` passam; `CONTEXT.md` atualizado.

## Arquivos/áreas esperadas

- `apps/api/app/Support/Catalog/{ModuleKey,ModuleCatalog}.php`, `apps/api/app/Http/Controllers/Api/{OperationalController,BaseCrudController}.php`, `apps/api/app/Http/Requests/Operational/*`, `apps/api/app/Http/Resources/OperationalResource.php`, `apps/api/app/Policies/OperationalPolicy.php`, `apps/api/routes/api.php`.
- `apps/api/app/Models/{Operational,Rqs,Joint,Tenant}.php`, `apps/api/app/Services/DashboardService.php`, `apps/api/app/Support/Files/FileLinkEntityResolver.php`, `apps/api/database/migrations/*`, `apps/api/database/sql/setup_runtime_role.sql`.
- `apps/api/database/seeders/{DemoBaseRegistersSeeder,DemoTechnicalDocumentsSeeder,DemoTraceabilitySeeder,SeedDemo}.php`, `apps/api/database/factories/*`, `apps/api/tests/**`, `CONTEXT.md`.
