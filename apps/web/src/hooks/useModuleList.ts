import { keepPreviousData, useQuery } from "@tanstack/react-query";
import type { ModuleDefinition } from "@werp/shared-types";

import { api } from "@/lib/api";
import {
  moduleListQuery,
  moduleResourcePath,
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
