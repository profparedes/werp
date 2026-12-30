import type { ModuleColumnOption, ModuleKey } from "@werp/shared-types";

import type { ModuleRecord } from "@/lib/module-endpoints";

import { i18n } from "../i18n/config";
import type { SupportedLocale } from "../i18n/locale";

/**
 * Column pointing to the dependent module (e.g., `joints.project_id` →
 * `projects`). Used to resolve composite labels (joint = project + joint).
 */
export const MODULE_FOREIGN_KEYS: Record<ModuleKey, string> = {
  companies: "company_id",
  projects: "project_id",
  // Operational records are not referenced by other modules today; `id` is
  // the canonical key kept here so the module map stays complete.
  operational: "id",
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
 * Label dependencies: formatting a joint readably (`project code + joint`)
 * requires loading the linked project.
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
 * Friendly label for a record based on the referenced module.
 *
 * Examples: Operational → `Name (Função) · matrícula CODE`;
 * RQS → `Welder name (SINETE) — CODE`; Project → `CODE — Name`;
 * EPS → `CODE rev. REVISION`; Joint → `PROJECT · CODE`.
 */
export function formatReferenceLabel(
  moduleKey: ModuleKey,
  record: ModuleRecord,
  resolve?: ReferenceLabelResolver,
  locale?: SupportedLocale,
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
    case "operational": {
      const name = textValue(record, "name");
      const role = textValue(record, "function");
      const registration = textValue(record, "registration_code");
      const identity = name ? joinParts([name, role ? `(${role})` : ""], " ") : role;
      const label = joinParts(
        [
          identity,
          registration
            ? i18n.t("modules.referenceLabels.registration", { code: registration, lng: locale })
            : "",
        ],
        " · ",
      );
      return label || id;
    }
    case "rqs": {
      const welderName = textValue(record, "welder_name");
      const sinete = textValue(record, "sinete");
      const code = textValue(record, "code");
      const identity = welderName
        ? joinParts([welderName, sinete ? `(${sinete})` : ""], " ")
        : sinete;
      return joinParts([identity, code], " — ") || code || welderName || sinete || id;
    }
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
      return (
        joinParts(
          [name, batch ? i18n.t("modules.referenceLabels.batch", { batch, lng: locale }) : ""],
          " — ",
        ) ||
        name ||
        id
      );
    }
    case "rqps": {
      const code = textValue(record, "code");
      const title = textValue(record, "title");
      return joinParts([code, title], " — ") || code || id;
    }
    case "eps": {
      const code = textValue(record, "code");
      const revision = textValue(record, "revision");
      return (
        joinParts(
          [
            code,
            revision ? i18n.t("modules.referenceLabels.revision", { revision, lng: locale }) : "",
          ],
          " ",
        ) ||
        code ||
        id
      );
    }
    case "ieis": {
      const code = textValue(record, "code");
      const revision = textValue(record, "revision");
      return (
        joinParts(
          [
            code,
            revision ? i18n.t("modules.referenceLabels.revision", { revision, lng: locale }) : "",
          ],
          " ",
        ) ||
        code ||
        id
      );
    }
    case "joints": {
      const projectId = textValue(record, "project_id");
      const projectLabel = projectId ? resolve?.("projects", projectId) : undefined;
      // The project label is "CODE — Name"; for joints we use only the code
      // to keep "project code + joint" short and readable.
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

/** Fallback label while the reference record has not loaded. */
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
 * Groups unique IDs referenced by current rows, by module.
 * Enables batch-loading labels (one query per module, not per row).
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
 * Collects dependency module IDs (e.g., `project_id` from joints) from
 * already-loaded records to resolve composite labels.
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
 * Text search term the module API understands (searchable field), used as a
 * shortcut when the user cannot open the related record.
 */
export function referenceSearchTerm(moduleKey: ModuleKey, record: ModuleRecord): string {
  switch (moduleKey) {
    case "operational":
      return (
        textValue(record, "name") ||
        textValue(record, "registration_code") ||
        textValue(record, "function")
      );
    case "rqs":
      return (
        textValue(record, "code") || textValue(record, "welder_name") || textValue(record, "sinete")
      );
    case "projects":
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
