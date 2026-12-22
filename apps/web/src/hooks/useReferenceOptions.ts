import { useCallback, useMemo } from "react";
import { keepPreviousData, useQueries, useQuery, type UseQueryResult } from "@tanstack/react-query";
import {
  MODULE_KEYS,
  type ModuleColumnOption,
  type ModuleDefinition,
  type ModuleKey,
} from "@werp/shared-types";

import { useDebouncedValue } from "@/hooks/useDebouncedValue";
import { useModuleSettings } from "@/hooks/useModuleSettings";
import { api, ApiError } from "@/lib/api";
import {
  moduleRecordPath,
  moduleResourcePath,
  type ModuleItemResponse,
  type ModuleListResponse,
  type ModuleRecord,
} from "@/lib/module-endpoints";
import { queryKeys } from "@/lib/query-client";
import {
  collectDependencyIds,
  formatReferenceLabel,
  referenceFallbackLabel,
  type ReferenceLabelResolver,
} from "@/lib/reference-labels";

const MAX_IDS_PER_REQUEST = 100;
const OPTION_PAGE_SIZE = 20;
const EMPTY_RECORDS: ModuleRecord[] = [];

export type ReferenceRecordsByModule = Partial<Record<ModuleKey, readonly ModuleRecord[]>>;

export interface ReferenceLabelsResult {
  getLabel: ReferenceLabelResolver;
  isLoading: boolean;
}

async function fetchModuleRecordsByIds(
  definition: ModuleDefinition,
  ids: readonly string[],
): Promise<ModuleRecord[]> {
  const records: ModuleRecord[] = [];

  for (let index = 0; index < ids.length; index += MAX_IDS_PER_REQUEST) {
    const chunk = ids.slice(index, index + MAX_IDS_PER_REQUEST);
    const response = await api.get<ModuleListResponse>(moduleResourcePath(definition), {
      query: {
        page: 1,
        pageSize: chunk.length,
        ids: chunk.join(","),
      },
    });

    records.push(...response.data);
  }

  return records;
}

/**
 * Busca registros de vários módulos por lista de IDs, em lote e com cache do
 * TanStack Query. Uma consulta por módulo (não por linha); a API garante
 * isolamento por tenant e soft delete via global scopes/RLS.
 */
function useModuleRecordsByIds(requests: Partial<Record<ModuleKey, readonly string[]>>) {
  const { data: modules = [] } = useModuleSettings();
  const modulesByKey = useMemo(
    () => new Map(modules.map((module) => [module.key, module])),
    [modules],
  );

  const entries = useMemo(
    () =>
      MODULE_KEYS.map((key) => ({
        key,
        ids: [...new Set(requests[key] ?? [])].filter(Boolean).sort(),
      })).filter((entry) => entry.ids.length > 0),
    [requests],
  );

  const results = useQueries({
    queries: entries.map((entry) => ({
      queryKey: queryKeys.modules.byIds(entry.key, entry.ids),
      queryFn: async (): Promise<ModuleRecord[]> => {
        const definition = modulesByKey.get(entry.key);
        return definition ? fetchModuleRecordsByIds(definition, entry.ids) : [];
      },
      enabled: modulesByKey.has(entry.key),
      staleTime: 60_000,
    })),
  });

  const recordsByModule = useMemo<ReferenceRecordsByModule>(() => {
    const map: Partial<Record<ModuleKey, ModuleRecord[]>> = {};

    entries.forEach((entry, index) => {
      const data = results[index]?.data;
      if (data && data.length > 0) map[entry.key] = data;
    });

    return map;
  }, [entries, results]);

  const isLoading = results.some((result) => result.isLoading);

  return { recordsByModule, isLoading };
}

/**
 * Resolve rótulos amigáveis de registros já carregados, buscando dependências
 * de rótulo quando necessário (ex.: projeto de uma junta).
 */
export function useReferenceLabelResolver(
  recordsByModule: ReferenceRecordsByModule,
): ReferenceLabelsResult {
  const dependencyRequests = useMemo(
    () => collectDependencyIds(recordsByModule),
    [recordsByModule],
  );
  const dependencies = useModuleRecordsByIds(dependencyRequests);

  const mergedRecords = useMemo<ReferenceRecordsByModule>(() => {
    const map: Partial<Record<ModuleKey, Map<string, ModuleRecord>>> = {};

    for (const source of [recordsByModule, dependencies.recordsByModule]) {
      for (const [moduleKey, records] of Object.entries(source) as [
        ModuleKey,
        readonly ModuleRecord[] | undefined,
      ][]) {
        if (!records) continue;

        const bucket = (map[moduleKey] ??= new Map<string, ModuleRecord>());
        for (const record of records) bucket.set(record.id, record);
      }
    }

    const result: Partial<Record<ModuleKey, ModuleRecord[]>> = {};
    for (const [moduleKey, bucket] of Object.entries(map) as [
      ModuleKey,
      Map<string, ModuleRecord> | undefined,
    ][]) {
      if (bucket && bucket.size > 0) result[moduleKey] = [...bucket.values()];
    }

    return result;
  }, [recordsByModule, dependencies.recordsByModule]);

  const recordsById = useMemo(() => {
    const map: Partial<Record<ModuleKey, Map<string, ModuleRecord>>> = {};

    for (const [moduleKey, records] of Object.entries(mergedRecords) as [
      ModuleKey,
      readonly ModuleRecord[] | undefined,
    ][]) {
      if (!records) continue;
      map[moduleKey] = new Map(records.map((record) => [record.id, record]));
    }

    return map;
  }, [mergedRecords]);

  const getLabel = useCallback<ReferenceLabelResolver>(
    (moduleKey, id) => {
      if (!id) return undefined;

      const record = recordsById[moduleKey]?.get(id);
      if (!record) return undefined;

      const resolve: ReferenceLabelResolver = (dependencyKey, dependencyId) => {
        if (!dependencyId) return undefined;
        const dependencyRecord = recordsById[dependencyKey]?.get(dependencyId);
        return dependencyRecord
          ? formatReferenceLabel(dependencyKey, dependencyRecord, resolve)
          : undefined;
      };

      return formatReferenceLabel(moduleKey, record, resolve);
    },
    [recordsById],
  );

  return { getLabel, isLoading: dependencies.isLoading };
}

/**
 * Rótulos de referências da tabela: recebe os IDs agrupados por módulo e
 * retorna `getLabel(moduleKey, id)`. Enquanto carrega, o chamador pode exibir
 * o fallback (UUID curto) sem bloquear a tabela.
 */
export function useReferenceLabels(
  requests: Partial<Record<ModuleKey, readonly string[]>>,
): ReferenceLabelsResult {
  const direct = useModuleRecordsByIds(requests);
  const resolver = useReferenceLabelResolver(direct.recordsByModule);

  return {
    getLabel: resolver.getLabel,
    isLoading: direct.isLoading || resolver.isLoading,
  };
}

export interface ReferenceOptionsResult {
  options: ModuleColumnOption[];
  hasModule: boolean;
  isModulePending: boolean;
  isPending: boolean;
  isFetching: boolean;
  isError: boolean;
  error: unknown;
  refetch: () => void;
}

/**
 * Opções pesquisáveis de um módulo referenciado via `GET /api/<recurso>`.
 *
 * A busca é debounced (300 ms) e paginada em 20 itens; o rótulo amigável é
 * montado no front a partir do registro retornado pela API (incluindo
 * dependências, ex.: código do projeto nas juntas). Só consulta quando
 * `enabled` é `true` (ex.: dropdown aberto), evitando requisições por campo
 * fechado.
 */
export function useReferenceOptions(
  moduleKey: ModuleKey,
  search: string,
  enabled = true,
  pageSize = OPTION_PAGE_SIZE,
): ReferenceOptionsResult {
  const debouncedSearch = useDebouncedValue(search, 300);
  const { data: modules = [], isPending: isModulePending } = useModuleSettings();
  const definition = useMemo(
    () => modules.find((module) => module.key === moduleKey),
    [modules, moduleKey],
  );
  const trimmedSearch = debouncedSearch.trim();

  const query = useQuery({
    queryKey: queryKeys.modules.options(moduleKey, {
      search: trimmedSearch,
      pageSize,
    }),
    queryFn: async (): Promise<ModuleListResponse> => {
      if (!definition) {
        throw new Error(`Módulo "${moduleKey}" não encontrado no catálogo.`);
      }

      return api.get<ModuleListResponse>(moduleResourcePath(definition), {
        query: {
          page: 1,
          pageSize,
          search: trimmedSearch || undefined,
        },
      });
    },
    enabled: Boolean(definition) && enabled,
    placeholderData: keepPreviousData,
    staleTime: 30_000,
  });

  const records = query.data?.data ?? EMPTY_RECORDS;
  const recordsByModule = useMemo<ReferenceRecordsByModule>(
    () => ({ [moduleKey]: records }),
    [moduleKey, records],
  );
  const { getLabel } = useReferenceLabelResolver(recordsByModule);

  const options = useMemo<ModuleColumnOption[]>(
    () =>
      records.map((record) => ({
        value: record.id,
        label: getLabel(moduleKey, record.id) ?? referenceFallbackLabel(record.id),
      })),
    [records, moduleKey, getLabel],
  );

  return {
    options,
    hasModule: Boolean(definition),
    isModulePending,
    isPending: query.isPending,
    isFetching: query.isFetching,
    isError: query.isError,
    error: query.error,
    refetch: () => void query.refetch(),
  };
}

export interface ReferenceOptionResult {
  option: ModuleColumnOption | undefined;
  isLoading: boolean;
  notFound: boolean;
  isError: boolean;
  error: unknown;
}

/**
 * Carrega um registro referenciado específico pelo ID (`GET /api/<recurso>/{id}`)
 * para manter o valor selecionado visível mesmo fora da primeira página de
 * opções. Um registro inexistente/de outro tenant/soft-deleted responde `404`
 * e é sinalizado por `notFound` sem descartar o valor do formulário (a API
 * voltará a validar no envio).
 */
export function useReferenceOption(
  moduleKey: ModuleKey,
  id: string | null | undefined,
): ReferenceOptionResult {
  const normalizedId = id?.trim() ?? "";
  const { data: modules = [] } = useModuleSettings();
  const definition = useMemo(
    () => modules.find((module) => module.key === moduleKey),
    [modules, moduleKey],
  );

  const query: UseQueryResult<ModuleItemResponse> = useQuery({
    queryKey: queryKeys.modules.detail(moduleKey, normalizedId),
    queryFn: async (): Promise<ModuleItemResponse> => {
      if (!definition) {
        throw new Error(`Módulo "${moduleKey}" não encontrado no catálogo.`);
      }

      return api.get<ModuleItemResponse>(moduleRecordPath(definition, normalizedId));
    },
    enabled: Boolean(definition) && normalizedId.length > 0,
    staleTime: 60_000,
  });

  const record = query.data?.data;
  const recordsByModule = useMemo<ReferenceRecordsByModule>(
    () => (record ? { [moduleKey]: [record] } : {}),
    [moduleKey, record],
  );
  const { getLabel } = useReferenceLabelResolver(recordsByModule);

  const option = useMemo<ModuleColumnOption | undefined>(
    () =>
      record
        ? {
            value: record.id,
            label: getLabel(moduleKey, record.id) ?? referenceFallbackLabel(record.id),
          }
        : undefined,
    [record, moduleKey, getLabel],
  );

  return {
    option,
    isLoading: query.isLoading,
    notFound: query.error instanceof ApiError && query.error.status === 404,
    isError: query.isError,
    error: query.error,
  };
}
