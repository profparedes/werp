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
import {
  buildFolderSelectOptions,
  FILE_NAME_MAX_LENGTH,
  type FileUpdatePayload,
  type Folder,
  type StoredFileItem,
} from "@/lib/files";

export interface RenameMoveFileDialogProps {
  file: StoredFileItem;
  folders: Folder[];
  isPending: boolean;
  error?: unknown;
  onSubmit: (payload: FileUpdatePayload) => void;
  onClose: () => void;
}

const selectClassName =
  "flex h-9 w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-1 text-base shadow-xs outline-none transition-[color,box-shadow] focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-50 md:text-sm dark:bg-input/30";

/**
 * Renomeia e/ou move um arquivo via `PATCH /api/files/{id}`. O seletor de
 * destino lista todas as pastas do tenant com o caminho completo.
 */
export function RenameMoveFileDialog({
  file,
  folders,
  isPending,
  error,
  onSubmit,
  onClose,
}: RenameMoveFileDialogProps) {
  const [name, setName] = useState(file.name);
  const [folderId, setFolderId] = useState(file.folder_id ?? "");
  const [localError, setLocalError] = useState<string | null>(null);
  const options = buildFolderSelectOptions(folders);

  function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const trimmed = name.trim();

    if (!trimmed) {
      setLocalError("Informe o nome do arquivo.");
      return;
    }

    if (trimmed.length > FILE_NAME_MAX_LENGTH) {
      setLocalError(`O nome deve ter no máximo ${FILE_NAME_MAX_LENGTH} caracteres.`);
      return;
    }

    setLocalError(null);
    onSubmit({
      name: trimmed,
      folder_id: folderId === "" ? null : folderId,
    });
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
            <DialogTitle>Renomear ou mover arquivo</DialogTitle>
            <DialogDescription>
              Atualize o nome e escolha a pasta de destino do arquivo no tenant.
            </DialogDescription>
          </DialogHeader>

          <div className="space-y-2">
            <label htmlFor="file-rename-name" className="text-sm font-medium">
              Nome do arquivo
            </label>
            <Input
              id="file-rename-name"
              value={name}
              onChange={(event) => {
                setName(event.target.value);
                if (localError) setLocalError(null);
              }}
              maxLength={FILE_NAME_MAX_LENGTH}
              autoFocus
              autoComplete="off"
              disabled={isPending}
              aria-invalid={localError ? true : undefined}
              aria-describedby={localError ? "file-rename-name-error" : undefined}
            />
            {localError && (
              <p id="file-rename-name-error" role="alert" className="text-xs text-destructive">
                {localError}
              </p>
            )}
          </div>

          <div className="space-y-2">
            <label htmlFor="file-move-folder" className="text-sm font-medium">
              Pasta de destino
            </label>
            <select
              id="file-move-folder"
              value={folderId}
              onChange={(event) => setFolderId(event.target.value)}
              disabled={isPending}
              className={selectClassName}
            >
              <option value="">Raiz (sem pasta)</option>
              {options.map((option) => (
                <option key={option.id} value={option.id}>
                  {option.label}
                </option>
              ))}
            </select>
          </div>

          <FileErrorAlert error={error} fallback="Não foi possível atualizar o arquivo." />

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
              {isPending ? "Salvando..." : "Salvar"}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}
