# WERP-067 — Permissões: aplicar a matriz no front-end (menus, telas, ações e anexos)

- **Fase:** 12 — Pós-MVP: Permissões e controle de acesso
- **Depende de:** WERP-064, WERP-065, WERP-066
- **Bloqueia:** —
- **Prioridade:** Alta

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo, do EPIC WERP-061 e de `architecture.md` (seções 4 a 7).
- Implemente apenas no front-end (`apps/web`); o backend (WERP-064) é a autoridade final — a UI deve apenas ocultar/desabilitar ações sem permissão e tratar `403` com mensagem amigável e revalidação da sessão (`refreshSession`).
- Não enfraquecer regras existentes de `viewer`/admin, i18n, acessibilidade, responsividade, deep links, cota/upload ou fluxos de anexos; usar os helpers de `lib/permissions.ts` (WERP-065) e o estado de sessão (`permissions`).
- Ao finalizar, **atualize `CONTEXT.md`** com o mapa de enforcement por tela/ação, tratamento de `403`, limitações (sem realtime; servidor revalida) e como testar; execute suíte web, `npm run build`, `npm run lint` e Prettier nos arquivos alterados.

## Objetivo

Refletir as permissões efetivas do usuário em todo o front-end: menus e módulos só aparecem/se abre conforme `view`; botões e fluxos de `create`/`update`/`delete` aparecem apenas quando permitidos; recursos de arquivos/anexos, Dashboard/Timeline, Data Book e referências respeitam a matriz; acessos negados são tratados com estados amigáveis e a sessão é atualizada quando o servidor responder `403` por permissão alterada.

## Escopo

### Navegação, rotas e visibilidade de módulos

- `SidebarNav`: exibir apenas módulos habilitados **e** com `view` permitido na matriz (`canViewModule`); se nenhum, mostrar estado vazio compatível; manter “Central de Arquivos” apenas quando `features.files` e `files.view` permitirem (documentar decisão; alternativa é mostrar estado sem permissão na página), “Permissões” somente admin e “Configurações” para todos. Recolhido/mobile preservados.
- `DashboardPage`: ocultar cards/totais/vencimentos de módulos sem `view` (além dos desabilitados); links/atalhos clicáveis apenas para módulos visíveis; manter estados vazios/erro. O backend (WERP-064) já filtra o resumo, reforçar no cliente sem quebrar quando a matriz ainda carrega.
- `ModulePage` (`/modules/:moduleKey`): se o usuário não tiver `view` no módulo (ou recurso inexistente), renderizar estado “Sem permissão” traduzido com link de volta ao Dashboard (sem disparar listagens/CRUD) em vez de tela quebrada; manter estados atuais de módulo desabilitado/inexistente/erro.
- `TimelinePage`: refletir apenas módulos permitidos (API já filtra); não quebrar filtros/estados.
- Referências cruzadas (`ReferenceSelect`, células de referência em `ModuleWorkspace`/`RecordDetailsModal`, `FileLinkedRecordsSection`, `RecordPickerModal`): não transformar em link/abrir detalhes de módulo sem `view`; exibir fallback não clicável quando aplicável; não vazar opções (backend impõe `403`, UI deve degradar com mensagem localizada).

### Ações de CRUD e anexos nos módulos (`ModulePage`, `ModuleWorkspace`, `ModuleFormDialog`, `ModuleAttachmentsSection`, dialogs)

- Substituir `canWriteModule(role)` e usos equivalentes por checagens específicas:
  - botão `+ <Singular>` / abrir criação: exige `create`;
  - ação/abertura de edição de linha e deep link `?record=` (que abre edição): exige `update` (para quem só tem `view`, manter visualização/filtro ou detalhes sem abrir formulário);
  - ação de excluir individual e diálogo de exclusão: exige `delete`;
  - seleção de linhas/bulk delete (`DataTable` selection + barra “Excluir selecionados”): habilitar somente com `delete`; limpar seleção se permissão faltar;
  - `canWrite`/seleção de anexos no `ModuleFormDialog`/`ModuleAttachmentsSection`: adicionar/remover anexos no modo edição exige `update`; no modo criação exige `create` (e o upload/vínculo também depende de `files` conforme política do backend); manter modo somente leitura com nota traduzida;
  - `DataBookExportButton` em Projetos: disponível conforme política atual (leitura/`projects.view`; exportar é leitura — confirmar regra de WERP-064 e refletir).
- Em negativas do servidor (`403`), exibir erro localizado no contexto (formulário/feedback/alerta) e chamar `refreshSession()` para atualizar a matriz/permissões; se a permissão sumiu, a UI recalcula e oculta ações. Evitar loops de refresh em `403` de regra de negócio.

### Central de Arquivos e ações relacionadas

- `FilesPage`, `FileDetailsSheet`, `FolderTree`, `FilePickerModal`, `UploadFilesDialog`, `RenameMoveFileDialog`, `ConfirmDeleteDialog`, `FileAttachmentsDrawer` e demais componentes de arquivos: usar `files` (`view`/`create`/`update`/`delete`) para listar/visualizar/baixar, criar pastas/enviar, renomear/mover/editar, excluir e gerenciar vínculos; ocultar/desabilitar ações sem a permissão correspondente (substituir `canWrite = canWriteModule(role)`).
- Se o usuário não tiver `files.view`, a página `/files` (se acessível) deve mostrar estado “Sem permissão” traduzido em vez de consultar/listar; alinhar com a visibilidade do item na sidebar (WERP-065).
- Botões de anexo nas linhas (`AttachmentCountButton`) podem continuar abrindo visualização/lista para quem tem `view` do módulo; adicionar/remover vínculo exige permissão do módulo (`create`/`update`) e `files` conforme WERP-064; refletir na UI.
- Manter mensagens de cota/erros/upload existentes e i18n.

### Estrutura e helpers

- Evoluir `lib/permissions.ts` com helpers de tela/sessão necessários (ex.: `usePermissions`/`useCan` ou seletores de `useAuthStore`, `canViewModule(user, key)`, `canCreateModule`, etc.) mantendo funções puras testáveis e degradação segura enquanto `permissions` não está disponível.
- `SettingsPage` continua acessível a todos (idioma) e módulos/colunas exclusivos de admin; `AdminRoute`/menu Permissões inalterados.

### Testes e validação

- Ampliar `apps/web/tests/permissions.test.ts` cobrindo todos os cenários de visibilidade/ações (matriz customizada, viewer, admin, recursos `files`, fallback sem matriz) e, se extrair mapeamentos puros (ex.: ações habilitadas por recurso), testá-los.
- Garantir `i18n.test.ts` com novas chaves de estados sem permissão/403; suíte web, `npm run build`, `npm run lint` e Prettier passam.
- Validar manualmente com API + seed: criar/ajustar usuário só `view` em um módulo (não vê botão criar/editar/excluir/anexar, URL direta mostra sem permissão); usuário só `create`; usuário só `view` em arquivos; admin continua vendo tudo; alterar permissão de usuário já logado e confirmar que `403` revalida a sessão/UI; testar pt-BR/en e mobile.

## Fora de escopo

- Alterar backend/Policies/schema/endpoints (WERP-062–064) — apenas ajustes de contrato se comprovadamente necessário, documentados.
- Página de gestão de permissões (WERP-066) ou menu Permissões (WERP-065).
- Permissões por registro/coluna, realtime/WebSocket, gestão de usuários/roles.
- Reescrever visualmente as telas além de adaptar ações/estados de permissão.

## Critérios de aceite

- [ ] Sidebar, Dashboard, Timeline, referências e `ModulePage` respeitam `view` por módulo/recurso; módulo sem permissão não lista dados e mostra estado “Sem permissão” traduzido.
- [ ] Criar, editar, excluir, exclusão em lote, formulários e anexos são exibidos/habilitados somente conforme `create`/`update`/`delete` (e `files` quando aplicável), mantendo modalidade somente leitura para os demais.
- [ ] Central de Arquivos e componentes de arquivos/vínculos respeitam as ações de `files` + módulo; ações sem permissão ficam ocultas/desabilitadas.
- [ ] Respostas `403` exibem mensagem localizada e disparam revalidação da sessão (`refreshSession`), atualizando a matriz sem loop; admin e `viewer`/legado continuam funcionando.
- [ ] Testes unitários/helpers, `i18n`, suíte web, `npm run build`, `npm run lint` e Prettier passam; `CONTEXT.md` atualizado.

## Arquivos/áreas esperadas

- `apps/web/src/lib/permissions.ts` e `apps/web/tests/permissions.test.ts`.
- `apps/web/src/components/layout/SidebarNav.tsx`.
- `apps/web/src/pages/{DashboardPage,ModulePage,TimelinePage,FilesPage,SettingsPage}.tsx`.
- `apps/web/src/components/modules/{ModuleWorkspace,RecordDetailsModal,DataBookExportButton}.tsx`.
- `apps/web/src/components/forms/{ModuleFormDialog,ReferenceSelect}.tsx`.
- `apps/web/src/components/files/*` (pickers, drawers, upload, folders, vínculos, anexos).
- `apps/web/src/components/data-table/*` (se necessário para seleção condicional).
- `apps/web/src/store/auth-store.ts` (refreshSession/tratamento de 403 integrado aos hooks, se necessário).
- `apps/web/src/i18n/locales/{pt-BR,en}.ts` e `CONTEXT.md`.
