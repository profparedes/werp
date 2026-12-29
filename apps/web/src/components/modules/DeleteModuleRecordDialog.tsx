import { useEffect, useState } from "react";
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
import { ApiError } from "@/lib/api";
import { isDeleteConfirmationValid } from "@/lib/delete-confirmation";
import type { ModuleRecord } from "@/lib/module-endpoints";

const DEPENDENT_LABELS: Record<string, [singular: string, plural: string]> = {
  inspections: ["1 inspeção", "inspeções"],
  eps: ["1 EPS", "EPS"],
  ieis: ["1 IEIS", "IEIS"],
  joints: ["1 junta", "juntas"],
};

/**
 * Extracts the readable list from `details.dependents` on a `409 CONFLICT`
 * (e.g. `{ inspections: 2 }` → `"2 inspeções"`).
 */
function dependentSummary(error: string | Error | null | undefined): string[] {
  if (!(error instanceof ApiError) || error.status !== 409) return [];

  const dependents = error.details?.dependents;
  if (typeof dependents !== "object" || dependents === null || Array.isArray(dependents)) {
    return [];
  }

  return Object.entries(dependents)
    .filter((entry): entry is [string, number] => typeof entry[1] === "number" && entry[1] > 0)
    .map(([key, count]) => {
      const labels = DEPENDENT_LABELS[key];
      if (!labels) return `${count} ${key}`;
      return count === 1 ? labels[0] : `${count} ${labels[1]}`;
    });
}

export interface DeleteModuleRecordDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  module: ModuleDefinition;
  record: ModuleRecord | null;
  isPending: boolean;
  /** API error (including `409` for dependents). */
  error?: string | Error | null;
  onConfirm: () => void;
}

/**
 * Delete confirmation for a module record.
 *
 * The error stays visible inside the dialog so users understand `409` blocks
 * (e.g. a joint with linked inspections) without losing context.
 */
export function DeleteModuleRecordDialog({
  open,
  onOpenChange,
  module,
  record,
  isPending,
  error,
  onConfirm,
}: DeleteModuleRecordDialogProps) {
  const [confirmationValue, setConfirmationValue] = useState("");
  const recordId = record?.id ?? null;
  const isConfirmationValid = isDeleteConfirmationValid(confirmationValue);
  const message = error instanceof Error ? error.message : typeof error === "string" ? error : null;
  const dependents = dependentSummary(error);
  const shortId = record ? record.id.slice(0, 8) : null;

  // Never reuse a confirmation from a previous open cycle or another record.
  useEffect(() => {
    setConfirmationValue("");
  }, [open, recordId]);

  return (
    <Dialog open={open} onOpenChange={(next) => !isPending && onOpenChange(next)}>
      <DialogContent className="sm:max-w-md" closeDisabled={isPending}>
        <DialogHeader>
          <DialogTitle>Excluir {module.singular_label.toLowerCase()}?</DialogTitle>
          <DialogDescription>
            O registro será removido da listagem (soft delete) e poderá deixar de aparecer em
            relatórios e vínculos. Esta ação não pode ser desfeita pela interface.
          </DialogDescription>
        </DialogHeader>

        {shortId && (
          <p className="rounded-md border bg-muted/40 px-3 py-2 text-xs text-muted-foreground">
            Registro: <span className="font-mono">{shortId}…</span>
          </p>
        )}

        {message && (
          <div
            role="alert"
            className="flex items-start gap-2 rounded-lg border border-destructive/40 bg-destructive/10 px-3 py-2 text-sm text-destructive"
          >
            <CircleAlert className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            <div className="space-y-1">
              <p>{message}</p>
              {dependents.length > 0 && (
                <p className="text-xs">Dependentes vinculados: {dependents.join(", ")}.</p>
              )}
            </div>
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
            disabled={!isConfirmationValid || isPending}
          >
            {isPending ? (
              <Loader2 className="animate-spin" aria-hidden="true" />
            ) : (
              <Trash2 aria-hidden="true" />
            )}
            {isPending ? "Excluindo..." : "Excluir"}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
