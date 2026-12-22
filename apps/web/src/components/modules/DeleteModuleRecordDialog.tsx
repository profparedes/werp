import { CircleAlert, Loader2, Trash2 } from "lucide-react";
import type { ModuleDefinition } from "@werp/shared-types";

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
import type { ModuleRecord } from "@/lib/module-endpoints";

const DEPENDENT_LABELS: Record<string, [singular: string, plural: string]> = {
  inspections: ["1 inspeção", "inspeções"],
  eps: ["1 EPS", "EPS"],
  ieis: ["1 IEIS", "IEIS"],
  joints: ["1 junta", "juntas"],
};

/**
 * Extrai a lista legível de `details.dependents` de um `409 CONFLICT`
 * (ex.: `{ inspections: 2 }` → `"2 inspeções"`).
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
  /** Erro da API (inclui `409` de dependentes). */
  error?: string | Error | null;
  onConfirm: () => void;
}

/**
 * Confirmação de exclusão de um registro do módulo.
 *
 * O erro permanece visível dentro do dialog para que o usuário entenda
 * bloqueios `409` (ex.: junta com inspeções vinculadas) sem perder o contexto.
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
  const message = error instanceof Error ? error.message : typeof error === "string" ? error : null;
  const dependents = dependentSummary(error);
  const shortId = record ? record.id.slice(0, 8) : null;

  return (
    <Dialog open={open} onOpenChange={(next) => !isPending && onOpenChange(next)}>
      <DialogContent className="sm:max-w-md">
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

        <DialogFooter>
          <Button
            type="button"
            variant="outline"
            onClick={() => onOpenChange(false)}
            disabled={isPending}
          >
            Cancelar
          </Button>
          <Button type="button" variant="destructive" onClick={onConfirm} disabled={isPending}>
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
