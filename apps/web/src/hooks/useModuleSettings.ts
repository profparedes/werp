import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import type { ModuleDefinition } from "@werp/shared-types";

import { api } from "@/lib/api";
import { queryKeys } from "@/lib/query-client";

/**
 * Módulo do catálogo combinado com o estado efetivo do tenant
 * (`GET /api/settings/modules` mescla catálogo + `tenant_module_settings`).
 */
export interface ModuleSetting extends ModuleDefinition {
  is_enabled: boolean;
  hidden_columns: string[];
}

interface ModuleSettingsResponse {
  data: ModuleSetting[];
}

/**
 * Configuração de módulos/colunas do tenant autenticado.
 *
 * A leitura é permitida a qualquer usuário autenticado (a escrita continua
 * restrita a `admin` no backend), por isso a sidebar e o dashboard podem usar
 * este hook para todos os perfis.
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

/** Somente os módulos com `is_enabled = true`, na ordem do catálogo oficial. */
export function useEnabledModules() {
  const query = useModuleSettings();
  const modules = (query.data ?? []).filter((module) => module.is_enabled);

  return { ...query, modules };
}

export interface UpdateModuleSettingInput {
  moduleKey: string;
  /** Quando omitido, a API preserva o estado efetivo atual. */
  is_enabled?: boolean;
  /** Lista completa de colunas ocultas (chaves ocultáveis). */
  hidden_columns?: string[];
}

interface ModuleSettingResponse {
  data: ModuleSetting;
}

/**
 * Persiste a configuração de um módulo via `PUT /api/settings/modules/{moduleKey}`.
 *
 * A resposta atualiza o cache compartilhado com a sidebar (`useEnabledModules`)
 * e a invalidação força a releitura da configuração efetiva do tenant.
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
    },
  });
}
