import type { ModuleDefinition } from "@werp/shared-types";

import { i18n } from "@/i18n/config";

/**
 * Generic module record (returned by the Laravel CRUD endpoints).
 *
 * Every one of the 12 module tables has an `id` (UUID); the remaining fields
 * vary by catalog. Values are formatted by `ModulePage` according to column type.
 */
export interface ModuleRecord {
  id: string;
  [key: string]: unknown;
}

/** Pagination metadata returned by `BaseCrudController@index`. */
export interface ModuleListMeta {
  page: number;
  pageSize: number;
  total: number;
}

/** Envelope for `GET /api/<resource>`. */
export interface ModuleListResponse {
  data: ModuleRecord[];
  meta: ModuleListMeta;
}

/** Envelope for `GET/POST/PUT /api/<resource>/{id}`. */
export interface ModuleItemResponse {
  data: ModuleRecord;
}

export type ModuleSortDirection = "asc" | "desc";

/** Parameters accepted by Laravel API listings. */
export interface ModuleListParams {
  /** 1-based page (the TanStack Table UI is 0-based). */
  page: number;
  pageSize: number;
  search?: string;
  sort?: string;
  direction?: ModuleSortDirection;
  filters?: Record<string, string>;
  /** ID list to fetch specific records in batches (e.g., reference labels). */
  ids?: string[];
}

/**
 * Module REST path derived from the catalog's `api_endpoint`.
 *
 * The catalog is the source of truth for the contract (`GET /api/catalog` /
 * `GET /api/settings/modules`); the front-end holds no duplicate map.
 */
export function moduleResourcePath(module: Pick<ModuleDefinition, "api_endpoint">): string {
  const endpoint = module.api_endpoint.trim().replace(/^\/+|\/+$/g, "");

  if (!endpoint) {
    throw new Error(i18n.t("modules.page.missingApiEndpoint"));
  }

  return `/${endpoint}`;
}

/** REST path for a specific record (`/<endpoint>/<id>`). */
export function moduleRecordPath(
  module: Pick<ModuleDefinition, "api_endpoint">,
  id: string,
): string {
  return `${moduleResourcePath(module)}/${encodeURIComponent(id)}`;
}

/**
 * Converts listing parameters to the API query string, omitting empty values
 * and applying exact filters (`?status=active`, ...).
 */
export function moduleListQuery(params: ModuleListParams): Record<string, string | number> {
  const query: Record<string, string | number> = {
    page: params.page,
    pageSize: params.pageSize,
  };

  const search = params.search?.trim();
  if (search) query.search = search;

  const sort = params.sort?.trim();
  if (sort) query.sort = sort;

  if (params.direction) query.direction = params.direction;

  const ids = params.ids?.map((id) => id.trim()).filter(Boolean);
  if (ids && ids.length > 0) query.ids = ids.join(",");

  for (const [key, value] of Object.entries(params.filters ?? {})) {
    const trimmed = value.trim();
    if (trimmed) query[key] = trimmed;
  }

  return query;
}
