import { CircleAlert } from "lucide-react";

import { ApiError } from "@/lib/api";
import { describeFileError } from "@/lib/files";

const DEPENDENT_LABELS: Record<string, [singular: string, plural: string]> = {
  folders: ["1 subpasta", "subpastas"],
  files: ["1 arquivo", "arquivos"],
  file_links: ["1 vínculo", "vínculos"],
};

function dependentSummary(error: unknown): string[] {
  if (!(error instanceof ApiError) || error.status !== 409) return [];

  const dependents = error.details?.dependents;
  if (typeof dependents !== "object" || dependents === null || Array.isArray(dependents)) {
    return [];
  }

  return Object.entries(dependents)
    .filter((entry): entry is [string, number] => typeof entry[1] === "number" && entry[1] > 0)
    .map(([key, count]) => {
      const labels = DEPENDENT_LABELS[key];
      if (!labels) return `${count} ${key}`;
      return count === 1 ? labels[0] : `${count} ${labels[1]}`;
    });
}

export interface FileErrorAlertProps {
  error: unknown;
  fallback: string;
}

/**
 * Alerta padrão para erros da Central de Arquivos (validação `422`, cota
 * excedida `409`, bloqueio por dependentes etc.).
 */
export function FileErrorAlert({ error, fallback }: FileErrorAlertProps) {
  if (!error) return null;

  const message = describeFileError(error, fallback);
  const dependents = dependentSummary(error);

  return (
    <div
      role="alert"
      className="flex items-start gap-2 rounded-lg border border-destructive/40 bg-destructive/10 px-3 py-2 text-sm text-destructive"
    >
      <CircleAlert className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
      <div className="space-y-1">
        <p>{message}</p>
        {dependents.length > 0 && <p className="text-xs">Dependentes: {dependents.join(", ")}.</p>}
      </div>
    </div>
  );
}
