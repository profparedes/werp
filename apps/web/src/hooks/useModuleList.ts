import { keepPreviousData, useQuery } from "@tanstack/react-query";
import type { ModuleDefinition } from "@werp/shared-types";

import { api } from "@/lib/api";
import {
  moduleListQuery,
  moduleRecordPath,
  moduleResourcePath,
  type ModuleItemResponse,
  type ModuleListParams,
  type ModuleListResponse,
} from "@/lib/module-endpoints";
import { queryKeys } from "@/lib/query-client";

/**
 * Listagem paginada de um módulo do catálogo.
 *
 * Usa paginação/busca/ordenação/filtros no servidor (`page`, `pageSize`,
 * `search`, `sort`, `direction` e filtros exatos) e mantém a página anterior
 * visível enquanto a próxima carrega (`keepPreviousData`).
 */
export function useModuleList(
  module: Pick<ModuleDefinition, "key" | "api_endpoint">,
  params: ModuleListParams,
) {
  return useQuery({
    queryKey: queryKeys.modules.list(module.key, params),
    queryFn: async (): Promise<ModuleListResponse> =>
      api.get<ModuleListResponse>(moduleResourcePath(module), {
        query: moduleListQuery(params),
      }),
    placeholderData: keepPreviousData,
  });
}

/**
 * Carrega um registro específico do módulo (`GET /api/<recurso>/{id}`).
 *
 * Usado pelo atalho de referências (`?record=<id>`) para abrir o registro
 * relacionado direto no formulário de edição (ou filtrar a listagem para
 * perfis somente leitura).
 */
export function useModuleRecord(
  module: Pick<ModuleDefinition, "key" | "api_endpoint">,
  id: string | null | undefined,
) {
  const normalizedId = id?.trim() ?? "";

  return useQuery({
    queryKey: queryKeys.modules.detail(module.key, normalizedId),
    queryFn: async (): Promise<ModuleItemResponse> =>
      api.get<ModuleItemResponse>(moduleRecordPath(module, normalizedId)),
    enabled: normalizedId.length > 0,
    staleTime: 60_000,
  });
}
