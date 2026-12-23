import { Loader2, Trash2 } from "lucide-react";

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
 * Confirmação de exclusão para pastas e arquivos. Mantém o erro da API visível
 * no dialog (ex.: bloqueio `409` por subpastas/arquivos/vínculos ativos).
 */
export function ConfirmDeleteDialog({
  title,
  description,
  confirmLabel = "Excluir",
  isPending,
  error,
  onClose,
  onConfirm,
}: ConfirmDeleteDialogProps) {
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

        <FileErrorAlert error={error} fallback="Não foi possível excluir o item." />

        <DialogFooter>
          <Button type="button" variant="outline" onClick={onClose} disabled={isPending}>
            Cancelar
          </Button>
          <Button type="button" variant="destructive" onClick={onConfirm} disabled={isPending}>
            {isPending ? (
              <Loader2 className="animate-spin" aria-hidden="true" />
            ) : (
              <Trash2 aria-hidden="true" />
            )}
            {isPending ? "Excluindo..." : confirmLabel}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
