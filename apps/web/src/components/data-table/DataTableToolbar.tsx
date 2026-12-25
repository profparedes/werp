import type { ReactNode } from "react";
import type { Table } from "@tanstack/react-table";
import { Search, X } from "lucide-react";

import { Input } from "@/components/ui/input";
import { cn } from "@/lib/utils";

import { DataTableColumnVisibility } from "./DataTableColumnVisibility";

export interface DataTableToolbarProps<TData> {
  /** Table instance created with `useReactTable`. */
  table: Table<TData>;
  /** Shows the global search field (default: `true`). */
  searchable?: boolean;
  /** Search field placeholder. */
  searchPlaceholder?: string;
  /** Accessible search field text (default: `"Buscar na tabela"`). */
  searchAriaLabel?: string;
  /** Shows the column visibility button when hideable columns exist (default: `true`). */
  showColumnVisibility?: boolean;
  /** Columns button label (default: `"Colunas"`). */
  columnsButtonLabel?: string;
  /**
   * Extra toolbar actions (e.g. a "New record" button). The component imposes
   * no business action of its own.
   */
  toolbarActions?: ReactNode;
  /** Extra toolbar filters (e.g. module status selects). */
  toolbarFilters?: ReactNode;
  className?: string;
}

/**
 * Reusable `DataTable` control bar: global search, column visibility button,
 * and action slot. Can be used standalone with any TanStack Table v8 instance.
 *
 * Search reads and writes `globalFilter` in the table state — when `DataTable`
 * receives a controlled `globalFilter`, the value must be passed back via
 * `onGlobalFilterChange`.
 */
export function DataTableToolbar<TData>({
  table,
  searchable = true,
  searchPlaceholder = "Buscar registros...",
  searchAriaLabel = "Buscar na tabela",
  showColumnVisibility = true,
  columnsButtonLabel = "Colunas",
  toolbarActions,
  toolbarFilters,
  className,
}: DataTableToolbarProps<TData>) {
  const globalFilter = String(table.getState().globalFilter ?? "");

  return (
    <div
      className={cn(
        "flex flex-col gap-3 border-b p-3 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between",
        className,
      )}
    >
      <div className="flex flex-wrap items-center gap-2">
        {searchable && (
          <div className="relative w-full sm:w-72">
            <Search
              className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
              aria-hidden="true"
            />
            <Input
              type="search"
              value={globalFilter}
              onChange={(event) => table.setGlobalFilter(event.target.value)}
              placeholder={searchPlaceholder}
              aria-label={searchAriaLabel}
              className="h-9 pr-9 pl-8 [&::-webkit-search-cancel-button]:hidden"
            />
            {globalFilter.length > 0 && (
              <button
                type="button"
                onClick={() => table.setGlobalFilter("")}
                aria-label="Limpar busca"
                className="absolute top-1/2 right-1.5 flex size-6 -translate-y-1/2 cursor-pointer items-center justify-center rounded-sm text-muted-foreground transition-colors outline-none hover:bg-muted hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring/50"
              >
                <X className="size-3.5" aria-hidden="true" />
              </button>
            )}
          </div>
        )}

        {toolbarFilters}

        {showColumnVisibility && (
          <DataTableColumnVisibility table={table} label={columnsButtonLabel} />
        )}
      </div>

      {toolbarActions && (
        <div className="flex flex-wrap items-center gap-2 sm:ml-auto">{toolbarActions}</div>
      )}
    </div>
  );
}
