import type { ModuleColumnDefinition, ModuleKey } from "@werp/shared-types";

import { i18n } from "../i18n/config";
import type { ModuleRecord } from "./module-endpoints";
import { formatModuleDate } from "./module-format";
import {
  formatReferenceLabel,
  referenceFallbackLabel,
  type ReferenceLabelResolver,
} from "./reference-labels";

/** Empty-value placeholder used across record details. */
export const RECORD_DETAILS_EMPTY_VALUE = "—";

function textValue(record: ModuleRecord, key: string): string {
  const value = record[key];
  if (value === null || value === undefined) return "";
  return String(value).trim();
}

/**
 * Friendly title for a record header (module-aware label, falling back to
 * `name`/`code`/`title` and then to the short UUID).
 */
export function recordDisplayTitle(moduleKey: ModuleKey, record: ModuleRecord): string {
  const formatted = formatReferenceLabel(moduleKey, record).trim();

  if (formatted && formatted !== record.id) return formatted;

  for (const key of ["name", "code", "title"]) {
    const value = textValue(record, key);
    if (value) return value;
  }

  return referenceFallbackLabel(record.id);
}

function optionLabel(column: ModuleColumnDefinition, value: string): string {
  return column.options.find((option) => option.value === value)?.label ?? value;
}

/**
 * Formats a catalog field value for read-only details:
 * dates as `DD/MM/AAAA`, select labels, booleans as Sim/Não, resolved
 * reference labels with short-UUID fallback, and `—` for empty values.
 */
export function formatRecordFieldValue(
  column: ModuleColumnDefinition,
  value: unknown,
  resolveReference?: ReferenceLabelResolver,
): string {
  if (value === null || value === undefined || value === "") {
    return RECORD_DETAILS_EMPTY_VALUE;
  }

  if (column.type === "date") {
    return typeof value === "string" ? formatModuleDate(value) : String(value);
  }

  if (column.type === "boolean") {
    return value === true || value === "true" || value === 1
      ? i18n.t("common.yes")
      : i18n.t("common.no");
  }

  if (column.type === "select") {
    return optionLabel(column, String(value));
  }

  if (column.type === "reference") {
    const text = String(value);
    const label = column.reference_module
      ? resolveReference?.(column.reference_module, text)
      : undefined;

    return label ?? referenceFallbackLabel(text);
  }

  return String(value);
}
