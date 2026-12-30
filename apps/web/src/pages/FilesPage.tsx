import { Fragment, useState, type DragEvent } from "react";
import {
  CheckCircle2,
  ChevronLeft,
  ChevronRight,
  CircleAlert,
  Eye,
  FileUp,
  FolderPlus,
  Pencil,
  RefreshCw,
  Search,
  Trash2,
  Upload,
} from "lucide-react";
import { useTranslation } from "react-i18next";

import { ConfirmDeleteDialog } from "@/components/files/ConfirmDeleteDialog";
import { FileDetailsSheet } from "@/components/files/FileDetailsSheet";
import { FileTypeIcon } from "@/components/files/FileTypeIcon";
import { FolderFormDialog } from "@/components/files/FolderFormDialog";
import { FolderTree } from "@/components/files/FolderTree";
import { RenameMoveFileDialog } from "@/components/files/RenameMoveFileDialog";
import { StorageUsageCard } from "@/components/files/StorageUsageCard";
import { UploadFilesDialog } from "@/components/files/UploadFilesDialog";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { useDebouncedValue } from "@/hooks/useDebouncedValue";
import { useDocumentTitle } from "@/hooks/useDocumentTitle";
import { useFileList, useFileMutations, useFolderMutations, useFolders } from "@/hooks/useFiles";
import { formatInteger } from "@/i18n/format";
import { serializeWerpFileDragPayload, WERP_FILE_DRAG_MIME } from "@/lib/file-drag";
import {
  describeFileError,
  fileTypeLabel,
  formatBytes,
  formatFileDateTime,
  getFolderLabel,
  getFolderPath,
  type FileUpdatePayload,
  type Folder,
  type StoredFileItem,
} from "@/lib/files";
import { canWriteModule } from "@/lib/permissions";
import { cn } from "@/lib/utils";
import { useAuthStore } from "@/store/auth-store";

const PAGE_SIZE = 20;
const EMPTY_FOLDERS: Folder[] = [];
const EMPTY_FILES: StoredFileItem[] = [];

type FolderDialogState =
  { mode: "create"; parentId: string | null } | { mode: "rename"; folder: Folder };

interface Feedback {
  type: "success" | "error";
  message: string;
}

/**
 * File Center (`/arquivos`) — WERP-030.
 *
 * Recursive folder navigation (tree + breadcrumb), folder CRUD, paginated and
 * searchable listing of the current folder's files, batch upload via signed URL
 * with per-file progress/errors, details with a temporary URL, and a tenant
 * quota indicator. `viewer` roles are read-only (same rule as Laravel Policies).
 */
export function FilesPage() {
  const { t } = useTranslation();
  const role = useAuthStore((state) => state.user?.role);
  const canWrite = canWriteModule(role);
  useDocumentTitle(t("files.documentTitle"));

  const [currentFolderId, setCurrentFolderId] = useState<string | null>(null);
  const [search, setSearch] = useState("");
  const debouncedSearch = useDebouncedValue(search, 300);
  const [page, setPage] = useState(1);

  const [folderDialog, setFolderDialog] = useState<FolderDialogState | null>(null);
  const [deleteFolderTarget, setDeleteFolderTarget] = useState<Folder | null>(null);
  const [uploadOpen, setUploadOpen] = useState(false);
  const [detailsFile, setDetailsFile] = useState<StoredFileItem | null>(null);
  const [renameFileTarget, setRenameFileTarget] = useState<StoredFileItem | null>(null);
  const [deleteFileTarget, setDeleteFileTarget] = useState<StoredFileItem | null>(null);
  const [feedback, setFeedback] = useState<Feedback | null>(null);

  const foldersQuery = useFolders();
  const folders = foldersQuery.data ?? EMPTY_FOLDERS;

  const filesQuery = useFileList({
    folderId: currentFolderId,
    page,
    pageSize: PAGE_SIZE,
    search: debouncedSearch,
  });

  const { create: createFolder, update: updateFolder, remove: removeFolder } = useFolderMutations();
  const { update: updateFile, remove: removeFile } = useFileMutations();

  const files = filesQuery.data?.data ?? EMPTY_FILES;
  const total = filesQuery.data?.meta.total ?? 0;
  const pageCount = Math.max(1, Math.ceil(total / PAGE_SIZE));
  const folderPath = getFolderPath(folders, currentFolderId);
  const currentFolder = folderPath.length > 0 ? folderPath[folderPath.length - 1] : null;
  const currentFolderName = currentFolder?.name ?? t("files.root");
  const currentFolderLabel = getFolderLabel(folders, currentFolderId);
  const isSearching = debouncedSearch.trim().length > 0;

  function filesCountLabel(count: number): string {
    return t("files.counts.files", {
      count,
      value: formatInteger(count),
    });
  }

  function selectFolder(folderId: string | null) {
    setCurrentFolderId(folderId);
    setPage(1);
    setSearch("");
    setFeedback(null);
  }

  function openCreateFolder(parentId: string | null) {
    createFolder.reset();
    setFolderDialog({ mode: "create", parentId });
  }

  function openRenameFolder(folder: Folder) {
    updateFolder.reset();
    setFolderDialog({ mode: "rename", folder });
  }

  function openDeleteFolder(folder: Folder) {
    removeFolder.reset();
    setDeleteFolderTarget(folder);
  }

  function openRenameFile(file: StoredFileItem) {
    updateFile.reset();
    setRenameFileTarget(file);
  }

  function openDeleteFile(file: StoredFileItem) {
    removeFile.reset();
    setDeleteFileTarget(file);
  }

  function handleFolderSubmit(name: string) {
    if (!folderDialog) return;

    if (folderDialog.mode === "create") {
      createFolder.mutate(
        { name, parent_id: folderDialog.parentId },
        {
          onSuccess: () => {
            setFolderDialog(null);
            setFeedback({ type: "success", message: t("files.feedback.folderCreated") });
          },
        },
      );
      return;
    }

    updateFolder.mutate(
      { id: folderDialog.folder.id, payload: { name } },
      {
        onSuccess: () => {
          setFolderDialog(null);
          setFeedback({ type: "success", message: t("files.feedback.folderRenamed") });
        },
      },
    );
  }

  function handleDeleteFolderConfirm() {
    if (!deleteFolderTarget) return;

    const target = deleteFolderTarget;
    removeFolder.mutate(target.id, {
      onSuccess: () => {
        if (currentFolderId === target.id) {
          setCurrentFolderId(target.parent_id ?? null);
          setPage(1);
          setSearch("");
        }
        setDeleteFolderTarget(null);
        setFeedback({
          type: "success",
          message: t("files.feedback.folderDeleted", { name: target.name }),
        });
      },
    });
  }

  function handleFileUpdate(payload: FileUpdatePayload) {
    if (!renameFileTarget) return;

    const target = renameFileTarget;
    updateFile.mutate(
      { id: target.id, payload },
      {
        onSuccess: () => {
          setRenameFileTarget(null);
          setFeedback({ type: "success", message: t("files.feedback.fileUpdated") });
        },
      },
    );
  }

  function handleDeleteFileConfirm() {
    if (!deleteFileTarget) return;

    const target = deleteFileTarget;
    removeFile.mutate(target.id, {
      onSuccess: () => {
        if (detailsFile?.id === target.id) setDetailsFile(null);
        if (files.length === 1 && page > 1) setPage(page - 1);
        setDeleteFileTarget(null);
        setFeedback({
          type: "success",
          message: t("files.feedback.fileDeleted", { name: target.name }),
        });
      },
    });
  }

  function handleDetailsRename(file: StoredFileItem) {
    setDetailsFile(null);
    openRenameFile(file);
  }

  function handleDetailsDelete(file: StoredFileItem) {
    setDetailsFile(null);
    openDeleteFile(file);
  }

  function handleFileDragStart(event: DragEvent<HTMLTableRowElement>, file: StoredFileItem) {
    if (!canWrite || !event.dataTransfer) {
      event.preventDefault();
      return;
    }

    event.dataTransfer.effectAllowed = "copy";
    event.dataTransfer.setData(
      WERP_FILE_DRAG_MIME,
      serializeWerpFileDragPayload({
        fileId: file.id,
        name: file.name,
        mimeType: file.mime_type,
        sizeBytes: file.size_bytes,
        folderId: file.folder_id,
      }),
    );
  }

  return (
    <div className="space-y-6">
      <section className="space-y-3">
        <div className="flex flex-wrap items-center gap-2">
          <Badge variant="secondary">{t("files.title")}</Badge>
          {!canWrite && <Badge variant="outline">{t("files.readOnlyBadge")}</Badge>}
        </div>
        <div className="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
          <div className="space-y-2">
            <h1 className="text-3xl font-semibold tracking-tight">{t("files.title")}</h1>
            <p className="max-w-2xl text-muted-foreground">{t("files.page.description")}</p>
          </div>
          <StorageUsageCard />
        </div>
      </section>

      <div className="grid gap-6 lg:grid-cols-[260px_minmax(0,1fr)]">
        <aside aria-label={t("files.folders.title")}>
          <Card className="gap-3 py-4">
            <div className="flex items-center justify-between gap-2 px-4">
              <h2 className="text-sm font-semibold">{t("files.folders.title")}</h2>
              {canWrite && (
                <Button
                  type="button"
                  variant="outline"
                  size="sm"
                  className="h-7 px-2"
                  onClick={() => openCreateFolder(null)}
                >
                  <FolderPlus className="size-3.5" aria-hidden="true" />
                  {t("files.folders.newShort")}
                </Button>
              )}
            </div>
            <div className="max-h-72 overflow-y-auto px-3 lg:max-h-[calc(100vh-18rem)]">
              <FolderTree
                folders={folders}
                currentFolderId={currentFolderId}
                onSelect={selectFolder}
                canWrite={canWrite}
                onRename={openRenameFolder}
                onDelete={openDeleteFolder}
                isPending={foldersQuery.isPending}
                isError={foldersQuery.isError}
                retrying={foldersQuery.isFetching}
                onRetry={() => void foldersQuery.refetch()}
              />
            </div>
          </Card>
        </aside>

        <section className="min-w-0 space-y-4" aria-label={t("files.filesListAria")}>
          {feedback && (
            <div
              role={feedback.type === "error" ? "alert" : "status"}
              className={cn(
                "flex items-center gap-2 rounded-lg border px-3 py-2 text-sm",
                feedback.type === "success"
                  ? "border-success/40 bg-success/10 text-success"
                  : "border-destructive/40 bg-destructive/10 text-destructive",
              )}
            >
              {feedback.type === "success" ? (
                <CheckCircle2 className="size-4 shrink-0" aria-hidden="true" />
              ) : (
                <CircleAlert className="size-4 shrink-0" aria-hidden="true" />
              )}
              {feedback.message}
            </div>
          )}

          <Card className="gap-0 overflow-hidden py-0">
            <div className="space-y-4 border-b p-4 sm:p-5">
              <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                <div className="min-w-0 space-y-1.5">
                  <nav
                    aria-label={t("files.breadcrumbAria")}
                    className="flex flex-wrap items-center gap-1 text-xs text-muted-foreground"
                  >
                    <button
                      type="button"
                      onClick={() => selectFolder(null)}
                      className="rounded px-1 py-0.5 transition-colors hover:bg-muted hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    >
                      {t("files.root")}
                    </button>
                    {folderPath.map((folder, index) => {
                      const isLast = index === folderPath.length - 1;

                      return (
                        <Fragment key={folder.id}>
                          <ChevronRight className="size-3.5 shrink-0" aria-hidden="true" />
                          <button
                            type="button"
                            onClick={() => selectFolder(folder.id)}
                            aria-current={isLast ? "page" : undefined}
                            className={cn(
                              "max-w-48 truncate rounded px-1 py-0.5 transition-colors hover:bg-muted hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none",
                              isLast && "font-medium text-foreground",
                            )}
                          >
                            {folder.name}
                          </button>
                        </Fragment>
                      );
                    })}
                  </nav>

                  <div className="flex flex-wrap items-center gap-2">
                    <h2 className="text-lg font-semibold tracking-tight">{currentFolderName}</h2>
                    {!filesQuery.isPending && !filesQuery.isError && (
                      <Badge variant="outline">{filesCountLabel(total)}</Badge>
                    )}
                  </div>
                </div>

                {canWrite && (
                  <div className="flex flex-wrap items-center gap-2">
                    {currentFolder && (
                      <>
                        <Button
                          type="button"
                          variant="ghost"
                          size="icon-sm"
                          onClick={() => openRenameFolder(currentFolder)}
                          aria-label={t("files.folders.renameAria", {
                            name: currentFolder.name,
                          })}
                          title={t("files.folders.renameTitle")}
                        >
                          <Pencil aria-hidden="true" />
                        </Button>
                        <Button
                          type="button"
                          variant="ghost"
                          size="icon-sm"
                          className="text-muted-foreground hover:text-destructive"
                          onClick={() => openDeleteFolder(currentFolder)}
                          aria-label={t("files.folders.deleteAria", {
                            name: currentFolder.name,
                          })}
                          title={t("files.folders.deleteTitle")}
                        >
                          <Trash2 aria-hidden="true" />
                        </Button>
                      </>
                    )}
                    <Button
                      type="button"
                      variant="outline"
                      size="sm"
                      onClick={() => openCreateFolder(currentFolder?.id ?? null)}
                    >
                      <FolderPlus aria-hidden="true" />
                      {t("files.folders.new")}
                    </Button>
                    <Button type="button" size="sm" onClick={() => setUploadOpen(true)}>
                      <Upload aria-hidden="true" />
                      {t("files.actions.uploadFiles")}
                    </Button>
                  </div>
                )}
              </div>

              <div className="relative max-w-sm">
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
                  placeholder={t("files.search.placeholder")}
                  aria-label={t("files.search.aria")}
                  className="pl-9"
                />
              </div>
            </div>

            <div aria-busy={filesQuery.isFetching || undefined}>
              {filesQuery.isPending ? (
                <div className="space-y-2 p-4 sm:p-5" aria-hidden="true">
                  {[0, 1, 2, 3].map((item) => (
                    <div key={item} className="h-10 animate-pulse rounded-md bg-muted" />
                  ))}
                </div>
              ) : filesQuery.isError ? (
                <div className="flex flex-col items-start gap-3 p-4 sm:p-5">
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
                      className={cn(filesQuery.isFetching && "animate-spin")}
                      aria-hidden="true"
                    />
                    {t("common.retry")}
                  </Button>
                </div>
              ) : files.length === 0 ? (
                <div className="flex flex-col items-center justify-center gap-3 px-6 py-12 text-center">
                  <span className="flex size-12 items-center justify-center rounded-full bg-muted text-muted-foreground">
                    <FileUp className="size-6" aria-hidden="true" />
                  </span>
                  <div className="space-y-1">
                    <p className="text-sm font-medium">
                      {isSearching ? t("files.empty.searchTitle") : t("files.empty.folderTitle")}
                    </p>
                    <p className="text-xs text-muted-foreground">
                      {isSearching
                        ? t("files.empty.searchDescription", { term: debouncedSearch.trim() })
                        : canWrite
                          ? t("files.empty.folderDescriptionWrite")
                          : t("files.empty.folderDescriptionReadOnly")}
                    </p>
                  </div>
                  {canWrite && !isSearching && (
                    <Button type="button" size="sm" onClick={() => setUploadOpen(true)}>
                      <Upload aria-hidden="true" />
                      {t("files.actions.uploadFiles")}
                    </Button>
                  )}
                </div>
              ) : (
                <div className="overflow-x-auto">
                  <table className="w-full text-sm">
                    <thead className="border-b bg-muted/40 text-left text-xs text-muted-foreground">
                      <tr>
                        <th scope="col" className="px-4 py-2.5 font-medium sm:px-5">
                          {t("files.table.name")}
                        </th>
                        <th scope="col" className="px-4 py-2.5 font-medium">
                          {t("files.table.type")}
                        </th>
                        <th scope="col" className="px-4 py-2.5 font-medium">
                          {t("files.table.size")}
                        </th>
                        <th scope="col" className="px-4 py-2.5 font-medium">
                          {t("files.table.uploadedAt")}
                        </th>
                        <th scope="col" className="px-4 py-2.5 text-right font-medium sm:px-5">
                          {t("files.table.actions")}
                        </th>
                      </tr>
                    </thead>
                    <tbody className="divide-y">
                      {files.map((file) => (
                        <tr
                          key={file.id}
                          draggable={canWrite}
                          onDragStart={(event) => handleFileDragStart(event, file)}
                          data-werp-file-id={file.id}
                          className={cn(
                            "transition-colors hover:bg-muted/30",
                            canWrite && "cursor-grab active:cursor-grabbing",
                          )}
                        >
                          <td className="max-w-[280px] px-4 py-2.5 sm:px-5">
                            <button
                              type="button"
                              onClick={() => setDetailsFile(file)}
                              title={file.name}
                              className="flex min-w-0 max-w-full items-center gap-2 rounded text-left font-medium transition-colors hover:text-primary hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            >
                              <FileTypeIcon mimeType={file.mime_type} />
                              <span className="truncate">{file.name}</span>
                            </button>
                          </td>
                          <td className="px-4 py-2.5">
                            <Badge variant="outline">{fileTypeLabel(file.mime_type)}</Badge>
                          </td>
                          <td className="px-4 py-2.5 whitespace-nowrap text-muted-foreground">
                            {formatBytes(file.size_bytes)}
                          </td>
                          <td className="px-4 py-2.5 whitespace-nowrap text-muted-foreground">
                            {formatFileDateTime(file.created_at)}
                          </td>
                          <td className="px-4 py-2.5 sm:px-5">
                            <div className="flex items-center justify-end gap-1">
                              <Button
                                type="button"
                                variant="ghost"
                                size="icon-sm"
                                className="size-7 text-muted-foreground hover:text-foreground"
                                onClick={() => setDetailsFile(file)}
                                aria-label={t("files.actions.viewAria", { name: file.name })}
                                title={t("files.actions.viewDetailsTitle")}
                              >
                                <Eye className="size-3.5" aria-hidden="true" />
                              </Button>
                              {canWrite && (
                                <>
                                  <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon-sm"
                                    className="size-7 text-muted-foreground hover:text-foreground"
                                    onClick={() => openRenameFile(file)}
                                    aria-label={t("files.actions.renameOrMoveAria", {
                                      name: file.name,
                                    })}
                                    title={t("files.actions.renameOrMove")}
                                  >
                                    <Pencil className="size-3.5" aria-hidden="true" />
                                  </Button>
                                  <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon-sm"
                                    className="size-7 text-muted-foreground hover:text-destructive"
                                    onClick={() => openDeleteFile(file)}
                                    aria-label={t("files.actions.deleteAria", { name: file.name })}
                                    title={t("files.actions.deleteFile")}
                                  >
                                    <Trash2 className="size-3.5" aria-hidden="true" />
                                  </Button>
                                </>
                              )}
                            </div>
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              )}
            </div>

            {!filesQuery.isPending && !filesQuery.isError && total > 0 && (
              <div className="flex flex-col gap-2 border-t p-4 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                <p className="text-xs text-muted-foreground">
                  {t("files.pagination.pageSummary", {
                    page: formatInteger(page),
                    total: formatInteger(pageCount),
                    count: filesCountLabel(total),
                  })}
                </p>
                {pageCount > 1 && (
                  <div className="flex items-center gap-2">
                    <Button
                      type="button"
                      variant="outline"
                      size="sm"
                      onClick={() => setPage((current) => Math.max(1, current - 1))}
                      disabled={page <= 1 || filesQuery.isFetching}
                    >
                      <ChevronLeft aria-hidden="true" />
                      {t("files.pagination.previous")}
                    </Button>
                    <Button
                      type="button"
                      variant="outline"
                      size="sm"
                      onClick={() => setPage((current) => Math.min(pageCount, current + 1))}
                      disabled={page >= pageCount || filesQuery.isFetching}
                    >
                      {t("files.pagination.next")}
                      <ChevronRight aria-hidden="true" />
                    </Button>
                  </div>
                )}
              </div>
            )}
          </Card>
        </section>
      </div>

      {folderDialog && (
        <FolderFormDialog
          mode={folderDialog.mode}
          initialName={folderDialog.mode === "rename" ? folderDialog.folder.name : ""}
          locationLabel={
            folderDialog.mode === "create"
              ? getFolderLabel(folders, folderDialog.parentId)
              : undefined
          }
          isPending={
            folderDialog.mode === "create" ? createFolder.isPending : updateFolder.isPending
          }
          error={folderDialog.mode === "create" ? createFolder.error : updateFolder.error}
          onClose={() => {
            if (createFolder.isPending || updateFolder.isPending) return;
            setFolderDialog(null);
          }}
          onSubmit={handleFolderSubmit}
        />
      )}

      {deleteFolderTarget && (
        <ConfirmDeleteDialog
          title={t("files.folders.deleteDialogTitle")}
          description={t("files.folders.deleteDialogDescription", {
            name: deleteFolderTarget.name,
          })}
          confirmLabel={t("files.folders.deleteTitle")}
          isPending={removeFolder.isPending}
          error={removeFolder.error}
          onClose={() => {
            if (removeFolder.isPending) return;
            removeFolder.reset();
            setDeleteFolderTarget(null);
          }}
          onConfirm={handleDeleteFolderConfirm}
        />
      )}

      {uploadOpen && (
        <UploadFilesDialog
          folderId={currentFolderId}
          folderLabel={currentFolderLabel}
          onClose={() => setUploadOpen(false)}
          onCompleted={(result) => {
            setPage(1);
            setFeedback({
              type: "success",
              message: t("files.feedback.uploaded", {
                count: result.succeeded,
                value: formatInteger(result.succeeded),
              }),
            });
          }}
        />
      )}

      {detailsFile && (
        <FileDetailsSheet
          key={detailsFile.id}
          file={detailsFile}
          folders={folders}
          canWrite={canWrite}
          onClose={() => setDetailsFile(null)}
          onRename={handleDetailsRename}
          onDelete={handleDetailsDelete}
        />
      )}

      {renameFileTarget && (
        <RenameMoveFileDialog
          key={renameFileTarget.id}
          file={renameFileTarget}
          folders={folders}
          isPending={updateFile.isPending}
          error={updateFile.error}
          onClose={() => {
            if (updateFile.isPending) return;
            setRenameFileTarget(null);
          }}
          onSubmit={handleFileUpdate}
        />
      )}

      {deleteFileTarget && (
        <ConfirmDeleteDialog
          title={t("files.fileDelete.title")}
          description={t("files.fileDelete.description", { name: deleteFileTarget.name })}
          confirmLabel={t("files.actions.deleteFile")}
          isPending={removeFile.isPending}
          error={removeFile.error}
          onClose={() => {
            if (removeFile.isPending) return;
            removeFile.reset();
            setDeleteFileTarget(null);
          }}
          onConfirm={handleDeleteFileConfirm}
        />
      )}
    </div>
  );
}
