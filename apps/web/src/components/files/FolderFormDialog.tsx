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
import { FOLDER_NAME_MAX_LENGTH } from "@/lib/files";

export interface FolderFormDialogProps {
  mode: "create" | "rename";
  initialName?: string;
  /** Name of the location where the folder will be created (`create` mode). */
  locationLabel?: string;
  isPending: boolean;
  error?: unknown;
  onSubmit: (name: string) => void;
  onClose: () => void;
}

/**
 * Create/rename folder dialog. Mounted only while open so the field starts with
 * the current name and local state resets on close.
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
  const { t } = useTranslation();
  const [name, setName] = useState(initialName);
  const [localError, setLocalError] = useState<string | null>(null);
  const isCreate = mode === "create";

  function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const trimmed = name.trim();

    if (!trimmed) {
      setLocalError(t("files.folders.nameRequired"));
      return;
    }

    if (trimmed.length > FOLDER_NAME_MAX_LENGTH) {
      setLocalError(
        t("files.validation.maxLength", {
          max: formatInteger(FOLDER_NAME_MAX_LENGTH),
        }),
      );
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
            <DialogTitle>
              {isCreate ? t("files.folders.createTitle") : t("files.folders.renameTitle")}
            </DialogTitle>
            <DialogDescription>
              {isCreate
                ? t("files.folders.createDescription", {
                    location: locationLabel ?? t("files.root"),
                  })
                : t("files.folders.renameDescription")}
            </DialogDescription>
          </DialogHeader>

          <div className="space-y-2">
            <label htmlFor="folder-name" className="text-sm font-medium">
              {t("files.folders.nameLabel")}
            </label>
            <Input
              id="folder-name"
              value={name}
              onChange={(event) => {
                setName(event.target.value);
                if (localError) setLocalError(null);
              }}
              placeholder={t("files.folders.namePlaceholder")}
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

          <FileErrorAlert error={error} fallback={t("files.errors.saveFolder")} />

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
              {isPending
                ? t("files.actions.saving")
                : isCreate
                  ? t("files.folders.createSubmit")
                  : t("common.save")}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}
