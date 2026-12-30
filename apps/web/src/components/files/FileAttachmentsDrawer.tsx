import { useState } from "react";
import type { ModuleKey } from "@werp/shared-types";
import { CheckCircle2, CircleAlert, Eye, Paperclip, Plus, RefreshCw, Unlink } from "lucide-react";
import { Trans, useTranslation } from "react-i18next";

import { ConfirmDeleteDialog } from "@/components/files/ConfirmDeleteDialog";
import { FileErrorAlert } from "@/components/files/FileErrorAlert";
import { FilePickerModal } from "@/components/files/FilePickerModal";
import { FileTypeIcon } from "@/components/files/FileTypeIcon";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import {
  Sheet,
  SheetContent,
  SheetDescription,
  SheetFooter,
  SheetHeader,
  SheetTitle,
} from "@/components/ui/sheet";
import { useFileLinkMutations, useFileLinks } from "@/hooks/useFileLinks";
import { formatInteger } from "@/i18n/format";
import {
  describeFileError,
  fileTypeLabel,
  formatBytes,
  formatFileDateTime,
  storedFileFromLink,
  type FileLinkItem,
  type StoredFileItem,
} from "@/lib/files";

const EMPTY_LINKS: FileLinkItem[] = [];

export interface FileAttachmentsDrawerProps {
  moduleKey: ModuleKey;
  moduleLabel: string;
  moduleSingularLabel: string;
  recordId: string;
  recordLabel: string;
  canWrite: boolean;
  onClose: () => void;
  onPreview: (file: StoredFileItem) => void;
}

/**
 * Side drawer of attachments for a module record (WERP-031).
 *
 * Lists links (`GET /api/file-links?entity_type=&entity_id=`), previews files
 * via the stacked `PdfPreviewDrawer`, attaches existing/new files through
 * `FilePickerModal`, and removes links without deleting the file from the File
 * Center. Read-only profiles can view/download but cannot attach or unlink.
 */
export function FileAttachmentsDrawer({
  moduleKey,
  moduleLabel,
  moduleSingularLabel,
  recordId,
  recordLabel,
  canWrite,
  onClose,
  onPreview,
}: FileAttachmentsDrawerProps) {
  const { t } = useTranslation();
  const linksQuery = useFileLinks(moduleKey, recordId);
  const { remove: removeLink } = useFileLinkMutations(moduleKey, recordId);

  const [pickerOpen, setPickerOpen] = useState(false);
  const [removeTarget, setRemoveTarget] = useState<FileLinkItem | null>(null);
  const [feedback, setFeedback] = useState<string | null>(null);

  const links = linksQuery.data ?? EMPTY_LINKS;
  const linkedFileIds = links.map((link) => link.file_id);
  const pendingRemoval = removeLink.isPending;

  function openPicker() {
    setFeedback(null);
    setPickerOpen(true);
  }

  function openRemove(link: FileLinkItem) {
    removeLink.reset();
    setFeedback(null);
    setRemoveTarget(link);
  }

  function closeRemove() {
    if (pendingRemoval) return;
    setRemoveTarget(null);
    removeLink.reset();
  }

  function confirmRemove() {
    if (!removeTarget) return;

    const target = removeTarget;
    const fileName = storedFileFromLink(target).name;

    removeLink.mutate(target.id, {
      onSuccess: () => {
        setRemoveTarget(null);
        setFeedback(t("files.attachments.feedback.unlinked", { name: fileName }));
      },
    });
  }

  function handlePreview(file: StoredFileItem) {
    setFeedback(null);
    onPreview(file);
  }

  return (
    <>
      <Sheet
        open
        onOpenChange={(next) => {
          if (!next && (pickerOpen || removeTarget || pendingRemoval)) return;
          if (!next) onClose();
        }}
      >
        <SheetContent side="right" className="w-full gap-0 p-0 sm:max-w-lg">
          <SheetHeader className="border-b pr-12">
            <SheetTitle className="flex items-center gap-2">
              <Paperclip className="size-4 text-primary" aria-hidden="true" />
              {t("files.attachments.title")}
            </SheetTitle>
            <SheetDescription>
              <Trans
                i18nKey="files.attachments.description"
                values={{ target: `${moduleSingularLabel} ${recordLabel}` }}
                components={{ strong: <span className="font-medium text-foreground" /> }}
              />
            </SheetDescription>
          </SheetHeader>

          <div className="min-h-0 flex-1 space-y-3 overflow-y-auto px-4 py-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <Badge variant="secondary">{moduleLabel}</Badge>
              {!linksQuery.isPending && !linksQuery.isError && (
                <span className="text-xs text-muted-foreground">
                  {t("files.counts.attached", {
                    count: links.length,
                    value: formatInteger(links.length),
                  })}
                </span>
              )}
            </div>

            {feedback && (
              <div
                role="status"
                className="flex items-start gap-2 rounded-lg border border-success/40 bg-success/10 px-3 py-2 text-sm text-success"
              >
                <CheckCircle2 className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                <p>{feedback}</p>
              </div>
            )}

            {removeLink.error && !removeTarget && (
              <FileErrorAlert error={removeLink.error} fallback={t("files.errors.removeLink")} />
            )}

            {linksQuery.isPending ? (
              <div className="space-y-2" aria-hidden="true">
                {[0, 1, 2].map((item) => (
                  <div key={item} className="h-20 animate-pulse rounded-lg bg-muted" />
                ))}
                <span role="status" className="sr-only">
                  {t("files.attachments.loading")}
                </span>
              </div>
            ) : linksQuery.isError ? (
              <div className="space-y-3 rounded-lg border border-destructive/30 bg-destructive/5 p-3">
                <div className="flex items-start gap-2 text-sm text-destructive">
                  <CircleAlert className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                  <div className="space-y-0.5">
                    <p className="font-medium">{t("files.attachments.loadErrorTitle")}</p>
                    <p className="text-xs">
                      {describeFileError(linksQuery.error, t("files.errors.checkConnection"))}
                    </p>
                  </div>
                </div>
                <Button
                  type="button"
                  variant="outline"
                  size="sm"
                  onClick={() => void linksQuery.refetch()}
                  disabled={linksQuery.isFetching}
                >
                  <RefreshCw
                    className={linksQuery.isFetching ? "animate-spin" : undefined}
                    aria-hidden="true"
                  />
                  {t("common.retry")}
                </Button>
              </div>
            ) : links.length === 0 ? (
              <div className="flex flex-col items-center justify-center gap-2 rounded-lg border border-dashed px-4 py-10 text-center">
                <span className="flex size-10 items-center justify-center rounded-full bg-muted text-muted-foreground">
                  <Paperclip className="size-5" aria-hidden="true" />
                </span>
                <p className="text-sm font-medium">{t("files.attachments.emptyTitle")}</p>
                <p className="max-w-xs text-xs text-muted-foreground">
                  {canWrite
                    ? t("files.attachments.emptyDescriptionWrite")
                    : t("files.attachments.emptyDescriptionReadOnly")}
                </p>
              </div>
            ) : (
              <ul className="space-y-2" aria-label={t("files.attachments.listAria")}>
                {links.map((link) => {
                  const file = storedFileFromLink(link);

                  return (
                    <li key={link.id} className="rounded-lg border p-3">
                      <div className="flex items-start gap-3">
                        <span className="flex size-9 shrink-0 items-center justify-center rounded-md bg-muted">
                          <FileTypeIcon mimeType={file.mime_type} className="size-4.5" />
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
                      </div>

                      <div className="mt-2 flex flex-wrap justify-end gap-1">
                        <Button
                          type="button"
                          variant="outline"
                          size="sm"
                          onClick={() => handlePreview(file)}
                          aria-label={t("files.actions.viewAria", { name: file.name })}
                        >
                          <Eye aria-hidden="true" />
                          {t("files.actions.view")}
                        </Button>
                        {canWrite && (
                          <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            className="text-destructive hover:text-destructive"
                            onClick={() => openRemove(link)}
                            aria-label={t("files.attachments.removeLinkAria", { name: file.name })}
                          >
                            <Unlink aria-hidden="true" />
                            {t("files.linked.removeLink")}
                          </Button>
                        )}
                      </div>
                    </li>
                  );
                })}
              </ul>
            )}
          </div>

          <SheetFooter className="border-t">
            {canWrite ? (
              <Button type="button" onClick={openPicker} className="w-full">
                <Plus aria-hidden="true" />
                {t("files.attachments.attachFile")}
              </Button>
            ) : (
              <p className="text-xs text-muted-foreground">{t("files.attachments.readOnlyNote")}</p>
            )}
          </SheetFooter>
        </SheetContent>
      </Sheet>

      {pickerOpen && (
        <FilePickerModal
          entityType={moduleKey}
          entityId={recordId}
          recordLabel={recordLabel}
          linkedFileIds={linkedFileIds}
          onClose={() => setPickerOpen(false)}
          onLinked={(count) => {
            setFeedback(
              t("files.attachments.feedback.attachedToRecord", {
                count,
                value: formatInteger(count),
              }),
            );
          }}
        />
      )}

      {removeTarget && (
        <ConfirmDeleteDialog
          title={t("files.linked.removeTitle")}
          description={t("files.linked.removeDescription.normal", {
            fileName: storedFileFromLink(removeTarget).name,
            module: moduleSingularLabel.toLowerCase(),
            record: recordLabel,
          })}
          confirmLabel={t("files.linked.removeLink")}
          isPending={pendingRemoval}
          error={removeLink.error}
          onClose={closeRemove}
          onConfirm={confirmRemove}
        />
      )}
    </>
  );
}
