import type { ReactNode } from "react";
import type { Table } from "@tanstack/react-table";
import { Search, X } from "lucide-react";

import { Input } from "@/components/ui/input";
import { cn } from "@/lib/utils";

import { DataTableColumnVisibility } from "./DataTableColumnVisibility";

export interface DataTableToolbarProps<TData> {
  /** Instância da tabela criada com `useReactTable`. */
  table: Table<TData>;
  /** Exibe o campo de busca textual global (padrão: `true`). */
  searchable?: boolean;
  /** Placeholder do campo de busca. */
  searchPlaceholder?: string;
  /** Texto acessível do campo de busca (padrão: `"Buscar na tabela"`). */
  searchAriaLabel?: string;
  /** Exibe o botão de colunas visíveis quando há colunas ocultáveis (padrão: `true`). */
  showColumnVisibility?: boolean;
  /** Rótulo do botão de colunas (padrão: `"Colunas"`). */
  columnsButtonLabel?: string;
  /**
   * Ações extras da barra (ex.: botão "Novo registro"). O componente não impõe
   * nenhuma ação de negócio por conta própria.
   */
  toolbarActions?: ReactNode;
  /** Filtros extras da barra (ex.: selects de status do módulo). */
  toolbarFilters?: ReactNode;
  className?: string;
}

/**
 * Barra de controles reutilizável para `DataTable`: busca global, botão de
 * colunas visíveis e slot de ações. Pode ser usada isoladamente com qualquer
 * instância de tabela do TanStack Table v8.
 *
 * A busca lê e escreve `globalFilter` no estado da tabela — quando o
 * `DataTable` recebe `globalFilter` controlado, o valor deve ser repassado de
 * volta via `onGlobalFilterChange`.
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
