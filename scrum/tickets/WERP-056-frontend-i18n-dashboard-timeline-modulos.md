# WERP-056 — Front-end i18n: Dashboard, Timeline e módulos/CRUD/modais

- **Fase:** 10 — Pós-MVP: Internacionalização (i18n)
- **Depende de:** WERP-054, WERP-055
- **Bloqueia:** WERP-057
- **Prioridade:** Alta

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seções 4 a 7).
- Implemente apenas no front-end (`apps/web`) usando `useTranslation`/i18next criados em WERP-054; **não** hardcodar textos em inglês/português fora dos recursos de tradução e não alterar backend/API/contratos além de consumir o catálogo já localizado (WERP-055).
- Manter todos os textos pt-BR existentes equivalentes quando o idioma ativo for `pt-BR`, preservando layout, funcionalidades, permissões, acessibilidade e estados.
- Nos testes/helpers puros existentes, atualizar apenas o necessário para manter paridade de chaves; não quebrar os testes de `timeline`, `record-details`, `reference-labels`, `file-links`, `file-drag` etc.
- Ao finalizar, **atualize `CONTEXT.md`** com namespaces/chaves adicionados, componentes/hooks migrados, decisões de tradução de labels dinâmicos/erros e como testar.
- Execute `npm run build`, `npm run lint`, Prettier nos arquivos alterados e os testes unitários aplicáveis; registre o resultado.

## Objetivo

Traduzir completamente para `pt-BR` e `en` as telas de Dashboard, Timeline e o fluxo de módulos/CRUD (listagem, formulário, detalhes, filtros, exclusão individual/lote, Data Book e mensagens/erros associados), usando o catálogo/API já localizados e os recursos i18next.

## Escopo

### Dashboard

- Migrar todos os textos fixos de `apps/web/src/pages/DashboardPage.tsx` para chaves i18next: título/saudação (“Olá, …”/“Painel”), descrição, seção “Indicadores por módulo” e subtítulos, “N registros ativos”, badges, “Vencimentos” e descrições, “Juntas por status”/status (`Pendentes/Soldadas/Aprovadas/Reprovadas`), “Inspeções por resultado”/resultados (`Aprovadas/Reprovadas/Pendentes`), “Atalhos”, cards de módulos/atalhos (labels vêm do catálogo/API), textos de vencimento (`Vencem em até N dias`, `Vencidas`, `Próximos vencimentos`, `Vencida há N dias`, `Vence hoje`, `Vence em N dias`, `Nenhuma RQS vence…`, `Nenhum certificado…`, `Nenhuma calibração…`, “Mostrando X de Y”), estados de loading/erro/vazio, botões “Tentar novamente”, “Abrir configurações”, “Abrir RQS/inspetores/equipamentos”, `title`/`aria-label` de detalhes, `DashboardSkeleton` (sr-only), erro de carregamento.
- Usar pluralização/interpolação do i18next para contagens e dias (inglês: `1 day`/`N days`, `record`/`records`; português: `dia(s)`, `registro(s)`), sem concatenar fragmentos.
- Ocultação de módulos desativados, abertura do `RecordDetailsModal`, hover/foco e layout de WERP-049 permanecem inalterados.

### Timeline

- Migrar `apps/web/src/pages/TimelinePage.tsx` e `apps/web/src/lib/timeline.ts` para chaves i18next (ou helper que receba `t`/locale): título/descrição, horizonte (`Próximos N dias`), labels/descrições/variantes de buckets (`Vencidos`, `Vencem hoje`, `Próximos`, filtros “Todos” etc.), cards de resumo, filtros de módulo/urgência, “Limpar filtros”, “Atualizando...”, cabeçalhos de colunas (`Data`, `Item`, `Status`, `Urgência`), labels de grupo, status fallback (`—`), mensagens de erro (`describeTimelineError` para 401/422/rede/timeout/API), estados de loading/erro/vazio, textos acessíveis/`title`/`aria-label`.
- Manter `formatDaysRemaining`/chaves de agrupamento estáveis para lógica; traduzir apenas a apresentação. Status de itens vêm do catálogo/API já localizado; usar fallback neutro quando ausente.
- Ajustar `apps/web/tests/timeline.test.ts` para a nova assinatura/expectativas em pt-BR e adicionar casos em inglês para helpers de apresentação (ex.: `formatDaysRemaining`, labels de bucket/horizonte/erro).

### Módulos/CRUD e componentes relacionados

- Migrar todos os textos fixos para i18next:
  - `apps/web/src/pages/ModulePage.tsx` (estados de módulo inexistente/desativado/erro/carregando/títulos);
  - `apps/web/src/components/modules/ModuleWorkspace.tsx` (badges “Módulo”, “Atualizando”, `N registros`, “Somente leitura”, título/descrição dinâmicos do catálogo, botões `+ Singular`, busca/placeholder/aria, filtros, colunas/anexos/ações, feedback de sucesso/erro, estados vazios, paginação, `useDocumentTitle`);
  - `apps/web/src/components/modules/ModuleFilters.tsx` (labels “Filtros”, “Limpar filtros”, selects, opções “Todos/Todas” etc.);
  - `apps/web/src/components/modules/RecordDetailsModal.tsx` (título/descrição/estados “Módulo não encontrado”, “Registro não encontrado ou excluído”, loading, “Tentar novamente”, aviso de módulo desativado, “Ir para a tabela X”, “Fechar”, labels de vigência/valores);
  - `apps/web/src/components/modules/DeleteModuleRecordDialog.tsx` (título, descrição, “Registro:”, dependentes, erros, Cancelar/Excluir/Excluindo..., campo de digitação `DELETAR` da WERP-052 — a palavra-chave `DELETAR` permanece literal, com instrução traduzida);
  - `apps/web/src/components/modules/BulkDeleteModuleRecordsDialog.tsx` e action bar de seleção em `ModuleWorkspace` (WERP-053) — contagem/“selecionados”, “Limpar seleção”, “Excluir selecionados”, confirmação, resumo, erros/resultado parcial;
  - `apps/web/src/components/modules/DataBookExportButton.tsx` (labels, loading, erros, feedback de exportação);
  - `apps/web/src/components/modules/module-columns.tsx` (títulos fixos como “Vigência”, `Abrir detalhes de ...`, placeholders/títulos; usar catálogo localizado/API para labels das colunas);
  - `apps/web/src/components/modules/RqsValidityBadge.tsx` (textos de validade/vencido etc.);
  - `apps/web/src/components/data-table/*` (`DataTable`, `DataTableToolbar`, `DataTablePagination`, `DataTableColumnVisibility`, helpers/visibility): “Colunas”, “Mostrar todas”, busca “Buscar na tabela”/limpar busca, paginação (itens por página, “Mostrando X–Y de N”, “Página A de B”, botões acessíveis), estados loading/erro/vazio/“Tentar novamente”, labels de seleção de linhas (checkbox header/rows), `title` de ordenação, caption padrão;
  - `apps/web/src/components/modules/module-icons.ts`/`lib/permissions` não têm textos visíveis relevantes; se houver, incluir.
- Formulários:
  - `apps/web/src/components/forms/ModuleFormDialog.tsx`: `Novo/Editar registro —`, descrições, “Campos com * são obrigatórios.”, botões Salvar/Criar/Salvar alterações/Cancelar/Concluir/Fechar, “Salvando.../Anexando...”, mensagens de sucesso de criação/anexos, confirmação de descarte (substituir `window.confirm` por texto traduzido), labels “Opcional/Obrigatório”, “Selecione.../Não informado”, estados vazios de campos ocultos, textos de anexos/pendências;
  - `apps/web/src/components/forms/form-values.ts`: mensagens de validação local (obrigatório, data inválida, número inválido, opção inválida etc.) via chaves i18next; testes de `form-values`/helpers se existirem devem continuar passando em pt-BR;
  - `apps/web/src/components/forms/ReferenceSelect.tsx`: placeholder “Buscar...”, “Carregando...”, “Nenhuma opção encontrada”, erros/retry, labels acessíveis, “Limpar seleção”;
  - `apps/web/src/components/modules/ModuleAttachmentsSection.tsx` e demais componentes de anexos usados dentro do modal de módulo podem ficar para WERP-057 se preferir evitar conflito; registrar claramente a divisão no `CONTEXT.md` (não deixar textos sem tradução ao final de WERP-057).
- Hooks/mensagens:
  - traduzir mensagens de erro/feedback exibidas por `hooks/useModuleMutations.ts`, `hooks/useReferenceOptions.ts`, `hooks/useModuleSettings.ts`, `lib/record-details.ts`, `lib/reference-labels.ts` (fallbacks como “Registro excluído”, “Carregando...”) e `lib/module-format.ts`/`lib/labels.ts` onde houver textos visíveis;
  - mensagens de erro específicas da API exibidas diretamente (`ApiError.message`) já virão localizadas de WERP-055; manter fallbacks do front traduzidos.
- Formatação: usar os helpers de locale de WERP-054 (`formatModuleDate`, números, bytes) em vez de `pt-BR` fixo; valores de `module.label/singular_label/column.label/options.label` devem vir do catálogo da API no idioma ativo (não duplicar tradução no front, salvo fallback seguro).

## Fora de escopo

- Alterar backend, endpoints, `ModuleCatalog`, `packages/shared-types` ou formato de datas/valores de API (WERP-055).
- Traduzir Central de Arquivos/componentes `components/files/*`, `FilesPage`, upload/preview/drag-and-drop e mensagens/helpers restantes (WERP-057), exceto textos compartilhados explicitamente necessários para compilar/testar.
- Adicionar novos idiomas, traduzir dados de registros ou mudar regras de negócio/validação.

## Critérios de aceite

- [ ] Dashboard e Timeline exibem todos os seus textos em `pt-BR` e `en` conforme idioma ativo, com pluralização/interpolação corretas e formatação de datas/números coerente; nenhum texto fixo em português/inglês permanece hardcoded nessas telas/helpers.
- [ ] Módulos/CRUD (ModulePage, ModuleWorkspace, filtros, DataTable/paginação/colunas, formulário/validação local/ReferenceSelect, RecordDetailsModal, exclusão individual/lote, Data Book) exibem textos traduzidos nos dois idiomas, mantendo labels de módulos/colunas/opções vindos do catálogo localizado e todos os fluxos/estados funcionando.
- [ ] `DELETAR` continua sendo a palavra literal de confirmação; instruções/avisos e mensagens de erro/feedback estão traduzidos; `aria-label`/`title`/`sr-only` também traduzidos.
- [ ] Recursos `pt-BR`/`en` mantêm paridade de chaves (teste de i18n passa) e os testes unitários existentes/ajustados (`timeline`, `record-details`, `reference-labels`, `delete-confirmation`, etc.) passam.
- [ ] `npm run build`, `npm run lint` e Prettier passam; `CONTEXT.md` atualizado.

## Arquivos/áreas esperadas

- `apps/web/src/pages/{DashboardPage,TimelinePage,ModulePage}.tsx`.
- `apps/web/src/components/modules/{ModuleWorkspace,ModuleFilters,RecordDetailsModal,DeleteModuleRecordDialog,BulkDeleteModuleRecordsDialog,DataBookExportButton,RqsValidityBadge,module-columns}.tsx` (nomes conforme existirem no estado atual).
- `apps/web/src/components/forms/{ModuleFormDialog,ReferenceSelect,form-values}.tsx`/`.ts`.
- `apps/web/src/components/data-table/*`.
- `apps/web/src/lib/{timeline,record-details,reference-labels,labels,module-format}.ts`, hooks de módulos com mensagens visíveis.
- `apps/web/src/i18n/locales/{pt-BR,en}.json`/módulos de recurso, `apps/web/tests/i18n.test.ts`, `apps/web/tests/timeline.test.ts` (e testes ajustados).
- `CONTEXT.md`.
