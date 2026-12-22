import { useCallback, useMemo, useState, type ReactNode } from "react";
import {
  flexRender,
  getCoreRowModel,
  getFilteredRowModel,
  getPaginationRowModel,
  getSortedRowModel,
  useReactTable,
  type ColumnDef,
  type FilterFnOption,
  type OnChangeFn,
  type PaginationState,
  type Row,
  type RowData,
  type SortingState,
  type VisibilityState,
} from "@tanstack/react-table";
import { ArrowDown, ArrowUp, ChevronsUpDown, CircleAlert, Inbox, RefreshCw } from "lucide-react";

import { Button } from "@/components/ui/button";
import { cn } from "@/lib/utils";

import { DataTablePagination } from "./DataTablePagination";
import { DataTableToolbar } from "./DataTableToolbar";

/** Identificador interno da coluna de conteúdo extra (slot `renderRowExtra`). */
const EXTRA_COLUMN_ID = "__data_table_extra";
/** Identificador interno da coluna de ações por linha (slot `renderRowActions`). */
const ACTIONS_COLUMN_ID = "__data_table_actions";

const SKELETON_WIDTHS = ["w-24", "w-36", "w-20", "w-28", "w-16", "w-32"] as const;

const EMPTY_SORTING: SortingState = [];
const EMPTY_VISIBILITY: VisibilityState = {};

/**
 * Coluna do `DataTable`. O segundo genérico do TanStack é `any` porque cada
 * coluna pode ter um tipo de valor diferente (string, número, data, etc.).
 */
// eslint-disable-next-line @typescript-eslint/no-explicit-any -- TValue varia por coluna (padrão recomendado pelo TanStack Table para coleções heterogêneas).
export type DataTableColumn<TData extends RowData> = ColumnDef<TData, any>;

export type DataTableDensity = "comfortable" | "compact";

/** Erro exibido pelo estado de erro: `Error` (ex.: `ApiError`) ou mensagem pronta. */
export type DataTableError = string | Error | null;

export interface DataTableProps<TData extends RowData> {
  /** Definições de coluna do TanStack Table v8 (`ColumnDef`). */
  columns: DataTableColumn<TData>[];
  /** Linhas da página atual (client-side ou já paginadas pelo servidor). */
  data: TData[];

  /** Texto do `<caption>` (visualmente oculto, lido por leitores de tela). */
  caption?: string;
  /** Identificador estável de linha (padrão do TanStack: índice). */
  getRowId?: (originalRow: TData, index: number, parent?: Row<TData>) => string;

  // Busca textual global
  /** Habilita filtro global e campo de busca na toolbar (padrão: `true`). */
  searchable?: boolean;
  searchPlaceholder?: string;
  searchAriaLabel?: string;
  /** Valor controlado da busca global. Use junto com `onGlobalFilterChange`. */
  globalFilter?: string;
  /** Recebe o próximo valor da busca (já resolvido, sem updater). */
  onGlobalFilterChange?: (value: string) => void;
  /** Valor inicial da busca quando não controlada. */
  initialGlobalFilter?: string;
  /** Função de filtro global (padrão: `"includesString"`). */
  globalFilterFn?: FilterFnOption<TData>;

  // Ordenação
  /** Habilita ordenação por clique no cabeçalho (padrão: `true`). */
  enableSorting?: boolean;
  /** Estado de ordenação controlado externamente (ex.: server-side). */
  sorting?: SortingState;
  onSortingChange?: (sorting: SortingState) => void;
  initialSorting?: SortingState;
  /** Não aplica ordenação client-side (para ordenação no servidor). */
  manualSorting?: boolean;

  // Paginação
  /** Estado de paginação controlado externamente (ex.: server-side). */
  pagination?: PaginationState;
  onPaginationChange?: (pagination: PaginationState) => void;
  /** Tamanho inicial da página (padrão: `10`). */
  initialPageSize?: number;
  /** Tamanhos oferecidos no seletor (padrão: `10, 25, 50, 100`). */
  pageSizeOptions?: readonly number[];
  /** Exibe o rodapé de paginação (padrão: `true`). */
  showPagination?: boolean;
  /** Não pagina client-side; `data` já é a página atual (server-side). */
  manualPagination?: boolean;
  /** Total de páginas quando `manualPagination` está ativo (ou `-1` se desconhecido). */
  pageCount?: number;
  /** Total de registros para exibição (usado com `manualPagination`). */
  rowCount?: number;
  /** Não filtra client-side (para busca/filtros no servidor). */
  manualFiltering?: boolean;

  // Visibilidade de colunas
  /**
   * Visibilidade controlada externamente — pronta para receber
   * `hidden_columns` do tenant convertido por `visibilityFromHiddenColumns`.
   */
  columnVisibility?: VisibilityState;
  onColumnVisibilityChange?: (visibility: VisibilityState) => void;
  /** Visibilidade inicial quando não controlada (ex.: colunas ocultas do tenant). */
  initialColumnVisibility?: VisibilityState;
  /** Exibe o botão de colunas ocultáveis na toolbar (padrão: `true`). */
  showColumnVisibility?: boolean;
  columnsButtonLabel?: string;

  // Estados
  /** Exibe linhas de skeleton no corpo da tabela. */
  isLoading?: boolean;
  /** Quantidade de linhas do skeleton (padrão: `5`). */
  loadingRowCount?: number;
  /** Texto para leitores de tela durante o carregamento. */
  loadingMessage?: string;
  /** Erro de carregamento: `Error`/`ApiError` (usa `message`) ou string. */
  error?: DataTableError;
  /** Exibe o botão "Tentar novamente" no estado de erro. */
  onRetry?: () => void;
  retryLabel?: string;
  /** Estado vazio customizado (substitui título/descrição/ícone padrão). */
  emptyState?: ReactNode;
  emptyTitle?: string;
  emptyDescription?: string;

  // Slots de linha
  /** Conteúdo extra por linha (ex.: ícone/contagem de anexos). */
  renderRowExtra?: (row: Row<TData>) => ReactNode;
  /** Texto acessível do cabeçalho da coluna de conteúdo extra. */
  extraColumnLabel?: string;
  /** Ações por linha (ex.: editar/excluir). O componente não impõe ações. */
  renderRowActions?: (row: Row<TData>) => ReactNode;
  rowActionsHeader?: ReactNode;

  // Toolbar e estilo
  /** Ações extras na toolbar (ex.: botão "Novo registro"). */
  toolbarActions?: ReactNode;
  /** Filtros extras da toolbar (ex.: selects de status do módulo). */
  toolbarFilters?: ReactNode;
  getRowClassName?: (row: Row<TData>) => string;
  /** Densidade das células: `"comfortable"` (padrão) ou `"compact"`. */
  density?: DataTableDensity;
  className?: string;
  tableClassName?: string;
  toolbarClassName?: string;
}

function applyUpdater<T>(updater: T | ((previous: T) => T), previous: T): T {
  return typeof updater === "function" ? (updater as (previous: T) => T)(previous) : updater;
}

/**
 * Estado que aceita controle externo (valor + callback com o próximo valor) ou
 * estado interno. Converte os updaters do TanStack em valores prontos.
 */
function useControllableTableState<T>(
  controlled: T | undefined,
  onChange: ((value: T) => void) | undefined,
  defaultValue: T,
): [T, OnChangeFn<T>] {
  const [internalValue, setInternalValue] = useState<T>(defaultValue);
  const value = controlled ?? internalValue;

  const handleChange = useCallback<OnChangeFn<T>>(
    (updater) => {
      const nextValue = applyUpdater(updater, value);

      if (controlled === undefined) {
        setInternalValue(nextValue);
      }

      onChange?.(nextValue);
    },
    [controlled, onChange, value],
  );

  return [value, handleChange];
}

/**
 * Tabela genérica e reutilizável do WERP (TanStack Table v8).
 *
 * Recursos: busca textual global, ordenação por coluna, paginação client-side
 * (ou controlada/server-side), visibilidade de colunas controlável
 * externamente, estados de carregamento/vazio/erro, scroll horizontal
 * responsivo, densidade configurável e slots para ações/conteúdo extra por
 * linha e ações na toolbar — sem impor regras ou ações de negócio.
 *
 * @example
 * ```tsx
 * import type { ColumnDef } from "@tanstack/react-table";
 * import { DataTable, visibilityFromHiddenColumns } from "@/components/data-table";
 *
 * interface EmpresaRow {
 *   id: string;
 *   name: string;
 *   type: string;
 *   email: string | null;
 *   notes: string | null;
 *   attachments: number;
 * }
 *
 * const columns: ColumnDef<EmpresaRow>[] = [
 *   { accessorKey: "name", header: "Nome", meta: { label: "Nome" } },
 *   { accessorKey: "type", header: "Tipo", meta: { label: "Tipo" } },
 *   { accessorKey: "email", header: "E-mail", meta: { label: "E-mail" } },
 *   { accessorKey: "notes", header: "Observações", meta: { label: "Observações" } },
 * ];
 *
 * <DataTable
 *   columns={columns}
 *   data={empresas}
 *   caption="Empresas cadastradas"
 *   initialColumnVisibility={visibilityFromHiddenColumns(module.hidden_columns)}
 *   isLoading={isPending}
 *   error={error}
 *   onRetry={() => void refetch()}
 *   renderRowExtra={(row) => <span>{row.original.attachments} anexos</span>}
 *   renderRowActions={(row) => <Button onClick={() => edit(row.original)}>Editar</Button>}
 *   toolbarActions={<Button>Novo registro</Button>}
 * />
 *
 * // Controle externo da visibilidade (o menu de colunas atualiza o estado):
 * const [visibility, setVisibility] = useState(() =>
 *   visibilityFromHiddenColumns(module.hidden_columns),
 * );
 * <DataTable
 *   columns={columns}
 *   data={empresas}
 *   columnVisibility={visibility}
 *   onColumnVisibilityChange={setVisibility}
 * />
 *
 * // Paginação server-side (quando a API expuser paginação — WERP-019+):
 * const pageCount = Math.ceil(response.meta.total / pagination.pageSize);
 * <DataTable
 *   columns={columns}
 *   data={response.data}
 *   manualPagination
 *   pageCount={pageCount}
 *   rowCount={response.meta.total}
 *   pagination={pagination}
 *   onPaginationChange={setPagination}
 * />
 * ```
 */
export function DataTable<TData extends RowData>({
  columns,
  data,
  caption = "Tabela de dados",
  getRowId,
  searchable = true,
  searchPlaceholder,
  searchAriaLabel,
  globalFilter: globalFilterProp,
  onGlobalFilterChange,
  initialGlobalFilter = "",
  globalFilterFn = "includesString",
  enableSorting = true,
  sorting: sortingProp,
  onSortingChange,
  initialSorting,
  manualSorting = false,
  pagination: paginationProp,
  onPaginationChange,
  initialPageSize = 10,
  pageSizeOptions,
  showPagination = true,
  manualPagination = false,
  pageCount,
  rowCount,
  manualFiltering = false,
  columnVisibility: columnVisibilityProp,
  onColumnVisibilityChange,
  initialColumnVisibility,
  showColumnVisibility = true,
  columnsButtonLabel,
  isLoading = false,
  loadingRowCount = 5,
  loadingMessage = "Carregando dados...",
  error,
  onRetry,
  retryLabel,
  emptyState,
  emptyTitle,
  emptyDescription,
  renderRowExtra,
  extraColumnLabel = "Conteúdo extra",
  renderRowActions,
  rowActionsHeader = "Ações",
  toolbarActions,
  toolbarFilters,
  getRowClassName,
  density = "comfortable",
  className,
  tableClassName,
  toolbarClassName,
}: DataTableProps<TData>) {
  const [globalFilter, setGlobalFilter] = useControllableTableState<string>(
    globalFilterProp,
    onGlobalFilterChange,
    initialGlobalFilter,
  );
  const [sorting, setSorting] = useControllableTableState<SortingState>(
    sortingProp,
    onSortingChange,
    initialSorting ?? EMPTY_SORTING,
  );
  const [pagination, setPagination] = useControllableTableState<PaginationState>(
    paginationProp,
    onPaginationChange,
    { pageIndex: 0, pageSize: initialPageSize },
  );
  const [columnVisibility, setColumnVisibility] = useControllableTableState<VisibilityState>(
    columnVisibilityProp,
    onColumnVisibilityChange,
    initialColumnVisibility ?? EMPTY_VISIBILITY,
  );

  // Colunas internas (ações/conteúdo extra) nunca podem ser ocultadas e não
  // devem vazar para o estado controlado externamente (ex.: `hidden_columns`).
  const handleColumnVisibilityChange = useCallback<OnChangeFn<VisibilityState>>(
    (updater) => {
      const next = applyUpdater(updater, columnVisibility);

      if (EXTRA_COLUMN_ID in next || ACTIONS_COLUMN_ID in next) {
        const cleaned: VisibilityState = { ...next };
        delete cleaned[EXTRA_COLUMN_ID];
        delete cleaned[ACTIONS_COLUMN_ID];
        setColumnVisibility(cleaned);
        return;
      }

      setColumnVisibility(next);
    },
    [columnVisibility, setColumnVisibility],
  );

  const tableColumns = useMemo<DataTableColumn<TData>[]>(() => {
    const nextColumns: DataTableColumn<TData>[] = [];

    if (renderRowExtra) {
      nextColumns.push({
        id: EXTRA_COLUMN_ID,
        header: () => <span className="sr-only">{extraColumnLabel}</span>,
        cell: ({ row }) => renderRowExtra(row),
        enableSorting: false,
        enableHiding: false,
        enableGlobalFilter: false,
        enableColumnFilter: false,
      });
    }

    nextColumns.push(...columns);

    if (renderRowActions) {
      nextColumns.push({
        id: ACTIONS_COLUMN_ID,
        header: () => rowActionsHeader,
        cell: ({ row }) => renderRowActions(row),
        enableSorting: false,
        enableHiding: false,
        enableGlobalFilter: false,
        enableColumnFilter: false,
      });
    }

    return nextColumns;
  }, [columns, renderRowExtra, renderRowActions, extraColumnLabel, rowActionsHeader]);

  const effectiveColumnVisibility = useMemo<VisibilityState>(() => {
    if (!renderRowExtra && !renderRowActions) return columnVisibility;

    return {
      ...columnVisibility,
      ...(renderRowExtra ? { [EXTRA_COLUMN_ID]: true } : {}),
      ...(renderRowActions ? { [ACTIONS_COLUMN_ID]: true } : {}),
    };
  }, [columnVisibility, renderRowExtra, renderRowActions]);

  const table = useReactTable({
    data,
    columns: tableColumns,
    state: {
      sorting,
      globalFilter,
      pagination,
      columnVisibility: effectiveColumnVisibility,
    },
    onSortingChange: setSorting,
    onGlobalFilterChange: setGlobalFilter,
    onPaginationChange: setPagination,
    onColumnVisibilityChange: handleColumnVisibilityChange,
    enableSorting,
    enableGlobalFilter: searchable,
    globalFilterFn,
    manualSorting,
    manualFiltering,
    manualPagination,
    pageCount,
    rowCount,
    getRowId,
    getCoreRowModel: getCoreRowModel(),
    getFilteredRowModel: getFilteredRowModel(),
    getSortedRowModel: getSortedRowModel(),
    getPaginationRowModel: getPaginationRowModel(),
  });

  const rows = table.getRowModel().rows;
  const visibleColumnCount = Math.max(table.getVisibleLeafColumns().length, 1);
  const hasActiveSearch = String(table.getState().globalFilter ?? "").trim().length > 0;
  const hasError = error instanceof Error || (typeof error === "string" && error.length > 0);
  const errorMessage =
    error instanceof Error ? error.message.trim() : typeof error === "string" ? error.trim() : "";
  const hasHideableColumns = table.getAllLeafColumns().some((column) => column.getCanHide());
  const showToolbar =
    searchable ||
    Boolean(toolbarActions) ||
    Boolean(toolbarFilters) ||
    (showColumnVisibility && hasHideableColumns);
  const showPaginationFooter = showPagination && !isLoading && !hasError && rows.length > 0;
  const skeletonRowCount = Math.max(1, loadingRowCount);

  const headerCellPadding = density === "compact" ? "h-9 px-3" : "h-10 px-3 sm:px-4";
  const bodyCellPadding = density === "compact" ? "px-3 py-1.5" : "px-3 py-2.5 sm:px-4";

  const resolvedEmptyTitle =
    emptyTitle ?? (hasActiveSearch ? "Nenhum resultado encontrado" : "Nenhum registro encontrado");
  const resolvedEmptyDescription =
    emptyDescription ??
    (hasActiveSearch
      ? "Tente ajustar os termos da busca ou limpar o filtro."
      : "Ainda não há dados para exibir nesta tabela.");

  return (
    <div
      className={cn(
        "overflow-hidden rounded-xl border bg-card text-card-foreground shadow-xs",
        className,
      )}
      aria-busy={isLoading || undefined}
    >
      {isLoading && (
        <span role="status" className="sr-only">
          {loadingMessage}
        </span>
      )}

      {showToolbar && (
        <DataTableToolbar
          table={table}
          searchable={searchable}
          searchPlaceholder={searchPlaceholder}
          searchAriaLabel={searchAriaLabel}
          showColumnVisibility={showColumnVisibility}
          columnsButtonLabel={columnsButtonLabel}
          toolbarActions={toolbarActions}
          toolbarFilters={toolbarFilters}
          className={toolbarClassName}
        />
      )}

      <div className="relative w-full overflow-x-auto">
        <table className={cn("w-full border-collapse text-left text-sm", tableClassName)}>
          <caption className="sr-only">{caption}</caption>

          <thead className="border-b bg-muted/50">
            {table.getHeaderGroups().map((headerGroup) => (
              <tr key={headerGroup.id}>
                {headerGroup.headers.map((header) => {
                  const canSort = header.column.getCanSort();
                  const sorted = header.column.getIsSorted();
                  const isActions = header.column.id === ACTIONS_COLUMN_ID;
                  const isExtra = header.column.id === EXTRA_COLUMN_ID;

                  return (
                    <th
                      key={header.id}
                      scope="col"
                      aria-sort={
                        canSort
                          ? sorted === "asc"
                            ? "ascending"
                            : sorted === "desc"
                              ? "descending"
                              : "none"
                          : undefined
                      }
                      className={cn(
                        "text-left align-middle text-xs font-semibold tracking-wide whitespace-nowrap text-muted-foreground uppercase",
                        headerCellPadding,
                        isActions && "text-right",
                        isExtra && "w-px",
                      )}
                    >
                      {header.isPlaceholder ? null : canSort ? (
                        <button
                          type="button"
                          onClick={header.column.getToggleSortingHandler()}
                          title="Clique para ordenar"
                          className="inline-flex cursor-pointer items-center gap-1.5 rounded-sm outline-none transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring/50"
                        >
                          {flexRender(header.column.columnDef.header, header.getContext())}
                          {sorted === "asc" ? (
                            <ArrowUp className="size-3.5 shrink-0" aria-hidden="true" />
                          ) : sorted === "desc" ? (
                            <ArrowDown className="size-3.5 shrink-0" aria-hidden="true" />
                          ) : (
                            <ChevronsUpDown
                              className="size-3.5 shrink-0 opacity-50"
                              aria-hidden="true"
                            />
                          )}
                        </button>
                      ) : (
                        <span className="inline-flex items-center gap-1.5">
                          {flexRender(header.column.columnDef.header, header.getContext())}
                        </span>
                      )}
                    </th>
                  );
                })}
              </tr>
            ))}
          </thead>

          <tbody className="divide-y">
            {isLoading ? (
              Array.from({ length: skeletonRowCount }).map((_, rowIndex) => (
                <tr key={`skeleton-row-${rowIndex}`} aria-hidden="true">
                  {Array.from({ length: visibleColumnCount }).map((__, columnIndex) => (
                    <td
                      key={`skeleton-cell-${rowIndex}-${columnIndex}`}
                      className={bodyCellPadding}
                    >
                      <div
                        className={cn(
                          "h-3.5 animate-pulse rounded bg-muted",
                          SKELETON_WIDTHS[columnIndex % SKELETON_WIDTHS.length],
                        )}
                      />
                    </td>
                  ))}
                </tr>
              ))
            ) : hasError ? (
              <tr>
                <td colSpan={visibleColumnCount} className="px-4 py-12 text-center">
                  <div role="alert" className="flex flex-col items-center justify-center gap-2">
                    <span className="flex size-10 items-center justify-center rounded-full bg-destructive/10 text-destructive">
                      <CircleAlert className="size-5" aria-hidden="true" />
                    </span>
                    <p className="text-sm font-medium text-foreground">
                      Não foi possível carregar os dados
                    </p>
                    <p className="max-w-md text-xs text-muted-foreground">
                      {errorMessage || "Ocorreu um erro ao buscar os registros. Tente novamente."}
                    </p>
                    {onRetry && (
                      <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={onRetry}
                        className="mt-1"
                      >
                        <RefreshCw aria-hidden="true" />
                        {retryLabel ?? "Tentar novamente"}
                      </Button>
                    )}
                  </div>
                </td>
              </tr>
            ) : rows.length === 0 ? (
              <tr>
                <td colSpan={visibleColumnCount} className="px-4 py-12 text-center">
                  {emptyState ?? (
                    <div className="flex flex-col items-center justify-center gap-2">
                      <span className="flex size-10 items-center justify-center rounded-full bg-muted text-muted-foreground">
                        <Inbox className="size-5" aria-hidden="true" />
                      </span>
                      <p className="text-sm font-medium text-foreground">{resolvedEmptyTitle}</p>
                      <p className="max-w-sm text-xs text-muted-foreground">
                        {resolvedEmptyDescription}
                      </p>
                    </div>
                  )}
                </td>
              </tr>
            ) : (
              rows.map((row) => (
                <tr
                  key={row.id}
                  className={cn("transition-colors hover:bg-muted/40", getRowClassName?.(row))}
                >
                  {row.getVisibleCells().map((cell) => {
                    const isActions = cell.column.id === ACTIONS_COLUMN_ID;
                    const isExtra = cell.column.id === EXTRA_COLUMN_ID;

                    return (
                      <td
                        key={cell.id}
                        className={cn(
                          "align-middle text-sm",
                          bodyCellPadding,
                          isActions && "w-px whitespace-nowrap text-right",
                          isExtra && "w-px whitespace-nowrap",
                        )}
                      >
                        {flexRender(cell.column.columnDef.cell, cell.getContext())}
                      </td>
                    );
                  })}
                </tr>
              ))
            )}
          </tbody>
        </table>
      </div>

      {showPaginationFooter && (
        <DataTablePagination table={table} pageSizeOptions={pageSizeOptions} showPageSizeSelector />
      )}
    </div>
  );
}
