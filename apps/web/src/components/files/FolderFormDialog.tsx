import { useState, type FormEvent } from "react";
import { Loader2, Save } from "lucide-react";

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
import { Input } from "@/components/ui/input";
import { FOLDER_NAME_MAX_LENGTH } from "@/lib/files";

export interface FolderFormDialogProps {
  mode: "create" | "rename";
  initialName?: string;
  /** Nome do local onde a pasta será criada (modo `create`). */
  locationLabel?: string;
  isPending: boolean;
  error?: unknown;
  onSubmit: (name: string) => void;
  onClose: () => void;
}

/**
 * Dialog de criação/renomeação de pasta. É montado apenas quando aberto para
 * inicializar o campo com o nome atual e limpar o estado local ao fechar.
 */
export function FolderFormDialog({
  mode,
  initialName = "",
  locationLabel,
  isPending,
  error,
  onSubmit,
  onClose,
}: FolderFormDialogProps) {
  const [name, setName] = useState(initialName);
  const [localError, setLocalError] = useState<string | null>(null);
  const isCreate = mode === "create";

  function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const trimmed = name.trim();

    if (!trimmed) {
      setLocalError("Informe o nome da pasta.");
      return;
    }

    if (trimmed.length > FOLDER_NAME_MAX_LENGTH) {
      setLocalError(`O nome deve ter no máximo ${FOLDER_NAME_MAX_LENGTH} caracteres.`);
      return;
    }

    setLocalError(null);
    onSubmit(trimmed);
  }

  return (
    <Dialog
      open
      onOpenChange={(next) => {
        if (!next && !isPending) onClose();
      }}
    >
      <DialogContent className="sm:max-w-md">
        <form onSubmit={handleSubmit} className="space-y-4" noValidate>
          <DialogHeader>
            <DialogTitle>{isCreate ? "Nova pasta" : "Renomear pasta"}</DialogTitle>
            <DialogDescription>
              {isCreate
                ? `A pasta será criada em ${locationLabel ?? "Raiz"}.`
                : "Informe o novo nome da pasta. Subpastas e arquivos são preservados."}
            </DialogDescription>
          </DialogHeader>

          <div className="space-y-2">
            <label htmlFor="folder-name" className="text-sm font-medium">
              Nome da pasta
            </label>
            <Input
              id="folder-name"
              value={name}
              onChange={(event) => {
                setName(event.target.value);
                if (localError) setLocalError(null);
              }}
              placeholder="Ex.: Laudos e certificados"
              maxLength={FOLDER_NAME_MAX_LENGTH}
              autoFocus
              autoComplete="off"
              disabled={isPending}
              aria-invalid={localError ? true : undefined}
              aria-describedby={localError ? "folder-name-error" : undefined}
            />
            {localError && (
              <p id="folder-name-error" role="alert" className="text-xs text-destructive">
                {localError}
              </p>
            )}
          </div>

          <FileErrorAlert error={error} fallback="Não foi possível salvar a pasta." />

          <DialogFooter>
            <Button type="button" variant="outline" onClick={onClose} disabled={isPending}>
              Cancelar
            </Button>
            <Button type="submit" disabled={isPending}>
              {isPending ? (
                <Loader2 className="animate-spin" aria-hidden="true" />
              ) : (
                <Save aria-hidden="true" />
              )}
              {isPending ? "Salvando..." : isCreate ? "Criar pasta" : "Salvar"}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}
