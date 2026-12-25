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
 * CRUD mutations for a catalog module.
 *
 * Each operation calls `POST`, `PUT`, or `DELETE /api/<resource>` and invalidates
 * all module lists (`queryKeys.modules.root`) to keep the table in sync. API errors
 * (`422`/`409`) remain available on `mutation.error` for the form/dialog.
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
