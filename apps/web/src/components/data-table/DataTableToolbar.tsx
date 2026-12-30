import type { ReactNode } from "react";
import type { Table } from "@tanstack/react-table";
import { Search, X } from "lucide-react";
import { useTranslation } from "react-i18next";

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
  /** Accessible search field text (defaults to the localized toolbar search label). */
  searchAriaLabel?: string;
  /** Shows the column visibility button when hideable columns exist (default: `true`). */
  showColumnVisibility?: boolean;
  /** Columns button label (defaults to the localized toolbar columns label). */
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
  searchPlaceholder,
  searchAriaLabel,
  showColumnVisibility = true,
  columnsButtonLabel,
  toolbarActions,
  toolbarFilters,
  className,
}: DataTableToolbarProps<TData>) {
  const { t } = useTranslation();
  const resolvedSearchPlaceholder = searchPlaceholder ?? t("dataTable.toolbar.searchPlaceholder");
  const resolvedSearchAriaLabel = searchAriaLabel ?? t("dataTable.toolbar.searchAria");
  const resolvedColumnsButtonLabel = columnsButtonLabel ?? t("dataTable.toolbar.columns");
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
              placeholder={resolvedSearchPlaceholder}
              aria-label={resolvedSearchAriaLabel}
              className="h-9 pr-9 pl-8 [&::-webkit-search-cancel-button]:hidden"
            />
            {globalFilter.length > 0 && (
              <button
                type="button"
                onClick={() => table.setGlobalFilter("")}
                aria-label={t("dataTable.toolbar.clearSearch")}
                className="absolute top-1/2 right-1.5 flex size-6 -translate-y-1/2 cursor-pointer items-center justify-center rounded-sm text-muted-foreground transition-colors outline-none hover:bg-muted hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring/50"
              >
                <X className="size-3.5" aria-hidden="true" />
              </button>
            )}
          </div>
        )}

        {toolbarFilters}

        {showColumnVisibility && (
          <DataTableColumnVisibility table={table} label={resolvedColumnsButtonLabel} />
        )}
      </div>

      {toolbarActions && (
        <div className="flex flex-wrap items-center gap-2 sm:ml-auto">{toolbarActions}</div>
      )}
    </div>
  );
}
