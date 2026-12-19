# WERP-013 — Componente DataTable reutilizável

- **Fase:** 2 — Dados e CRUD
- **Depende de:** WERP-006, WERP-008
- **Bloqueia:** WERP-024, WERP-030, WERP-031
- **Prioridade:** Alta

## Regras obrigatórias para o agente

- Leia a **versão mais recente de `CONTEXT.md`** antes de iniciar este ticket, além deste arquivo e de `architecture.md` (seções 2, 3 e 6.2).
- Implemente apenas o escopo deste ticket.
- Ao finalizar, **atualize `CONTEXT.md`** com API do componente, props, exemplos de uso e pendências.
- Execute `npm run build` e `npm run lint` e registre o resultado.

## Objetivo

Criar a tabela genérica do sistema com TanStack Table v8, preparada para os módulos: busca, ordenação, paginação, visibilidade de colunas e estados de carregamento/vazio/erro.

## Escopo

- Instalar `@tanstack/react-table` em `apps/web`.
- Criar `apps/web/src/components/data-table/DataTable.tsx` genérico e tipado (`DataTableProps<TData>`).
- Recursos mínimos:
  - Renderização de colunas a partir de definições (`ColumnDef`).
  - Busca textual global (client-side, com opção de controle externo).
  - Ordenação por coluna quando habilitada.
  - Paginação client-side (com opção de controle externo/server-side para uso futuro).
  - Estado `columnVisibility` controlável externamente (para receber `hidden_columns` do tenant).
  - Loading skeleton, estado vazio customizável e estado de erro.
  - Densidade/estilo corporativo responsivo com scroll horizontal.
- Criar componente auxiliar de toolbar/controles (busca, botão de colunas visíveis, paginação) sem impor ações de negócio.
- Incluir slot para ações por linha e para conteúdo extra (ex.: ícone de anexos).
- Documentar exemplo de uso mínimo no próprio código (JSDoc) e no `CONTEXT.md`.

## Fora de escopo

- Página de módulo e colunas específicas de negócio (WERP-024).
- Filtros por coluna avançados ou virtualização.
- Backend de paginação/filtros (Laravel implementará nos tickets 019–023).

## Critérios de aceite

- [ ] `DataTable` é reutilizável e tipado com generics.
- [ ] Busca, ordenação, paginação e `columnVisibility` controlada funcionam.
- [ ] Estados de loading, vazio e erro são suportados.
- [ ] Layout funcional em telas menores.
- [ ] `npm run build` e `npm run lint` passam.
- [ ] `CONTEXT.md` atualizado.

## Arquivos/áreas esperadas

- `apps/web/src/components/data-table/*`, `apps/web/package.json`, `CONTEXT.md`.
