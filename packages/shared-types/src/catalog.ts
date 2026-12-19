/**
 * Contrato do catálogo oficial de módulos e colunas do WERP.
 *
 * A fonte de verdade é o backend Laravel (`GET /api/catalog` e
 * `GET /api/settings/modules`). Estes tipos apenas descrevem o JSON retornado
 * pela API; nenhuma regra de validação do Laravel é duplicada aqui.
 */

export const MODULE_KEYS = [
  "companies",
  "projects",
  "welders",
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

/** Opção estática de uma coluna do tipo `select`. */
export interface ModuleColumnOption {
  value: string;
  label: string;
}

/**
 * Definição de uma coluna do catálogo.
 *
 * `hideable` é sempre `false` quando `required` é `true`: colunas obrigatórias
 * nunca podem ser ocultadas pelo tenant.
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

/** Definição de um dos 12 módulos do catálogo. */
export interface ModuleDefinition {
  key: ModuleKey;
  label: string;
  description: string;
  icon: string;
  columns: ModuleColumnDefinition[];
}

/** Resposta de `GET /api/catalog` e `GET /api/settings/modules`. */
export interface CatalogResponse {
  data: ModuleDefinition[];
}

/**
 * Chaves de coluna de uma tupla de colunas declarada com `as const`.
 *
 * @example
 * const columns = [{ key: "name", required: true, hideable: false }] as const;
 * type Keys = ModuleColumnKey<typeof columns>; // "name"
 */
export type ModuleColumnKey<C extends readonly ModuleColumnDefinition[]> = C[number]["key"];

/** Chaves apenas das colunas obrigatórias (`required: true`). */
export type RequiredColumnKey<C extends readonly ModuleColumnDefinition[]> = Extract<
  C[number],
  { required: true }
>["key"];

/** Chaves apenas das colunas ocultáveis (`hideable: true`). */
export type HideableColumnKey<C extends readonly ModuleColumnDefinition[]> = Extract<
  C[number],
  { hideable: true }
>["key"];

/** Type guard para validar uma string vinda de parâmetros de rota/API. */
export function isModuleKey(value: string): value is ModuleKey {
  return (MODULE_KEYS as readonly string[]).includes(value);
}

/** Retorna todas as chaves de coluna do módulo, na ordem do catálogo. */
export function moduleColumnKeys(module: ModuleDefinition): string[] {
  return module.columns.map((column) => column.key);
}

/** Retorna apenas as chaves de coluna que o tenant pode ocultar. */
export function hideableColumnKeys(module: ModuleDefinition): string[] {
  return module.columns.filter((column) => column.hideable).map((column) => column.key);
}
