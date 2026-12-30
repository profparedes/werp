import { useId } from "react";
import type { ModuleDefinition } from "@werp/shared-types";
import {
  CheckCircle2,
  CircleAlert,
  Clock,
  Loader2,
  Paperclip,
  RefreshCw,
  Trash2,
  Unlink,
} from "lucide-react";
import { useTranslation } from "react-i18next";

import { FileDropZone } from "@/components/files/FileDropZone";
import { FileErrorAlert } from "@/components/files/FileErrorAlert";
import { FileTypeIcon } from "@/components/files/FileTypeIcon";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import {
  attachmentMimeType,
  attachmentName,
  attachmentSizeBytes,
  isRetryableAttachment,
  type ModuleAttachmentsController,
  type ModuleAttachmentItem,
} from "@/hooks/useModuleAttachments";
import { formatInteger } from "@/i18n/format";
import {
  describeFileError,
  fileTypeLabel,
  formatBytes,
  formatFileDateTime,
  storedFileFromLink,
} from "@/lib/files";

export interface ModuleAttachmentsSectionProps {
  module: Pick<ModuleDefinition, "files_folder">;
  mode: "create" | "edit";
  recordId: string | null;
  /** Set after the create request succeeds while failed attachments remain. */
  createdRecordId: string | null;
  canWrite: boolean;
  allowAdd?: boolean;
  attachments: ModuleAttachmentsController;
}

function isInProgress(item: ModuleAttachmentItem): boolean {
  return (
    item.status === "requesting" ||
    item.status === "uploading" ||
    item.status === "confirming" ||
    item.status === "moving" ||
    item.status === "linking"
  );
}

/**
 * Attachments block embedded in `ModuleFormDialog` (WERP-038).
 *
 * Shows the drop zone (when writable and allowed), existing links in edit
 * mode (removable without deleting the file), and staged/new files with
 * per-item progress, errors, retry and removal.
 */
export function ModuleAttachmentsSection({
  module,
  mode,
  recordId,
  createdRecordId,
  canWrite,
  allowAdd = true,
  attachments,
}: ModuleAttachmentsSectionProps) {
  const { t } = useTranslation();
  const headingId = useId();
  const retryEntityId = mode === "edit" ? recordId : createdRecordId;
  const canRetry = canWrite && retryEntityId !== null;
  const hasItems = attachments.items.length > 0;

  function statusLabel(item: ModuleAttachmentItem): string {
    switch (item.status) {
      case "pending":
        return mode === "create"
          ? t("files.attachments.status.waitingRecord")
          : t("files.attachments.status.waitingUpload");
      case "requesting":
        return t("files.attachments.status.requesting");
      case "uploading":
        return t("files.attachments.status.uploading", {
          progress: formatInteger(item.progress),
        });
      case "confirming":
        return t("files.attachments.status.confirming");
      case "moving":
        return t("files.attachments.status.moving");
      case "linking":
        return t("files.attachments.status.linking");
      case "success":
        return t("files.attachments.status.attached");
      case "error":
        return t("files.attachments.status.failed");
    }
  }

  return (
    <section aria-labelledby={headingId} className="space-y-3 border-t pt-4">
      <div className="space-y-1">
        <h3 id={headingId} className="flex items-center gap-2 text-sm font-semibold">
          <Paperclip className="size-4 text-primary" aria-hidden="true" />
          {t("files.attachments.title")}
        </h3>
        <p className="text-xs text-muted-foreground">
          {mode === "edit"
            ? t("files.attachments.descriptionEdit", { folder: module.files_folder })
            : t("files.attachments.descriptionCreate", { folder: module.files_folder })}
        </p>
      </div>

      {canWrite && allowAdd ? (
        <FileDropZone
          onLocalFiles={attachments.addLocalFiles}
          onExistingFile={attachments.addExistingFile}
          disabled={attachments.busy}
          busy={attachments.busy}
        />
      ) : !canWrite ? (
        <p className="rounded-lg border border-dashed px-3 py-2 text-xs text-muted-foreground">
          {t("files.attachments.readOnlySectionNote")}
        </p>
      ) : null}

      {mode === "create" && createdRecordId === null && allowAdd && hasItems && (
        <p className="text-xs text-muted-foreground">{t("files.attachments.createPendingNote")}</p>
      )}

      {attachments.feedback && (
        <div
          role="status"
          className="flex items-start gap-2 rounded-lg border border-success/40 bg-success/10 px-3 py-2 text-sm text-success"
        >
          <CheckCircle2 className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
          <p>{attachments.feedback}</p>
        </div>
      )}

      {attachments.busy && (
        <p role="status" className="flex items-center gap-2 text-xs font-medium text-info">
          <Loader2 className="size-3.5 animate-spin" aria-hidden="true" />
          {t("files.attachments.processing")}
        </p>
      )}

      <FileErrorAlert error={attachments.removeLinkError} fallback={t("files.errors.removeLink")} />

      {mode === "edit" && (
        <div className="space-y-2">
          <div className="flex items-center justify-between gap-2">
            <h4 className="text-sm font-medium">{t("files.attachments.linkedHeading")}</h4>
            {!attachments.linksPending && !attachments.linksError && (
              <Badge variant="outline">
                {t("files.counts.files", {
                  count: attachments.links.length,
                  value: formatInteger(attachments.links.length),
                })}
              </Badge>
            )}
          </div>

          {attachments.linksPending ? (
            <div className="space-y-2" aria-hidden="true">
              {[0, 1].map((item) => (
                <div key={item} className="h-14 animate-pulse rounded-lg bg-muted" />
              ))}
              <span role="status" className="sr-only">
                {t("files.attachments.loadingLinked")}
              </span>
            </div>
          ) : attachments.linksError ? (
            <div className="space-y-2 rounded-lg border border-destructive/30 bg-destructive/5 p-3">
              <p className="text-xs text-destructive">
                {describeFileError(attachments.linksError, t("files.errors.loadLinkedFiles"))}
              </p>
              <Button
                type="button"
                variant="outline"
                size="sm"
                onClick={attachments.refetchLinks}
                disabled={attachments.linksFetching}
              >
                <RefreshCw
                  className={attachments.linksFetching ? "animate-spin" : undefined}
                  aria-hidden="true"
                />
                {t("common.retry")}
              </Button>
            </div>
          ) : attachments.links.length === 0 ? (
            <p className="rounded-lg border border-dashed px-3 py-4 text-center text-xs text-muted-foreground">
              {t("files.attachments.emptyLinked")}
            </p>
          ) : (
            <ul className="space-y-2" aria-label={t("files.attachments.listAria")}>
              {attachments.links.map((link) => {
                const file = storedFileFromLink(link);
                const removing = attachments.removingLinkId === link.id;

                return (
                  <li key={link.id} className="rounded-lg border p-2.5">
                    <div className="flex items-start gap-2.5">
                      <span className="mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-md bg-muted">
                        <FileTypeIcon mimeType={file.mime_type} className="size-4" />
                      </span>
                      <div className="min-w-0 flex-1 space-y-0.5">
                        <p className="break-words text-sm font-medium" title={file.name}>
                          {file.name}
                        </p>
                        <p className="text-xs text-muted-foreground">
                          {fileTypeLabel(file.mime_type)}
                          {file.size_bytes > 0 && ` · ${formatBytes(file.size_bytes)}`}
                          {link.created_at &&
                            ` · ${t("files.attachments.attachedAt", {
                              date: formatFileDateTime(link.created_at),
                            })}`}
                        </p>
                      </div>
                      {canWrite && (
                        <Button
                          type="button"
                          variant="ghost"
                          size="sm"
                          className="shrink-0 text-destructive hover:text-destructive"
                          onClick={() => void attachments.removeLink(link)}
                          disabled={attachments.busy}
                          aria-label={t("files.attachments.removeLinkAria", { name: file.name })}
                          title={t("files.attachments.removeLinkTitle")}
                        >
                          {removing ? (
                            <Loader2 className="animate-spin" aria-hidden="true" />
                          ) : (
                            <Unlink aria-hidden="true" />
                          )}
                          {t("files.actions.remove")}
                        </Button>
                      )}
                    </div>
                  </li>
                );
              })}
            </ul>
          )}
        </div>
      )}

      {hasItems && (
        <div className="space-y-2">
          <h4 className="text-sm font-medium">
            {mode === "create"
              ? t("files.attachments.selectedHeading")
              : t("files.attachments.newHeading")}
          </h4>
          <ul
            className="max-h-64 space-y-2 overflow-y-auto pr-1"
            aria-label={t("files.attachments.pendingListAria")}
          >
            {attachments.items.map((item) => {
              const name = attachmentName(item);
              const mimeType = attachmentMimeType(item);
              const sizeBytes = attachmentSizeBytes(item);
              const inProgress = isInProgress(item);
              const retryAvailable =
                item.status === "error" && canRetry && isRetryableAttachment(item);

              return (
                <li key={item.id} className="space-y-2 rounded-lg border p-2.5">
                  <div className="flex items-start gap-2.5">
                    <FileTypeIcon mimeType={mimeType} className="mt-0.5" />
                    <div className="min-w-0 flex-1 space-y-0.5">
                      <div className="flex flex-wrap items-center gap-1.5">
                        <p className="break-words text-sm font-medium" title={name}>
                          {name}
                        </p>
                        {item.kind === "existing" && (
                          <Badge variant="secondary">{t("files.title")}</Badge>
                        )}
                      </div>
                      <p className="text-xs text-muted-foreground">
                        {item.kind === "local" && item.mimeType === null
                          ? t("files.attachments.invalidType")
                          : fileTypeLabel(mimeType)}{" "}
                        · {formatBytes(sizeBytes)}
                      </p>
                    </div>

                    <div className="flex shrink-0 flex-wrap items-center justify-end gap-1">
                      {item.status === "success" && (
                        <span className="flex items-center gap-1 text-xs font-medium text-success">
                          <CheckCircle2 className="size-4" aria-hidden="true" />
                          {t("files.attachments.status.attached")}
                        </span>
                      )}
                      {item.status === "error" && (
                        <span className="flex items-center gap-1 text-xs font-medium text-destructive">
                          <CircleAlert className="size-4" aria-hidden="true" />
                          {t("files.status.failed")}
                        </span>
                      )}
                      {inProgress && (
                        <span className="flex items-center gap-1 text-xs font-medium text-info">
                          <Loader2 className="size-4 animate-spin" aria-hidden="true" />
                          {statusLabel(item)}
                        </span>
                      )}
                      {item.status === "pending" && (
                        <span className="flex items-center gap-1 text-xs font-medium text-muted-foreground">
                          <Clock className="size-4" aria-hidden="true" />
                          {statusLabel(item)}
                        </span>
                      )}

                      {!attachments.busy && item.status !== "success" && (
                        <>
                          {retryAvailable && retryEntityId && (
                            <Button
                              type="button"
                              variant="outline"
                              size="sm"
                              onClick={() => void attachments.retryItem(item.id, retryEntityId)}
                              aria-label={t("files.attachments.retryAria", { name })}
                            >
                              {t("common.retry")}
                            </Button>
                          )}
                          <Button
                            type="button"
                            variant="ghost"
                            size="icon-sm"
                            className="size-7 text-muted-foreground hover:text-destructive"
                            onClick={() => attachments.removeItem(item.id)}
                            disabled={attachments.busy}
                            aria-label={t("files.attachments.removeFromListAria", { name })}
                            title={t("files.attachments.removeFromListTitle")}
                          >
                            <Trash2 className="size-3.5" aria-hidden="true" />
                          </Button>
                        </>
                      )}
                    </div>
                  </div>

                  {(item.status === "uploading" || item.status === "confirming") && (
                    <div
                      role="progressbar"
                      aria-label={t("files.upload.progressAria", { name })}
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
        </div>
      )}
    </section>
  );
}
