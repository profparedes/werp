import type { ModuleDefinition } from "@werp/shared-types";

/**
 * Registro genérico de um módulo (retorno dos endpoints CRUD do Laravel).
 *
 * Todas as tabelas dos 12 módulos possuem `id` (UUID) e os demais campos
 * variam conforme o catálogo. Os valores são formatados pela `ModulePage` de
 * acordo com o tipo da coluna.
 */
export interface ModuleRecord {
  id: string;
  [key: string]: unknown;
}

/** Metadados de paginação retornados por `BaseCrudController@index`. */
export interface ModuleListMeta {
  page: number;
  pageSize: number;
  total: number;
}

/** Envelope de `GET /api/<recurso>`. */
export interface ModuleListResponse {
  data: ModuleRecord[];
  meta: ModuleListMeta;
}

/** Envelope de `GET/POST/PUT /api/<recurso>/{id}`. */
export interface ModuleItemResponse {
  data: ModuleRecord;
}

export type ModuleSortDirection = "asc" | "desc";

/** Parâmetros aceitos pelas listagens da API Laravel. */
export interface ModuleListParams {
  /** Página 1-based (a UI do TanStack Table usa 0-based). */
  page: number;
  pageSize: number;
  search?: string;
  sort?: string;
  direction?: ModuleSortDirection;
  filters?: Record<string, string>;
  /** Lista de IDs para buscar registros específicos em lote (ex.: rótulos de referências). */
  ids?: string[];
}

/**
 * Caminho REST do módulo a partir do `api_endpoint` do catálogo.
 *
 * O catálogo é a fonte de verdade do contrato (`GET /api/catalog` /
 * `GET /api/settings/modules`); não há mapa duplicado no front-end.
 */
export function moduleResourcePath(module: Pick<ModuleDefinition, "api_endpoint">): string {
  const endpoint = module.api_endpoint.trim().replace(/^\/+|\/+$/g, "");

  if (!endpoint) {
    throw new Error("Módulo sem api_endpoint no catálogo da API.");
  }

  return `/${endpoint}`;
}

/** Caminho REST de um registro específico (`/<endpoint>/<id>`). */
export function moduleRecordPath(
  module: Pick<ModuleDefinition, "api_endpoint">,
  id: string,
): string {
  return `${moduleResourcePath(module)}/${encodeURIComponent(id)}`;
}

/**
 * Converte os parâmetros da listagem para a query string da API, omitindo
 * valores vazios e aplicando os filtros exatos (`?status=active`, ...).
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
