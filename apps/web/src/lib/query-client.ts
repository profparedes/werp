import { QueryClient } from "@tanstack/react-query";

import { ApiError } from "./api";

const MAX_QUERY_RETRIES = 2;

function shouldRetryQuery(failureCount: number, error: unknown): boolean {
  if (failureCount >= MAX_QUERY_RETRIES) return false;

  if (error instanceof ApiError) {
    // Client errors (4xx) will not resolve on retry.
    if (error.status >= 400 && error.status < 500) return false;
    if (error.code === "TIMEOUT") return false;
  }

  return true;
}

export const queryClient = new QueryClient({
  defaultOptions: {
    queries: {
      staleTime: 30_000,
      gcTime: 5 * 60_000,
      retry: shouldRetryQuery,
      refetchOnWindowFocus: false,
      refetchOnReconnect: true,
    },
    mutations: {
      retry: false,
    },
  },
});

const authKeys = {
  all: ["auth"] as const,
  me: () => ["auth", "me"] as const,
};

const catalogKeys = {
  all: ["catalog"] as const,
};

const settingsKeys = {
  all: ["settings"] as const,
  modules: () => ["settings", "modules"] as const,
};

const moduleKeys = {
  all: ["modules"] as const,
  root: (moduleKey: string) => ["modules", moduleKey] as const,
  list: (moduleKey: string, params?: unknown) =>
    ["modules", moduleKey, "list", params ?? {}] as const,
  options: (moduleKey: string, params?: unknown) =>
    ["modules", moduleKey, "options", params ?? {}] as const,
  byIds: (moduleKey: string, ids: readonly string[]) =>
    ["modules", moduleKey, "byIds", ids] as const,
  detail: (moduleKey: string, id: string) => ["modules", moduleKey, "detail", id] as const,
};

const fileKeys = {
  all: ["files"] as const,
  folders: () => ["files", "folders"] as const,
  list: (params?: Record<string, unknown>) => ["files", "list", params ?? {}] as const,
  detail: (id: string) => ["files", "detail", id] as const,
  url: (id: string) => ["files", "url", id] as const,
};

const fileLinkKeys = {
  all: ["file-links"] as const,
  entity: (entityType: string, entityId: string) =>
    ["file-links", "entity", entityType, entityId] as const,
  file: (fileId: string) => ["file-links", "file", fileId] as const,
};

const dashboardKeys = {
  all: ["dashboard"] as const,
  indicators: () => ["dashboard", "indicators"] as const,
};

const timelineKeys = {
  all: ["timeline"] as const,
  list: (filters?: { module?: string | null; bucket?: string | null }) =>
    [
      "timeline",
      "list",
      { module: filters?.module ?? null, bucket: filters?.bucket ?? null },
    ] as const,
};

/**
 * TanStack Query key conventions.
 * Use the helpers to keep invalidation and caching consistent across screens.
 */
export const queryKeys = {
  auth: authKeys,
  catalog: catalogKeys,
  settings: settingsKeys,
  modules: moduleKeys,
  files: fileKeys,
  fileLinks: fileLinkKeys,
  dashboard: dashboardKeys,
  timeline: timelineKeys,
} as const;

/**
 * Invalidates and refetches every cached query whose data may be localized by
 * the API (`Accept-Language`), such as `settings/modules`, `catalog`, module
 * lists/options and timeline/dashboard payloads. Authentication/session queries
 * (`auth`) are deliberately excluded so saving the language never logs the user
 * out or clears the session. Active queries refetch immediately; inactive ones
 * are marked stale without dropping page state.
 */
export async function invalidateLocalizedQueries(client: QueryClient = queryClient): Promise<void> {
  await client.invalidateQueries(
    { predicate: (query) => query.queryKey[0] !== authKeys.all[0] },
    { cancelRefetch: true },
  );
}
