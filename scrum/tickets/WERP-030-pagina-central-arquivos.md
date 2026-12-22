# WERP-030 — Página Central de Arquivos (/arquivos)

- **Fase:** 3 — Central de Arquivos
- **Depende de:** WERP-008, WERP-011, WERP-029
- **Bloqueia:** WERP-032, WERP-036, WERP-038
- **Prioridade:** Alta

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seções 3, 5.3 e 6.3).
- Implemente apenas o escopo deste ticket.
- Ao finalizar, **atualize `CONTEXT.md`** com funcionalidades da tela, componentes e limitações conhecidas.
- Execute `npm run build` e `npm run lint` e registre o resultado.

## Objetivo

Criar a tela `/arquivos` com navegação por pastas recursivas, upload de arquivos via URL assinada da API Laravel, listagem e ações básicas sobre arquivos e pastas.

## Escopo

- Criar `apps/web/src/pages/FilesPage.tsx` com layout de duas áreas: árvore/lista de pastas à esquerda (ou breadcrumb responsivo) e conteúdo da pasta atual à direita.
- Implementar criação, renomeação e exclusão de pastas conforme API Laravel (WERP-029), com modais/confirmações.
- Listar arquivos da pasta atual com nome, tipo, tamanho, data de upload e ações (visualizar, renomear/mover via `PATCH /api/files/{id}`, excluir).
- Fluxo de upload em lote:
  - Validar tipo/tamanho no cliente antes de solicitar URL.
  - Chamar `POST /api/files/upload-url`, fazer upload direto no storage (PUT/POST conforme URL assinada retornada, com headers), depois `POST /api/files` para confirmar metadados.
  - Exibir progresso/estado por arquivo e mensagens de erro claras; invalidar lista e cota ao final.
- Exibir indicador de uso de armazenamento (se disponível na API/perfil do tenant) e barra de progresso.
- Selecionar arquivo abre detalhes (preview pode ser adicionado em WERP-031/032; nesta tarefa exibir metadados e botão "Abrir" usando URL assinada em nova aba).
- Usar TanStack Query e componentes de UI já criados; responsiva e com estados vazios/loading/erro.

## Fora de escopo

- Visualizador lateral de PDF e vínculos na linha do módulo (WERP-031).
- Seção "Vinculado a" completa (WERP-032).
- Drag-and-drop avançado ou upload resumable.
- Tornar itens de arquivo arrastáveis para o modal de cadastro e pasta automática por módulo (WERP-038).

## Critérios de aceite

- [ ] `/arquivos` lista pastas e arquivos do tenant e permite navegar entre pastas.
- [ ] É possível criar/renomear/excluir pastas e fazer upload de um ou vários arquivos.
- [ ] Metadados e cota são atualizados após upload/exclusão.
- [ ] Erros de upload e cota são exibidos ao usuário.
- [ ] `npm run build` e `npm run lint` passam.
- [ ] `CONTEXT.md` atualizado.

## Arquivos/áreas esperadas

- `apps/web/src/pages/FilesPage.tsx`, `apps/web/src/components/files/*`, `apps/web/src/hooks/useFiles.ts` (e correlatos), `apps/web/src/App.tsx`, `CONTEXT.md`.
