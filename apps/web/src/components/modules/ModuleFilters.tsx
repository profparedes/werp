import type { ModuleColumnDefinition, ModuleDefinition } from "@werp/shared-types";
import { ListFilter, X } from "lucide-react";
import { useTranslation } from "react-i18next";

import { ReferenceSelect } from "@/components/forms";
import { Button } from "@/components/ui/button";
import { cn } from "@/lib/utils";

const SELECT_CLASSNAME =
  "h-9 rounded-md border border-input bg-transparent px-2.5 text-sm shadow-xs outline-none transition-[color,box-shadow] focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-input/30";

export interface ModuleFiltersProps {
  module: ModuleDefinition;
  /** Current values keyed by column key (`""`/missing = all). */
  values: Record<string, string>;
  onChange: (columnKey: string, value: string) => void;
  onClear: () => void;
}

/**
 * Exact filters supported by the API (`module.filterable_columns`).
 *
 * Shows static selects (`select` with catalog options) and searchable selects
 * for `reference` columns (WERP-025), loading API options only when opened and
 * keeping the selected value's label (e.g. a joint filter in Inspections shows
 * project + joint).
 */
export function ModuleFilters({ module, values, onChange, onClear }: ModuleFiltersProps) {
  const { t } = useTranslation();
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
        {t("modules.filters.label")}
      </span>

      {columns.map((column) =>
        column.type === "reference" && column.reference_module ? (
          <ReferenceSelect
            key={column.key}
            moduleKey={column.reference_module}
            value={values[column.key] ?? ""}
            onChange={(value) => onChange(column.key, value)}
            aria-label={t("modules.filters.aria", { label: column.label })}
            placeholder={t("modules.filters.allOption", { label: column.label })}
            className="w-56"
          />
        ) : (
          <select
            key={column.key}
            value={values[column.key] ?? ""}
            onChange={(event) => onChange(column.key, event.target.value)}
            aria-label={t("modules.filters.aria", { label: column.label })}
            className={cn(SELECT_CLASSNAME, values[column.key] && "border-primary/60")}
          >
            <option value="">{t("modules.filters.allOption", { label: column.label })}</option>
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
          {t("modules.filters.clear")}
        </Button>
      )}
    </div>
  );
}
