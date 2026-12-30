import { keepPreviousData, useQuery } from "@tanstack/react-query";
import type { ModuleDefinition } from "@werp/shared-types";

import { i18n } from "@/i18n/config";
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
 * Paginated listing for a catalog module.
 *
 * Uses server-side pagination/search/sorting/filters (`page`, `pageSize`,
 * `search`, `sort`, `direction`, and exact filters) and keeps the previous page
 * visible while the next loads (`keepPreviousData`).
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
 * Loads a specific module record (`GET /api/<resource>/{id}`).
 *
 * Used by `RecordDetailsModal` (references, Dashboard and File Center) and by
 * the `?record=<id>` deep link handler in `ModuleWorkspace`.
 */
export function useModuleRecord(
  module: Pick<ModuleDefinition, "key" | "api_endpoint"> | null | undefined,
  id: string | null | undefined,
) {
  const normalizedId = id?.trim() ?? "";

  return useQuery({
    queryKey: queryKeys.modules.detail(module?.key ?? "", normalizedId),
    queryFn: async (): Promise<ModuleItemResponse> => {
      if (!module) {
        throw new Error(i18n.t("modules.page.moduleNotFound"));
      }

      return api.get<ModuleItemResponse>(moduleRecordPath(module, normalizedId));
    },
    enabled: Boolean(module) && normalizedId.length > 0,
    staleTime: 60_000,
  });
}
