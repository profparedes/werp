import type { VisibilityState } from "@tanstack/react-table";

/**
 * Converts the tenant `hidden_columns` list (from
 * `GET /api/settings/modules`) into TanStack Table's `columnVisibility` format.
 *
 * Missing keys remain visible (TanStack treats columns as visible by default).
 * Hidden columns must be optional/hideable, as validated by the API; required
 * columns never appear in this list.
 */
export function visibilityFromHiddenColumns(hiddenColumns: readonly string[]): VisibilityState {
  return Object.fromEntries(hiddenColumns.map((key) => [key, false]));
}

/**
 * Inverse of {@link visibilityFromHiddenColumns}: returns keys explicitly
 * marked `false` in `columnVisibility`.
 */
export function hiddenColumnsFromVisibility(visibility: VisibilityState): string[] {
  return Object.entries(visibility)
    .filter(([, visible]) => visible === false)
    .map(([key]) => key);
}
