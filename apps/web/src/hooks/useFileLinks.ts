import {
  useMutation,
  useQueries,
  useQuery,
  useQueryClient,
  type QueryClient,
} from "@tanstack/react-query";
import type { ModuleKey } from "@werp/shared-types";

import {
  fileLinksApi,
  type CreateFileLinkPayload,
  type FileLinkItem,
  type FileLinkResponse,
} from "@/lib/files";
import { queryKeys } from "@/lib/query-client";

export interface FileLinkCountState {
  count: number;
  isPending: boolean;
  isError: boolean;
}

function entityQueryKey(entityType: ModuleKey, entityId: string) {
  return queryKeys.fileLinks.entity(entityType, entityId);
}

async function fetchEntityLinks(entityType: ModuleKey, entityId: string): Promise<FileLinkItem[]> {
  return (await fileLinksApi.listForEntity(entityType, entityId)).data;
}

/**
 * Invalidates file-scoped link queries (used in the File Center) without
 * invalidating all module row counts.
 */
function invalidateFileScopedLinkQueries(queryClient: QueryClient) {
  void queryClient.invalidateQueries({
    predicate: (query) =>
      Array.isArray(query.queryKey) &&
      query.queryKey[0] === "file-links" &&
      query.queryKey[1] === "file",
  });
}

/**
 * Links for a module record (`GET /api/file-links?entity_type=&entity_id=`).
 *
 * The same query key is shared by the row count and the attachments drawer:
 * the TanStack Query cache avoids refetching when opening the panel and keeps
 * the count synced after adding/removing links.
 */
export function useFileLinks(entityType: ModuleKey, entityId: string) {
  return useQuery<FileLinkItem[]>({
    queryKey: entityQueryKey(entityType, entityId),
    queryFn: () => fetchEntityLinks(entityType, entityId),
    enabled: entityId.length > 0,
    staleTime: 60_000,
  });
}

/**
 * Links for a file for the File Center's "Linked to" section
 * (`GET /api/files/{id}/links`), with labels resolved by the Laravel API
 * (`module_label`, `module_singular_label`, `entity_label`).
 */
export function useFileLinksForFile(fileId: string) {
  return useQuery<FileLinkItem[]>({
    queryKey: queryKeys.fileLinks.file(fileId),
    queryFn: async () => (await fileLinksApi.listForFile(fileId)).data,
    enabled: fileId.length > 0,
    staleTime: 60_000,
  });
}

/**
 * Attachment counts for multiple rows on the current page.
 *
 * The WERP-029 API exposes per-entity link listing (no batch count endpoint).
 * To avoid cascading refetches, queries are deduplicated by `(entity_type, entity_id)`
 * in the TanStack Query cache with a 60s `staleTime` and share the drawer's key —
 * opening the panel does not trigger a new request. A future batch count API can
 * replace `fetchEntityLinks` without changing components.
 */
export function useFileLinkCounts(
  entityType: ModuleKey,
  entityIds: readonly string[],
): Map<string, FileLinkCountState> {
  const uniqueIds = Array.from(new Set(entityIds.filter((id) => id.length > 0)));

  return useQueries({
    queries: uniqueIds.map((entityId) => ({
      queryKey: entityQueryKey(entityType, entityId),
      queryFn: () => fetchEntityLinks(entityType, entityId),
      staleTime: 60_000,
    })),
    combine: (queryResults) => {
      const counts = new Map<string, FileLinkCountState>();

      queryResults.forEach((result, index) => {
        const entityId = uniqueIds[index];
        if (!entityId) return;

        counts.set(entityId, {
          count: result.data?.length ?? 0,
          isPending: result.isPending,
          isError: result.isError,
        });
      });

      return counts;
    },
  });
}

/**
 * Creates/removes file ↔ record links from the record (table row,
 * `FileAttachmentsDrawer`, and `FilePickerModal`).
 *
 * Each success invalidates the current record query (row count and drawer list
 * share the same key), the files root, and any cached file-scoped link queries
 * ("Linked to" section), keeping the bidirectional flow consistent without
 * refetching counts for all visible rows.
 */
export function useFileLinkMutations(entityType: ModuleKey, entityId: string) {
  const queryClient = useQueryClient();
  const invalidate = () => {
    void queryClient.invalidateQueries({
      queryKey: entityQueryKey(entityType, entityId),
    });
    void queryClient.invalidateQueries({ queryKey: queryKeys.files.all });
    invalidateFileScopedLinkQueries(queryClient);
  };

  const create = useMutation({
    mutationFn: async (payload: Omit<CreateFileLinkPayload, "entity_type" | "entity_id">) =>
      fileLinksApi.create({
        file_id: payload.file_id,
        entity_type: entityType,
        entity_id: entityId,
      }),
    onSuccess: invalidate,
  });

  const remove = useMutation({
    mutationFn: async (linkId: string): Promise<{ data: null }> => fileLinksApi.remove(linkId),
    onSuccess: invalidate,
  });

  return { create, remove };
}

export interface CreateFileRecordLinkPayload {
  entity_type: ModuleKey;
  entity_id: string;
}

/**
 * Creates/removes links from the file ("Linked to" section in the File Center).
 *
 * Invalidates the file's link list, the target record's count/list (to reflect
 * on the module row when navigating), and the files root (for listings/deletion
 * state). Uses the same `POST`/`DELETE /api/file-links` endpoints as the
 * per-record flow.
 */
export function useFileLinkMutationsForFile(fileId: string) {
  const queryClient = useQueryClient();

  const invalidate = (link: Pick<FileLinkItem, "entity_type" | "entity_id">) => {
    void queryClient.invalidateQueries({ queryKey: queryKeys.fileLinks.file(fileId) });
    void queryClient.invalidateQueries({
      queryKey: entityQueryKey(link.entity_type, link.entity_id),
    });
    void queryClient.invalidateQueries({ queryKey: queryKeys.files.all });
  };

  const create = useMutation({
    mutationFn: async (payload: CreateFileRecordLinkPayload): Promise<FileLinkResponse> =>
      fileLinksApi.create({
        file_id: fileId,
        entity_type: payload.entity_type,
        entity_id: payload.entity_id,
      }),
    onSuccess: (response) => invalidate(response.data),
  });

  const remove = useMutation({
    mutationFn: async (link: FileLinkItem): Promise<{ data: null }> => fileLinksApi.remove(link.id),
    onSuccess: (_data, link) => invalidate(link),
  });

  return { create, remove };
}
