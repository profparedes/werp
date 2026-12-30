import { useId } from "react";
import type { Table } from "@tanstack/react-table";
import { ChevronLeft, ChevronRight, ChevronsLeft, ChevronsRight } from "lucide-react";
import { useTranslation } from "react-i18next";

import { Button } from "@/components/ui/button";
import { formatInteger } from "@/i18n/format";
import { cn } from "@/lib/utils";

const DEFAULT_PAGE_SIZE_OPTIONS = [10, 25, 50, 100] as const;

export interface DataTablePaginationProps<TData> {
  /** Table instance created with `useReactTable`. */
  table: Table<TData>;
  /** Page sizes offered in the selector (default: `10, 25, 50, 100`). */
  pageSizeOptions?: readonly number[];
  /** Shows the rows-per-page selector (default: `true`). */
  showPageSizeSelector?: boolean;
  className?: string;
}

/**
 * `DataTable` pagination controls (first/previous/next/last page, range
 * indicator, and page-size selector).
 *
 * Works with both client-side and controlled/server-side pagination
 * (`manualPagination` + `pageCount`/`rowCount`): when the total is unknown
 * (`rowCount` absent in manual mode), it displays only the current page.
 */
export function DataTablePagination<TData>({
  table,
  pageSizeOptions = DEFAULT_PAGE_SIZE_OPTIONS,
  showPageSizeSelector = true,
  className,
}: DataTablePaginationProps<TData>) {
  const { t } = useTranslation();
  const pageSizeSelectId = useId();
  const { pageIndex, pageSize } = table.getState().pagination;
  const pageCount = table.getPageCount();
  const totalRows = table.getRowCount();
  const isManual = table.options.manualPagination === true;
  const hasKnownTotal = !isManual || typeof table.options.rowCount === "number";

  const sizes = Array.from(new Set([...pageSizeOptions, pageSize])).sort((a, b) => a - b);
  const firstRow = totalRows === 0 ? 0 : pageIndex * pageSize + 1;
  const lastRow = Math.min(totalRows, (pageIndex + 1) * pageSize);

  const pageLabel =
    pageCount === -1
      ? t("dataTable.pagination.page", { page: formatInteger(pageIndex + 1) })
      : t("dataTable.pagination.pageOf", {
          page: formatInteger(pageIndex + 1),
          total: formatInteger(Math.max(pageCount, 1)),
        });

  const summary = hasKnownTotal
    ? t("dataTable.pagination.showing", {
        count: totalRows,
        first: formatInteger(firstRow),
        last: formatInteger(lastRow),
        total: formatInteger(totalRows),
      })
    : null;

  return (
    <div
      className={cn(
        "flex flex-col gap-3 border-t px-3 py-3 text-xs text-muted-foreground sm:flex-row sm:items-center sm:justify-between sm:px-4",
        className,
      )}
    >
      <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
        {summary && <span>{summary}</span>}
        <span className="font-medium text-foreground">{pageLabel}</span>
      </div>

      <div className="flex flex-wrap items-center gap-3">
        {showPageSizeSelector && (
          <div className="flex items-center gap-2">
            <label htmlFor={pageSizeSelectId}>{t("dataTable.pagination.itemsPerPage")}</label>
            <select
              id={pageSizeSelectId}
              value={pageSize}
              onChange={(event) => table.setPageSize(Number(event.target.value))}
              aria-label={t("dataTable.pagination.itemsPerPageAria")}
              className="h-8 cursor-pointer rounded-md border border-input bg-background px-2.5 text-xs text-foreground shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
            >
              {sizes.map((size) => (
                <option key={size} value={size}>
                  {formatInteger(size)}
                </option>
              ))}
            </select>
          </div>
        )}

        <nav className="flex items-center gap-1" aria-label={t("dataTable.pagination.navAria")}>
          <Button
            type="button"
            variant="outline"
            size="icon-sm"
            onClick={() => table.firstPage()}
            disabled={!table.getCanPreviousPage()}
            aria-label={t("dataTable.pagination.first")}
            title={t("dataTable.pagination.first")}
          >
            <ChevronsLeft aria-hidden="true" />
          </Button>
          <Button
            type="button"
            variant="outline"
            size="icon-sm"
            onClick={() => table.previousPage()}
            disabled={!table.getCanPreviousPage()}
            aria-label={t("dataTable.pagination.previous")}
            title={t("dataTable.pagination.previous")}
          >
            <ChevronLeft aria-hidden="true" />
          </Button>
          <Button
            type="button"
            variant="outline"
            size="icon-sm"
            onClick={() => table.nextPage()}
            disabled={!table.getCanNextPage()}
            aria-label={t("dataTable.pagination.next")}
            title={t("dataTable.pagination.next")}
          >
            <ChevronRight aria-hidden="true" />
          </Button>
          <Button
            type="button"
            variant="outline"
            size="icon-sm"
            onClick={() => table.lastPage()}
            disabled={!table.getCanNextPage()}
            aria-label={t("dataTable.pagination.last")}
            title={t("dataTable.pagination.last")}
          >
            <ChevronsRight aria-hidden="true" />
          </Button>
        </nav>
      </div>
    </div>
  );
}
