# WERP-057 — Front-end i18n: Central de Arquivos, anexos e mensagens/helpers restantes

- **Fase:** 10 — Pós-MVP: Internacionalização (i18n)
- **Depende de:** WERP-056
- **Bloqueia:** —
- **Prioridade:** Alta

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seções 4 a 7).
- Implemente apenas no front-end (`apps/web`) usando i18next/`useTranslation` e os recursos criados em WERP-054; não altere backend/API/contratos além do já definido em WERP-055.
- Manter os textos pt-BR existentes equivalentes, preservando layout, fluxos de upload/download/preview/drag-and-drop, cota, vínculos, permissões (`viewer`) e acessibilidade.
- Ao finalizar, fazer uma varredura no front-end (`apps/web/src`) para garantir que não restem textos visíveis hardcoded em português/inglês fora dos recursos de tradução (exceto palavras literais de confirmação, siglas/identificadores como `RQS`, `EPS`, `IEIS`, `RQPS`, `END`, `WERP`, `PDF` etc.).
- Atualize `CONTEXT.md` com a cobertura final de i18n, namespaces/chaves, limitações e como testar em pt-BR/en; execute `npm run build`, `npm run lint`, Prettier nos arquivos alterados e todos os testes unitários do front; registre o resultado.

## Objetivo

Concluir a tradução pt-BR/en do restante do front-end: página Central de Arquivos, componentes de arquivos/anexos, drawers/modais, mensagens de erro/feedback e helpers restantes, garantindo consistência com o i18next e o backend localizado.

## Escopo

### Central de Arquivos (`FilesPage`)

- Migrar todos os textos fixos de `apps/web/src/pages/FilesPage.tsx` para chaves i18next: título/descrição, breadcrumbs/navegação, pastas (criar/renomear/mover/excluir, validações, estados vazios), busca/ordenção/filtros, ações de arquivo (upload, renomear/mover, excluir, detalhes, preview, download), badges de status/tamanho/tipo, paginação/contagens, diálogos e confirmações, loading/erro/retry, mensagens de sucesso/erro (`FileErrorAlert`), `useDocumentTitle`.
- Preservar fluxos de cota/armazenamento, seleção de pasta, drag-and-drop, `FileDrawerHost` e integração com `RecordDetailsModal`; textos de vínculos vêm de `module_label`/`module_singular_label` da API (já localizados em WERP-055) com fallback traduzido.

### Componentes de arquivos/anexos (`components/files/*`)

- Migrar todos os textos visíveis para i18next:
  - `StorageUsageCard`, `StorageQuotaNotice`, `FileErrorAlert`, `FileTypeIcon` (labels acessíveis/títulos), `FileDropZone`, `UploadFilesDialog`, `FilePickerModal`, `RecordPickerModal`, `FolderFormDialog`, `RenameMoveFileDialog`, `FolderTree`, `FileAttachmentsDrawer`, `FileDetailsSheet`, `FileLinkedRecordsSection`, `PdfPreviewDrawer`, `FileDrawerHost`, `ConfirmDeleteDialog`, `ModuleAttachmentsSection`, `AttachmentCountButton`.
  - Incluir labels de botões, títulos/descrições de diálogos, placeholders, tooltips/`aria-label`/`sr-only`, mensagens de erro de API/rede/validação, loading (“Enviando...”, “Carregando...”), estados vazios, contadores e pluralizações, textos de arrastar/soltar, cota excedida, arquivo em uso/vínculos, remoção de vínculo, preview de PDF, avisos de viewer.
- Revisar `apps/web/src/hooks/useFiles.ts`, `useFileLinks.ts`, `useModuleAttachments.ts`, `lib/files.ts`, `lib/file-drag.ts`, `lib/file-drawers.ts`, `lib/file-link-target.ts` e `lib/features.ts` para eliminar textos visíveis fixos (mensagens de erro/fallback, labels de tipos/tamanhos/unidades, textos de sucesso/erro, validações locais), usando interpolação/pluralização i18next.
- Utilizar os helpers de formatação de bytes/datas/números cientes do locale (WERP-054) em vez de `"pt-BR"` fixo, garantindo separadores e formatos coerentes em `en` e `pt-BR`.

### Varredura final e consistência

- Revisar todos os arquivos de `apps/web/src` (páginas, componentes, hooks, lib, store) em busca de strings visíveis remanescentes em pt-BR/inglês e migrá-las para os recursos i18next, incluindo:
  - estados de rota/erro (`NotFoundPage` já em WERP-054), `DocumentTitle`, textos de fallback de módulos/arquivos, `features` flags, mensagens de erro de `api.ts`/`auth-store.ts` que não tenham sido traduzidas em WERP-054;
  - labels de opções/status vindos de helpers locais (ex.: `lib/files.ts`, `lib/timeline.ts`, `lib/labels.ts`) que ainda não usem `t`.
- Garantir que os dois arquivos/recursos de idioma tenham **paridade de chaves** e que não existam chaves órfãs/sem uso relevantes; ampliar `apps/web/tests/i18n.test.ts` para validar paridade/recursos finais (e helpers de formatação/erros de arquivos com testes unitários aplicáveis, mantendo `file-drag.test.ts`/`file-links.test.ts` passando).
- Conferir que `<html lang>` e formatação de datas/bytes/números mudam corretamente ao alternar o idioma em Configurações sem reload, incluindo telas já abertas/drawers/modais.
- Registrar no `CONTEXT.md` eventuais textos que permanecem propositalmente sem tradução (ex.: siglas técnicas, conteúdo do usuário, mensagens internas/logs, PDF Data Book se aplicável).

## Fora de escopo

- Alterações de backend/API, `ModuleCatalog`, migrations ou `packages/shared-types`.
- Novos idiomas, tradução de conteúdo/dados do banco, PDFs/arquivos gerados ou e-mails.
- Traduzir comentários de código/logs/mensagens de erro internas de programação.
- Redesenhar telas/componentes ou alterar regras de permissão/cota/armazenamento/drag-and-drop.

## Critérios de aceite

- [x] Central de Arquivos, todos os componentes de arquivos/anexos, drawers/modais, hooks/libs relacionados e mensagens/erros restantes exibem textos traduzidos em `pt-BR` e `en`, sem textos visíveis hardcoded remanescentes no front (exceto siglas/identificadores/conteúdo do usuário).
- [x] Upload, download/preview de PDF, pastas, renomear/mover, exclusão individual, vínculos, drag-and-drop, cota/armazenamento, anexos no modal de módulo e estados de loading/erro/vazio/`viewer` continuam funcionando nos dois idiomas e em mobile.
- [x] Datas, números e bytes são formatados conforme o locale ativo; `DELETAR`/confirmações e labels acessíveis (`aria-label`, `title`, `sr-only`) estão traduzidos corretamente.
- [x] Recursos `pt-BR`/`en` com paridade de chaves; testes unitários aplicáveis (`i18n`, `file-drag`, `file-links`, etc.) e varredura de strings passam.
- [x] `npm run build`, `npm run lint` e Prettier passam; `CONTEXT.md` atualizado com cobertura/limitações.

## Arquivos/áreas esperadas

- `apps/web/src/pages/FilesPage.tsx`.
- `apps/web/src/components/files/*` (todos os componentes da Central de Arquivos e anexos).
- `apps/web/src/hooks/{useFiles,useFileLinks,useModuleAttachments}.ts`.
- `apps/web/src/lib/{files,file-drag,file-drawers,file-link-target,features}.ts`.
- `apps/web/src/i18n/locales/{pt-BR,en}.json`/módulos de recurso e `apps/web/tests/i18n.test.ts` (e testes ajustados).
- `apps/web/src` (varredura final de strings remanescentes).
- `CONTEXT.md`.
