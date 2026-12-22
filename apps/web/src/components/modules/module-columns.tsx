import type { ReactNode } from "react";
import type { ColumnDef } from "@tanstack/react-table";
import type { ModuleColumnDefinition, ModuleDefinition } from "@werp/shared-types";

import type { ModuleRecord } from "@/lib/module-endpoints";
import { cn } from "@/lib/utils";

const DATE_PREFIX = /^(\d{4})-(\d{2})-(\d{2})(?:$|[T\s])/;
const dateFormatter = new Intl.DateTimeFormat("pt-BR", { timeZone: "UTC" });

/** Formata uma data `YYYY-MM-DD`/ISO como `DD/MM/AAAA` (mantém valores inválidos). */
export function formatModuleDate(value: string): string {
  const match = DATE_PREFIX.exec(value.trim());
  if (!match) return value;

  const [, year, month, day] = match;
  const date = new Date(Date.UTC(Number(year), Number(month) - 1, Number(day)));

  if (Number.isNaN(date.getTime())) return value;

  return dateFormatter.format(date);
}

function optionLabel(column: ModuleColumnDefinition, value: string): string {
  return column.options.find((option) => option.value === value)?.label ?? value;
}

/**
 * Renderiza um valor de célula conforme o tipo do catálogo.
 *
 * Referências ainda exibem o UUID curto (rótulos amigáveis/cache por query
 * ficam em WERP-025); datas são formatadas em PT-BR e selects usam o rótulo
 * da opção.
 */
export function renderModuleCell(column: ModuleColumnDefinition, value: unknown): ReactNode {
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
    return (
      <span className="font-mono text-xs text-muted-foreground" title={text}>
        {text.length > 8 ? `${text.slice(0, 8)}…` : text}
      </span>
    );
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
 */
export function buildModuleColumns(module: ModuleDefinition): ColumnDef<ModuleRecord>[] {
  const sortable = new Set(module.sortable_columns);

  return module.columns.map((column) => ({
    id: column.key,
    accessorFn: (row) => row[column.key],
    header: column.label,
    meta: { label: column.label },
    enableSorting: sortable.has(column.key),
    enableHiding: column.hideable,
    cell: ({ getValue }) => renderModuleCell(column, getValue()),
  }));
}
