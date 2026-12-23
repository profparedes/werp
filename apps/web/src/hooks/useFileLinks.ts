import { useMutation, useQueries, useQuery, useQueryClient } from "@tanstack/react-query";
import type { ModuleKey } from "@werp/shared-types";

import { fileLinksApi, type CreateFileLinkPayload, type FileLinkItem } from "@/lib/files";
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
 * Criação/remoção de vínculos arquivo ↔ registro.
 *
 * Cada sucesso invalida a query do registro atual (contagem da linha + lista
 * da gaveta compartilham a mesma chave) e a raiz de arquivos, mantendo o cache
 * coerente sem refazer a contagem de todas as linhas visíveis. O upload em si
 * (`useUploadFiles`) continua invalidando `queryKeys.files.all` e a sessão.
 */
export function useFileLinkMutations(entityType: ModuleKey, entityId: string) {
  const queryClient = useQueryClient();
  const invalidate = () => {
    void queryClient.invalidateQueries({
      queryKey: entityQueryKey(entityType, entityId),
    });
    void queryClient.invalidateQueries({ queryKey: queryKeys.files.all });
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
