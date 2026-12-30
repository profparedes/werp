import { Loader2, Trash2 } from "lucide-react";
import { useTranslation } from "react-i18next";

import { FileErrorAlert } from "@/components/files/FileErrorAlert";
import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";

export interface ConfirmDeleteDialogProps {
  title: string;
  description: string;
  confirmLabel?: string;
  isPending: boolean;
  error?: unknown;
  onClose: () => void;
  onConfirm: () => void;
}

/**
 * Delete confirmation for folders and files. Keeps API errors visible in the
 * dialog (e.g. a `409` block for active subfolders/files/links).
 */
export function ConfirmDeleteDialog({
  title,
  description,
  confirmLabel,
  isPending,
  error,
  onClose,
  onConfirm,
}: ConfirmDeleteDialogProps) {
  const { t } = useTranslation();

  return (
    <Dialog
      open
      onOpenChange={(next) => {
        if (!next && !isPending) onClose();
      }}
    >
      <DialogContent className="z-[70] sm:max-w-md" overlayClassName="z-[70]">
        <DialogHeader>
          <DialogTitle>{title}</DialogTitle>
          <DialogDescription>{description}</DialogDescription>
        </DialogHeader>

        <FileErrorAlert error={error} fallback={t("files.errors.deleteItem")} />

        <DialogFooter>
          <Button type="button" variant="outline" onClick={onClose} disabled={isPending}>
            {t("common.cancel")}
          </Button>
          <Button type="button" variant="destructive" onClick={onConfirm} disabled={isPending}>
            {isPending ? (
              <Loader2 className="animate-spin" aria-hidden="true" />
            ) : (
              <Trash2 aria-hidden="true" />
            )}
            {isPending ? t("files.actions.deleting") : (confirmLabel ?? t("common.delete"))}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
