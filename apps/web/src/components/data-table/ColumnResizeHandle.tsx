import { useRef, type KeyboardEvent, type PointerEvent } from "react";
import type { Column, RowData, Table } from "@tanstack/react-table";
import { useTranslation } from "react-i18next";

import { cn } from "@/lib/utils";

import {
  MIN_COLUMN_WIDTH,
  resizeColumnWidthByKeyboard,
  resizeColumnWidthFromPointer,
} from "./sizing";

interface ActiveResize {
  pointerId: number;
  columnId: string;
  startX: number;
  startWidth: number;
}

export interface ColumnResizeHandleProps<TData extends RowData, TValue> {
  table: Table<TData>;
  column: Column<TData, TValue>;
  /** Column label used in the localized accessible name. */
  label: string;
  className?: string;
}

/**
 * Pointer/keyboard resize handle placed on the right edge of a data column
 * header (WERP-048). Width changes live only in TanStack's internal
 * `columnSizing` state, so unmounting/remounting the table restores defaults.
 */
export function ColumnResizeHandle<TData extends RowData, TValue>({
  table,
  column,
  label,
  className,
}: ColumnResizeHandleProps<TData, TValue>) {
  const { t } = useTranslation();
  const dragRef = useRef<ActiveResize | null>(null);

  function setColumnWidth(columnId: string, width: number) {
    table.setColumnSizing((previous) => ({ ...previous, [columnId]: width }));
  }

  function resetColumnWidth() {
    table.setColumnSizing((previous) => {
      if (!(column.id in previous)) return previous;

      const next = { ...previous };
      delete next[column.id];

      return next;
    });
  }

  function handlePointerDown(event: PointerEvent<HTMLDivElement>) {
    if (event.pointerType === "mouse" && event.button !== 0) return;

    event.preventDefault();
    event.stopPropagation();

    dragRef.current = {
      pointerId: event.pointerId,
      columnId: column.id,
      startX: event.clientX,
      startWidth: column.getSize(),
    };

    event.currentTarget.focus({ preventScroll: true });

    try {
      event.currentTarget.setPointerCapture(event.pointerId);
    } catch {
      // Synthetic events or environments without pointer capture can ignore it.
    }
  }

  function handlePointerMove(event: PointerEvent<HTMLDivElement>) {
    const drag = dragRef.current;
    if (!drag || drag.pointerId !== event.pointerId) return;

    event.preventDefault();

    const width = resizeColumnWidthFromPointer(drag.startWidth, event.clientX - drag.startX);
    setColumnWidth(drag.columnId, width);
  }

  function endPointerResize(
    event: PointerEvent<HTMLDivElement>,
    options: { restore?: boolean } = {},
  ) {
    const drag = dragRef.current;
    if (!drag || drag.pointerId !== event.pointerId) return;

    if (options.restore) {
      setColumnWidth(drag.columnId, drag.startWidth);
    }

    dragRef.current = null;

    if (event.currentTarget.hasPointerCapture(event.pointerId)) {
      event.currentTarget.releasePointerCapture(event.pointerId);
    }
  }

  function handleLostPointerCapture(event: PointerEvent<HTMLDivElement>) {
    if (dragRef.current?.pointerId === event.pointerId) {
      dragRef.current = null;
    }
  }

  function handleKeyDown(event: KeyboardEvent<HTMLDivElement>) {
    const drag = dragRef.current;

    if (drag && event.key === "Escape") {
      event.preventDefault();
      event.stopPropagation();

      const pointerId = drag.pointerId;
      setColumnWidth(drag.columnId, drag.startWidth);
      dragRef.current = null;

      if (event.currentTarget.hasPointerCapture(pointerId)) {
        event.currentTarget.releasePointerCapture(pointerId);
      }

      return;
    }

    const nextWidth = resizeColumnWidthByKeyboard(column.getSize(), event.key);

    if (nextWidth === null) return;

    event.preventDefault();
    event.stopPropagation();
    setColumnWidth(column.id, nextWidth);
  }

  return (
    <div
      role="separator"
      aria-orientation="vertical"
      aria-label={t("dataTable.resize.aria", { label })}
      aria-valuemin={MIN_COLUMN_WIDTH}
      aria-valuenow={Math.round(column.getSize())}
      tabIndex={0}
      title={t("dataTable.resize.title")}
      onPointerDown={handlePointerDown}
      onPointerMove={handlePointerMove}
      onPointerUp={(event) => endPointerResize(event)}
      onPointerCancel={(event) => endPointerResize(event, { restore: true })}
      onLostPointerCapture={handleLostPointerCapture}
      onKeyDown={handleKeyDown}
      onDoubleClick={(event) => {
        event.preventDefault();
        event.stopPropagation();
        resetColumnWidth();
      }}
      onClick={(event) => event.stopPropagation()}
      className={cn(
        "absolute inset-y-0 right-0 z-10 flex w-3 cursor-col-resize touch-none items-center justify-end outline-none select-none",
        "after:absolute after:inset-y-1.5 after:right-0 after:w-px after:bg-border after:transition-colors",
        "hover:bg-border/20 hover:after:bg-primary/70",
        "focus-visible:bg-primary/10 focus-visible:after:inset-y-0 focus-visible:after:w-0.5 focus-visible:after:bg-primary",
        className,
      )}
    />
  );
}
