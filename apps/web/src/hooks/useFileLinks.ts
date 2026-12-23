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
 * Marca como desatualizadas as queries de vínculos por arquivo (usadas na
 * Central de Arquivos) sem invalidar todas as contagens de linhas dos módulos.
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
 * Vínculos de um registro de módulo (`GET /api/file-links?entity_type=&entity_id=`).
 *
 * A mesma query key é compartilhada entre a contagem exibida na linha e a
 * gaveta de anexos: o cache do TanStack Query evita refazer a requisição ao
 * abrir o painel e mantém a contagem sincronizada após criar/remover vínculos.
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
 * Vínculos de um arquivo para a seção "Vinculado a" da Central de Arquivos
 * (`GET /api/files/{id}/links`), com rótulos resolvidos pela API Laravel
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
 * Contagem de anexos de várias linhas da página atual.
 *
 * A API de WERP-029 expõe a listagem de vínculos por entidade (sem endpoint de
 * contagem em lote). Para evitar refetches em cascata, as consultas são
 * deduplicadas por `(entity_type, entity_id)` no cache do TanStack Query com
 * `staleTime` de 60s e compartilham a chave usada pela gaveta — abrir o painel
 * não dispara uma nova requisição. Uma futura API de contagem em lote pode
 * substituir `fetchEntityLinks` sem alterar os componentes.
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
 * Criação/remoção de vínculos arquivo ↔ registro a partir do registro (linha
 * da tabela, `FileAttachmentsDrawer` e `FilePickerModal`).
 *
 * Cada sucesso invalida a query do registro atual (contagem da linha + lista
 * da gaveta compartilham a mesma chave), a raiz de arquivos e eventuais queries
 * de vínculos por arquivo já em cache (seção "Vinculado a"), mantendo o fluxo
 * bidirecional coerente sem refazer a contagem de todas as linhas visíveis.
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
 * Criação/remoção de vínculos a partir do arquivo (seção "Vinculado a" na
 * Central de Arquivos).
 *
 * Invalida a lista de vínculos do arquivo, a contagem/lista do registro de
 * destino (para refletir na linha do módulo ao navegar) e a raiz de arquivos
 * (para listagens/estado de exclusão). Usa os mesmos endpoints `POST`/`DELETE
 * `/api/file-links` do fluxo por registro.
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
