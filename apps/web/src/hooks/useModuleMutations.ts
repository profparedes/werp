import { useMutation, useQueryClient } from "@tanstack/react-query";
import type { ModuleDefinition } from "@werp/shared-types";

import type { ModuleFormPayload } from "@/components/forms";
import { api } from "@/lib/api";
import {
  moduleRecordPath,
  moduleResourcePath,
  type ModuleItemResponse,
} from "@/lib/module-endpoints";
import { queryKeys } from "@/lib/query-client";

export interface UpdateModuleRecordInput {
  id: string;
  payload: ModuleFormPayload;
}

/**
 * Mutações CRUD de um módulo do catálogo.
 *
 * Cada operação chama `POST`, `PUT` ou `DELETE /api/<recurso>` e invalida
 * todas as listagens do módulo (`queryKeys.modules.root`), mantendo a tabela
 * sincronizada após criar, editar ou excluir. Erros da API (`422`/`409`)
 * continuam disponíveis em `mutation.error` para o formulário/dialog.
 */
export function useModuleMutations(module: Pick<ModuleDefinition, "key" | "api_endpoint">) {
  const queryClient = useQueryClient();
  const invalidate = () =>
    queryClient.invalidateQueries({ queryKey: queryKeys.modules.root(module.key) });

  const create = useMutation({
    mutationFn: async (payload: ModuleFormPayload): Promise<ModuleItemResponse> =>
      api.post<ModuleItemResponse>(moduleResourcePath(module), payload),
    onSuccess: () => void invalidate(),
  });

  const update = useMutation({
    mutationFn: async ({ id, payload }: UpdateModuleRecordInput): Promise<ModuleItemResponse> =>
      api.put<ModuleItemResponse>(moduleRecordPath(module, id), payload),
    onSuccess: () => void invalidate(),
  });

  const remove = useMutation({
    mutationFn: async (id: string): Promise<{ data: null }> =>
      api.delete<{ data: null }>(moduleRecordPath(module, id)),
    onSuccess: () => void invalidate(),
  });

  return { create, update, remove };
}
