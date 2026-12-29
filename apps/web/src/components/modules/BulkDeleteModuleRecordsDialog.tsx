import { useEffect, useId, useState } from "react";
import { CircleAlert, Loader2, Trash2 } from "lucide-react";
import type { ModuleDefinition } from "@werp/shared-types";

import { TypeToConfirmInput } from "@/components/forms/TypeToConfirmInput";
import { Button } from "@/components/ui/button";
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
 * Reuses the type-to-confirm `DELETAR` field from WERP-052 and shows per-item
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
  const [confirmationValue, setConfirmationValue] = useState("");
  const errorListId = useId();
  const count = records.length;
  const recordIdsKey = records.map((record) => record.id).join(",");
  const isConfirmationValid = isDeleteConfirmationValid(confirmationValue);
  const singular = module.singular_label.toLowerCase();
  const resolvedLabel =
    getRecordLabel ?? ((record: ModuleRecord) => formatReferenceLabel(module.key, record));
  const labels = records.map((record) => resolvedLabel(record));
  const { visible: previewLabels, remaining } = summarizeBulkLabels(labels);
  const failures = result?.failures ?? [];
  const deletedCount = result?.deletedIds.length ?? 0;
  const generalMessage =
    error instanceof Error ? error.message : typeof error === "string" ? error : null;

  // Never reuse a confirmation from a previous open cycle or selection.
  useEffect(() => {
    setConfirmationValue("");
  }, [open, recordIdsKey]);

  const labelForId = (id: string): string => {
    const record = records.find((item) => item.id === id);
    return record ? resolvedLabel(record) : referenceFallbackLabel(id);
  };

  return (
    <Dialog open={open} onOpenChange={(next) => !isPending && onOpenChange(next)}>
      <DialogContent className="sm:max-w-md" closeDisabled={isPending}>
        <DialogHeader>
          <DialogTitle>
            Excluir {count} {count === 1 ? "registro" : "registros"} de {singular}?
          </DialogTitle>
          <DialogDescription>
            {count === 1
              ? `O registro selecionado de ${module.label}`
              : `Os ${count} registros selecionados de ${module.label}`}{" "}
            {count === 1 ? "será removido" : "serão removidos"} da listagem (soft delete) e{" "}
            {count === 1 ? "poderá" : "poderão"} deixar de aparecer em relatórios e vínculos. Esta
            ação não pode ser desfeita pela interface.
          </DialogDescription>
        </DialogHeader>

        {count > 0 && (
          <div className="rounded-md border bg-muted/40 px-3 py-2 text-xs text-muted-foreground">
            <p className="mb-1 font-medium text-foreground">Registros selecionados</p>
            <ul className="space-y-0.5">
              {previewLabels.map((label, index) => (
                <li key={`${records[index]?.id ?? index}`} className="break-words">
                  {label}
                </li>
              ))}
            </ul>
            {remaining > 0 && (
              <p className="mt-1">
                e mais {remaining} {remaining === 1 ? "registro" : "registros"}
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
                  `${deletedCount} ${deletedCount === 1 ? "excluído" : "excluídos"}; `}
                {failures.length}{" "}
                {failures.length === 1
                  ? "registro não pôde ser excluído"
                  : "registros não puderam ser excluídos"}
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
                      <> Dependentes vinculados: {dependents.join(", ")}.</>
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
            Cancelar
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
              ? "Excluindo..."
              : `Excluir ${count} ${count === 1 ? "registro" : "registros"}`}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
