import { useEffect, useId, useState } from "react";
import { CircleAlert, Loader2, Trash2 } from "lucide-react";
import { useTranslation } from "react-i18next";
import type { ModuleDefinition } from "@werp/shared-types";

import { TypeToConfirmInput } from "@/components/forms/TypeToConfirmInput";
import { Button } from "@/components/ui/button";
import { useActiveLocale } from "@/hooks/useLocale";
import { formatInteger } from "@/i18n/format";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { summarizeBulkLabels, type BulkDeleteResult } from "@/lib/bulk-delete";
import { isDeleteConfirmationValid } from "@/lib/delete-confirmation";
import { deleteErrorMessage, dependentSummary } from "@/lib/delete-errors";
import type { ModuleRecord } from "@/lib/module-endpoints";
import { formatReferenceLabel, referenceFallbackLabel } from "@/lib/reference-labels";

export interface BulkDeleteModuleRecordsDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  module: ModuleDefinition;
  /** Currently selected/failed records that will be deleted on confirm. */
  records: readonly ModuleRecord[];
  /** Friendly label resolver (defaults to `formatReferenceLabel`). */
  getRecordLabel?: (record: ModuleRecord) => string;
  isPending: boolean;
  /** Last bulk result; failures stay visible until the dialog is closed/retried. */
  result?: BulkDeleteResult | null;
  /** Unexpected error outside the per-item failure list. */
  error?: string | Error | null;
  onConfirm: () => void;
}

/**
 * Confirmation for bulk-deleting module records (WERP-053).
 *
 * Reuses the type-to-confirm field from WERP-052 (locale word: `DELETAR`/`DELETE`)
 * and shows per-item
 * failures from partial/total failures so the user can retry the remaining
 * selection without losing context.
 */
export function BulkDeleteModuleRecordsDialog({
  open,
  onOpenChange,
  module,
  records,
  getRecordLabel,
  isPending,
  result,
  error,
  onConfirm,
}: BulkDeleteModuleRecordsDialogProps) {
  const { t } = useTranslation();
  const locale = useActiveLocale();
  const [confirmationValue, setConfirmationValue] = useState("");
  const errorListId = useId();
  const count = records.length;
  const recordIdsKey = records.map((record) => record.id).join(",");
  const isConfirmationValid = isDeleteConfirmationValid(confirmationValue, locale);
  const singular = module.singular_label.toLowerCase();
  const resolvedLabel =
    getRecordLabel ?? ((record: ModuleRecord) => formatReferenceLabel(module.key, record));
  const labels = records.map((record) => resolvedLabel(record));
  const { visible: previewLabels, remaining } = summarizeBulkLabels(labels);
  const failures = result?.failures ?? [];
  const deletedCount = result?.deletedIds.length ?? 0;
  const generalMessage =
    error instanceof Error ? error.message : typeof error === "string" ? error : null;

  // Never reuse a confirmation from a previous open cycle, selection or locale.
  useEffect(() => {
    setConfirmationValue("");
  }, [open, recordIdsKey, locale]);

  const labelForId = (id: string): string => {
    const record = records.find((item) => item.id === id);
    return record ? resolvedLabel(record) : referenceFallbackLabel(id);
  };

  return (
    <Dialog open={open} onOpenChange={(next) => !isPending && onOpenChange(next)}>
      <DialogContent className="sm:max-w-md" closeDisabled={isPending}>
        <DialogHeader>
          <DialogTitle>
            {t("modules.bulkDelete.title", {
              count,
              value: formatInteger(count),
              label: singular,
            })}
          </DialogTitle>
          <DialogDescription>
            {t("modules.bulkDelete.description", {
              count,
              value: formatInteger(count),
              moduleLabel: module.label,
            })}
          </DialogDescription>
        </DialogHeader>

        {count > 0 && (
          <div className="rounded-md border bg-muted/40 px-3 py-2 text-xs text-muted-foreground">
            <p className="mb-1 font-medium text-foreground">
              {t("modules.bulkDelete.selectedRecords")}
            </p>
            <ul className="space-y-0.5">
              {previewLabels.map((label, index) => (
                <li key={`${records[index]?.id ?? index}`} className="break-words">
                  {label}
                </li>
              ))}
            </ul>
            {remaining > 0 && (
              <p className="mt-1">
                {t("modules.bulkDelete.remaining", {
                  count: remaining,
                  value: formatInteger(remaining),
                })}
              </p>
            )}
          </div>
        )}

        {generalMessage && (
          <div
            role="alert"
            className="flex items-start gap-2 rounded-lg border border-destructive/40 bg-destructive/10 px-3 py-2 text-sm text-destructive"
          >
            <CircleAlert className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            <p>{generalMessage}</p>
          </div>
        )}

        {failures.length > 0 && (
          <div
            id={errorListId}
            role="alert"
            className="space-y-1.5 rounded-lg border border-destructive/40 bg-destructive/10 px-3 py-2 text-sm text-destructive"
          >
            <div className="flex items-start gap-2">
              <CircleAlert className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
              <p className="font-medium">
                {deletedCount > 0 &&
                  `${t("modules.bulkDelete.deletedProgress", {
                    count: deletedCount,
                    value: formatInteger(deletedCount),
                  })}; `}
                {t("modules.bulkDelete.failures", {
                  count: failures.length,
                  value: formatInteger(failures.length),
                })}
              </p>
            </div>
            <ul className="space-y-1 pl-6 text-xs">
              {failures.map((failure) => {
                const dependents = dependentSummary(failure.error);
                return (
                  <li key={failure.id} className="break-words">
                    <span className="font-medium">{labelForId(failure.id)}</span>:{" "}
                    {deleteErrorMessage(failure.error)}
                    {dependents.length > 0 && (
                      <> {t("modules.bulkDelete.dependents", { list: dependents.join(", ") })}</>
                    )}
                  </li>
                );
              })}
            </ul>
          </div>
        )}

        <TypeToConfirmInput
          value={confirmationValue}
          onValueChange={setConfirmationValue}
          disabled={isPending}
        />

        <DialogFooter>
          <Button
            type="button"
            variant="outline"
            onClick={() => onOpenChange(false)}
            disabled={isPending}
          >
            {t("common.cancel")}
          </Button>
          <Button
            type="button"
            variant="destructive"
            onClick={onConfirm}
            disabled={!isConfirmationValid || isPending || count === 0}
            aria-describedby={failures.length > 0 ? errorListId : undefined}
          >
            {isPending ? (
              <Loader2 className="animate-spin" aria-hidden="true" />
            ) : (
              <Trash2 aria-hidden="true" />
            )}
            {isPending
              ? t("modules.bulkDelete.deleting")
              : t("modules.bulkDelete.deleteButton", {
                  count,
                  value: formatInteger(count),
                })}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
