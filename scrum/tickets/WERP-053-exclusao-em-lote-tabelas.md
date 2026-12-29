# WERP-053 — Exclusão em lote (bulk delete) nas tabelas de módulos

- **Fase:** 9 — Pós-MVP: Melhorias de UX, tabelas e dashboard
- **Depende de:** WERP-024, WERP-048, WERP-052
- **Bloqueia:** —
- **Prioridade:** Média

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seções 4 a 7).
- Implemente apenas no front-end (`apps/web`) reutilizando os endpoints `DELETE /api/<resource>/{id}` existentes; **não** criar endpoint de lote, migration ou alteração no backend. Cada exclusão individual continua sujeita às regras atuais (permissão, `409` com dependentes, soft delete e auditoria).
- Disponível somente para perfis com escrita (`writable`/`canWriteModule`); `viewer` não vê checkboxes nem barra de ações. Preserve o botão de editar/excluir individual, anexos, filtros, busca, ordenação, paginação, deep link e modal de detalhes.
- Reutilize o campo/helper de confirmação por digitação de **“DELETAR”** criado em WERP-052 na confirmação da exclusão em lote.
- Preserve acessibilidade (checkboxes com labels/estado, `indeterminate` no selecionar todos, foco visível, barra/avisos com texto além de cor, diálogo Radix com foco/Esc/retorno) e responsividade.
- Ao finalizar, **atualize `CONTEXT.md`** com seleção, barra de ações, diálogo de confirmação, estratégia de chamadas/resultados parciais, invalidação de cache, arquivos e como testar.
- Execute `npm run build`, `npm run lint`, Prettier nos arquivos alterados e os testes unitários aplicáveis; registre o resultado.

## Objetivo

Permitir selecionar várias linhas na tabela de um módulo com checkboxes e excluir os registros selecionados de uma vez, com uma action bar que aparece ao selecionar mais de uma linha, confirmação por digitação de “DELETAR” e tratamento claro de sucesso total/parcial.

## Escopo

### Seleção de linhas no `DataTable`

- Estender o `DataTable` (`apps/web/src/components/data-table/DataTable.tsx`) com suporte opcional a seleção de linhas:
  - novas props (seguindo o padrão controlável do componente), ex.: `enableRowSelection?: boolean`, `rowSelection?: RowSelectionState`, `onRowSelectionChange?: (selection: RowSelectionState) => void` e `rowSelectionLabel?: (row: Row<TData>) => string` para `aria-label` acessível de cada linha;
  - criar coluna interna de seleção (ex.: `__data_table_select`, primeira coluna, `enableSorting/enableHiding/enableGlobalFilter/enableColumnFilter: false`, largura compacta `w-px`), sem vazar para `columnVisibility`/`hidden_columns` (incluir no cleanup de colunas internas como já ocorre com `__data_table_extra`/`__data_table_actions`) e sem redimensionamento (WERP-048);
  - checkbox por linha com estado marcado/desmarcado, foco visível e `aria-label` (ex.: “Selecionar <registro>”); marcar/desmarcar uma linha atualiza a seleção controlada;
  - checkbox no cabeçalho para selecionar/desmarcar **todas as linhas visíveis da página atual**, com estado `indeterminate` quando só parte está selecionada, `aria-label` claro e oculto quando não há linhas/estado de loading/erro/vazio;
  - manter skeleton/empty/error com contagem correta de colunas visíveis;
  - quando `enableRowSelection` for falso/ausente, a tabela se comporta exatamente como hoje (nenhuma coluna/checkbox extra).
- Criar componente `Checkbox` reutilizável em `apps/web/src/components/ui/` (ou implementação equivalente) com foco visível, suporte a `indeterminate` via ref e tamanho adequado para toque.

### Seleção e action bar em `ModuleWorkspace`

- Em `ModuleWorkspace`, manter `rowSelection` controlado, ativo apenas quando `writable`:
  - limpar a seleção ao mudar módulo, busca, filtros, ordenação, pagina ou após exclusão bem-sucedida (não manter seleção invisível de outra página/filtro); remover apenas os ids efetivamente excluídos em caso de sucesso parcial;
  - usar um rótulo amigável por linha (ex.: `formatReferenceLabel`/id curto) no `aria-label` dos checkboxes.
- Action bar de exclusão:
  - renderizar uma barra visível quando houver **mais de uma linha selecionada** (`> 1`), posicionada de forma clara acima da tabela (entre os avisos/feedback e o `DataTable`, ou dentro do card com destaque), com `role="region"`/`aria-live="polite"` e `aria-label` adequado;
  - exibir contagem (“N selecionados”), botão **“Excluir selecionados”** (`variant="destructive"`, ícone `Trash2`) e botão **“Limpar seleção”**;
  - com 0 ou 1 selecionado a barra não aparece (linha única continua usando a ação individual existente); a seleção de 1 linha pode permanecer marcada;
  - em mobile a barra quebra linha sem overflow.

### Modal de exclusão em lote

- Criar `BulkDeleteModuleRecordsDialog` (em `apps/web/src/components/modules/`) ou equivalente controlado por `open`/`onOpenChange`/`module`/`records` selecionados/`isPending`/resultado/erro:
  - título/descrição informando quantos registros de `<módulo>` serão excluídos e que a ação é soft delete/irreversível pela interface;
  - listar resumidamente os registros selecionados (ex.: até 5 rótulos amigáveis + “e mais N”), evitando listas gigantes;
  - exigir digitação de **“DELETAR”** (componente/helper de WERP-052) para habilitar o botão destrutivo “Excluir N registros”; botão desabilitado enquanto inválido ou `isPending`;
  - resetar o texto ao abrir/fechar/trocar seleção e bloquear fechamento por X/Esc/backdrop/Cancelar durante o envio;
  - exibir loading/“Excluindo...” enquanto processa, sem duplicar cliques.

### Estratégia de exclusão e resultados parciais

- Em `apps/web/src/hooks/useModuleMutations.ts`, adicionar uma mutation de exclusão em lote (ex.: `removeMany`/`bulkRemove`) que receba `ids: string[]` e chame o `DELETE` existente (`moduleRecordPath(module, id)`) para cada id:
  - executar de forma sequencial/controlada (evitar rajada desnecessária; ex.: `for...of` com `try/catch` por item), acumulando `deletedIds` e `failures: { id, error }[]` sem abortar os demais quando um item falhar;
  - invalidar os caches relevantes uma única vez ao final (no mínimo `queryKeys.modules.root(module.key)` e `queryKeys.timeline.all`, como a exclusão individual; opcionalmente `queryKeys.dashboard.indicators()` para refletir contadores);
  - preservar o formato de erro por item (`ApiError`, incluindo `409` com dependentes) para exibição amigável.
- No `ModuleWorkspace`:
  - ao confirmar, chamar a mutation em lote com os ids selecionados; ao concluir sem falhas, fechar o modal, limpar seleção e mostrar feedback de sucesso (“N registros de <singular> excluídos com sucesso.”); se a página atual ficar vazia e `pageIndex > 0`, ajustar a página (como na exclusão individual);
  - em falha total ou parcial, **manter o modal aberto** exibindo os itens que falharam com a mensagem amigável (ex.: dependentes de `409`), remover da seleção os ids efetivamente excluídos, manter selecionados os que falharam e permitir fechar o modal depois; se todos falharem, nada é removido da seleção;
  - não exibir sucesso enganoso quando houver falhas; fornecer feedback/resumo claro na tela ao fechar o modal se parte foi excluída (`X excluídos, Y não puderam ser excluídos`) e permitir tentar novamente;
  - durante o processamento, a tabela/ação deve impedir nova exclusão concorrente (botões desabilitados).

## Fora de escopo

- Backend, endpoint de bulk delete, transação atômica no servidor, migrations ou alteração de `409`/auditoria.
- Seleção persistente entre páginas/filtros ou seleção global de toda a consulta (“selecionar todos os N resultados do servidor”).
- Bulk edit, bulk export ou exclusão em lote na Central de Arquivos/Timeline.
- Aplicar digitação de “DELETAR” a outros modais além do lote (fora de WERP-052).

## Critérios de aceite

- [ ] Em tabelas de módulos com perfil de escrita, cada linha tem checkbox e o cabeçalho seleciona/desmarca todas as linhas visíveis da página (com `indeterminate` parcial); `viewer` não vê seleção nem barra.
- [ ] A action bar aparece somente quando mais de uma linha está selecionada, mostra a contagem e oferece “Limpar seleção” e “Excluir selecionados”; em mobile não há overflow.
- [ ] O modal de exclusão em lote lista o resumo dos selecionados, só habilita o botão após digitar `DELETAR`, mostra loading e impede fechamento/duplo envio durante o processamento.
- [ ] Exclusões usam os endpoints `DELETE` existentes; sucesso total fecha o modal, limpa seleção, atualiza lista/Timeline e mostra feedback; falha parcial mantém o modal com erros por item (ex.: `409` com dependentes), remove os excluídos e mantém os que falharam selecionados, sem perder o restante da tabela.
- [ ] Seleção é limpa ao mudar busca/filtros/ordenação/paginação/módulo e a tabela mantém colunas/anexos/ações/filtros/estados existentes; coluna de seleção não vaza para `hidden_columns` nem é redimensionável.
- [ ] `npm run build`, `npm run lint`, Prettier e testes unitários aplicáveis passam; `CONTEXT.md` atualizado.

## Arquivos/áreas esperadas

- `apps/web/src/components/data-table/DataTable.tsx` (seleção opcional, coluna interna, checkboxes, cleanup de colunas internas).
- `apps/web/src/components/ui/checkbox.tsx` (novo, se criado) ou equivalente.
- `apps/web/src/components/modules/ModuleWorkspace.tsx` (estado de seleção, action bar, integração do modal, feedback/paginação).
- `apps/web/src/components/modules/BulkDeleteModuleRecordsDialog.tsx` (novo).
- `apps/web/src/hooks/useModuleMutations.ts` (mutation de exclusão em lote reutilizando `DELETE` existente).
- Helper/componente de WERP-052 (`delete-confirmation`/campo de digitação) e, se extraído, helper/teste de resumo de resultados em `apps/web/src/lib/`/`apps/web/tests/`.
- `CONTEXT.md`.
