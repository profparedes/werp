# WERP-039 — Schema aditivo: Operacional, identidade de soldador na RQS e vínculo da Junta com RQS

- **Fase:** 5 — Pós-MVP: Operacional, RQS e Juntas
- **Depende de:** WERP-038
- **Bloqueia:** WERP-040
- **Prioridade:** Alta

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seções 4, 5 e 6).
- Implemente apenas o escopo aditivo deste ticket; **não** renomeie o catálogo, não remova a API de Soldadores e não altere o front-end ainda.
- Garanta que a suíte existente continue verde durante a transição (colunas/tabelas legadas preservadas).
- Ao finalizar, **atualize `CONTEXT.md`** com o novo schema, decisões de backfill, models/factories, limitações da transição e como testar.
- Execute `php artisan test` e `./vendor/bin/pint --test` e registre o resultado.

## Objetivo

Preparar o modelo de dados para substituir **Soldadores** por **Operacional** e passar a tratar a **RQS** como cadastro do soldador (nome + sinete) e a **Junta** como vinculada à RQS, tudo de forma aditiva e determinística, sem quebrar os endpoints/consumidores existentes antes dos próximos tickets.

## Escopo

### Migrations e schema

- Criar migration para a tabela `operational` (Operacional), seguindo o padrão multi-tenant das demais tabelas de domínio:
  - `id` UUID (default `gen_random_uuid()` no PostgreSQL), `tenant_id` UUID com FK para `tenants` (`cascadeOnDelete`), `name` varchar(150) obrigatório, `function` varchar(100) obrigatório (ex.: Esmerilhador, Montador, Caldeireiro), `registration_code` varchar(50) nullable (Matrícula), `status` varchar(30) default `active` com check `active|inactive|suspended`, `notes` text nullable, `deleted_at`, `created_at`, `updated_at`.
  - Índice em `tenant_id`; habilitar RLS no PostgreSQL com policy `operational_tenant_isolation` (mesmo predicado `app.current_tenant_id` das demais tabelas) e grant de DML para `werp_app` quando a role existir.
  - Atualizar `apps/api/database/sql/setup_runtime_role.sql` incluindo `operational` nos grants (mantendo `welders` nesta etapa).
- Criar migration adicionando à `rqs`:
  - `welder_name` varchar(150) nullable e `sinete` varchar(30) nullable (identidade do soldador na própria RQS; sinete **não** é único por tenant, pois um mesmo soldador pode ter várias RQS).
  - Índice opcional em `(tenant_id, welder_name)`.
- Criar migration adicionando à `joints`:
  - `rqs_id` UUID nullable com índice e FK para `rqs(id)` (`restrictOnDelete`), mantendo temporariamente `welder_id` e sua FK.
- Tornar `rqs.welder_id` e `joints.welder_id` **nullable** (preservando FKs/índices/RLS existentes), para que os novos endpoints possam criar registros sem o vínculo legado nos próximos tickets. Compatibilizar a alteração com SQLite (testes) e PostgreSQL.
- `down()` das migrations deve reverter apenas o que foi adicionado nesta etapa sem apagar dados legados; documentar qualquer limitação de rollback no `CONTEXT.md`.

### Backfill determinístico e idempotente

- Extrair o backfill para uma classe testável (ex.: `App\Support\Database\LegacyWelderBackfill`) chamada pela migration, com execução idempotente (só preenche valores nulos/ausentes e pode ser reexecutada sem duplicar alterações):
  1. **RQS:** para toda RQS com `welder_id` preenchido (incluindo registros soft-deleted), preencher `welder_name` e `sinete` a partir de `welders` quando esses campos estiverem vazios. Preservar valores já existentes.
  2. **Juntas:** para toda Junta com `welder_id` e `rqs_id` nulo, escolher de forma determinística a RQS do mesmo tenant e `welder_id`, entre RQS não deletadas quando houver: prioridade `status = 'active'`, depois maior `expiration_date`, maior `issue_date`, maior `created_at` e, por fim, menor `id` (desempate estável). Se o soldador não tiver RQS, manter `rqs_id` nulo.
  3. **Vínculos de arquivos legados:** para cada `file_links` com `entity_type = 'welders'`, usar o mesmo mapeamento determinístico de `entity_id` (soldador) → RQS e remapear `entity_type` para `'rqs'` e `entity_id` para o `id` da RQS. Se o destino já possuir o mesmo vínculo (`file_id` + `rqs` + `entity_id`), remover o vínculo legado duplicado em vez de violar a unicidade. Vínculos de soldadores sem RQS devem ser preservados nesta etapa para tratamento posterior (documentar como pendência legada).
- Cobrir o backfill com testes de feature/unitários: preenchimento de RQS, escolha determinística entre várias RQS, junta sem RQS, presença de soft-deleted, remapeamento/deduplicação de `file_links`, idempotência (segunda execução sem alterações).

### Models, enums e factories

- Criar `App\Enums\OperationalStatus` (`active`, `inactive`, `suspended`, com `values()`), `App\Models\Operational` (estende `DomainModel`, `#[Fillable]` com `tenant_id`, `name`, `function`, `registration_code`, `status`, `notes`, cast de `status` para `OperationalStatus`) e relação `Tenant::operational()`.
- Atualizar `Rqs`: incluir `welder_name` e `sinete` em `#[Fillable]`, adicionar relação `joints()` (`HasMany`) e manter temporariamente a relação legada `welder()` para compatibilidade.
- Atualizar `Joint`: incluir `rqs_id` em `#[Fillable]` e adicionar relação `rqs()` (`BelongsTo`), mantendo temporariamente a relação legada `welder()`.
- Criar `Database\Factories\OperationalFactory` e atualizar `RqsFactory`/`JointFactory` para gerar dados coerentes com o novo modelo (RQS com `welder_name`/`sinete`; Joint com `rqs_id` e, enquanto a coluna legada existir, `welder_id` coerente) sem quebrar os testes atuais de factories.
- Atualizar os seeders demo para preencher também os novos campos durante a transição (`DemoTechnicalDocumentsSeeder`: `welder_name`/`sinete` nas RQS a partir dos soldadores demo; `DemoTraceabilitySeeder`: `rqs_id` coerente em cada Junta), mantendo temporariamente os dados/relações legadas para a suíte atual.

## Fora de escopo

- Alterar o catálogo oficial (`ModuleKey`, `ModuleCatalog`), o contrato TypeScript ou a sidebar.
- Criar a API CRUD de Operacional, remover/alterar a API de Soldadores ou mudar os endpoints/Resources/Requests de RQS e Juntas.
- Remover `welder_id`, a tabela `welders`, o model `Welder` ou o enum `WelderStatus`.
- Ajustar Dashboard, alertas, Data Book, arquivos/configurações ou front-end.
- Aplicar migrations no Supabase real.

## Critérios de aceite

- [ ] Migrations aditivas criam `operational` com RLS/grants e adicionam `rqs.welder_name`, `rqs.sinete`, `joints.rqs_id`, tornando `rqs.welder_id`/`joints.welder_id` nullable sem remover o legado.
- [ ] Backfill determinístico preenche identidade das RQS, `joints.rqs_id` e `file_links` de `welders` → `rqs` (com deduplicação), preservando registros sem RQS e sendo idempotente.
- [ ] Models, enum, relações e factories novos funcionam com tenant/UUID/soft delete e os seeders demo continuam coerentes com os dois conjuntos de campos durante a transição.
- [ ] Testes de schema/RLS, backfill, factories e seeders passam; `php artisan test` e `./vendor/bin/pint --test` passam.
- [ ] `CONTEXT.md` atualizado com schema, decisões de backfill e pendências legadas.

## Arquivos/áreas esperadas

- `apps/api/database/migrations/*` (nova tabela/colunas + backfill), `apps/api/app/Support/Database/LegacyWelderBackfill.php` (ou classe equivalente), `apps/api/database/sql/setup_runtime_role.sql`.
- `apps/api/app/Enums/OperationalStatus.php`, `apps/api/app/Models/{Operational,Rqs,Joint,Tenant}.php`, `apps/api/database/factories/{OperationalFactory,RqsFactory,JointFactory}.php`.
- `apps/api/database/seeders/{DemoTechnicalDocumentsSeeder,DemoTraceabilitySeeder}.php` e testes de schema/RLS/backfill/factories/seeders em `apps/api/tests/**`, `CONTEXT.md`.
