import { useCallback, useMemo } from "react";
import { keepPreviousData, useQueries, useQuery, type UseQueryResult } from "@tanstack/react-query";
import {
  MODULE_KEYS,
  type ModuleColumnOption,
  type ModuleDefinition,
  type ModuleKey,
} from "@werp/shared-types";

import { useDebouncedValue } from "@/hooks/useDebouncedValue";
import { useActiveLocale } from "@/hooks/useLocale";
import { useModuleSettings } from "@/hooks/useModuleSettings";
import { i18n } from "@/i18n/config";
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
 * Fetches records for multiple modules by ID list in batches with TanStack Query
 * caching. One query per module (not per row); the API guarantees tenant isolation
 * and soft delete via global scopes/RLS.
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
 * Resolves friendly labels for already-loaded records, fetching label
 * dependencies when needed (e.g., a joint's project).
 */
export function useReferenceLabelResolver(
  recordsByModule: ReferenceRecordsByModule,
): ReferenceLabelsResult {
  const locale = useActiveLocale();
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
          ? formatReferenceLabel(dependencyKey, dependencyRecord, resolve, locale)
          : undefined;
      };

      return formatReferenceLabel(moduleKey, record, resolve, locale);
    },
    [recordsById, locale],
  );

  return { getLabel, isLoading: dependencies.isLoading };
}

/**
 * Table reference labels: takes IDs grouped by module and returns
 * `getLabel(moduleKey, id)`. While loading, callers can show the fallback
 * (short UUID) without blocking the table.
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
 * Searchable options for a referenced module via `GET /api/<resource>`.
 *
 * Search is debounced (300 ms) and paginated at 20 items; friendly labels are
 * built client-side from the API record (including dependencies, e.g., project
 * code on joints). Only queries when `enabled` is `true` (e.g., dropdown open),
 * avoiding requests for closed fields.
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
        throw new Error(i18n.t("modules.referenceSelect.moduleNotFound", { moduleKey }));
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
 * Loads a specific referenced record by ID (`GET /api/<resource>/{id}`) to keep
 * the selected value visible even outside the first page of options. A missing,
 * other-tenant, or soft-deleted record returns `404` and is reported via `notFound`
 * without discarding the form value (the API revalidates on submit).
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
        throw new Error(i18n.t("modules.referenceSelect.moduleNotFound", { moduleKey }));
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
