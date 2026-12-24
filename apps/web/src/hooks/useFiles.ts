import { keepPreviousData, useMutation, useQuery, useQueryClient } from "@tanstack/react-query";

import { ApiError } from "@/lib/api";
import { queryKeys } from "@/lib/query-client";
import {
  checkStorageQuota,
  describeFileError,
  filesApi,
  foldersApi,
  STORAGE_QUOTA_EXCEEDED_CODE,
  STORAGE_QUOTA_EXCEEDED_MESSAGE,
  uploadBinaryToSignedUrl,
  type AllowedFileMimeType,
  type FileListResponse,
  type FileResponse,
  type FileSignedUrlData,
  type FileUpdatePayload,
  type Folder,
  type FolderResponse,
  type StoredFileItem,
} from "@/lib/files";
import { useAuthStore } from "@/store/auth-store";

export type UploadItemStatus =
  "queued" | "requesting" | "uploading" | "confirming" | "success" | "error";

export interface UploadEntry {
  id: string;
  file: File;
  mimeType: AllowedFileMimeType;
}

export interface UploadProgressPatch {
  status?: UploadItemStatus;
  progress?: number;
  error?: string | null;
}

export interface UploadFilesInput {
  entries: UploadEntry[];
  folderId: string | null;
  onEntryChange: (id: string, patch: UploadProgressPatch) => void;
}

export interface UploadFilesResult {
  succeeded: number;
  failed: number;
  /** Metadados confirmados dos arquivos criados (para vincular na sequência). */
  uploadedFiles: StoredFileItem[];
}

/**
 * Lista plana de pastas do tenant (`GET /api/folders`). A árvore é montada
 * no cliente via `parent_id` (helper `buildFolderTree`).
 */
export function useFolders() {
  return useQuery<Folder[]>({
    queryKey: queryKeys.files.folders(),
    queryFn: async () => (await foldersApi.list()).data,
  });
}

export interface FileListParams {
  folderId: string | null;
  page: number;
  pageSize: number;
  search?: string;
}

/**
 * Listagem paginada de arquivos da pasta atual (`GET /api/files`), com busca
 * por nome no servidor e retenção da página anterior durante a transição.
 */
export function useFileList({ folderId, page, pageSize, search }: FileListParams) {
  const normalizedSearch = search?.trim() ?? "";

  return useQuery<FileListResponse>({
    queryKey: queryKeys.files.list({
      folderId,
      page,
      pageSize,
      search: normalizedSearch,
    }),
    queryFn: async () =>
      filesApi.list({
        folder_id: folderId ?? "root",
        page,
        pageSize,
        search: normalizedSearch || undefined,
      }),
    placeholderData: keepPreviousData,
  });
}

/**
 * Criação/renomeação/exclusão de pastas. Cada sucesso invalida a árvore de
 * pastas (`queryKeys.files.folders()`) para refletir o estado da API.
 */
export function useFolderMutations() {
  const queryClient = useQueryClient();
  const invalidateFolders = () =>
    queryClient.invalidateQueries({ queryKey: queryKeys.files.folders() });

  const create = useMutation({
    mutationFn: async (payload: {
      name: string;
      parent_id?: string | null;
    }): Promise<FolderResponse> => foldersApi.create(payload),
    onSuccess: () => void invalidateFolders(),
  });

  const update = useMutation({
    mutationFn: async ({
      id,
      payload,
    }: {
      id: string;
      payload: { name?: string; parent_id?: string | null };
    }): Promise<FolderResponse> => foldersApi.update(id, payload),
    onSuccess: () => void invalidateFolders(),
  });

  const remove = useMutation({
    mutationFn: async (id: string): Promise<{ data: null }> => foldersApi.remove(id),
    onSuccess: () => void invalidateFolders(),
  });

  return { create, update, remove };
}

/**
 * Renomear/mover (`PATCH /api/files/{id}`) e excluir (`DELETE /api/files/{id}`)
 * arquivos. A exclusão também recarrega a sessão para atualizar a cota do
 * tenant exibida no indicador de armazenamento.
 */
export function useFileMutations() {
  const queryClient = useQueryClient();
  const refreshSession = useAuthStore((state) => state.refreshSession);
  const invalidateFiles = () => queryClient.invalidateQueries({ queryKey: queryKeys.files.all });

  const update = useMutation({
    mutationFn: async ({
      id,
      payload,
    }: {
      id: string;
      payload: FileUpdatePayload;
    }): Promise<FileResponse> => filesApi.update(id, payload),
    onSuccess: () => void invalidateFiles(),
  });

  const remove = useMutation({
    mutationFn: async (id: string): Promise<{ data: null }> => filesApi.remove(id),
    onSuccess: () => {
      void invalidateFiles();
      void refreshSession();
    },
  });

  return { update, remove };
}

/**
 * Upload em lote via URL assinada:
 * `POST /api/files/upload-url` → `PUT` direto no Storage → `POST /api/files`.
 *
 * Os arquivos são enviados sequencialmente para manter o progresso claro e
 * evitar rajadas simultâneas na verificação de cota. Antes de pedir a URL
 * assinada, o cliente valida a cota restante com o tenant da sessão (projetando
 * o uso dos arquivos já confirmados no lote); a API revalida na emissão da URL
 * e na confirmação. Falhas por arquivo ficam isoladas no próprio item; ao
 * final, lista e cota do tenant são atualizadas.
 */
export function useUploadFiles() {
  const queryClient = useQueryClient();
  const refreshSession = useAuthStore((state) => state.refreshSession);

  return useMutation({
    mutationFn: async ({
      entries,
      folderId,
      onEntryChange,
    }: UploadFilesInput): Promise<UploadFilesResult> => {
      let succeeded = 0;
      let failed = 0;
      const uploadedFiles: StoredFileItem[] = [];
      const tenant = useAuthStore.getState().tenant;
      let projectedUsedBytes = tenant ? Math.max(0, tenant.storage_used_bytes) : 0;

      for (const entry of entries) {
        try {
          onEntryChange(entry.id, { status: "requesting", progress: 0, error: null });

          if (tenant) {
            const quotaCheck = checkStorageQuota(entry.file.size, {
              storage_used_bytes: projectedUsedBytes,
              storage_limit_bytes: tenant.storage_limit_bytes,
            });

            if (!quotaCheck.allowed && quotaCheck.details) {
              throw new ApiError(413, STORAGE_QUOTA_EXCEEDED_CODE, STORAGE_QUOTA_EXCEEDED_MESSAGE, {
                ...quotaCheck.details,
              });
            }
          }

          const uploadResponse = await filesApi.uploadUrl({
            name: entry.file.name,
            mime_type: entry.mimeType,
            size_bytes: entry.file.size,
          });
          const upload = uploadResponse.data;

          onEntryChange(entry.id, { status: "uploading", progress: 0 });

          await uploadBinaryToSignedUrl({
            url: upload.url,
            method: upload.method,
            headers: upload.headers,
            file: entry.file,
            onProgress: (progress) => onEntryChange(entry.id, { progress }),
          });

          onEntryChange(entry.id, { status: "confirming", progress: 100 });

          const confirmed = await filesApi.confirm({
            file_id: upload.file_id,
            storage_key: upload.storage_key,
            name: upload.name,
            folder_id: folderId,
            mime_type: upload.mime_type,
            size_bytes: upload.size_bytes,
          });

          uploadedFiles.push(confirmed.data);
          projectedUsedBytes += confirmed.data.size_bytes;
          onEntryChange(entry.id, { status: "success", progress: 100, error: null });
          succeeded += 1;
        } catch (error) {
          onEntryChange(entry.id, {
            status: "error",
            error: describeFileError(error, "Não foi possível enviar o arquivo."),
          });
          failed += 1;
        }
      }

      return { succeeded, failed, uploadedFiles };
    },
    onSuccess: (result) => {
      if (result.succeeded > 0) {
        void queryClient.invalidateQueries({ queryKey: queryKeys.files.all });
      }
      if (result.succeeded > 0 || result.failed > 0) {
        void refreshSession();
      }
    },
  });
}

/**
 * URL assinada temporária de download (`GET /api/files/{id}/url`), usada pelo
 * `PdfPreviewDrawer` para embutir PDF/imagem. O link expira em 15 min; o cache
 * fica fresco por 10 min para evitar reutilizar uma URL prestes a expirar.
 */
export function useFileSignedUrl(fileId: string, enabled = true) {
  return useQuery<FileSignedUrlData>({
    queryKey: queryKeys.files.url(fileId),
    queryFn: async () => (await filesApi.signedUrl(fileId)).data,
    enabled: enabled && fileId.length > 0,
    staleTime: 10 * 60_000,
    gcTime: 15 * 60_000,
  });
}
