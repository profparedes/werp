import type { RowSelectionState } from "@tanstack/react-table";

import { formatInteger } from "../i18n/format";
import { i18n } from "../i18n/config";

export interface BulkDeleteFailure {
  id: string;
  error: unknown;
}

export interface BulkDeleteResult {
  deletedIds: string[];
  failures: BulkDeleteFailure[];
}

/** Maximum number of labels shown in the bulk-delete confirmation summary. */
export const BULK_DELETE_PREVIEW_LIMIT = 5;

/** Returns the IDs explicitly marked as selected in TanStack's row selection. */
export function selectedIdsFromRowSelection(selection: RowSelectionState): string[] {
  return Object.entries(selection)
    .filter(([, selected]) => selected === true)
    .map(([id]) => id);
}

/** Keeps only the selected IDs present in `idsToKeep`, dropping false entries. */
export function keepSelectedIds(
  selection: RowSelectionState,
  idsToKeep: readonly string[],
): RowSelectionState {
  const allowed = new Set(idsToKeep);
  const next: RowSelectionState = {};

  for (const id of selectedIdsFromRowSelection(selection)) {
    if (allowed.has(id)) {
      next[id] = true;
    }
  }

  return next;
}

/** Selection state with only the given IDs marked as selected. */
export function rowSelectionFromIds(ids: readonly string[]): RowSelectionState {
  const next: RowSelectionState = {};

  for (const id of new Set(ids)) {
    next[id] = true;
  }

  return next;
}

/** Localized success feedback after all selected records are deleted. */
export function bulkDeleteSuccessMessage(count: number, singularLabel: string): string {
  return i18n.t("modules.bulkDelete.success", {
    count,
    value: formatInteger(count),
    label: singularLabel.toLowerCase(),
  });
}

/** Localized screen-reader/feedback summary for total/partial bulk-delete outcomes. */
export function bulkDeleteResultSummary(result: BulkDeleteResult): string {
  const deleted = result.deletedIds.length;
  const failed = result.failures.length;

  return i18n.t("modules.bulkDelete.resultSummary", {
    deleted: i18n.t("modules.bulkDelete.resultDeleted", {
      count: deleted,
      value: formatInteger(deleted),
    }),
    failed: i18n.t("modules.bulkDelete.resultFailed", {
      count: failed,
      value: formatInteger(failed),
    }),
  });
}

/**
 * Splits labels into the preview shown in the dialog and the overflow count
 * (`e mais N`).
 */
export function summarizeBulkLabels(
  labels: readonly string[],
  limit = BULK_DELETE_PREVIEW_LIMIT,
): { visible: string[]; remaining: number } {
  const safeLimit = Math.max(0, Math.floor(limit));
  const visible = labels.slice(0, safeLimit);
  return { visible, remaining: Math.max(0, labels.length - visible.length) };
}
