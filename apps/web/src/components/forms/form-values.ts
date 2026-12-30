import type { ModuleColumnDefinition, ModuleColumnOption } from "@werp/shared-types";

import { i18n } from "../../i18n/config";

/**
 * Values held by `react-hook-form` for a catalog field.
 *
 * HTML inputs always work with strings; only `boolean` uses a native boolean
 * (switch). Conversion to the API types happens in
 * {@link buildModuleFormPayload}.
 */
export type ModuleFormFieldValue = string | boolean;

/** Form value map indexed by column key. */
export type ModuleFormValues = Record<string, ModuleFormFieldValue>;

/** Value accepted in the API payload after form normalization. */
export type ModuleFormPayloadValue = string | number | boolean | null;

/** Payload ready for `POST`/`PUT` (visible and typed columns only). */
export type ModuleFormPayload = Record<string, ModuleFormPayloadValue>;

/** Initial values accepted for editing (e.g. a record returned by the API). */
export type ModuleFormInitialValues = Record<string, string | number | boolean | null | undefined>;

const DATE_PATTERN = /^\d{4}-\d{2}-\d{2}$/;

/**
 * Columns shown in the form: removes keys present in the tenant
 * `hidden_columns`. Required columns can never be hidden by the API, but
 * filtering applies to any received key so the form never renders/submits a
 * hidden field.
 */
export function visibleFormColumns(
  columns: readonly ModuleColumnDefinition[],
  hiddenColumns: readonly string[] = [],
): ModuleColumnDefinition[] {
  if (hiddenColumns.length === 0) return [...columns];

  const hidden = new Set(hiddenColumns);
  return columns.filter((column) => !hidden.has(column.key));
}

/** `true` when the `YYYY-MM-DD` date exists in the calendar (e.g. rejects 2026-02-30). */
export function isValidDateInput(value: string): boolean {
  if (!DATE_PATTERN.test(value)) return false;

  const date = new Date(`${value}T00:00:00Z`);
  return !Number.isNaN(date.getTime()) && date.toISOString().slice(0, 10) === value;
}

/**
 * Basic validation derived from the catalog (required fields and
 * date/number/option format). Full validation remains with Laravel Form
 * Requests, whose `422` errors are mapped by `ModuleFormDialog`.
 *
 * @param options Known options for `select`/`reference` (default:
 * `column.options`). Dynamic references may provide their own options.
 * @returns Localized message or `undefined` when the value is valid.
 */
export function validateModuleField(
  column: ModuleColumnDefinition,
  value: ModuleFormFieldValue | undefined,
  options: readonly ModuleColumnOption[] = column.options,
): string | undefined {
  if (column.type === "boolean") {
    if (column.required && value !== true) {
      return i18n.t("modules.forms.validation.requiredBoolean");
    }
    return undefined;
  }

  const text = typeof value === "string" ? value.trim() : "";

  if (!text) {
    return column.required
      ? i18n.t("modules.forms.validation.requiredField", { label: column.label })
      : undefined;
  }

  switch (column.type) {
    case "date":
      return isValidDateInput(text) ? undefined : i18n.t("modules.forms.validation.invalidDate");
    case "number":
      return Number.isFinite(Number(text))
        ? undefined
        : i18n.t("modules.forms.validation.invalidNumber");
    case "select":
      if (options.length > 0 && !options.some((option) => option.value === text)) {
        return i18n.t("modules.forms.validation.invalidOption");
      }
      return undefined;
    case "reference":
      // Dynamic references are validated by the API (existence in the tenant
      // and not deleted); loaded options may be only a subset (paginated
      // search), so we do not restrict the value to them here.
      return undefined;
    default:
      return undefined;
  }
}

/**
 * Converts initial API values (numbers, booleans, `null`) into the form's
 * internal format. Missing fields become empty (`""`) or `false` for
 * `boolean`.
 */
export function formValuesFromInitialValues(
  columns: readonly ModuleColumnDefinition[],
  initialValues: ModuleFormInitialValues = {},
): ModuleFormValues {
  const values: ModuleFormValues = {};

  for (const column of columns) {
    const value = initialValues[column.key];

    if (column.type === "boolean") {
      values[column.key] = value === true || value === 1 || value === "1" || value === "true";
    } else {
      values[column.key] = value === null || value === undefined ? "" : String(value);
    }
  }

  return values;
}

/**
 * Builds the payload sent to the API from form values.
 *
 * - Includes only the given columns (the caller passes visible ones, so fields
 *   in `hidden_columns` are never sent).
 * - `number` becomes a number, `boolean` becomes a boolean, and other types
 *   become trimmed strings.
 * - Optional empty values become `null` (Laravel also converts empty strings
 *   to `null`).
 */
export function buildModuleFormPayload(
  columns: readonly ModuleColumnDefinition[],
  values: ModuleFormValues,
): ModuleFormPayload {
  const payload: ModuleFormPayload = {};

  for (const column of columns) {
    const value = values[column.key];

    if (column.type === "boolean") {
      payload[column.key] = value === true;
      continue;
    }

    const text = typeof value === "string" ? value.trim() : "";

    if (!text) {
      payload[column.key] = null;
      continue;
    }

    payload[column.key] = column.type === "number" ? Number(text) : text;
  }

  return payload;
}

/** `react-hook-form` validation error message for a field. */
export function formFieldMessage(
  errors: Partial<Record<string, { message?: unknown }>>,
  key: string,
): string | undefined {
  const message = errors[key]?.message;
  return typeof message === "string" ? message : undefined;
}

/** Normalizes an options list for use in `<select>` (defensive copy). */
export function selectOptions(
  column: ModuleColumnDefinition,
  referenceOptions?: Partial<Record<string, readonly ModuleColumnOption[]>>,
): ModuleColumnOption[] {
  const options =
    column.type === "reference" && column.reference_module
      ? (referenceOptions?.[column.reference_module] ?? column.options)
      : column.options;

  return [...options];
}
