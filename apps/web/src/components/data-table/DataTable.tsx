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
  type RowSelectionState,
  type SortingState,
  type VisibilityState,
} from "@tanstack/react-table";
import { ArrowDown, ArrowUp, ChevronsUpDown, CircleAlert, Inbox, RefreshCw } from "lucide-react";
import { useTranslation } from "react-i18next";

import { Button } from "@/components/ui/button";
import { Checkbox } from "@/components/ui/checkbox";
import { cn } from "@/lib/utils";

import { ColumnResizeHandle } from "./ColumnResizeHandle";
import { DataTablePagination } from "./DataTablePagination";
import { DataTableToolbar } from "./DataTableToolbar";
import { isInternalDataTableColumn, resolveColumnLabel, resolveDefaultColumnWidth } from "./sizing";

/** Internal ID for the extra-content column (slot `renderRowExtra`). */
const EXTRA_COLUMN_ID = "__data_table_extra";
/** Internal ID for the per-row actions column (slot `renderRowActions`). */
const ACTIONS_COLUMN_ID = "__data_table_actions";
/** Internal ID for the optional row selection checkbox column. */
const SELECT_COLUMN_ID = "__data_table_select";
/** Compact fixed width for the attachment/extra slot column (px). */
const EXTRA_COLUMN_WIDTH = 64;
/** Fixed width for the row actions slot column (fits up to three icon buttons, px). */
const ACTIONS_COLUMN_WIDTH = 136;
/** Compact width for the row selection checkbox column (px). */
const SELECT_COLUMN_WIDTH = 44;
const INTERNAL_COLUMN_IDS = [SELECT_COLUMN_ID, EXTRA_COLUMN_ID, ACTIONS_COLUMN_ID] as const;

const SKELETON_WIDTHS = ["w-24", "w-36", "w-20", "w-28", "w-16", "w-32"] as const;

const EMPTY_SORTING: SortingState = [];
const EMPTY_VISIBILITY: VisibilityState = {};
const EMPTY_ROW_SELECTION: RowSelectionState = {};

/**
 * `DataTable` column. TanStack's second generic is `any` because each column
 * may have a different value type (string, number, date, etc.).
 */
// eslint-disable-next-line @typescript-eslint/no-explicit-any -- TValue varies per column (recommended by TanStack Table for heterogeneous collections).
export type DataTableColumn<TData extends RowData> = ColumnDef<TData, any>;

export type DataTableDensity = "comfortable" | "compact";

/** Error shown by the error state: `Error` (e.g. `ApiError`) or a ready message. */
export type DataTableError = string | Error | null;

export interface DataTableProps<TData extends RowData> {
  /** TanStack Table v8 column definitions (`ColumnDef`). */
  columns: DataTableColumn<TData>[];
  /** Rows for the current page (client-side or already paginated by the server). */
  data: TData[];

  /** `<caption>` text (visually hidden, read by screen readers). */
  caption?: string;
  /** Stable row identifier (TanStack default: index). */
  getRowId?: (originalRow: TData, index: number, parent?: Row<TData>) => string;

  /** Enables global filtering and the toolbar search field (default: `true`). */
  searchable?: boolean;
  searchPlaceholder?: string;
  searchAriaLabel?: string;
  /** Controlled global search value. Use with `onGlobalFilterChange`. */
  globalFilter?: string;
  /** Receives the next search value (already resolved, no updater). */
  onGlobalFilterChange?: (value: string) => void;
  /** Initial search value when uncontrolled. */
  initialGlobalFilter?: string;
  /** Global filter function (default: `"includesString"`). */
  globalFilterFn?: FilterFnOption<TData>;

  /** Enables sorting by clicking a header (default: `true`). */
  enableSorting?: boolean;
  /** Externally controlled sorting state (e.g. server-side). */
  sorting?: SortingState;
  onSortingChange?: (sorting: SortingState) => void;
  initialSorting?: SortingState;
  /** Skips client-side sorting (for server-side sorting). */
  manualSorting?: boolean;

  /** Externally controlled pagination state (e.g. server-side). */
  pagination?: PaginationState;
  onPaginationChange?: (pagination: PaginationState) => void;
  /** Initial page size (default: `10`). */
  initialPageSize?: number;
  /** Page sizes offered in the selector (default: `10, 25, 50, 100`). */
  pageSizeOptions?: readonly number[];
  /** Shows the pagination footer (default: `true`). */
  showPagination?: boolean;
  /** Skips client-side pagination; `data` is already the current page (server-side). */
  manualPagination?: boolean;
  /** Total page count when `manualPagination` is enabled (or `-1` if unknown). */
  pageCount?: number;
  /** Total record count for display (used with `manualPagination`). */
  rowCount?: number;
  /** Skips client-side filtering (for server-side search/filters). */
  manualFiltering?: boolean;

  /**
   * Externally controlled visibility — ready to receive tenant
   * `hidden_columns` converted via `visibilityFromHiddenColumns`.
   */
  columnVisibility?: VisibilityState;
  onColumnVisibilityChange?: (visibility: VisibilityState) => void;
  /** Initial visibility when uncontrolled (e.g. tenant hidden columns). */
  initialColumnVisibility?: VisibilityState;
  /** Shows the hideable-columns button in the toolbar (default: `true`). */
  showColumnVisibility?: boolean;
  columnsButtonLabel?: string;

  /** Shows skeleton rows in the table body. */
  isLoading?: boolean;
  /** Number of skeleton rows (default: `5`). */
  loadingRowCount?: number;
  /** Screen-reader text during loading. */
  loadingMessage?: string;
  /** Load error: `Error`/`ApiError` (uses `message`) or a string. */
  error?: DataTableError;
  /** Shows the "Try again" button in the error state. */
  onRetry?: () => void;
  retryLabel?: string;
  /** Custom empty state (replaces the default title/description/icon). */
  emptyState?: ReactNode;
  emptyTitle?: string;
  emptyDescription?: string;

  /** Enables the optional row selection checkbox column (default: `false`). */
  enableRowSelection?: boolean;
  /** Controlled row selection state (map of row ID → selected). */
  rowSelection?: RowSelectionState;
  /** Receives the next row selection state (already resolved, no updater). */
  onRowSelectionChange?: (selection: RowSelectionState) => void;
  /** Accessible label for each row's selection checkbox (defaults to the row ID). */
  rowSelectionLabel?: (row: Row<TData>) => string;

  /** Extra per-row content (e.g. attachment icon/count). */
  renderRowExtra?: (row: Row<TData>) => ReactNode;
  /** Accessible header text for the extra-content column. */
  extraColumnLabel?: string;
  /** Per-row actions (e.g. edit/delete). The component imposes no actions. */
  renderRowActions?: (row: Row<TData>) => ReactNode;
  rowActionsHeader?: ReactNode;

  /** Extra toolbar actions (e.g. a "New record" button). */
  toolbarActions?: ReactNode;
  /** Extra toolbar filters (e.g. module status selects). */
  toolbarFilters?: ReactNode;
  getRowClassName?: (row: Row<TData>) => string;
  /** Cell density: `"comfortable"` (default) or `"compact"`. */
  density?: DataTableDensity;
  className?: string;
  tableClassName?: string;
  toolbarClassName?: string;
}

function applyUpdater<T>(updater: T | ((previous: T) => T), previous: T): T {
  return typeof updater === "function" ? (updater as (previous: T) => T)(previous) : updater;
}

/**
 * State that accepts external control (value + callback with the next value)
 * or internal state. Converts TanStack updaters into resolved values.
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
 * Generic, reusable WERP data table (TanStack Table v8).
 *
 * Supports global search, column sorting, client-side or server-managed
 * pagination, externally controllable column visibility, loading/empty/error
 * states, responsive horizontal scroll, configurable density, and slots for
 * per-row actions/extra content and toolbar actions.
 */
export function DataTable<TData extends RowData>({
  columns,
  data,
  caption,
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
  loadingMessage,
  error,
  onRetry,
  retryLabel,
  emptyState,
  emptyTitle,
  emptyDescription,
  enableRowSelection = false,
  rowSelection: rowSelectionProp,
  onRowSelectionChange,
  rowSelectionLabel,
  renderRowExtra,
  extraColumnLabel,
  renderRowActions,
  rowActionsHeader,
  toolbarActions,
  toolbarFilters,
  getRowClassName,
  density = "comfortable",
  className,
  tableClassName,
  toolbarClassName,
}: DataTableProps<TData>) {
  const { t } = useTranslation();
  const resolvedCaption = caption ?? t("dataTable.caption");
  const resolvedLoadingMessage = loadingMessage ?? t("dataTable.loading");
  const resolvedExtraColumnLabel = extraColumnLabel ?? t("dataTable.extraColumn");
  const resolvedRowActionsHeader = rowActionsHeader ?? t("dataTable.actionsHeader");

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
  const [rowSelection, setRowSelection] = useControllableTableState<RowSelectionState>(
    rowSelectionProp,
    onRowSelectionChange,
    EMPTY_ROW_SELECTION,
  );

  const hasError = error instanceof Error || (typeof error === "string" && error.length > 0);

  // Internal columns (selection/actions/extra content) can never be hidden and
  // must not leak into externally controlled state (e.g. `hidden_columns`).
  const handleColumnVisibilityChange = useCallback<OnChangeFn<VisibilityState>>(
    (updater) => {
      const next = applyUpdater(updater, columnVisibility);

      if (INTERNAL_COLUMN_IDS.some((columnId) => columnId in next)) {
        const cleaned: VisibilityState = { ...next };
        for (const columnId of INTERNAL_COLUMN_IDS) {
          delete cleaned[columnId];
        }
        setColumnVisibility(cleaned);
        return;
      }

      setColumnVisibility(next);
    },
    [columnVisibility, setColumnVisibility],
  );

  const tableColumns = useMemo<DataTableColumn<TData>[]>(() => {
    const nextColumns: DataTableColumn<TData>[] = [];

    if (enableRowSelection) {
      nextColumns.push({
        id: SELECT_COLUMN_ID,
        header: ({ table: tableInstance }) => {
          const pageRows = tableInstance.getRowModel().rows;
          if (isLoading || hasError || pageRows.length === 0) return null;

          const allSelected = tableInstance.getIsAllPageRowsSelected();
          const someSelected = tableInstance.getIsSomePageRowsSelected();

          return (
            <Checkbox
              checked={allSelected}
              indeterminate={!allSelected && someSelected}
              onCheckedChange={(checked) => tableInstance.toggleAllPageRowsSelected(checked)}
              aria-label={
                allSelected ? t("dataTable.unselectAllPage") : t("dataTable.selectAllPage")
              }
            />
          );
        },
        cell: ({ row }) => {
          const label = rowSelectionLabel?.(row) ?? row.id;

          return (
            <Checkbox
              checked={row.getIsSelected()}
              onCheckedChange={(checked) => row.toggleSelected(checked)}
              aria-label={t("dataTable.selectRow", { label })}
            />
          );
        },
        size: SELECT_COLUMN_WIDTH,
        enableSorting: false,
        enableHiding: false,
        enableGlobalFilter: false,
        enableColumnFilter: false,
        enableResizing: false,
      });
    }

    if (renderRowExtra) {
      nextColumns.push({
        id: EXTRA_COLUMN_ID,
        header: () => <span className="sr-only">{resolvedExtraColumnLabel}</span>,
        cell: ({ row }) => renderRowExtra(row),
        size: EXTRA_COLUMN_WIDTH,
        enableSorting: false,
        enableHiding: false,
        enableGlobalFilter: false,
        enableColumnFilter: false,
        enableResizing: false,
      });
    }

    nextColumns.push(
      ...columns.map((column) => ({
        ...column,
        size: resolveDefaultColumnWidth({
          id: column.id,
          size: column.size,
          meta: column.meta,
        }),
      })),
    );

    if (renderRowActions) {
      nextColumns.push({
        id: ACTIONS_COLUMN_ID,
        header: () => resolvedRowActionsHeader,
        cell: ({ row }) => renderRowActions(row),
        size: ACTIONS_COLUMN_WIDTH,
        enableSorting: false,
        enableHiding: false,
        enableGlobalFilter: false,
        enableColumnFilter: false,
        enableResizing: false,
      });
    }

    return nextColumns;
  }, [
    columns,
    enableRowSelection,
    hasError,
    isLoading,
    renderRowExtra,
    renderRowActions,
    resolvedExtraColumnLabel,
    resolvedRowActionsHeader,
    rowSelectionLabel,
    t,
  ]);

  const effectiveColumnVisibility = useMemo<VisibilityState>(() => {
    if (!enableRowSelection && !renderRowExtra && !renderRowActions) return columnVisibility;

    return {
      ...columnVisibility,
      ...(enableRowSelection ? { [SELECT_COLUMN_ID]: true } : {}),
      ...(renderRowExtra ? { [EXTRA_COLUMN_ID]: true } : {}),
      ...(renderRowActions ? { [ACTIONS_COLUMN_ID]: true } : {}),
    };
  }, [columnVisibility, enableRowSelection, renderRowExtra, renderRowActions]);

  const table = useReactTable({
    data,
    columns: tableColumns,
    state: {
      sorting,
      globalFilter,
      pagination,
      columnVisibility: effectiveColumnVisibility,
      rowSelection,
    },
    onSortingChange: setSorting,
    onGlobalFilterChange: setGlobalFilter,
    onPaginationChange: setPagination,
    onColumnVisibilityChange: handleColumnVisibilityChange,
    onRowSelectionChange: setRowSelection,
    enableRowSelection,
    enableSorting,
    enableColumnResizing: true,
    columnResizeMode: "onChange",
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
    emptyTitle ?? t(hasActiveSearch ? "dataTable.searchEmptyTitle" : "dataTable.emptyTitle");
  const resolvedEmptyDescription =
    emptyDescription ??
    t(hasActiveSearch ? "dataTable.searchEmptyDescription" : "dataTable.emptyDescription");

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
          {resolvedLoadingMessage}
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
        <table
          className={cn("w-full table-fixed border-collapse text-left text-sm", tableClassName)}
          style={{ minWidth: table.getTotalSize() }}
        >
          <caption className="sr-only">{resolvedCaption}</caption>
          <colgroup>
            {table.getVisibleLeafColumns().map((column) => (
              <col key={column.id} style={{ width: `${column.getSize()}px` }} />
            ))}
          </colgroup>

          <thead className="border-b bg-muted/50">
            {table.getHeaderGroups().map((headerGroup) => (
              <tr key={headerGroup.id}>
                {headerGroup.headers.map((header) => {
                  const canSort = header.column.getCanSort();
                  const sorted = header.column.getIsSorted();
                  const isActions = header.column.id === ACTIONS_COLUMN_ID;
                  const isExtra = header.column.id === EXTRA_COLUMN_ID;
                  const isSelect = header.column.id === SELECT_COLUMN_ID;
                  const isInternal = isInternalDataTableColumn(header.column.id);
                  const canResize = header.column.getCanResize() && !isInternal;
                  const columnLabel = canResize
                    ? resolveColumnLabel({
                        id: header.column.id,
                        meta: header.column.columnDef.meta,
                        header: header.column.columnDef.header,
                      })
                    : "";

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
                        "relative text-left align-middle text-xs font-semibold tracking-wide whitespace-nowrap text-muted-foreground uppercase",
                        headerCellPadding,
                        isActions && "text-right",
                        (isExtra || isSelect) && "w-px",
                      )}
                    >
                      {header.isPlaceholder ? null : canSort ? (
                        <button
                          type="button"
                          onClick={header.column.getToggleSortingHandler()}
                          title={t("dataTable.sortTitle")}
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

                      {canResize && (
                        <ColumnResizeHandle
                          table={table}
                          column={header.column}
                          label={columnLabel}
                        />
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
                          "h-3.5 max-w-full animate-pulse rounded bg-muted",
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
                      {t("dataTable.errorTitle")}
                    </p>
                    <p className="max-w-md text-xs text-muted-foreground">
                      {errorMessage || t("dataTable.errorDescription")}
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
                        {retryLabel ?? t("dataTable.retry")}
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
                    const isSelect = cell.column.id === SELECT_COLUMN_ID;

                    return (
                      <td
                        key={cell.id}
                        className={cn(
                          "align-middle text-sm break-words",
                          bodyCellPadding,
                          isActions && "w-px whitespace-nowrap text-right",
                          (isExtra || isSelect) && "w-px whitespace-nowrap",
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
