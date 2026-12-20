import { useId } from "react";
import type { Table } from "@tanstack/react-table";
import { ChevronLeft, ChevronRight, ChevronsLeft, ChevronsRight } from "lucide-react";

import { Button } from "@/components/ui/button";
import { cn } from "@/lib/utils";

const DEFAULT_PAGE_SIZE_OPTIONS = [10, 25, 50, 100] as const;

export interface DataTablePaginationProps<TData> {
  /** Instância da tabela criada com `useReactTable`. */
  table: Table<TData>;
  /** Tamanhos de página oferecidos no seletor (padrão: `10, 25, 50, 100`). */
  pageSizeOptions?: readonly number[];
  /** Exibe o seletor de registros por página (padrão: `true`). */
  showPageSizeSelector?: boolean;
  className?: string;
}

/**
 * Controles de paginação do `DataTable` (primeira/anterior/próxima/última
 * página, indicador de intervalo e seletor de tamanho de página).
 *
 * Funciona tanto com paginação client-side quanto com paginação controlada /
 * server-side (`manualPagination` + `pageCount`/`rowCount`): quando o total não
 * é conhecido (`rowCount` ausente em modo manual), exibe apenas a página atual.
 */
export function DataTablePagination<TData>({
  table,
  pageSizeOptions = DEFAULT_PAGE_SIZE_OPTIONS,
  showPageSizeSelector = true,
  className,
}: DataTablePaginationProps<TData>) {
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
      ? `Página ${pageIndex + 1}`
      : `Página ${pageIndex + 1} de ${Math.max(pageCount, 1)}`;

  const summary = hasKnownTotal
    ? totalRows === 1
      ? "Mostrando 1 de 1 registro"
      : `Mostrando ${firstRow}–${lastRow} de ${totalRows} registros`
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
            <label htmlFor={pageSizeSelectId}>Itens por página</label>
            <select
              id={pageSizeSelectId}
              value={pageSize}
              onChange={(event) => table.setPageSize(Number(event.target.value))}
              aria-label="Registros por página"
              className="h-8 cursor-pointer rounded-md border border-input bg-background px-2.5 text-xs text-foreground shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
            >
              {sizes.map((size) => (
                <option key={size} value={size}>
                  {size}
                </option>
              ))}
            </select>
          </div>
        )}

        <nav className="flex items-center gap-1" aria-label="Paginação">
          <Button
            type="button"
            variant="outline"
            size="icon-sm"
            onClick={() => table.firstPage()}
            disabled={!table.getCanPreviousPage()}
            aria-label="Primeira página"
            title="Primeira página"
          >
            <ChevronsLeft aria-hidden="true" />
          </Button>
          <Button
            type="button"
            variant="outline"
            size="icon-sm"
            onClick={() => table.previousPage()}
            disabled={!table.getCanPreviousPage()}
            aria-label="Página anterior"
            title="Página anterior"
          >
            <ChevronLeft aria-hidden="true" />
          </Button>
          <Button
            type="button"
            variant="outline"
            size="icon-sm"
            onClick={() => table.nextPage()}
            disabled={!table.getCanNextPage()}
            aria-label="Próxima página"
            title="Próxima página"
          >
            <ChevronRight aria-hidden="true" />
          </Button>
          <Button
            type="button"
            variant="outline"
            size="icon-sm"
            onClick={() => table.lastPage()}
            disabled={!table.getCanNextPage()}
            aria-label="Última página"
            title="Última página"
          >
            <ChevronsRight aria-hidden="true" />
          </Button>
        </nav>
      </div>
    </div>
  );
}
