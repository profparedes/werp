import type { RowData } from "@tanstack/react-table";

declare module "@tanstack/react-table" {
  // eslint-disable-next-line @typescript-eslint/no-unused-vars -- parameters required by the TanStack Table signature
  interface ColumnMeta<TData extends RowData, TValue> {
    /**
     * Label used in the column visibility menu and resize handle when `header`
     * is not a string (e.g. a custom header with an icon or sort button).
     */
    label?: string;
    /**
     * Initial width (px) for data columns. Applied only to the in-memory table
     * state and intentionally never persisted (WERP-048).
     */
    defaultWidth?: number;
  }
}

/** Fallback width for data columns without `meta.defaultWidth`/`size` (px). */
export const DEFAULT_COLUMN_WIDTH = 160;
/** Minimum width allowed when resizing or clamping a data column (px). */
export const MIN_COLUMN_WIDTH = 72;
/** Width delta applied by ArrowLeft/ArrowRight on the resize handle (px). */
export const KEYBOARD_RESIZE_STEP = 16;
/** Prefix shared by internal slot columns (`__data_table_extra`, `__data_table_actions`, ...). */
export const INTERNAL_COLUMN_PREFIX = "__data_table_";
/** Compact fallback width for internal slot columns without an explicit size (px). */
export const INTERNAL_COLUMN_FALLBACK_WIDTH = 48;

export function isInternalDataTableColumn(columnId: string): boolean {
  return columnId.startsWith(INTERNAL_COLUMN_PREFIX);
}

export function clampColumnWidth(width: number, minWidth = MIN_COLUMN_WIDTH): number {
  if (!Number.isFinite(width)) return minWidth;

  return Math.max(minWidth, Math.round(width));
}

export interface ColumnSizingSource {
  id?: string;
  size?: number;
  meta?: {
    defaultWidth?: number;
  };
}

/**
 * Resolves the initial width for a column definition. Internal slot columns
 * stay compact (never take a large default width) while data columns use
 * `meta.defaultWidth`, falling back to `size` and the generic default.
 */
export function resolveDefaultColumnWidth(column: ColumnSizingSource): number {
  if (column.id && isInternalDataTableColumn(column.id)) {
    if (column.size !== undefined && Number.isFinite(column.size) && column.size > 0) {
      return Math.max(1, Math.round(column.size));
    }

    return INTERNAL_COLUMN_FALLBACK_WIDTH;
  }

  const width = column.meta?.defaultWidth ?? column.size ?? DEFAULT_COLUMN_WIDTH;

  return clampColumnWidth(width);
}

/** Live width while dragging: start width plus pointer delta, clamped to the minimum. */
export function resizeColumnWidthFromPointer(
  startWidth: number,
  deltaX: number,
  minWidth = MIN_COLUMN_WIDTH,
): number {
  const safeDelta = Number.isFinite(deltaX) ? deltaX : 0;

  return clampColumnWidth(startWidth + safeDelta, minWidth);
}

/** Keyboard adjustment for the focused resize handle; returns `null` for unrelated keys. */
export function resizeColumnWidthByKeyboard(
  currentWidth: number,
  key: string,
  step = KEYBOARD_RESIZE_STEP,
  minWidth = MIN_COLUMN_WIDTH,
): number | null {
  if (key === "ArrowLeft") return clampColumnWidth(currentWidth - step, minWidth);
  if (key === "ArrowRight") return clampColumnWidth(currentWidth + step, minWidth);

  return null;
}

/** Human-readable column label used by the visibility menu and resize handle aria-label. */
export function resolveColumnLabel(column: {
  id: string;
  meta?: { label?: string };
  header?: unknown;
}): string {
  const metaLabel = column.meta?.label;
  if (metaLabel) return metaLabel;

  if (typeof column.header === "string" && column.header.trim().length > 0) {
    return column.header;
  }

  return column.id;
}
