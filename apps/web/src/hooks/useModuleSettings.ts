import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import type { ModuleDefinition } from "@werp/shared-types";

import { api } from "@/lib/api";
import { queryKeys } from "@/lib/query-client";

/**
 * Catalog module combined with the tenant's effective state
 * (`GET /api/settings/modules` merges the catalog with `tenant_module_settings`).
 */
export interface ModuleSetting extends ModuleDefinition {
  is_enabled: boolean;
  hidden_columns: string[];
}

interface ModuleSettingsResponse {
  data: ModuleSetting[];
}

/**
 * Module/column settings for the authenticated tenant.
 *
 * Reads are allowed for any authenticated user (writes remain admin-only in the
 * backend), so the sidebar and dashboard can use this hook for every role.
 */
export function useModuleSettings() {
  return useQuery({
    queryKey: queryKeys.settings.modules(),
    queryFn: async (): Promise<ModuleSetting[]> => {
      const response = await api.get<ModuleSettingsResponse>("/settings/modules");
      return response.data;
    },
  });
}

/** Only modules with `is_enabled = true`, in official catalog order. */
export function useEnabledModules() {
  const query = useModuleSettings();
  const modules = (query.data ?? []).filter((module) => module.is_enabled);

  return { ...query, modules };
}

export interface UpdateModuleSettingInput {
  moduleKey: string;
  /** When omitted, the API preserves the current effective state. */
  is_enabled?: boolean;
  /** Full list of hidden columns (hideable keys). */
  hidden_columns?: string[];
}

interface ModuleSettingResponse {
  data: ModuleSetting;
}

/**
 * Persists a module's settings via `PUT /api/settings/modules/{moduleKey}`.
 *
 * The response updates the cache shared with the sidebar (`useEnabledModules`)
 * and invalidation forces a reload of the tenant's effective settings.
 */
export function useUpdateModuleSetting() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async ({
      moduleKey,
      ...payload
    }: UpdateModuleSettingInput): Promise<ModuleSetting> => {
      const response = await api.put<ModuleSettingResponse>(
        `/settings/modules/${encodeURIComponent(moduleKey)}`,
        payload,
      );

      return response.data;
    },
    onSuccess: (updated) => {
      queryClient.setQueryData<ModuleSetting[]>(queryKeys.settings.modules(), (current) =>
        current
          ? current.map((module) => (module.key === updated.key ? updated : module))
          : current,
      );

      void queryClient.invalidateQueries({ queryKey: queryKeys.settings.modules() });
      void queryClient.invalidateQueries({ queryKey: queryKeys.timeline.all });
    },
  });
}
