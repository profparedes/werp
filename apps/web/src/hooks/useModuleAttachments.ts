import { useCallback, useRef, useState } from "react";
import { useQueryClient } from "@tanstack/react-query";
import type { ModuleKey } from "@werp/shared-types";

import { useUploadFiles, type UploadItemStatus } from "@/hooks/useFiles";
import { useFileLinks } from "@/hooks/useFileLinks";
import { i18n } from "@/i18n/config";
import { ApiError } from "@/lib/api";
import type { WerpFileDragPayload } from "@/lib/file-drag";
import {
  describeFileError,
  fileLinksApi,
  filesApi,
  foldersApi,
  storedFileFromLink,
  validateUploadFile,
  type AllowedFileMimeType,
  type FileLinkItem,
  type Folder,
} from "@/lib/files";
import { queryKeys } from "@/lib/query-client";

export type ModuleAttachmentStatus =
  | "pending"
  | "requesting"
  | "uploading"
  | "confirming"
  | "moving"
  | "linking"
  | "success"
  | "error";

interface BaseAttachmentItem {
  id: string;
  status: ModuleAttachmentStatus;
  progress: number;
  error: string | null;
}

export interface LocalAttachmentItem extends BaseAttachmentItem {
  kind: "local";
  file: File;
  name: string;
  mimeType: AllowedFileMimeType | null;
  sizeBytes: number;
  /** Confirmed file id after upload; retries reuse it instead of re-uploading. */
  fileId: string | null;
}

export interface ExistingAttachmentItem extends BaseAttachmentItem {
  kind: "existing";
  fileId: string;
  payload: WerpFileDragPayload;
  /** `true` once the file was moved to the module folder. */
  movedToFolder: boolean;
}

export type ModuleAttachmentItem = LocalAttachmentItem | ExistingAttachmentItem;

interface AttachmentItemPatch {
  status?: ModuleAttachmentStatus;
  progress?: number;
  error?: string | null;
  fileId?: string | null;
  movedToFolder?: boolean;
}

export interface UseModuleAttachmentsParams {
  moduleKey: ModuleKey;
  /** Current record id in edit mode, or `null` while creating. */
  recordId: string | null;
  canWrite: boolean;
}

const EMPTY_LINKS: FileLinkItem[] = [];
const EMPTY_ITEMS: ModuleAttachmentItem[] = [];

export function attachmentName(item: ModuleAttachmentItem): string {
  return item.kind === "local" ? item.name : item.payload.name;
}

export function attachmentMimeType(item: ModuleAttachmentItem): string {
  return item.kind === "local" ? (item.mimeType ?? item.file.type) : item.payload.mimeType;
}

export function attachmentSizeBytes(item: ModuleAttachmentItem): number {
  return item.kind === "local" ? item.sizeBytes : item.payload.sizeBytes;
}

export function isRetryableAttachment(item: ModuleAttachmentItem): boolean {
  if (item.kind === "existing") return true;
  return item.mimeType !== null;
}

function normalizeProgress(patch: UploadItemStatus): ModuleAttachmentStatus | undefined {
  switch (patch) {
    case "requesting":
      return "requesting";
    case "uploading":
      return "uploading";
    case "confirming":
      return "confirming";
    case "error":
      return "error";
    default:
      return undefined;
  }
}

function applyItemPatch(
  item: ModuleAttachmentItem,
  patch: AttachmentItemPatch,
): ModuleAttachmentItem {
  const common = {
    ...(patch.status !== undefined ? { status: patch.status } : {}),
    ...(patch.progress !== undefined ? { progress: patch.progress } : {}),
    ...(patch.error !== undefined ? { error: patch.error } : {}),
  };

  if (item.kind === "local") {
    return {
      ...item,
      ...common,
      ...(patch.fileId !== undefined ? { fileId: patch.fileId } : {}),
    };
  }

  return {
    ...item,
    ...common,
    ...(patch.movedToFolder !== undefined ? { movedToFolder: patch.movedToFolder } : {}),
  };
}

function isConflictError(error: unknown): boolean {
  return error instanceof ApiError && error.status === 409;
}

/**
 * Attachment orchestration for `ModuleFormDialog` (WERP-038).
 *
 * - Create mode stages local/internal files until `commitCreate(recordId)`
 *   runs after the record exists; cancelling never uploads anything.
 * - Edit mode loads `file_links` and processes new drops immediately.
 * - Local files upload to the module root folder (`ensure-module`) and are
 *   linked; internal drags from `/arquivos` are linked and moved to the module
 *   folder without re-uploading. Per-item statuses survive partial failures for
 *   retry/removal, and all file/link/quota caches are invalidated.
 */
export function useModuleAttachments({
  moduleKey,
  recordId,
  canWrite,
}: UseModuleAttachmentsParams) {
  const queryClient = useQueryClient();
  const upload = useUploadFiles();
  const linksQuery = useFileLinks(moduleKey, recordId ?? "");

  const [items, setItems] = useState<ModuleAttachmentItem[]>(EMPTY_ITEMS);
  const [processing, setProcessing] = useState(false);
  const [feedback, setFeedback] = useState<string | null>(null);
  const [removeLinkError, setRemoveLinkError] = useState<unknown>(null);
  const [removingLinkId, setRemovingLinkId] = useState<string | null>(null);

  const itemsRef = useRef<ModuleAttachmentItem[]>(EMPTY_ITEMS);
  const processingRef = useRef(false);
  const idCounter = useRef(0);

  const updateItems = useCallback(
    (updater: (current: ModuleAttachmentItem[]) => ModuleAttachmentItem[]) => {
      const next = updater(itemsRef.current);
      itemsRef.current = next;
      setItems(next);
    },
    [],
  );

  const patchItem = useCallback(
    (id: string, patch: AttachmentItemPatch) => {
      updateItems((current) =>
        current.map((item) => (item.id === id ? applyItemPatch(item, patch) : item)),
      );
    },
    [updateItems],
  );

  const invalidateAttachmentCaches = useCallback(
    (entityId?: string) => {
      void queryClient.invalidateQueries({ queryKey: queryKeys.files.all });
      void queryClient.invalidateQueries({ queryKey: queryKeys.fileLinks.all });
      if (entityId) {
        void queryClient.invalidateQueries({
          queryKey: queryKeys.fileLinks.entity(moduleKey, entityId),
        });
      }
    },
    [moduleKey, queryClient],
  );

  const createRecordLink = useCallback(
    async (entityId: string, fileId: string): Promise<void> => {
      try {
        await fileLinksApi.create({
          file_id: fileId,
          entity_type: moduleKey,
          entity_id: entityId,
        });
      } catch (error) {
        // A concurrent or retried request may already have linked the file.
        if (!isConflictError(error)) throw error;
      }
    },
    [moduleKey],
  );

  const processItems = useCallback(
    async (
      ids: string[],
      entityId: string,
      options: { removeOnSuccess?: boolean } = {},
    ): Promise<boolean> => {
      if (!canWrite || processingRef.current) return false;

      const targetIds = new Set(
        ids.filter((id) => {
          const item = itemsRef.current.find((candidate) => candidate.id === id);
          return item !== undefined && item.status !== "success";
        }),
      );
      if (targetIds.size === 0) return true;

      processingRef.current = true;
      setProcessing(true);
      setFeedback(null);

      try {
        let folder: Folder;
        try {
          folder = (await foldersApi.ensureModuleFolder(moduleKey)).data;
          void queryClient.invalidateQueries({ queryKey: queryKeys.files.folders() });
        } catch (error) {
          const message = describeFileError(error, i18n.t("files.errors.prepareModuleFolder"));
          updateItems((current) =>
            current.map((item) =>
              targetIds.has(item.id) && item.status !== "success"
                ? applyItemPatch(item, { status: "error", progress: 0, error: message })
                : item,
            ),
          );
          return false;
        }

        for (const id of ids) {
          if (!targetIds.has(id)) continue;
          const currentItem = itemsRef.current.find((candidate) => candidate.id === id);
          if (!currentItem || currentItem.status === "success") continue;

          try {
            if (currentItem.kind === "local") {
              if (!currentItem.mimeType) {
                patchItem(id, {
                  status: "error",
                  progress: 0,
                  error: currentItem.error ?? i18n.t("files.attachments.invalidFile"),
                });
                continue;
              }

              let fileId = currentItem.fileId;
              if (!fileId) {
                patchItem(id, { status: "requesting", progress: 0, error: null });
                const result = await upload.mutateAsync({
                  entries: [
                    { id: currentItem.id, file: currentItem.file, mimeType: currentItem.mimeType },
                  ],
                  folderId: folder.id,
                  onEntryChange: (entryId, patch) => {
                    const nextPatch: AttachmentItemPatch = {};
                    const mappedStatus = patch.status ? normalizeProgress(patch.status) : undefined;
                    if (mappedStatus) nextPatch.status = mappedStatus;
                    if (patch.progress !== undefined) nextPatch.progress = patch.progress;
                    if (patch.error !== undefined && patch.error !== null) {
                      nextPatch.error = patch.error;
                    } else if (patch.status !== "error" && patch.error === null) {
                      nextPatch.error = null;
                    }
                    patchItem(entryId, nextPatch);
                  },
                });

                if (result.uploadedFiles.length === 0) {
                  const failed = itemsRef.current.find((item) => item.id === id);
                  patchItem(id, {
                    status: "error",
                    progress: 0,
                    error: failed?.error ?? i18n.t("files.errors.uploadFailed"),
                  });
                  continue;
                }

                fileId = result.uploadedFiles[0].id;
                patchItem(id, { status: "linking", fileId, progress: 100, error: null });
              } else {
                patchItem(id, { status: "linking", error: null });
              }

              try {
                await createRecordLink(entityId, fileId);
              } catch (error) {
                const base = describeFileError(error, i18n.t("files.errors.linkToRecord"));
                patchItem(id, {
                  status: "error",
                  error: `${base} ${i18n.t("files.errors.fileRemainsInCenter")}`,
                });
                continue;
              }

              if (options.removeOnSuccess) {
                updateItems((current) => current.filter((item) => item.id !== id));
                setFeedback(
                  i18n.t("files.attachments.feedback.uploadedAndLinked", {
                    name: currentItem.name,
                  }),
                );
              } else {
                patchItem(id, { status: "success", progress: 100, error: null });
              }
              continue;
            }

            if (!currentItem.movedToFolder && currentItem.payload.folderId !== folder.id) {
              patchItem(id, { status: "moving", error: null });
              try {
                await filesApi.update(currentItem.payload.fileId, { folder_id: folder.id });
                patchItem(id, { movedToFolder: true });
                void queryClient.invalidateQueries({ queryKey: queryKeys.files.all });
              } catch (error) {
                patchItem(id, {
                  status: "error",
                  error: describeFileError(error, i18n.t("files.errors.moveToModuleFolder")),
                });
                continue;
              }
            }

            patchItem(id, { status: "linking", error: null });
            try {
              await createRecordLink(entityId, currentItem.payload.fileId);
            } catch (error) {
              patchItem(id, {
                status: "error",
                error: describeFileError(error, i18n.t("files.errors.linkToRecord")),
              });
              continue;
            }

            if (options.removeOnSuccess) {
              updateItems((current) => current.filter((item) => item.id !== id));
              setFeedback(
                i18n.t("files.attachments.feedback.linked", {
                  name: currentItem.payload.name,
                }),
              );
            } else {
              patchItem(id, { status: "success", progress: 100, error: null });
            }
          } catch (error) {
            patchItem(id, {
              status: "error",
              error: describeFileError(error, i18n.t("files.errors.processAttachment")),
            });
          }
        }

        const hasFailures = itemsRef.current.some(
          (item) => targetIds.has(item.id) && item.status !== "success",
        );
        return !hasFailures;
      } finally {
        processingRef.current = false;
        setProcessing(false);
        invalidateAttachmentCaches(entityId);
      }
    },
    [
      canWrite,
      createRecordLink,
      invalidateAttachmentCaches,
      moduleKey,
      patchItem,
      queryClient,
      updateItems,
      upload,
    ],
  );

  const commitCreate = useCallback(
    async (entityId: string): Promise<boolean> => {
      const pendingIds = itemsRef.current
        .filter((item) => item.status !== "success")
        .map((item) => item.id);
      if (pendingIds.length === 0) return true;

      const hasProcessableItem = itemsRef.current.some(
        (item) => pendingIds.includes(item.id) && isRetryableAttachment(item),
      );
      if (!hasProcessableItem) return false;

      return processItems(pendingIds, entityId, { removeOnSuccess: false });
    },
    [processItems],
  );

  const retryItem = useCallback(
    async (id: string, entityId: string): Promise<boolean> => {
      const item = itemsRef.current.find((candidate) => candidate.id === id);
      if (!item || item.status !== "error" || !isRetryableAttachment(item)) return false;

      return processItems([id], entityId, { removeOnSuccess: recordId !== null });
    },
    [processItems, recordId],
  );

  const addLocalFiles = useCallback(
    (files: File[]) => {
      if (!canWrite || processingRef.current || files.length === 0) return;

      setFeedback(null);
      const newItems: ModuleAttachmentItem[] = files.map((file) => {
        idCounter.current += 1;
        const validation = validateUploadFile(file);

        return {
          id: `local-${idCounter.current}`,
          kind: "local",
          file,
          name: file.name,
          mimeType: validation.mimeType,
          sizeBytes: file.size,
          status: validation.error ? "error" : "pending",
          progress: 0,
          error: validation.error,
          fileId: null,
        };
      });

      updateItems((current) => [...current, ...newItems]);

      if (recordId) {
        const processableIds = newItems
          .filter((item) => item.kind === "local" && item.mimeType !== null)
          .map((item) => item.id);
        if (processableIds.length > 0) {
          void processItems(processableIds, recordId, { removeOnSuccess: true });
        }
      }
    },
    [canWrite, processItems, recordId, updateItems],
  );

  const addExistingFile = useCallback(
    (payload: WerpFileDragPayload) => {
      if (!canWrite || processingRef.current) return;

      setFeedback(null);
      const links = linksQuery.data ?? EMPTY_LINKS;
      if (links.some((link) => link.file_id === payload.fileId)) {
        setFeedback(
          i18n.t("files.attachments.feedback.alreadyLinkedToRecord", {
            name: payload.name,
          }),
        );
        return;
      }

      const alreadyListed = itemsRef.current.some(
        (item) => item.kind === "existing" && item.fileId === payload.fileId,
      );
      if (alreadyListed) {
        setFeedback(
          i18n.t("files.attachments.feedback.alreadyInList", {
            name: payload.name,
          }),
        );
        return;
      }

      idCounter.current += 1;
      const newItem: ExistingAttachmentItem = {
        id: `existing-${idCounter.current}`,
        kind: "existing",
        fileId: payload.fileId,
        payload,
        movedToFolder: false,
        status: "pending",
        progress: 0,
        error: null,
      };

      updateItems((current) => [...current, newItem]);

      if (recordId) {
        void processItems([newItem.id], recordId, { removeOnSuccess: true });
      }
    },
    [canWrite, linksQuery.data, processItems, recordId, updateItems],
  );

  const removeItem = useCallback(
    (id: string) => {
      if (processingRef.current) return;
      updateItems((current) => current.filter((item) => item.id !== id));
      setFeedback(null);
    },
    [updateItems],
  );

  const removeLink = useCallback(
    async (link: FileLinkItem): Promise<void> => {
      if (!canWrite || !recordId || processingRef.current) return;

      setFeedback(null);
      setRemoveLinkError(null);
      setRemovingLinkId(link.id);

      try {
        await fileLinksApi.remove(link.id);
        const name = storedFileFromLink(link).name;
        invalidateAttachmentCaches(recordId);
        setFeedback(i18n.t("files.attachments.feedback.unlinked", { name }));
      } catch (error) {
        setRemoveLinkError(error);
      } finally {
        setRemovingLinkId(null);
      }
    },
    [canWrite, invalidateAttachmentCaches, recordId],
  );

  const reset = useCallback(() => {
    itemsRef.current = EMPTY_ITEMS;
    processingRef.current = false;
    setItems(EMPTY_ITEMS);
    setProcessing(false);
    setFeedback(null);
    setRemoveLinkError(null);
    setRemovingLinkId(null);
  }, []);

  const links = linksQuery.data ?? EMPTY_LINKS;

  return {
    items,
    links,
    linksPending: Boolean(recordId) && linksQuery.isPending,
    linksFetching: Boolean(recordId) && linksQuery.isFetching,
    linksError: recordId ? linksQuery.error : null,
    refetchLinks: () => void linksQuery.refetch(),
    feedback,
    removeLinkError,
    removingLinkId,
    busy: processing || removingLinkId !== null,
    addLocalFiles,
    addExistingFile,
    removeItem,
    retryItem,
    removeLink,
    commitCreate,
    reset,
  };
}

export type ModuleAttachmentsController = ReturnType<typeof useModuleAttachments>;
