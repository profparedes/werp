import { useState, type FormEvent } from "react";
import { Loader2, Save } from "lucide-react";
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
import { Input } from "@/components/ui/input";
import { formatInteger } from "@/i18n/format";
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
 * Renames and/or moves a file via `PATCH /api/files/{id}`. The destination
 * selector lists all tenant folders with their full paths.
 */
export function RenameMoveFileDialog({
  file,
  folders,
  isPending,
  error,
  onSubmit,
  onClose,
}: RenameMoveFileDialogProps) {
  const { t } = useTranslation();
  const [name, setName] = useState(file.name);
  const [folderId, setFolderId] = useState(file.folder_id ?? "");
  const [localError, setLocalError] = useState<string | null>(null);
  const options = buildFolderSelectOptions(folders);

  function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const trimmed = name.trim();

    if (!trimmed) {
      setLocalError(t("files.renameMove.nameRequired"));
      return;
    }

    if (trimmed.length > FILE_NAME_MAX_LENGTH) {
      setLocalError(
        t("files.validation.maxLength", {
          max: formatInteger(FILE_NAME_MAX_LENGTH),
        }),
      );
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
            <DialogTitle>{t("files.renameMove.title")}</DialogTitle>
            <DialogDescription>{t("files.renameMove.description")}</DialogDescription>
          </DialogHeader>

          <div className="space-y-2">
            <label htmlFor="file-rename-name" className="text-sm font-medium">
              {t("files.renameMove.nameLabel")}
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
              {t("files.upload.destinationLabel")}
            </label>
            <select
              id="file-move-folder"
              value={folderId}
              onChange={(event) => setFolderId(event.target.value)}
              disabled={isPending}
              className={selectClassName}
            >
              <option value="">{t("files.renameMove.rootOption")}</option>
              {options.map((option) => (
                <option key={option.id} value={option.id}>
                  {option.label}
                </option>
              ))}
            </select>
          </div>

          <FileErrorAlert error={error} fallback={t("files.errors.updateFile")} />

          <DialogFooter>
            <Button type="button" variant="outline" onClick={onClose} disabled={isPending}>
              {t("common.cancel")}
            </Button>
            <Button type="submit" disabled={isPending}>
              {isPending ? (
                <Loader2 className="animate-spin" aria-hidden="true" />
              ) : (
                <Save aria-hidden="true" />
              )}
              {isPending ? t("files.actions.saving") : t("common.save")}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}
