import { useEffect, useState } from "react";
import { CircleAlert, Loader2, Trash2 } from "lucide-react";
import { useTranslation } from "react-i18next";
import type { ModuleDefinition } from "@werp/shared-types";

import { TypeToConfirmInput } from "@/components/forms/TypeToConfirmInput";
import { Button } from "@/components/ui/button";
import { useActiveLocale } from "@/hooks/useLocale";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { isDeleteConfirmationValid } from "@/lib/delete-confirmation";
import { dependentSummary } from "@/lib/delete-errors";
import type { ModuleRecord } from "@/lib/module-endpoints";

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
  const { t } = useTranslation();
  const locale = useActiveLocale();
  const [confirmationValue, setConfirmationValue] = useState("");
  const recordId = record?.id ?? null;
  const isConfirmationValid = isDeleteConfirmationValid(confirmationValue, locale);
  const message = error instanceof Error ? error.message : typeof error === "string" ? error : null;
  const dependents = dependentSummary(error);
  const shortId = record ? record.id.slice(0, 8) : null;

  // Never reuse a confirmation from a previous open cycle, another record or the previous locale.
  useEffect(() => {
    setConfirmationValue("");
  }, [open, recordId, locale]);

  return (
    <Dialog open={open} onOpenChange={(next) => !isPending && onOpenChange(next)}>
      <DialogContent className="sm:max-w-md" closeDisabled={isPending}>
        <DialogHeader>
          <DialogTitle>
            {t("modules.deleteDialog.title", { label: module.singular_label.toLowerCase() })}
          </DialogTitle>
          <DialogDescription>{t("modules.deleteDialog.description")}</DialogDescription>
        </DialogHeader>

        {shortId && (
          <p className="rounded-md border bg-muted/40 px-3 py-2 text-xs text-muted-foreground">
            {t("modules.deleteDialog.record")} <span className="font-mono">{shortId}…</span>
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
                <p className="text-xs">
                  {t("modules.deleteDialog.dependents", { list: dependents.join(", ") })}
                </p>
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
            {t("common.cancel")}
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
            {isPending ? t("modules.deleteDialog.deleting") : t("modules.deleteDialog.delete")}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
