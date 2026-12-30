import type { ReactNode } from "react";
import type { ColumnDef } from "@tanstack/react-table";
import type {
  ModuleColumnDefinition,
  ModuleColumnType,
  ModuleDefinition,
  ModuleKey,
} from "@werp/shared-types";

import { i18n } from "@/i18n/config";
import type { ModuleRecord } from "@/lib/module-endpoints";
import { formatModuleDate } from "@/lib/module-format";
import { referenceFallbackLabel } from "@/lib/reference-labels";
import { cn } from "@/lib/utils";

import { RqsValidityBadge } from "./RqsValidityBadge";

/** Default column widths by catalog type (px), applied by the DataTable (WERP-048). */
export const MODULE_COLUMN_TYPE_WIDTHS: Record<ModuleColumnType, number> = {
  date: 128,
  boolean: 104,
  number: 120,
  select: 144,
  text: 200,
  reference: 220,
  textarea: 260,
};

/** Per-column overrides for longer content in the official catalog (px). */
export const MODULE_COLUMN_WIDTH_OVERRIDES: Record<string, number> = {
  notes: 280,
  description: 280,
  essential_parameters: 280,
  address: 240,
};

const RQS_VALIDITY_COLUMN_WIDTH = 112;

function moduleColumnDefaultWidth(column: ModuleColumnDefinition): number {
  return MODULE_COLUMN_WIDTH_OVERRIDES[column.key] ?? MODULE_COLUMN_TYPE_WIDTHS[column.type];
}

function optionLabel(column: ModuleColumnDefinition, value: string): string {
  return column.options.find((option) => option.value === value)?.label ?? value;
}

export interface ModuleColumnRenderOptions {
  /** Resolves a reference's friendly label (e.g. RQS welder name + stamp, operational name + function). */
  getReferenceLabel?: (moduleKey: ModuleKey, id: string) => string | undefined;
  /** Allows disabling reference triggers for modules disabled in the tenant. */
  canNavigateToReference?: (moduleKey: ModuleKey) => boolean;
  /** Opens the related record details modal without leaving the current table. */
  onOpenReference?: (moduleKey: ModuleKey, id: string) => void;
}

/**
 * Renders a cell value according to its catalog type.
 *
 * References use the resolved friendly label and open the record details modal
 * (falling back to the short UUID until the label loads); disabled modules keep
 * plain text without a trigger. Dates are formatted for pt-BR and selects use
 * the option label.
 */
export function renderModuleCell(
  column: ModuleColumnDefinition,
  value: unknown,
  options?: ModuleColumnRenderOptions,
): ReactNode {
  if (value === null || value === undefined || value === "") {
    return <span className="text-muted-foreground">—</span>;
  }

  if (column.type === "date" && typeof value === "string") {
    return <span className="whitespace-nowrap">{formatModuleDate(value)}</span>;
  }

  if (column.type === "boolean") {
    return (
      <span>
        {value === true || value === "true" || value === 1
          ? i18n.t("common.yes")
          : i18n.t("common.no")}
      </span>
    );
  }

  if (column.type === "select") {
    const text = String(value);
    return <span>{optionLabel(column, text)}</span>;
  }

  if (column.type === "reference") {
    const text = String(value);
    const referenceModule = column.reference_module;
    const label = referenceModule ? options?.getReferenceLabel?.(referenceModule, text) : undefined;
    const display = label ?? referenceFallbackLabel(text);
    const canNavigate =
      referenceModule !== null && options?.canNavigateToReference?.(referenceModule) !== false;

    const content = label ? (
      <span className="line-clamp-2 break-words">{display}</span>
    ) : (
      <span className="font-mono text-xs break-all text-muted-foreground" title={text}>
        {display}
      </span>
    );

    const onOpenReference = options?.onOpenReference;

    if (referenceModule && canNavigate && onOpenReference) {
      return (
        <button
          type="button"
          className="cursor-pointer rounded-sm text-left text-primary underline-offset-4 outline-none hover:underline focus-visible:underline focus-visible:ring-2 focus-visible:ring-ring/50 focus-visible:ring-offset-2"
          title={i18n.t("modules.openDetails", { title: label ?? display })}
          onClick={() => onOpenReference(referenceModule, text)}
        >
          {content}
        </button>
      );
    }

    return content;
  }

  const text = String(value);

  return (
    <span className={cn(column.type === "textarea" && "line-clamp-2 max-w-xs")} title={text}>
      {text}
    </span>
  );
}

/**
 * Builds `DataTable` columns from the catalog.
 *
 * - `hideable` columns can be hidden from the menu (required ones cannot).
 * - Sorting is enabled only for columns in the API allowlist
 *   (`module.sortable_columns`).
 * - RQS gets a computed "Vigência" column with a badge (WERP-025).
 */
export function buildModuleColumns(
  module: ModuleDefinition,
  options: ModuleColumnRenderOptions = {},
): ColumnDef<ModuleRecord>[] {
  const sortable = new Set(module.sortable_columns);
  const columns: ColumnDef<ModuleRecord>[] = module.columns.map((column) => ({
    id: column.key,
    accessorFn: (row) => row[column.key],
    header: column.label,
    meta: { label: column.label, defaultWidth: moduleColumnDefaultWidth(column) },
    enableSorting: sortable.has(column.key),
    enableHiding: column.hideable,
    cell: ({ getValue }) => renderModuleCell(column, getValue(), options),
  }));

  if (module.key === "rqs") {
    const validityLabel = i18n.t("modules.validity.columnTitle");
    const validityColumn: ColumnDef<ModuleRecord> = {
      id: "__rqs_validity",
      header: validityLabel,
      meta: { label: validityLabel, defaultWidth: RQS_VALIDITY_COLUMN_WIDTH },
      enableSorting: false,
      enableHiding: false,
      cell: ({ row }) => <RqsValidityBadge expirationDate={row.original.expiration_date} />,
    };
    const expirationIndex = columns.findIndex((column) => column.id === "expiration_date");

    if (expirationIndex >= 0) {
      columns.splice(expirationIndex + 1, 0, validityColumn);
    } else {
      columns.push(validityColumn);
    }
  }

  return columns;
}
