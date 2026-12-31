# WERP-064 — Permissões: aplicação autoritativa nas Policies e endpoints do backend

- **Fase:** 12 — Pós-MVP: Permissões e controle de acesso
- **Depende de:** WERP-063
- **Bloqueia:** WERP-067
- **Prioridade:** Alta

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo, do EPIC WERP-061 e de `architecture.md` (seções 4 a 7).
- Implemente apenas backend (Laravel): Policies, controllers/serviços/endpoints e testes; **não** altere front-end, schema/migrations (salvo se indispensável e documentado) nem a API administrativa de permissões de WERP-063.
- O servidor é a autoridade final: toda ação/leitura deve ser negada com `403 FORBIDDEN` no envelope padrão quando o usuário não tiver a permissão efetiva; nunca confiar apenas na UI.
- Preserve isolamento por tenant (`404` cross-tenant), soft delete, validações, códigos `409`, auditoria, localização `pt_BR`/`en` e contratos de resposta existentes.
- Ao finalizar, **atualize `CONTEXT.md`** com o mapa recurso → models/policies/endpoints, regras de leitura/escrita, efeitos em Dashboard/Timeline/Data Book/arquivos/vínculos e como testar.
- Execute `php artisan test`, `./vendor/bin/pint --test` e registre o resultado.

## Objetivo

Aplicar a matriz de permissões efetivas (`PermissionService`, WERP-062) em todo o backend, substituindo a regra fixa baseada em `role` (`admin`/`engineer`/`inspector`/`viewer`) pela verificação por recurso/ação (`view`, `create`, `update`, `delete`) do usuário autenticado, mantendo `admin` sempre com acesso total e preservando o comportamento backfillado dos demais.

## Escopo

### Policies dos módulos e arquivos

- Refatorar `CrudPolicy` (e/ou criar trait/helper `AuthorizesPermissions`) para consultar `PermissionService`:
  - `viewAny(User)` e `view(User, Model)` exigem `view` no recurso correspondente (além de tenant no `view`);
  - `create(User)` exige `create`; `update(User, Model)` exige `update` + mesmo tenant; `delete(User, Model)` exige `delete` + mesmo tenant;
  - `admin` continua sempre autorizado (via `PermissionService`); `writableRoles()`/override específicos devem ser reconciliados sem quebrar regras especiais existentes;
  - cada Policy concreta informa seu `resourceKey` (`companies`, `projects`, `operational`, `rqs`, `inspectors`, `equipments`, `consumables`, `rqps`, `eps`, `ieis`, `joints`, `inspections`) e as Policies de arquivos (`FolderPolicy`, `StoredFilePolicy`, `FileLinkPolicy`) usam o recurso `files`.
- Garantir que os controllers/CRUD (`BaseCrudController`, `FileController`, `FolderController`, `FileLinkController`, `DataBookController` etc.) continuem chamando `Gate::authorize` para todas as ações (index/show/store/update/destroy, upload-url, confirmar arquivo, mover/renomear, excluir, criar/remover vínculo, exportar Data Book) e que negativas retornem `403` localizado.

### Ações de arquivos, vínculos e anexos

- `files` (`view`/`create`/`update`/`delete`) controla pastas, arquivos e vínculos da Central de Arquivos: listar/ver/baixar/obter URL exigem `files.view`; criar pasta/upload/confirmar exigem `files.create`; renomear/mover/editar exigem `files.update`; excluir exigem `files.delete`.
- Vínculos (`POST /api/file-links`, `DELETE /api/file-links*`) devem respeitar **também** a permissão do módulo do registro vinculado: criar vínculo exige `create` ou `update` no recurso do módulo alvo (criação com anexos no mesmo fluxo usa a permissão de `create`/`update` do registro; edição usa `update`); remover vínculo exige `update` no módulo do registro (além de `files` conforme política atual, se aplicável). Documentar a regra final e cobrir com testes.
- Endpoint `POST /api/folders/ensure-module` e movimentação de arquivo para pasta do módulo devem respeitar as permissões de `files` (e do módulo, se o fluxo envolver vínculo).

### Dados derivados e leituras

- **Dashboard** (`GET /api/dashboard/summary`) e **Timeline** (`GET /api/timeline`): considerar apenas módulos que o usuário pode `view` (contadores, totais, vencimentos, cards, filtros); na Timeline, filtro explícito de módulo sem `view` deve responder `403` ou ser rejeitado de forma documentada/consistente (preferência: `403`), mantendo o envelope e o resumo apenas dos módulos permitidos. Admin continua vendo tudo.
- **Opções de referência** (endpoints de listagem/options usados por `ReferenceSelect`) devem negar leitura (`403`) em módulos sem `view`, sem vazar registros.
- **Data Book** (`GET /api/projects/{id}/data-book`): exige `view` no recurso `projects` (além do `Gate::authorize('view', $project)` existente) e continua respeitando tenant/soft delete.
- **Configurações de módulos/colunas** (`GET /api/settings/modules` pode continuar legível a autenticados para metadados da sidebar; `PUT` permanece exclusivo de `admin`) e card pessoal de idioma permanecem inalterados; registrar essa decisão.
- Endpoints de autenticação/saúde/cron permanecem iguais.

### Testes

- Criar/ampliar testes de feature (`tests/Feature/Permissions/PermissionEnforcementTest.php` e ajustes nas suítes existentes de CRUD/Files/Dashboard/Timeline/DataBook):
  - para cada recurso, usuário sem `view` recebe `403` em list/show e usuário com `view` sem escrita recebe `403` em create/update/delete (incluindo `viewer` e usuário com matriz customizada);
  - usuário com permissões granulares (ex.: só `rqs` com create/update) acessa apenas o permitido; admin continua full;
  - arquivos/pastas/vínculos respeitam `files` + módulo alvo;
  - Dashboard/Timeline retornam somente módulos permitidos e respeitam filtros; Data Book exige `projects.view`;
  - localização de mensagens `403` em pt-BR/en quando aplicável; regressões de tenant/soft delete/auditoria permanecem verdes.

## Fora de escopo

- Alterar front-end/UI (WERP-065–067).
- Criar novos endpoints administrativos de permissões (WERP-063) ou alterar schema (WERP-062).
- Permissões por registro/coluna, novos papéis ou gestão de usuários.
- Alterar regras de negócio/validação não relacionadas a autorização.

## Critérios de aceite

- [ ] Todas as Policies dos 12 módulos e de arquivos/pastas/vínculos usam a matriz efetiva de permissões (por recurso/ação), com admin sempre autorizado e tenant preservado.
- [ ] Endpoints de CRUD, upload/arquivos/pastas/vínculos, Dashboard, Timeline, referências e Data Book aplicam as permissões e retornam `403` no envelope localizado quando negadas.
- [ ] Vínculos/anexos respeitam a combinação `files` + permissão (create/update) do módulo do registro; `PUT /api/settings/modules/*` continua admin-only e leituras de metadados continuam funcionando.
- [ ] Backfill/comportamento legado preservado: `viewer` vê e não escreve; `engineer`/`inspector` mantêm acesso atual até o admin alterar; admin nunca perde acesso.
- [ ] Testes de feature (novos e existentes), Pint passam; `CONTEXT.md` atualizado com o mapa de enforcement e como testar.

## Arquivos/áreas esperadas

- `apps/api/app/Policies/CrudPolicy.php` e Policies concretas de módulos e arquivos (`FolderPolicy`, `StoredFilePolicy`, `FileLinkPolicy`, etc.).
- `apps/api/app/Http/Controllers/Api/{BaseCrudController,FileController,FolderController,FileLinkController,DashboardController,TimelineController,DataBookController}.php` e Form Requests/Serviços correlatos.
- `apps/api/app/Services/{DashboardService,TimelineService,DataBookService}.php` (filtragem/checagem).
- `apps/api/app/Http/Controllers/Api/SettingsModuleController.php` (se necessário para manter contrato).
- `apps/api/tests/Feature/Permissions/PermissionEnforcementTest.php` e ajustes nas suítes de CRUD/Files/Dashboard/Timeline/DataBook.
- `CONTEXT.md`.
