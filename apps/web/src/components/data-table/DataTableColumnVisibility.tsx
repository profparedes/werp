import { useEffect, useId, useRef, useState } from "react";
import type { Table } from "@tanstack/react-table";
import { Columns3 } from "lucide-react";
import { useTranslation } from "react-i18next";

import { Button } from "@/components/ui/button";
import { cn } from "@/lib/utils";

import { resolveColumnLabel } from "./sizing";

function columnLabel(column: {
  id: string;
  columnDef: { meta?: { label?: string }; header?: unknown };
}): string {
  return resolveColumnLabel({
    id: column.id,
    meta: column.columnDef.meta,
    header: column.columnDef.header,
  });
}

export interface DataTableColumnVisibilityProps<TData> {
  /** Table instance created with `useReactTable`. */
  table: Table<TData>;
  /** Text label for the button (defaults to the localized columns label). */
  label?: string;
  /** Accessible menu text (defaults to the localized visible-columns label). */
  ariaLabel?: string;
  className?: string;
}

/**
 * Column visibility button and menu (no extra popover dependency).
 *
 * Lists only hideable columns (`enableHiding !== false`) and uses `meta.label`
 * or the `header` text as the label. "Mostrar todas" re-shows hidden columns
 * while keeping non-hideable columns visible.
 */
export function DataTableColumnVisibility<TData>({
  table,
  label,
  ariaLabel,
  className,
}: DataTableColumnVisibilityProps<TData>) {
  const { t } = useTranslation();
  const resolvedLabel = label ?? t("dataTable.columnVisibility.label");
  const resolvedAriaLabel = ariaLabel ?? t("dataTable.columnVisibility.aria");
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
        {resolvedLabel}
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
          aria-label={resolvedAriaLabel}
          className="absolute right-0 z-40 mt-2 w-60 rounded-lg border bg-popover p-2 text-popover-foreground shadow-lg"
        >
          <div className="flex items-center justify-between gap-2 px-2 pb-1.5">
            <span className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
              {t("dataTable.columnVisibility.heading")}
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
                {t("dataTable.columnVisibility.showAll")}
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
