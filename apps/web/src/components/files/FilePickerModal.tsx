import { useId, useRef, useState, type ChangeEvent } from "react";
import type { ModuleKey } from "@werp/shared-types";
import {
  CheckCircle2,
  ChevronLeft,
  ChevronRight,
  CircleAlert,
  Clock,
  FolderOpen,
  Loader2,
  Paperclip,
  RefreshCw,
  Search,
  Upload,
  X,
} from "lucide-react";
import { Trans, useTranslation } from "react-i18next";

import { FileErrorAlert } from "@/components/files/FileErrorAlert";
import { FileTypeIcon } from "@/components/files/FileTypeIcon";
import { FolderTree } from "@/components/files/FolderTree";
import { StorageQuotaNotice } from "@/components/files/StorageQuotaNotice";
import { Badge } from "@/components/ui/badge";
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
import { useDebouncedValue } from "@/hooks/useDebouncedValue";
import { useFileLinkMutations } from "@/hooks/useFileLinks";
import {
  useFileList,
  useFolders,
  useUploadFiles,
  type UploadItemStatus,
  type UploadProgressPatch,
} from "@/hooks/useFiles";
import { formatInteger } from "@/i18n/format";
import {
  ALLOWED_FILE_MIME_TYPES,
  buildFolderSelectOptions,
  checkStorageQuota,
  describeFileError,
  fileTypeLabel,
  formatBytes,
  formatFileDateTime,
  getFolderLabel,
  getStorageQuotaStatus,
  MAX_UPLOAD_BYTES,
  validateUploadFile,
  type AllowedFileMimeType,
  type Folder,
  type StoredFileItem,
} from "@/lib/files";
import { useAuthStore } from "@/store/auth-store";

const PICKER_PAGE_SIZE = 8;
const EMPTY_FOLDERS: Folder[] = [];
const EMPTY_FILES: StoredFileItem[] = [];

interface PickerUploadItem {
  id: string;
  file: File;
  mimeType: AllowedFileMimeType | null;
  status: UploadItemStatus;
  progress: number;
  error: string | null;
}

const SELECT_CLASSNAME =
  "flex h-9 w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-1 text-base shadow-xs outline-none transition-[color,box-shadow] focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-50 md:text-sm";

export interface FilePickerModalProps {
  entityType: ModuleKey;
  entityId: string;
  recordLabel: string;
  linkedFileIds: readonly string[];
  onClose: () => void;
  /** Notifies how many files were actually linked to the record. */
  onLinked?: (count: number) => void;
}

/**
 * File picker for attaching files to a module record (WERP-031).
 *
 * Two sources in one modal: the File Center (folder navigation via
 * `FolderTree`, name search, and `GET /api/files` pagination, creating links
 * with `POST /api/file-links`) and new uploads (client type/size validation and
 * `useUploadFiles`, then linking confirmed files). On partial failure the modal
 * stays open showing the error and uploaded files remain in the File Center.
 */
export function FilePickerModal({
  entityType,
  entityId,
  recordLabel,
  linkedFileIds,
  onClose,
  onLinked,
}: FilePickerModalProps) {
  const { t } = useTranslation();
  const folderSelectId = useId();
  const fileInputId = useId();
  const uploadIdCounter = useRef(0);
  const tenant = useAuthStore((state) => state.tenant);

  const [tab, setTab] = useState<"existing" | "upload">("existing");
  const [currentFolderId, setCurrentFolderId] = useState<string | null>(null);
  const [uploadFolderId, setUploadFolderId] = useState<string | null>(null);
  const [search, setSearch] = useState("");
  const debouncedSearch = useDebouncedValue(search, 300);
  const [page, setPage] = useState(1);

  const [uploadItems, setUploadItems] = useState<PickerUploadItem[]>([]);
  const [creatingFileId, setCreatingFileId] = useState<string | null>(null);
  const [linking, setLinking] = useState(false);
  const [linkError, setLinkError] = useState<unknown>(null);

  const linkedSet = new Set(linkedFileIds);

  const foldersQuery = useFolders();
  const folders = foldersQuery.data ?? EMPTY_FOLDERS;
  const folderOptions = buildFolderSelectOptions(folders);
  const currentFolderLabel = getFolderLabel(folders, currentFolderId);

  const filesQuery = useFileList({
    folderId: currentFolderId,
    page,
    pageSize: PICKER_PAGE_SIZE,
    search: debouncedSearch,
  });
  const files = filesQuery.data?.data ?? EMPTY_FILES;
  const total = filesQuery.data?.meta.total ?? 0;
  const pageCount = Math.max(1, Math.ceil(total / PICKER_PAGE_SIZE));

  const { create: createLink } = useFileLinkMutations(entityType, entityId);
  const upload = useUploadFiles();
  const summary = upload.data;
  const uploadable = uploadItems.filter(
    (item) => item.mimeType !== null && item.status !== "success",
  );
  const pending = upload.isPending || linking || creatingFileId !== null;
  const quotaStatus = getStorageQuotaStatus(tenant);
  const quotaFull = quotaStatus.hasLimit && quotaStatus.isFull;

  function uploadStatusLabel(item: PickerUploadItem): string {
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
    setUploadItems((current) =>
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

  function selectFolder(folderId: string | null) {
    setCurrentFolderId(folderId);
    setPage(1);
    setSearch("");
  }

  function handleSelectExisting(file: StoredFileItem) {
    if (linkedSet.has(file.id) || pending) return;

    setLinkError(null);
    createLink.reset();
    setCreatingFileId(file.id);
    createLink.mutate(
      { file_id: file.id },
      {
        onSuccess: () => {
          onLinked?.(1);
          setCreatingFileId(null);
          onClose();
        },
        onError: () => {
          setCreatingFileId(null);
        },
      },
    );
  }

  function handleFilesSelected(event: ChangeEvent<HTMLInputElement>) {
    const selected = Array.from(event.target.files ?? []);
    if (selected.length === 0) return;

    upload.reset();
    setLinkError(null);

    const nextItems: PickerUploadItem[] = selected.map((file) => {
      uploadIdCounter.current += 1;
      const validation = validateUploadFile(file);
      const quotaCheck = validation.error ? null : checkStorageQuota(file.size, tenant);
      const error = validation.error ?? quotaCheck?.message ?? null;
      return {
        id: `picker-upload-${uploadIdCounter.current}`,
        file,
        mimeType: validation.mimeType,
        status: error ? "error" : "queued",
        progress: 0,
        error,
      };
    });

    setUploadItems((current) => [...current, ...nextItems]);
    event.target.value = "";
  }

  function removeUploadItem(id: string) {
    setUploadItems((current) => current.filter((item) => item.id !== id));
  }

  function handleUpload() {
    if (pending || uploadable.length === 0) return;

    upload.reset();
    createLink.reset();
    setLinkError(null);

    const entries = uploadable.map((item) => ({
      id: item.id,
      file: item.file,
      mimeType: item.mimeType as AllowedFileMimeType,
    }));
    const entryIds = new Set(entries.map((entry) => entry.id));

    setUploadItems((current) =>
      current.map((item) =>
        entryIds.has(item.id) ? { ...item, status: "queued", progress: 0, error: null } : item,
      ),
    );

    upload.mutate(
      { entries, folderId: uploadFolderId, onEntryChange: handleEntryChange },
      {
        onSuccess: async (result) => {
          const failures: string[] = [];
          let linkedCount = 0;

          if (result.uploadedFiles.length > 0) {
            setLinking(true);

            for (const file of result.uploadedFiles) {
              try {
                await createLink.mutateAsync({ file_id: file.id });
                linkedCount += 1;
              } catch (error) {
                failures.push(
                  `${file.name}: ${describeFileError(error, t("files.picker.linkFailureFallback"))}`,
                );
              }
            }

            setLinking(false);
            if (linkedCount > 0) onLinked?.(linkedCount);
          }

          if (result.failed === 0 && failures.length === 0) {
            onClose();
            return;
          }

          if (failures.length > 0) {
            setLinkError(
              new Error(
                t("files.picker.linkPartialFailure", {
                  failed: formatInteger(failures.length),
                  total: formatInteger(result.uploadedFiles.length),
                  details: failures.join(" "),
                }),
              ),
            );
          }
        },
      },
    );
  }

  const acceptTypes = ALLOWED_FILE_MIME_TYPES.join(",");
  const actionError = linkError ?? createLink.error;

  return (
    <Dialog
      open
      onOpenChange={(next) => {
        if (!next && !pending) onClose();
      }}
    >
      <DialogContent
        className="z-[70] max-h-[90vh] overflow-y-auto sm:max-w-3xl"
        overlayClassName="z-[70]"
      >
        <DialogHeader>
          <DialogTitle>{t("files.picker.title")}</DialogTitle>
          <DialogDescription>
            <Trans
              i18nKey="files.picker.description"
              values={{ record: recordLabel }}
              components={{ strong: <span className="font-medium text-foreground" /> }}
            />
          </DialogDescription>
        </DialogHeader>

        <div
          role="tablist"
          aria-label={t("files.picker.sourceAria")}
          className="grid grid-cols-2 gap-1 rounded-lg bg-muted p-1"
        >
          <button
            type="button"
            role="tab"
            id="file-picker-tab-existing"
            aria-selected={tab === "existing"}
            aria-controls="file-picker-panel-existing"
            onClick={() => setTab("existing")}
            disabled={pending}
            className={
              tab === "existing"
                ? "rounded-md bg-background px-3 py-1.5 text-sm font-medium text-foreground shadow-xs focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                : "rounded-md px-3 py-1.5 text-sm font-medium text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
            }
          >
            {t("files.picker.tabExisting")}
          </button>
          <button
            type="button"
            role="tab"
            id="file-picker-tab-upload"
            aria-selected={tab === "upload"}
            aria-controls="file-picker-panel-upload"
            onClick={() => setTab("upload")}
            disabled={pending}
            className={
              tab === "upload"
                ? "rounded-md bg-background px-3 py-1.5 text-sm font-medium text-foreground shadow-xs focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                : "rounded-md px-3 py-1.5 text-sm font-medium text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
            }
          >
            {t("files.picker.tabUpload")}
          </button>
        </div>

        <FileErrorAlert error={actionError} fallback={t("files.errors.linkToRecord")} />

        {tab === "existing" ? (
          <div
            role="tabpanel"
            id="file-picker-panel-existing"
            aria-labelledby="file-picker-tab-existing"
            className="grid gap-4 sm:grid-cols-[200px_minmax(0,1fr)]"
          >
            <div className="space-y-2">
              <p className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                {t("files.folders.title")}
              </p>
              <div className="max-h-72 overflow-y-auto rounded-lg border p-1">
                <FolderTree
                  folders={folders}
                  currentFolderId={currentFolderId}
                  onSelect={selectFolder}
                  canWrite={false}
                  onRename={() => undefined}
                  onDelete={() => undefined}
                  isPending={foldersQuery.isPending}
                  isError={foldersQuery.isError}
                  retrying={foldersQuery.isFetching}
                  onRetry={() => void foldersQuery.refetch()}
                />
              </div>
            </div>

            <div className="min-w-0 space-y-3">
              <div className="flex flex-wrap items-center justify-between gap-2">
                <p className="flex items-center gap-1.5 text-sm font-medium">
                  <FolderOpen className="size-4 text-primary" aria-hidden="true" />
                  <span className="truncate" title={currentFolderLabel}>
                    {currentFolderLabel}
                  </span>
                </p>
                {!filesQuery.isPending && !filesQuery.isError && (
                  <Badge variant="outline">
                    {t("files.counts.files", {
                      count: total,
                      value: formatInteger(total),
                    })}
                  </Badge>
                )}
              </div>

              <div className="relative">
                <Search
                  className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                  aria-hidden="true"
                />
                <Input
                  value={search}
                  onChange={(event) => {
                    setSearch(event.target.value);
                    setPage(1);
                  }}
                  placeholder={t("files.picker.searchPlaceholder", {
                    folder: currentFolderLabel,
                  })}
                  aria-label={t("files.search.aria")}
                  className="pl-9"
                  disabled={pending}
                />
              </div>

              {filesQuery.isPending ? (
                <div className="space-y-2" aria-hidden="true">
                  {[0, 1, 2, 3].map((item) => (
                    <div key={item} className="h-12 animate-pulse rounded-md bg-muted" />
                  ))}
                </div>
              ) : filesQuery.isError ? (
                <div className="flex flex-col items-start gap-2 rounded-lg border border-destructive/30 bg-destructive/5 p-3">
                  <div className="flex items-start gap-2 text-sm text-destructive">
                    <CircleAlert className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                    <div className="space-y-0.5">
                      <p className="font-medium">{t("files.errors.loadFilesTitle")}</p>
                      <p className="text-xs">
                        {describeFileError(filesQuery.error, t("files.errors.checkConnection"))}
                      </p>
                    </div>
                  </div>
                  <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() => void filesQuery.refetch()}
                    disabled={filesQuery.isFetching}
                  >
                    <RefreshCw
                      className={filesQuery.isFetching ? "animate-spin" : undefined}
                      aria-hidden="true"
                    />
                    {t("common.retry")}
                  </Button>
                </div>
              ) : files.length === 0 ? (
                <div className="flex flex-col items-center justify-center gap-1 rounded-lg border border-dashed px-4 py-8 text-center">
                  <p className="text-sm font-medium">
                    {debouncedSearch.trim()
                      ? t("files.empty.searchTitle")
                      : t("files.empty.folderTitle")}
                  </p>
                  <p className="text-xs text-muted-foreground">
                    {debouncedSearch.trim()
                      ? t("files.picker.emptySearchDescription")
                      : t("files.picker.emptyUploadHint")}
                  </p>
                </div>
              ) : (
                <>
                  <ul
                    className="max-h-72 divide-y overflow-y-auto rounded-lg border"
                    aria-label={t("files.filesListAria")}
                  >
                    {files.map((file) => {
                      const alreadyLinked = linkedSet.has(file.id);
                      const creating = creatingFileId === file.id;

                      return (
                        <li
                          key={file.id}
                          className="flex items-center gap-2 px-2.5 py-2 transition-colors hover:bg-muted/30"
                        >
                          <FileTypeIcon mimeType={file.mime_type} />
                          <div className="min-w-0 flex-1">
                            <p className="truncate text-sm font-medium" title={file.name}>
                              {file.name}
                            </p>
                            <p className="truncate text-xs text-muted-foreground">
                              {fileTypeLabel(file.mime_type)} · {formatBytes(file.size_bytes)} ·{" "}
                              {formatFileDateTime(file.created_at)}
                            </p>
                          </div>
                          {alreadyLinked ? (
                            <Badge variant="success">{t("files.picker.alreadyLinked")}</Badge>
                          ) : (
                            <Button
                              type="button"
                              variant="outline"
                              size="sm"
                              onClick={() => handleSelectExisting(file)}
                              disabled={pending}
                              aria-label={t("files.picker.attachAria", { name: file.name })}
                            >
                              {creating ? (
                                <Loader2 className="animate-spin" aria-hidden="true" />
                              ) : (
                                <Paperclip aria-hidden="true" />
                              )}
                              {creating ? t("files.picker.attaching") : t("files.picker.attach")}
                            </Button>
                          )}
                        </li>
                      );
                    })}
                  </ul>

                  {pageCount > 1 && (
                    <div className="flex items-center justify-between gap-2 text-xs text-muted-foreground">
                      <span>
                        {t("files.pagination.pageSummary", {
                          page: formatInteger(page),
                          total: formatInteger(pageCount),
                          count: t("files.counts.files", {
                            count: total,
                            value: formatInteger(total),
                          }),
                        })}
                      </span>
                      <div className="flex items-center gap-1">
                        <Button
                          type="button"
                          variant="outline"
                          size="sm"
                          onClick={() => setPage((current) => Math.max(1, current - 1))}
                          disabled={page <= 1 || filesQuery.isFetching || pending}
                        >
                          <ChevronLeft aria-hidden="true" />
                          {t("files.pagination.previous")}
                        </Button>
                        <Button
                          type="button"
                          variant="outline"
                          size="sm"
                          onClick={() => setPage((current) => Math.min(pageCount, current + 1))}
                          disabled={page >= pageCount || filesQuery.isFetching || pending}
                        >
                          {t("files.pagination.next")}
                          <ChevronRight aria-hidden="true" />
                        </Button>
                      </div>
                    </div>
                  )}
                </>
              )}
            </div>
          </div>
        ) : (
          <div
            role="tabpanel"
            id="file-picker-panel-upload"
            aria-labelledby="file-picker-tab-upload"
            className="space-y-4"
          >
            <StorageQuotaNotice />

            <div className="space-y-1.5">
              <label htmlFor={folderSelectId} className="text-sm font-medium">
                {t("files.upload.destinationLabel")}
              </label>
              <select
                id={folderSelectId}
                value={uploadFolderId ?? ""}
                onChange={(event) => setUploadFolderId(event.target.value || null)}
                disabled={pending}
                className={SELECT_CLASSNAME}
              >
                <option value="">{t("files.root")}</option>
                {folderOptions.map((option) => (
                  <option key={option.id} value={option.id}>
                    {option.label}
                  </option>
                ))}
              </select>
            </div>

            <div className="space-y-1.5">
              <label htmlFor={fileInputId} className="text-sm font-medium">
                {t("files.upload.selectFilesLabel")}
              </label>
              <Input
                id={fileInputId}
                type="file"
                multiple
                accept={`${acceptTypes},.pdf,.png,.jpg,.jpeg`}
                onChange={handleFilesSelected}
                disabled={pending}
              />
              <p className="text-xs text-muted-foreground">
                {t("files.picker.uploadHelper", { max: formatBytes(MAX_UPLOAD_BYTES) })}
              </p>
            </div>

            {uploadItems.length > 0 && (
              <ul
                className="max-h-64 space-y-2 overflow-y-auto pr-1"
                aria-label={t("files.picker.selectedUploadAria")}
              >
                {uploadItems.map((item) => {
                  const isInProgress =
                    item.status === "requesting" ||
                    item.status === "uploading" ||
                    item.status === "confirming";

                  return (
                    <li key={item.id} className="space-y-2 rounded-lg border p-3">
                      <div className="flex items-start gap-2">
                        <FileTypeIcon
                          mimeType={item.mimeType ?? item.file.type}
                          className="mt-0.5"
                        />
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
                              {uploadStatusLabel(item)}
                            </span>
                          )}
                          {item.status === "queued" && (
                            <span className="flex items-center gap-1 text-xs font-medium text-muted-foreground">
                              <Clock className="size-4" aria-hidden="true" />
                              {uploadStatusLabel(item)}
                            </span>
                          )}
                          {!pending && !isInProgress && (
                            <Button
                              type="button"
                              variant="ghost"
                              size="icon-sm"
                              className="size-7 text-muted-foreground hover:text-foreground"
                              onClick={() => removeUploadItem(item.id)}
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

            {linking && (
              <p role="status" className="flex items-center gap-2 text-sm text-info">
                <Loader2 className="size-4 animate-spin" aria-hidden="true" />
                {t("files.picker.linkingFiles")}
              </p>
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
                {summary.succeeded > 0 &&
                  t("files.upload.summary.succeeded", {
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

            <FileErrorAlert error={upload.error} fallback={t("files.errors.uploadFilesFinish")} />
          </div>
        )}

        <DialogFooter>
          <Button type="button" variant="outline" onClick={onClose} disabled={pending}>
            {t("common.cancel")}
          </Button>
          {tab === "upload" && (
            <Button
              type="button"
              onClick={handleUpload}
              disabled={pending || quotaFull || uploadable.length === 0}
            >
              {pending ? (
                <Loader2 className="animate-spin" aria-hidden="true" />
              ) : (
                <Upload aria-hidden="true" />
              )}
              {linking
                ? t("files.actions.linking")
                : pending
                  ? t("files.upload.submitting")
                  : uploadable.length > 0
                    ? t("files.picker.submitWithCount", {
                        value: formatInteger(uploadable.length),
                      })
                    : t("files.picker.submit")}
            </Button>
          )}
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
