# WERP-032 — Navegação "Vinculado a" e vínculo bidirecional

- **Fase:** 3 — Central de Arquivos
- **Depende de:** WERP-030, WERP-031
- **Bloqueia:** WERP-033, WERP-037, WERP-038
- **Prioridade:** Média

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seções 1, 5.3 e 6.3).
- Implemente apenas o escopo deste ticket.
- Ao finalizar, **atualize `CONTEXT.md`** com fluxo bidirecional, rotas de atalho e decisões.
- Execute `npm run build` e `npm run lint` e registre o resultado.

## Objetivo

Completar o acesso bidirecional aos arquivos: ao selecionar um arquivo na Central de Arquivos, exibir a seção "Vinculado a" com os registros vinculados e atalhos para abri-los, e permitir gerenciar vínculos pelo lado do arquivo.

## Escopo

- Na página `/arquivos` (WERP-030), ao selecionar um arquivo, abrir painel de detalhes (drawer lateral ou coluna) com:
  - Metadados e preview (reutilizar `PdfPreviewDrawer`/visualizador de imagem).
  - Seção **"Vinculado a"** consumindo `GET /api/files/{id}/links`, exibindo tipo do módulo (label do catálogo), identificador/rótulo amigável do registro (buscar dados necessários na API Laravel) e botão "Abrir registro".
  - Ação para remover vínculo e ação para vincular o arquivo a outro registro existente (busca por módulo/registro via `FilePicker` invertido ou modal simples de seleção).
- Implementar navegação "Abrir registro": ao clicar, ir para `/modulos/:moduleKey` com o registro destacado/aberto (ex.: query param `?record=<id>` que abre formulário de edição ou drawer de detalhes) e garantir que o ModulePage trate esse parâmetro.
- Atualizar contagens/listas após criar/remover vínculos.
- Tratar registros vinculados que foram soft-deleted (indicar "registro excluído" e permitir remover vínculo).
- Garantir que o fluxo de anexar pela linha da tabela e pela Central de Arquivos use os mesmos componentes/serviços/hooks.

## Fora de escopo

- Histórico/auditoria visual de alterações em arquivos.
- Permissões granulares por arquivo.
- Preview de tipos não suportados.

## Critérios de aceite

- [x] Selecionar arquivo mostra todos os vínculos com rótulos legíveis.
- [x] "Abrir registro" navega para o módulo correto e abre/destaca o registro.
- [x] É possível criar e remover vínculos a partir do painel do arquivo.
- [x] Registros excluídos são tratados sem quebrar a tela.
- [x] `npm run build` e `npm run lint` passam.
- [x] `CONTEXT.md` atualizado.

## Arquivos/áreas esperadas

- `apps/web/src/pages/FilesPage.tsx`, `apps/web/src/components/files/*`, `apps/web/src/pages/ModulePage.tsx`, `apps/web/src/hooks/useFileLinks.ts`, `CONTEXT.md`.
