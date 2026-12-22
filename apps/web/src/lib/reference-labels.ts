import type { ModuleColumnOption, ModuleKey } from "@werp/shared-types";

import type { ModuleRecord } from "@/lib/module-endpoints";

/**
 * Coluna que aponta para o módulo dependente (ex.: `joints.project_id` →
 * `projects`). Usada para resolver rótulos compostos (junta = projeto + junta).
 */
export const MODULE_FOREIGN_KEYS: Record<ModuleKey, string> = {
  companies: "company_id",
  projects: "project_id",
  welders: "welder_id",
  rqs: "rqs_id",
  inspectors: "inspector_id",
  equipments: "equipment_id",
  consumables: "consumable_id",
  rqps: "rqps_id",
  eps: "eps_id",
  ieis: "ieis_id",
  joints: "joint_id",
  inspections: "inspection_id",
};

/**
 * Dependências de rótulo: para formatar uma junta de forma legível
 * (`código do projeto + junta`) é necessário carregar o projeto vinculado.
 */
export const REFERENCE_DEPENDENCIES: Partial<Record<ModuleKey, readonly ModuleKey[]>> = {
  joints: ["projects"],
};

export type ReferenceLabelResolver = (
  moduleKey: ModuleKey,
  id: string | null | undefined,
) => string | undefined;

function textValue(record: ModuleRecord, key: string): string {
  const value = record[key];
  if (value === null || value === undefined) return "";
  return String(value).trim();
}

function joinParts(parts: Array<string | null | undefined>, separator: string): string {
  return parts
    .map((part) => part?.trim())
    .filter((part): part is string => Boolean(part))
    .join(separator);
}

/**
 * Rótulo amigável de um registro conforme o módulo referenciado.
 *
 * Exemplos: Soldador → `Nome (SINETE)`; Projeto → `CÓDIGO — Nome`;
 * EPS → `CÓDIGO rev. REVISÃO`; Junta → `PROJETO · CÓDIGO`.
 */
export function formatReferenceLabel(
  moduleKey: ModuleKey,
  record: ModuleRecord,
  resolve?: ReferenceLabelResolver,
): string {
  const id = textValue(record, "id");

  switch (moduleKey) {
    case "companies":
      return textValue(record, "name") || id;
    case "projects":
      return (
        joinParts([textValue(record, "code"), textValue(record, "name")], " — ") ||
        textValue(record, "code") ||
        id
      );
    case "welders": {
      const name = textValue(record, "name");
      const sinete = textValue(record, "sinete");
      return joinParts([name, sinete ? `(${sinete})` : ""], " ") || name || sinete || id;
    }
    case "rqs":
      return textValue(record, "code") || id;
    case "inspectors": {
      const name = textValue(record, "name");
      const registration = textValue(record, "registration_code");
      return joinParts([name, registration ? `(${registration})` : ""], " ") || name || id;
    }
    case "equipments": {
      const name = textValue(record, "name");
      const serial = textValue(record, "serial_number");
      return joinParts([name, serial ? `(${serial})` : ""], " ") || name || id;
    }
    case "consumables": {
      const name = textValue(record, "name");
      const batch = textValue(record, "batch_number");
      return joinParts([name, batch ? `lote ${batch}` : ""], " — ") || name || id;
    }
    case "rqps": {
      const code = textValue(record, "code");
      const title = textValue(record, "title");
      return joinParts([code, title], " — ") || code || id;
    }
    case "eps": {
      const code = textValue(record, "code");
      const revision = textValue(record, "revision");
      return joinParts([code, revision ? `rev. ${revision}` : ""], " ") || code || id;
    }
    case "ieis": {
      const code = textValue(record, "code");
      const revision = textValue(record, "revision");
      return joinParts([code, revision ? `rev. ${revision}` : ""], " ") || code || id;
    }
    case "joints": {
      const projectId = textValue(record, "project_id");
      const projectLabel = projectId ? resolve?.("projects", projectId) : undefined;
      // O rótulo do projeto é "CÓDIGO — Nome"; na junta usamos apenas o código
      // para manter "código do projeto + junta" curto e legível.
      const projectCode = projectLabel?.split(" — ")[0]?.trim();
      const code = textValue(record, "code");
      return joinParts([projectCode || projectLabel, code], " · ") || code || id;
    }
    case "inspections":
      return textValue(record, "code") || id;
    default:
      return id;
  }
}

/** Rótulo de fallback enquanto o registro de referência não foi carregado. */
export function referenceFallbackLabel(id: string): string {
  return id.length > 8 ? `${id.slice(0, 8)}…` : id;
}

export function referenceOptionFromRecord(
  moduleKey: ModuleKey,
  record: ModuleRecord,
  resolve?: ReferenceLabelResolver,
): ModuleColumnOption {
  return {
    value: record.id,
    label: formatReferenceLabel(moduleKey, record, resolve),
  };
}

/**
 * Agrupa os IDs únicos referenciados pelas linhas atuais, por módulo.
 * Permite carregar rótulos em lote (uma consulta por módulo, não por linha).
 */
export function collectReferenceIds(
  columns: readonly { key: string; reference_module: ModuleKey | null }[],
  rows: readonly ModuleRecord[],
): Partial<Record<ModuleKey, string[]>> {
  const byModule: Partial<Record<ModuleKey, Set<string>>> = {};

  for (const column of columns) {
    if (!column.reference_module) continue;

    const bucket = (byModule[column.reference_module] ??= new Set<string>());

    for (const row of rows) {
      const value = row[column.key];
      if (typeof value === "string" && value.trim()) {
        bucket.add(value.trim());
      }
    }
  }

  const result: Partial<Record<ModuleKey, string[]>> = {};

  for (const [moduleKey, ids] of Object.entries(byModule) as [
    ModuleKey,
    Set<string> | undefined,
  ][]) {
    if (ids && ids.size > 0) {
      result[moduleKey] = [...ids].sort();
    }
  }

  return result;
}

/**
 * Coleta IDs de módulos dependentes (ex.: `project_id` das juntas) a partir
 * dos registros já carregados, para resolver rótulos compostos.
 */
export function collectDependencyIds(
  recordsByModule: Partial<Record<ModuleKey, readonly ModuleRecord[]>>,
): Partial<Record<ModuleKey, string[]>> {
  const result: Partial<Record<ModuleKey, Set<string>>> = {};

  for (const [moduleKey, records] of Object.entries(recordsByModule) as [
    ModuleKey,
    readonly ModuleRecord[] | undefined,
  ][]) {
    const dependencies = REFERENCE_DEPENDENCIES[moduleKey];
    if (!dependencies || !records || records.length === 0) continue;

    for (const dependencyKey of dependencies) {
      const foreignKey = MODULE_FOREIGN_KEYS[dependencyKey];
      const bucket = (result[dependencyKey] ??= new Set<string>());

      for (const record of records) {
        const value = record[foreignKey];
        if (typeof value === "string" && value.trim()) {
          bucket.add(value.trim());
        }
      }
    }
  }

  const normalized: Partial<Record<ModuleKey, string[]>> = {};

  for (const [moduleKey, ids] of Object.entries(result) as [ModuleKey, Set<string> | undefined][]) {
    if (ids && ids.size > 0) {
      normalized[moduleKey] = [...ids].sort();
    }
  }

  return normalized;
}

/**
 * Termo de busca textual que a API do módulo entende (campo pesquisável),
 * usado como atalho quando o usuário não pode abrir o registro relacionado.
 */
export function referenceSearchTerm(moduleKey: ModuleKey, record: ModuleRecord): string {
  switch (moduleKey) {
    case "welders":
      return textValue(record, "sinete") || textValue(record, "name");
    case "projects":
    case "rqs":
    case "rqps":
    case "eps":
    case "ieis":
    case "joints":
    case "inspections":
      return textValue(record, "code");
    case "equipments":
      return textValue(record, "serial_number") || textValue(record, "name");
    default:
      return textValue(record, "name") || textValue(record, "code") || record.id;
  }
}
