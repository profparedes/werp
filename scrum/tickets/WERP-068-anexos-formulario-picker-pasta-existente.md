# WERP-068 — Anexos no formulário de módulo: escolher da Central de Arquivos ou enviar do computador para uma pasta existente (sem drag-and-drop)

- **Fase:** 13 — Pós-MVP: Anexos no formulário (picker e pasta)
- **Depende de:** WERP-029, WERP-030, WERP-031, WERP-033, WERP-038, WERP-051, WERP-057, WERP-060
- **Bloqueia:** —
- **Prioridade:** Alta

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seções 3, 5.3 e 6.3).
- Implemente apenas no front-end (`apps/web`); **não altere backend/endpoints/migrations** (reutilize `POST /api/files/upload-url` → upload no storage → `POST /api/files`, `GET /api/files`, `GET /api/folders`, `POST /api/folders/ensure-module`, `POST /api/file-links`, `PATCH /api/files/{id}` e cota já existentes).
- Preserve o comportamento de criação/edição do registro, validações de tipo/tamanho/cota, estados por item, retry/remoção, tratamento de erro `403`/`409`/`413`/`422`, i18n `pt-BR`/`en` (paridade), acessibilidade, responsividade e o cabeçalho fixo do modal (WERP-051).
- Ao finalizar, **atualize `CONTEXT.md`** com o novo fluxo de anexos no modal (fontes, seleção de pasta, estados de criação/edição, remoção do drag-and-drop, componentes reaproveitados) e como testar; execute suíte web, `npm run build`, `npm run lint` e Prettier nos arquivos alterados.

## Objetivo

Alinhar o fluxo de anexos do formulário de criar/editar registro (`ModuleFormDialog` → `ModuleAttachmentsSection`) ao fluxo de anexos individuais por linha da tabela (`FileAttachmentsDrawer` → `FilePickerModal`): o usuário adiciona arquivos por **ação explícita** (botão), escolhendo entre **puxar um arquivo já existente da Central de Arquivos** ou **enviar um arquivo direto do computador salvando-o em uma pasta existente da Central de Arquivos**. O drag-and-drop deixa de ser indicado nesse contexto e é removido do formulário (e da tabela, se ficar sem uso), pois a associação a uma pasta deve ser explícita.

## Escopo

### Novo fluxo de adicionar anexos no formulário

- Substituir, em `ModuleAttachmentsSection`/`ModuleFormDialog`, a área `FileDropZone` (drag-and-drop de arquivos do SO e de arquivos internos arrastados de `/files`) por ações explícitas acessíveis (ex.: botão **“Adicionar arquivo”** ou dois botões equivalentes: **“Da Central de Arquivos”** e **“Do computador”**), com texto de ajuda claro; manter a seção somente leitura/nota traduzida para usuários sem permissão de anexar.
- Reutilizar/evoluir `FilePickerModal` (ou extrair um picker compartilhado reutilizável pelos dois contextos) com as duas abas já existentes:
  - **Existente (Central de Arquivos):** navegação por árvore de pastas, busca/paginação, seleção de arquivo(s); no formulário de edição, o arquivo existente é vinculado ao registro **sem reenvio** e **permanecendo na pasta onde está** (não mover automaticamente para a pasta do módulo); no modo criação, fica em estado pendente e é vinculado após o registro ser criado com sucesso. Exibir arquivos já vinculados como “já vinculados”/desabilitados e permitir selecionar múltiplos se o picker atual for estendido (mínimo: um por ação, manter consistência com o picker de linha).
  - **Enviar do computador:** selecionar arquivo(s) (PDF/PNG/JPG conforme `ALLOWED_FILE_MIME_TYPES`/`MAX_UPLOAD_BYTES`), validar tipo/tamanho/cota no cliente, exigir a escolha de uma **pasta existente** na Central de Arquivos (select com árvore/opções de `GET /api/folders`, não permitir criar pasta nesse modal); pré-selecionar a pasta raiz do módulo (via `POST /api/folders/ensure-module`, que já existe e é idempotente) como opção padrão, deixando o usuário trocar para qualquer pasta existente; o upload deve ser feito com `folder_id` da pasta escolhida. No modo criação, nada é enviado antes de salvar o registro (cancelar não gera arquivo órfão); no modo edição, o envio/vínculo ocorre imediatamente com progresso por item.
- Manter a lista de anexos existentes (modo edição) e de arquivos selecionados/pendentes com status, erro, retry e remoção, além da nota de criação pendente e do feedback “Registro criado com sucesso” quando algum anexo falhar após criar o registro. Remover o comportamento antigo de mover arquivo interno para a pasta do módulo ao vincular pelo formulário (o arquivo da Central mantém sua pasta; apenas recebe vínculo).
- Remover do modal o drag-and-drop: retirar `FileDropZone` da seção de anexos, listeners de `dragover`/`drop` em `window`/`DialogContent` que existiam só para o drop, e estados de `dragActive`/i18n de drop que ficarem sem uso. Remover `draggable`/payload de drag das linhas de `/files` se não houver mais consumidor; remover `lib/file-drag.ts`/`FileDropZone` (ou marcar como não usado e eliminar) e ajustar/remover `apps/web/tests/file-drag.test.ts` conforme o código final, documentando no `CONTEXT.md`.

### Integração, permissões e dados

- Ajustar `useModuleAttachments` para o novo contrato do picker: itens locais passam a carregar a pasta de destino escolhida (`folderId`/nome para exibição) até o upload; itens existentes carregam `fileId` e dados do arquivo (nome/mime/tamanho) sem depender de payload de drag; manter `fileId` reutilizado em retry, tratamento de vínculo duplicado `409` como sucesso, invalidação de caches (`files`, `fileLinks`, pastas, cota/sessão) e processamento na ordem correta em criação/edição.
- Respeitar permissões do recurso `files` + permissão de escrita do módulo (a partir de WERP-064/067, se implementados): sem permissão de anexar, não exibir os botões e manter nota somente leitura; respeitar `viewer`/perfis de escrita atuais enquanto o sistema de permissões não estiver ativo.
- Invalidar/atualizar `files`/pastas/cota/vínculos após upload, vínculo, remoção ou `ensure-module`, sem duplicar arquivos físicos e sem quebrar o fluxo de `FilePickerModal` existente na gaveta de anexos da linha; se o picker for compartilhado, garantir que o modo linha continue funcionando igual (vínculo imediato, fechamento no sucesso, “já vinculados”).
- Garantir que o `ModuleFormDialog` continue bloqueando fechamento/cancelamento durante processamento, preserve erros visíveis e não perca o formulário preenchido se o picker for cancelado.

### i18n, testes e validação

- Adicionar/ajustar chaves em `pt-BR` e `en` para botões, abas, seleção obrigatória de pasta, ajudas, erros e estados do novo fluxo, mantendo paridade (`i18n.test.ts`) e removendo chaves órfãs de drag-and-drop quando aplicável.
- Atualizar/criar testes unitários aplicáveis (ex.: validação de seleção de pasta obrigatória, montagem de itens/payload do picker, helpers extraídos) e manter `file-links.test.ts` e demais testes verdes; atualizar `file-drag.test.ts`/removê-lo conforme decisão.
- Validar manualmente (API + seed demo): criar registro anexando da Central (pendente até salvar) e do computador para pasta escolhida (incluindo trocar a pasta padrão do módulo); editar registro vinculando arquivo existente (permanece na pasta original) e enviando novo arquivo para pasta existente; remover vínculo sem apagar o arquivo; tentar tipo/tamanho inválido, cota excedida, pasta sem permissão e erro de rede; cancelar criação com pendências sem gerar arquivos; confirmar que não há mais dropzone/drag no modal nem linhas arrastáveis em `/files`; testar pt-BR/en e mobile.

## Fora de escopo

- Criar pasta, renomear/mover/excluir arquivos ou novas pastas dentro do picker do formulário (a criação/gestão continua em `/files`).
- Alterar backend, endpoints, contrato de pastas/arquivos/vínculos ou schema.
- Drag-and-drop em outros pontos da aplicação ou recurso de upload resumable/chunked.
- Redesenhar a Central de Arquivos ou a gaveta de anexos da linha além do necessário para reutilizar o picker.

## Critérios de aceite

- [ ] No formulário de criar/editar registro, anexos são adicionados por botão/ação explícita com opção de escolher arquivo existente da Central de Arquivos ou enviar do computador para uma pasta existente selecionada (padrão: pasta raiz do módulo, alterável para qualquer pasta existente).
- [ ] Não há mais área de drag-and-drop nem listeners de drop no modal de módulo (e as linhas de `/files` deixam de ser arrastáveis se o recurso ficar sem uso), sem código morto/testes quebrados.
- [ ] Arquivos existentes vinculados pelo formulário permanecem em sua pasta original; arquivos do computador são salvos na pasta escolhida; no modo criação nada é enviado antes de salvar e cancelar não deixa órfãos; no modo edição o processamento é imediato com progresso/erro/retry/remoção.
- [ ] Fluxo de anexos da linha (`FileAttachmentsDrawer`/`FilePickerModal`) continua funcionando, inclusive para múltiplos/um arquivo e “já vinculados”; permissões, cota, validações, invalidação de caches e i18n `pt-BR`/`en` preservados.
- [ ] Testes web aplicáveis, `npm run build`, `npm run lint` e Prettier passam; `CONTEXT.md` atualizado.

## Arquivos/áreas esperadas

- `apps/web/src/components/files/{ModuleAttachmentsSection,FilePickerModal,FileDropZone}.tsx` (este último remover se sem uso).
- `apps/web/src/components/forms/ModuleFormDialog.tsx`.
- `apps/web/src/hooks/{useModuleAttachments,useFiles}.ts`.
- `apps/web/src/lib/{files,file-drag,file-drawers}.ts`.
- `apps/web/src/pages/FilesPage.tsx` (remover `draggable`/payload de drag se não houver consumidor).
- `apps/web/src/i18n/locales/{pt-BR,en}.ts`.
- `apps/web/tests/{file-drag.test.ts,i18n.test.ts}` e novos testes aplicáveis.
- `CONTEXT.md`.
