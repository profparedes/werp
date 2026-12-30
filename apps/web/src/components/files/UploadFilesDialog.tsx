import { useRef, useState, type ChangeEvent } from "react";
import { CheckCircle2, CircleAlert, Clock, Loader2, Upload, X } from "lucide-react";
import { Trans, useTranslation } from "react-i18next";

import { FileErrorAlert } from "@/components/files/FileErrorAlert";
import { FileTypeIcon } from "@/components/files/FileTypeIcon";
import { StorageQuotaNotice } from "@/components/files/StorageQuotaNotice";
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
  useUploadFiles,
  type UploadItemStatus,
  type UploadProgressPatch,
  type UploadFilesResult,
} from "@/hooks/useFiles";
import { formatInteger } from "@/i18n/format";
import {
  ALLOWED_FILE_MIME_TYPES,
  checkStorageQuota,
  fileTypeLabel,
  formatBytes,
  getStorageQuotaStatus,
  MAX_UPLOAD_BYTES,
  validateUploadFile,
  type AllowedFileMimeType,
} from "@/lib/files";
import { useAuthStore } from "@/store/auth-store";

interface UploadDialogItem {
  id: string;
  file: File;
  mimeType: AllowedFileMimeType | null;
  status: UploadItemStatus;
  progress: number;
  error: string | null;
}

export interface UploadFilesDialogProps {
  folderId: string | null;
  folderLabel: string;
  onClose: () => void;
  onCompleted?: (result: UploadFilesResult) => void;
}

/**
 * Batch upload dialog for the current folder.
 *
 * Validates type/size on the client before calling the API, shows each file's
 * real status and progress, and keeps per-item errors visible (including quota
 * exceeded at confirmation). On completion, `useUploadFiles` invalidates the
 * file list and tenant quota.
 */
export function UploadFilesDialog({
  folderId,
  folderLabel,
  onClose,
  onCompleted,
}: UploadFilesDialogProps) {
  const { t } = useTranslation();
  const upload = useUploadFiles();
  const tenant = useAuthStore((state) => state.tenant);
  const idCounter = useRef(0);
  const [items, setItems] = useState<UploadDialogItem[]>([]);

  const quotaStatus = getStorageQuotaStatus(tenant);
  const quotaFull = quotaStatus.hasLimit && quotaStatus.isFull;
  const uploadable = items.filter((item) => item.mimeType !== null && item.status !== "success");

  function statusLabel(item: UploadDialogItem): string {
    switch (item.status) {
      case "queued":
        return t("files.upload.status.queued");
      case "requesting":
        return t("files.upload.status.requesting");
      case "uploading":
        return t("files.upload.status.uploading", {
          progress: formatInteger(item.progress),
        });
      case "confirming":
        return t("files.upload.status.confirmingMetadata");
      case "success":
        return t("files.upload.status.success");
      case "error":
        return t("files.upload.status.error");
    }
  }

  function handleEntryChange(id: string, patch: UploadProgressPatch) {
    setItems((current) =>
      current.map((item) =>
        item.id === id
          ? {
              ...item,
              ...(patch.status !== undefined ? { status: patch.status } : {}),
              ...(patch.progress !== undefined ? { progress: patch.progress } : {}),
              ...(patch.error !== undefined ? { error: patch.error } : {}),
            }
          : item,
      ),
    );
  }

  function handleFilesSelected(event: ChangeEvent<HTMLInputElement>) {
    const files = Array.from(event.target.files ?? []);
    if (files.length === 0) return;

    const nextItems: UploadDialogItem[] = files.map((file) => {
      idCounter.current += 1;
      const validation = validateUploadFile(file);
      const quotaCheck = validation.error ? null : checkStorageQuota(file.size, tenant);
      const error = validation.error ?? quotaCheck?.message ?? null;
      return {
        id: `upload-${idCounter.current}`,
        file,
        mimeType: validation.mimeType,
        status: error ? "error" : "queued",
        progress: 0,
        error,
      };
    });

    setItems((current) => [...current, ...nextItems]);
    event.target.value = "";
  }

  function removeItem(id: string) {
    setItems((current) => current.filter((item) => item.id !== id));
  }

  function handleUpload() {
    if (upload.isPending || uploadable.length === 0) return;

    const entries = uploadable.map((item) => ({
      id: item.id,
      file: item.file,
      mimeType: item.mimeType as AllowedFileMimeType,
    }));
    const entryIds = new Set(entries.map((entry) => entry.id));

    setItems((current) =>
      current.map((item) =>
        entryIds.has(item.id) ? { ...item, status: "queued", progress: 0, error: null } : item,
      ),
    );

    upload.mutate(
      { entries, folderId, onEntryChange: handleEntryChange },
      {
        onSuccess: (result) => {
          if (result.succeeded > 0) onCompleted?.(result);
        },
      },
    );
  }

  const acceptTypes = ALLOWED_FILE_MIME_TYPES.join(",");
  const summary = upload.data;

  return (
    <Dialog
      open
      onOpenChange={(next) => {
        if (!next && !upload.isPending) onClose();
      }}
    >
      <DialogContent className="sm:max-w-lg">
        <DialogHeader>
          <DialogTitle>{t("files.upload.title")}</DialogTitle>
          <DialogDescription>
            <Trans
              i18nKey="files.upload.description"
              values={{ folder: folderLabel, max: formatBytes(MAX_UPLOAD_BYTES) }}
              components={{ strong: <span className="font-medium" /> }}
            />
          </DialogDescription>
        </DialogHeader>

        <StorageQuotaNotice />

        <div className="space-y-2">
          <label htmlFor="upload-files-input" className="text-sm font-medium">
            {t("files.upload.selectFilesLabel")}
          </label>
          <Input
            id="upload-files-input"
            type="file"
            multiple
            accept={`${acceptTypes},.pdf,.png,.jpg,.jpeg`}
            onChange={handleFilesSelected}
            disabled={upload.isPending}
          />
          <p className="text-xs text-muted-foreground">{t("files.upload.helper")}</p>
        </div>

        {items.length > 0 && (
          <ul
            className="max-h-72 space-y-2 overflow-y-auto pr-1"
            aria-label={t("files.upload.selectedListAria")}
          >
            {items.map((item) => {
              const isInProgress =
                item.status === "requesting" ||
                item.status === "uploading" ||
                item.status === "confirming";

              return (
                <li key={item.id} className="space-y-2 rounded-lg border p-3">
                  <div className="flex items-start gap-2">
                    <FileTypeIcon mimeType={item.mimeType ?? item.file.type} className="mt-0.5" />
                    <div className="min-w-0 flex-1 space-y-0.5">
                      <p className="truncate text-sm font-medium" title={item.file.name}>
                        {item.file.name}
                      </p>
                      <p className="text-xs text-muted-foreground">
                        {item.mimeType
                          ? fileTypeLabel(item.mimeType)
                          : t("files.upload.invalidType")}{" "}
                        · {formatBytes(item.file.size)}
                      </p>
                    </div>

                    <div className="flex shrink-0 items-center gap-1">
                      {item.status === "success" && (
                        <span className="flex items-center gap-1 text-xs font-medium text-success">
                          <CheckCircle2 className="size-4" aria-hidden="true" />
                          {t("files.upload.status.success")}
                        </span>
                      )}
                      {item.status === "error" && (
                        <span className="flex items-center gap-1 text-xs font-medium text-destructive">
                          <CircleAlert className="size-4" aria-hidden="true" />
                          {t("files.status.failed")}
                        </span>
                      )}
                      {isInProgress && (
                        <span className="flex items-center gap-1 text-xs font-medium text-info">
                          <Loader2 className="size-4 animate-spin" aria-hidden="true" />
                          {statusLabel(item)}
                        </span>
                      )}
                      {item.status === "queued" && (
                        <span className="flex items-center gap-1 text-xs font-medium text-muted-foreground">
                          <Clock className="size-4" aria-hidden="true" />
                          {statusLabel(item)}
                        </span>
                      )}
                      {!upload.isPending && !isInProgress && (
                        <Button
                          type="button"
                          variant="ghost"
                          size="icon-sm"
                          className="size-7 text-muted-foreground hover:text-foreground"
                          onClick={() => removeItem(item.id)}
                          aria-label={t("files.upload.removeAria", { name: item.file.name })}
                        >
                          <X className="size-3.5" aria-hidden="true" />
                        </Button>
                      )}
                    </div>
                  </div>

                  {(item.status === "uploading" || item.status === "confirming") && (
                    <div
                      role="progressbar"
                      aria-label={t("files.upload.progressAria", { name: item.file.name })}
                      aria-valuemin={0}
                      aria-valuemax={100}
                      aria-valuenow={item.progress}
                      className="h-1.5 w-full overflow-hidden rounded-full bg-muted"
                    >
                      <div
                        className="h-full rounded-full bg-primary transition-all"
                        style={{ width: `${item.progress}%` }}
                      />
                    </div>
                  )}

                  {item.status === "error" && item.error && (
                    <p className="text-xs text-destructive">{item.error}</p>
                  )}
                </li>
              );
            })}
          </ul>
        )}

        {summary && (
          <p
            role="status"
            className={
              summary.failed > 0
                ? "text-sm font-medium text-warning-foreground dark:text-warning"
                : "text-sm font-medium text-success"
            }
          >
            {t("files.upload.summary.succeeded", {
              count: summary.succeeded,
              value: formatInteger(summary.succeeded),
            })}
            {summary.failed > 0 &&
              ` ${t("files.upload.summary.failed", {
                count: summary.failed,
                value: formatInteger(summary.failed),
              })}`}
          </p>
        )}

        <FileErrorAlert error={upload.error} fallback={t("files.errors.uploadFinish")} />

        <DialogFooter>
          <Button type="button" variant="outline" onClick={onClose} disabled={upload.isPending}>
            {summary ? t("common.close") : t("common.cancel")}
          </Button>
          {uploadable.length > 0 && (
            <Button type="button" onClick={handleUpload} disabled={upload.isPending || quotaFull}>
              {upload.isPending ? (
                <Loader2 className="animate-spin" aria-hidden="true" />
              ) : (
                <Upload aria-hidden="true" />
              )}
              {upload.isPending
                ? t("files.upload.submitting")
                : t("files.upload.submit", {
                    count: uploadable.length,
                    value: formatInteger(uploadable.length),
                  })}
            </Button>
          )}
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
