import { useEffect, useId, useRef, useState } from "react";
import type { Column, RowData, Table } from "@tanstack/react-table";
import { Columns3 } from "lucide-react";

import { Button } from "@/components/ui/button";
import { cn } from "@/lib/utils";

declare module "@tanstack/react-table" {
  // eslint-disable-next-line @typescript-eslint/no-unused-vars -- parâmetros exigidos pela assinatura do TanStack Table
  interface ColumnMeta<TData extends RowData, TValue> {
    /**
     * Rótulo usado no menu de visibilidade de colunas quando `header` não é
     * uma string (ex.: cabeçalho customizado com ícone ou botão de ordenação).
     */
    label?: string;
  }
}

function columnLabel<TData, TValue>(column: Column<TData, TValue>): string {
  const metaLabel = column.columnDef.meta?.label;
  if (metaLabel) return metaLabel;

  const header = column.columnDef.header;
  if (typeof header === "string" && header.trim().length > 0) return header;

  return column.id;
}

export interface DataTableColumnVisibilityProps<TData> {
  /** Instância da tabela criada com `useReactTable`. */
  table: Table<TData>;
  /** Rótulo textual do botão (padrão: `"Colunas"`). */
  label?: string;
  /** Texto acessível do botão (padrão: `"Colunas visíveis"`). */
  ariaLabel?: string;
  className?: string;
}

/**
 * Botão e menu de visibilidade de colunas (sem dependência adicional de popover).
 *
 * Lista apenas colunas que podem ser ocultadas (`enableHiding !== false`) e usa
 * `meta.label` ou o texto de `header` como rótulo. "Mostrar todas" reexibe as
 * colunas ocultas mantendo as colunas não ocultáveis sempre visíveis.
 */
export function DataTableColumnVisibility<TData>({
  table,
  label = "Colunas",
  ariaLabel = "Colunas visíveis",
  className,
}: DataTableColumnVisibilityProps<TData>) {
  const [open, setOpen] = useState(false);
  const containerRef = useRef<HTMLDivElement>(null);
  const buttonRef = useRef<HTMLButtonElement>(null);
  const menuId = useId();

  useEffect(() => {
    if (!open) return;

    function handlePointerDown(event: PointerEvent) {
      if (!containerRef.current?.contains(event.target as Node)) {
        setOpen(false);
      }
    }

    function handleKeyDown(event: KeyboardEvent) {
      if (event.key === "Escape") {
        setOpen(false);
        buttonRef.current?.focus();
      }
    }

    document.addEventListener("pointerdown", handlePointerDown);
    document.addEventListener("keydown", handleKeyDown);

    return () => {
      document.removeEventListener("pointerdown", handlePointerDown);
      document.removeEventListener("keydown", handleKeyDown);
    };
  }, [open]);

  const hideableColumns = table.getAllLeafColumns().filter((column) => column.getCanHide());
  const hiddenCount = hideableColumns.filter((column) => !column.getIsVisible()).length;

  if (hideableColumns.length === 0) return null;

  return (
    <div ref={containerRef} className={cn("relative", className)}>
      <Button
        ref={buttonRef}
        type="button"
        variant="outline"
        size="sm"
        className="h-9"
        aria-expanded={open}
        aria-controls={menuId}
        onClick={() => setOpen((current) => !current)}
      >
        <Columns3 aria-hidden="true" />
        {label}
        {hiddenCount > 0 && (
          <span className="rounded-full bg-secondary px-1.5 text-[0.625rem] font-semibold text-secondary-foreground">
            {hiddenCount}
          </span>
        )}
      </Button>

      {open && (
        <div
          id={menuId}
          role="group"
          aria-label={ariaLabel}
          className="absolute right-0 z-40 mt-2 w-60 rounded-lg border bg-popover p-2 text-popover-foreground shadow-lg"
        >
          <div className="flex items-center justify-between gap-2 px-2 pb-1.5">
            <span className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
              Colunas visíveis
            </span>
            {hiddenCount > 0 && (
              <button
                type="button"
                className="cursor-pointer rounded-sm text-xs font-medium text-primary underline-offset-2 outline-none hover:underline focus-visible:ring-2 focus-visible:ring-ring/50"
                onClick={() => {
                  const nextVisibility = { ...table.getState().columnVisibility };
                  for (const column of hideableColumns) {
                    nextVisibility[column.id] = true;
                  }
                  table.setColumnVisibility(nextVisibility);
                }}
              >
                Mostrar todas
              </button>
            )}
          </div>

          <ul className="max-h-72 space-y-0.5 overflow-y-auto">
            {hideableColumns.map((column) => {
              const visible = column.getIsVisible();

              return (
                <li key={column.id}>
                  <label className="flex cursor-pointer items-center gap-2 rounded-md px-2 py-1.5 text-sm transition-colors hover:bg-accent hover:text-accent-foreground">
                    <input
                      type="checkbox"
                      checked={visible}
                      onChange={(event) => column.toggleVisibility(event.target.checked)}
                      className="size-4 shrink-0 cursor-pointer rounded border-input accent-primary"
                    />
                    <span className="min-w-0 flex-1 truncate">{columnLabel(column)}</span>
                  </label>
                </li>
              );
            })}
          </ul>
        </div>
      )}
    </div>
  );
}
