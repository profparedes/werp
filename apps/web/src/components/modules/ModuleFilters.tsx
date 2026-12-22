import type { ModuleColumnDefinition, ModuleDefinition } from "@werp/shared-types";
import { ListFilter, X } from "lucide-react";

import { ReferenceSelect } from "@/components/forms";
import { Button } from "@/components/ui/button";
import { cn } from "@/lib/utils";

const SELECT_CLASSNAME =
  "h-9 rounded-md border border-input bg-transparent px-2.5 text-sm shadow-xs outline-none transition-[color,box-shadow] focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-input/30";

export interface ModuleFiltersProps {
  module: ModuleDefinition;
  /** Valores atuais por chave de coluna (`""`/ausente = todos). */
  values: Record<string, string>;
  onChange: (columnKey: string, value: string) => void;
  onClear: () => void;
}

/**
 * Filtros exatos suportados pela API (`module.filterable_columns`).
 *
 * Exibe selects estáticos (`select` com opções do catálogo) e selects
 * pesquisáveis para colunas `reference` (WERP-025), carregando as opções reais
 * da API apenas quando o filtro é aberto e mantendo o rótulo do valor
 * selecionado (ex.: filtro de junta em Inspeções exibe projeto + junta).
 */
export function ModuleFilters({ module, values, onChange, onClear }: ModuleFiltersProps) {
  const columns = module.filterable_columns
    .map((key) => module.columns.find((column) => column.key === key))
    .filter(
      (column): column is ModuleColumnDefinition =>
        column !== undefined &&
        ((column.type === "select" && column.options.length > 0) ||
          (column.type === "reference" && column.reference_module !== null)),
    );

  if (columns.length === 0) return null;

  const hasActiveFilter = columns.some((column) => Boolean(values[column.key]));

  return (
    <div className="flex flex-wrap items-center gap-2">
      <span className="hidden items-center gap-1 text-xs font-medium text-muted-foreground sm:flex">
        <ListFilter className="size-3.5" aria-hidden="true" />
        Filtrar
      </span>

      {columns.map((column) =>
        column.type === "reference" && column.reference_module ? (
          <ReferenceSelect
            key={column.key}
            moduleKey={column.reference_module}
            value={values[column.key] ?? ""}
            onChange={(value) => onChange(column.key, value)}
            aria-label={`Filtrar por ${column.label}`}
            placeholder={`${column.label}: todos`}
            className="w-56"
          />
        ) : (
          <select
            key={column.key}
            value={values[column.key] ?? ""}
            onChange={(event) => onChange(column.key, event.target.value)}
            aria-label={`Filtrar por ${column.label}`}
            className={cn(SELECT_CLASSNAME, values[column.key] && "border-primary/60")}
          >
            <option value="">{column.label}: todos</option>
            {column.options.map((option) => (
              <option key={option.value} value={option.value}>
                {option.label}
              </option>
            ))}
          </select>
        ),
      )}

      {hasActiveFilter && (
        <Button type="button" variant="ghost" size="sm" onClick={onClear}>
          <X aria-hidden="true" />
          Limpar filtros
        </Button>
      )}
    </div>
  );
}
