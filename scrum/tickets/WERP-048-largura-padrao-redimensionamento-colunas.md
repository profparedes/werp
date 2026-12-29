# WERP-048 — DataTable: largura padrão das colunas e redimensionamento por arraste

- **Fase:** 9 — Pós-MVP: Melhorias de UX, tabelas e dashboard
- **Depende de:** WERP-013, WERP-024, WERP-046
- **Bloqueia:** WERP-053 (reutiliza a mesma tabela com coluna de seleção)
- **Prioridade:** Média

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seções 4 a 7).
- Implemente apenas no front-end (`apps/web`); não altere backend, migrations, endpoints, catálogo, `packages/shared-types` ou o contrato de `hidden_columns`.
- O redimensionamento é **efêmero**: salve a largura somente em estado local da tabela/React. **Não** persista em `localStorage`, `sessionStorage`, `ui-store`, API, configurações do tenant, banco ou query cache.
- Preserve busca, filtros, ordenação, paginação, visibilidade de colunas, estados de loading/erro/vazio, seleção de anexos/ações e acessibilidade (foco visível, `aria-sort`, labels em pt-BR).
- Ao finalizar, **atualize `CONTEXT.md`** com larguras padrão adotadas, comportamento do redimensionamento, acessibilidade, limitações e como testar.
- Execute `npm run build`, `npm run lint`, Prettier nos arquivos alterados e os testes unitários aplicáveis; registre o resultado.

## Objetivo

Corrigir as larguras padrão das colunas das tabelas de módulos para que tenham proporções consistentes na primeira renderização e permitir que o usuário ajuste a largura de qualquer coluna de dados arrastando a borda do cabeçalho, apenas durante aquela visualização da tela, sem salvar nenhum estado.

## Escopo

### Larguras padrão

- Definir larguras padrão determinísticas para as colunas de dados em `apps/web/src/components/modules/module-columns.tsx` (por exemplo via `meta` tipada em `ColumnMeta`, como `defaultWidth`), de acordo com o tipo/conteúdo da coluna do catálogo:
  - `date`: ~128px; `boolean`: ~104px; `number`: ~120px; `select`: ~144px; `text`: ~200px; `reference`: ~220px; `textarea`: ~260px; coluna calculada `__rqs_validity`: ~112px;
  - ajustar os valores finais conforme o catálogo real (ex.: colunas longas como `notes`/`description` podem ser mais largas), documentando a tabela de referência no `CONTEXT.md`.
- Garantir que o `DataTable` aplique essas larguras iniciais de forma consistente, sem colunas espremidas/colapsadas ou com largura excessiva:
  - usar o dimensionamento de colunas do TanStack Table (`columnSizing`/`getSize()` e `<colgroup>`/estilos de largura) com estado interno/inicial, preservando o wrapper de rolagem horizontal interno (`overflow-x-auto`) para tabelas mais largas que a viewport;
  - colunas internas de slot (anexos/extra e ações) continuam compactas (`w-px`/`whitespace-nowrap`), sem largura padrão grande e não redimensionáveis;
  - textos longos continuam legíveis (quebra/truncamento coerente com o comportamento atual) e não empurram a tabela para fora do card.
- A largura padrão deve valer em todas as tabelas que usam o `DataTable` (hoje `ModuleWorkspace`, incluindo novos módulos e o `DataTable` reutilizável).

### Redimensionamento por arraste

- Adicionar alça de redimensionamento na borda direita de cada coluna de dados redimensionável no cabeçalho (`<th>`), com área de toque confortável (hit area maior que a linha visual), cursor `col-resize`, `touch-action: none` e feedback visual sutil no hover/foco.
- Arrastar a alça com mouse/touch/pointer deve atualizar a largura da coluna em tempo real durante o movimento (usar Pointer Events com captura e limpeza em `pointerup`/`pointercancel`/perda de captura), sem selecionar texto acidentalmente e sem disparar a ordenação da coluna ao soltar.
- Largura mínima razoável por coluna (ex.: `72px`) para impedir colapso e permitir reduzir colunas largas; o início do arraste não deve alterar a largura além do delta do ponteiro.
- Acessibilidade: a alça deve ser focável por teclado (`role="separator"`, `aria-orientation="vertical"`, `aria-label` com o nome da coluna, ex.: “Redimensionar coluna Nome”), permitindo ajustar a largura com `ArrowLeft`/`ArrowRight` (incremento consistente, ex.: 16px) e exibir foco visível; `Esc` durante o arraste pode cancelar/restaurar a largura inicial.
- Duplo clique na alça pode restaurar a largura padrão daquela coluna (opcional, se simples de manter).
- Não persistir larguras: ao desmontar a página/trocar de módulo (o `ModulePage` remonta o `ModuleWorkspace` por `module.key`) ou recarregar, a tabela volta às larguras padrão. O estado de colunas visíveis (`columnVisibility`/`hidden_columns`) continua separado e inalterado.

## Fora de escopo

- Salvar larguras por usuário/tenant no backend ou em `hidden_columns`/Configurações.
- Alterações no backend, migrations, endpoints, `packages/shared-types` ou catálogo.
- Novas funcionalidades de tabela (filtros por coluna, virtualização, exportação), redimensionamento de altura de linha ou arrastar/reordenar colunas.
- Exclusão em lote/seleção de linhas (WERP-053) — apenas manter o `DataTable` preparado para receber novas colunas internas sem tratá-las como redimensionáveis.

## Critérios de aceite

- [x] As colunas das tabelas de módulos abrem com larguras padrão consistentes por tipo/conteúdo, legíveis e sem colunas colapsadas; colunas de ações/anexos permanecem compactas.
- [x] É possível redimensionar uma coluna de dados arrastando a borda do cabeçalho (mouse e touch), com largura mínima, sem acionar ordenação nem selecionar texto; teclado também ajusta a largura pela alça focável.
- [x] As larguras alteradas valem somente em memória/na tela atual: recarregar a página ou trocar/voltar de módulo restaura os padrões, sem gravar estado em storage/API/tenant.
- [x] Busca, filtros, ordenação, paginação, visibilidade de colunas, anexos, ações e estados de loading/erro/vazio continuam funcionando; rolagem horizontal permanece interna ao card.
- [x] `npm run build`, `npm run lint`, Prettier e testes unitários aplicáveis passam; `CONTEXT.md` atualizado.

## Arquivos/áreas esperadas

- `apps/web/src/components/data-table/DataTable.tsx` (dimensionamento, `<colgroup>`/larguras, alça acessível, limpeza de estado interno).
- `apps/web/src/components/data-table/` (helpers puros de sizing/largura mínima, se extraídos; augmentação de `ColumnMeta` para largura padrão).
- `apps/web/src/components/modules/module-columns.tsx` (larguras padrão por coluna/tipo, incluindo `__rqs_validity`).
- `apps/web/tests/` (teste unitário de helper puro de sizing, se extraído).
- `CONTEXT.md`.
