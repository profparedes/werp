# WERP-038 — Drag-and-drop de arquivos no modal de cadastro e pasta automática por módulo

- **Fase:** 3 — Central de Arquivos
- **Depende de:** WERP-024, WERP-029, WERP-030, WERP-031, WERP-033
- **Bloqueia:** WERP-037
- **Prioridade:** Alta

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seções 3, 5.3 e 6.3).
- Implemente apenas o escopo deste ticket.
- Ao finalizar, **atualize `CONTEXT.md`** com API do componente de drag-and-drop, contrato de pasta por módulo, endpoints, fluxo criação/edição, limitações e como testar.
- Execute `php artisan test`, Pint, `npm run build` e `npm run lint` e registre o resultado.

## Objetivo

Permitir anexar arquivos diretamente no `ModuleFormDialog` (aberto pelo botão contextual `+ <Singular>` de WERP-024 ou pela edição de uma linha) por **drag-and-drop**, tanto arrastando arquivos do computador quanto arquivos já existentes na Central de Arquivos (`/arquivos`). Arquivos enviados do computador devem ser armazenados automaticamente em uma **pasta raiz exclusiva do módulo** dentro da Central de Arquivos (ex.: soldadores → `Soldadores`), e todos os anexos devem ficar vinculados ao registro criado/editado via `file_links`.

## Escopo

### Contrato do catálogo

- Adicionar `files_folder` (nome da pasta raiz do módulo na Central de Arquivos) em `ModuleDefinition` no Laravel (`app/Support/Catalog`) e em `packages/shared-types/src/catalog.ts`, expondo no `GET /api/catalog` e em `GET /api/settings/modules`.
- Definir valores explícitos para os 12 módulos, alinhados ao plural do catálogo: `companies` → `Empresas`, `projects` → `Projetos`, `welders` → `Soldadores`, `rqs` → `RQS`, `inspectors` → `Inspetores`, `equipments` → `Equipamentos`, `consumables` → `Consumíveis`, `rqps` → `RQPS`, `eps` → `EPS`, `ieis` → `IEIS`, `joints` → `Juntas`, `inspections` → `Inspeções`.
- Manter os testes do catálogo/contrato atualizados para garantir o campo nos 12 módulos.

### Backend (Laravel)

- Criar migration adicionando `module_key` nullable em `folders` (referência lógica a `ModuleKey`, com unique por tenant quando não nulo — ex.: índice único parcial `(tenant_id, module_key) WHERE module_key IS NOT NULL` no PostgreSQL e compatível com SQLite nos testes) e atualizar model `Folder`, Resource e testes de schema/RLS conforme necessário.
- Criar endpoint autenticado e idempotente para obter/criar a pasta do módulo, ex.: `POST /api/folders/ensure-module` recebendo `{ module_key }` e retornando `{ data: Folder }`:
  - Valida `module_key` no catálogo (`ModuleCatalog`), exige usuário com permissão de escrita (viewer → `403`), usa `TenantContext`, cria a pasta raiz (`parent_id = null`) com `name = files_folder` e `module_key` se ainda não existir, ou retorna a existente (inclusive em corrida de duas requisições simultâneas), registrando auditoria.
  - Restrinja a busca/criação ao tenant atual; não permitir que um `module_key` já vinculado a outra pasta/tenant seja reutilizado.
  - Documentar decisão para pasta renomeada/excluída (ex.: `module_key` prevalece; recriar se não existir; nome sincronizado com o catálogo ao garantir).
- Garantir suporte a mover/renomear arquivo existente para a pasta do módulo: implementar/ajustar `PATCH /api/files/{id}` (previsto em WERP-029) aceitando `folder_id` (mesmo tenant, pasta existente) e/ou `name`, com validações, política de escrita, auditoria e `404`/`422`/`403` coerentes.
- Reutilizar o fluxo de upload de WERP-029/030/033 (`POST /api/files/upload-url` → upload direto no storage → `POST /api/files` com `folder_id`) e de vínculos (`POST /api/file-links`); não criar fluxo paralelo de upload.
- Criar testes de feature: `ensure-module` para os 12 módulos, idempotência, isolamento entre tenants, viewer `403`; `PATCH /api/files/{id}` movendo para a pasta do módulo e rejeitando pasta de outro tenant; regressão de vínculo duplicado (`409`) e cota.

### Front-end (React)

- Evoluir `ModuleFormDialog` (WERP-014) para incluir uma seção de anexos com componente reutilizável `FileDropZone` + lista de anexos (`components/files/*`):
  - **Criar registro:** o usuário pode arrastar arquivos do sistema operacional ou clicar para selecionar (múltiplos), além de arrastar arquivos já existentes da Central de Arquivos. Arquivos do computador ficam em estado pendente (nome, tipo, tamanho, progresso/erro, remover) e só são enviados/viculados após o registro ser criado com sucesso; cancelar o modal não deve deixar arquivos órfãos.
  - **Editar registro:** lista os arquivos já vinculados ao registro (reutilizando hooks de WERP-031) e permite remover o vínculo sem apagar o arquivo da Central; novos arquivos são enviados/viculados imediatamente com feedback por arquivo.
  - Ao criar/editar com sucesso, garantir a pasta do módulo via endpoint `ensure-module`, fazer upload dos arquivos do computador para essa pasta (`folder_id` da pasta do módulo) e criar vínculos `file_links` ao registro. Para arquivos arrastados da Central, criar o vínculo sem reenviar o binário e mover o arquivo para a pasta do módulo via `PATCH /api/files/{id}` quando ele ainda não estiver nela (sem duplicar arquivo físico; vínculo já existente deve ser tratado sem duplicar/erro confuso).
  - Validar no cliente tipo (PDF, PNG, JPG/JPEG) e tamanho antes de iniciar upload, seguindo regras de WERP-028/030; exibir erros de cota (`413`/`403` de WERP-033), validação (`422`), permissão (`403`), conflito de vínculo (`409`) e falha de rede com mensagem clara; permitir remover/re-tentar arquivo com falha sem perder os demais.
  - Invalidar caches de arquivos/pastas/vínculos/cota e atualizar listas/contadores após upload, vínculo, movimentação ou remoção.
  - Respeitar perfil: viewer não cria/edita (WERP-024) e não pode anexar/remover; perfis de escrita (`admin`, `engineer`, `inspector`) conforme políticas da API.
  - Prevenir comportamento padrão do navegador ao soltar arquivo fora da área de drop dentro do dialog; área de drop acessível (botão “Escolher arquivos”, textos de ajuda, estados `dragover`/disabled).
- Na Central de Arquivos (`FilesPage`, WERP-030): tornar itens de arquivo arrastáveis (`draggable`) com payload interno tipado, ex.: MIME `application/x-werp-file` contendo `{ fileId, name, mimeType, sizeBytes, folderId }`, mantendo clique/preview existentes. Criar helper/type guard para distinguir arquivos externos (`dataTransfer.files`) de arquivos internos do WERP e testar o parser.
- Integrar a seção de anexos ao modal de criação/edição em `ModulePage` para todos os 12 módulos (o botão `+ <Singular>` e a edição de linha já abrem esse modal por WERP-024).
- Documentar no `CONTEXT.md` o mapa módulo → pasta, o formato do payload de drag interno e limitações.

## Fora de escopo

- Upload resumable/chunked, retomada após fechar o navegador ou arquivos acima do limite.
- Drag-and-drop para reorganizar pastas na árvore da Central de Arquivos (o arrastar da Central para o modal apenas vincula/move para a pasta do módulo).
- OCR, edição de conteúdo de arquivos ou novo visualizador de PDF (reutilizar `PdfPreviewDrawer` de WERP-031).
- Criação automática de vínculos por nome do arquivo ou regras de negócio adicionais por módulo.

## Critérios de aceite

- [x] Todos os 12 módulos expõem `files_folder` no catálogo/contrato e possuem pasta raiz própria criada de forma idempotente na Central de Arquivos (ex.: `Soldadores`).
- [x] O modal aberto por `+ <Singular>` em qualquer módulo exibe área de drag-and-drop para arquivos do computador e permite selecionar arquivos por botão.
- [x] Arquivos do computador enviados no modal são armazenados na pasta do módulo e vinculados ao registro criado/editado via `file_links`, com progresso/erros e invalidação de caches/cota.
- [x] É possível arrastar um arquivo existente de `/arquivos` para o modal, vincular ao registro sem reenvio e movê-lo para a pasta do módulo quando necessário.
- [x] Cancelar a criação de um registro com arquivos pendentes não gera uploads/arquivos órfãos.
- [x] Erros de tipo/tamanho/cota/validação/permissão/conflito são exibidos claramente; viewer não consegue anexar/remover.
- [x] Testes de feature Laravel, Pint, `npm run build` e `npm run lint` passam.
- [x] `CONTEXT.md` atualizado.

## Arquivos/áreas esperadas

- `apps/api/app/Support/Catalog/{ModuleDefinition,ModuleCatalog}.php`, `packages/shared-types/src/catalog.ts`, `apps/api/database/migrations/*`, `apps/api/app/Models/Folder.php`, `apps/api/app/Http/Controllers/Api/{FolderController,FileController}.php`, Form Requests/Resources/Policies correlatos, `apps/api/routes/api.php`, `apps/api/tests/**`.
- `apps/web/src/components/forms/ModuleFormDialog.tsx`, `apps/web/src/components/files/*` (`FileDropZone`, seção de anexos do modal, parser de payload de drag), `apps/web/src/pages/{ModulePage,FilesPage}.tsx`, `apps/web/src/hooks/{useFiles,useFileLinks}.ts` (ou correlatos), `apps/web/src/lib/query-client.ts`, `CONTEXT.md`.
