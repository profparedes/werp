/**
 * Official WERP module and column catalog contract.
 *
 * The Laravel backend is the source of truth (`GET /api/catalog` and
 * `GET /api/settings/modules`). These types only describe the JSON returned
 * by the API; no Laravel validation rules are duplicated here.
 */

export const MODULE_KEYS = [
  "companies",
  "projects",
  "operational",
  "rqs",
  "inspectors",
  "equipments",
  "consumables",
  "rqps",
  "eps",
  "ieis",
  "joints",
  "inspections",
] as const;

export type ModuleKey = (typeof MODULE_KEYS)[number];

export const MODULE_COLUMN_TYPES = [
  "text",
  "textarea",
  "date",
  "number",
  "select",
  "boolean",
  "reference",
] as const;

export type ModuleColumnType = (typeof MODULE_COLUMN_TYPES)[number];

/** Static option for a `select` column. */
export interface ModuleColumnOption {
  value: string;
  label: string;
}

/**
 * Catalog column definition.
 *
 * `hideable` is always `false` when `required` is `true`: required columns can
 * never be hidden by the tenant.
 */
export interface ModuleColumnDefinition {
  key: string;
  label: string;
  type: ModuleColumnType;
  required: boolean;
  hideable: boolean;
  options: ModuleColumnOption[];
  reference_module: ModuleKey | null;
  default_hidden: boolean;
}

/** Definition of one of the 12 catalog modules. */
export interface ModuleDefinition {
  key: ModuleKey;
  label: string;
  /** Singular label used in contextual actions (e.g., `+ Operacional`). */
  singular_label: string;
  description: string;
  icon: string;
  /** Module REST segment in the Laravel API (e.g., `companies` → `/api/companies`). */
  api_endpoint: string;
  /** Root folder name owned by this module in the File Center (e.g., `Operacional`). */
  files_folder: string;
  /** Columns accepted in `?sort=` (API allowlist; may include timestamps). */
  sortable_columns: string[];
  /** Exact-filter query params supported by the API (column keys). */
  filterable_columns: string[];
  columns: ModuleColumnDefinition[];
}

/** Response of `GET /api/catalog` and `GET /api/settings/modules`. */
export interface CatalogResponse {
  data: ModuleDefinition[];
}

/**
 * Column keys of a column tuple declared with `as const`.
 */
export type ModuleColumnKey<C extends readonly ModuleColumnDefinition[]> = C[number]["key"];

/** Keys of required columns only (`required: true`). */
export type RequiredColumnKey<C extends readonly ModuleColumnDefinition[]> = Extract<
  C[number],
  { required: true }
>["key"];

/** Keys of hideable columns only (`hideable: true`). */
export type HideableColumnKey<C extends readonly ModuleColumnDefinition[]> = Extract<
  C[number],
  { hideable: true }
>["key"];

/** Type guard for validating a string from route/API parameters. */
export function isModuleKey(value: string): value is ModuleKey {
  return (MODULE_KEYS as readonly string[]).includes(value);
}

/** Returns all module column keys in catalog order. */
export function moduleColumnKeys(module: ModuleDefinition): string[] {
  return module.columns.map((column) => column.key);
}

/** Returns only column keys the tenant can hide. */
export function hideableColumnKeys(module: ModuleDefinition): string[] {
  return module.columns.filter((column) => column.hideable).map((column) => column.key);
}
