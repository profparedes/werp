import type { ReactNode } from "react";
import type { ColumnDef } from "@tanstack/react-table";
import type { ModuleColumnDefinition, ModuleDefinition, ModuleKey } from "@werp/shared-types";
import { Link } from "react-router";

import type { ModuleRecord } from "@/lib/module-endpoints";
import { formatModuleDate } from "@/lib/module-format";
import { referenceFallbackLabel } from "@/lib/reference-labels";
import { cn } from "@/lib/utils";

import { RqsValidityBadge } from "./RqsValidityBadge";

function optionLabel(column: ModuleColumnDefinition, value: string): string {
  return column.options.find((option) => option.value === value)?.label ?? value;
}

export interface ModuleColumnRenderOptions {
  /** Resolve o rótulo amigável de uma referência (ex.: nome + sinete do soldador). */
  getReferenceLabel?: (moduleKey: ModuleKey, id: string) => string | undefined;
  /** Permite desabilitar o link para módulos desativados no tenant. */
  canNavigateToReference?: (moduleKey: ModuleKey) => boolean;
}

/**
 * Renderiza um valor de célula conforme o tipo do catálogo.
 *
 * Referências usam o rótulo amigável quando resolvido (com link para o
 * registro relacionado via `/modulos/<módulo>?record=<id>`), caindo para o
 * UUID curto enquanto o rótulo não foi carregado; datas são formatadas em
 * PT-BR e selects usam o rótulo da opção.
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
    return <span>{value === true || value === "true" || value === 1 ? "Sim" : "Não"}</span>;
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
      <span className="whitespace-nowrap">{display}</span>
    ) : (
      <span className="font-mono text-xs text-muted-foreground" title={text}>
        {display}
      </span>
    );

    if (referenceModule && canNavigate) {
      return (
        <Link
          to={`/modulos/${referenceModule}?record=${encodeURIComponent(text)}`}
          className="text-primary underline-offset-4 outline-none hover:underline focus-visible:underline"
          title={
            label ? `${label} — abrir ${referenceModule}` : `Abrir registro relacionado (${text})`
          }
        >
          {content}
        </Link>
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
 * Monta as colunas do `DataTable` a partir do catálogo.
 *
 * - Colunas `hideable` podem ser ocultadas pelo menu (as obrigatórias não).
 * - A ordenação só é habilitada nas colunas aceitas pela allowlist da API
 *   (`module.sortable_columns`).
 * - RQS ganha uma coluna calculada "Vigência" com badge (WERP-025).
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
    meta: { label: column.label },
    enableSorting: sortable.has(column.key),
    enableHiding: column.hideable,
    cell: ({ getValue }) => renderModuleCell(column, getValue(), options),
  }));

  if (module.key === "rqs") {
    const validityColumn: ColumnDef<ModuleRecord> = {
      id: "__rqs_validity",
      header: "Vigência",
      meta: { label: "Vigência" },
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
