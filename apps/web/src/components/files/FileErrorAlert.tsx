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

type BlockingLink = Record<string, unknown>;

function blockingLinks(error: unknown): BlockingLink[] {
  if (!(error instanceof ApiError) || error.status !== 409) return [];

  const links = error.details?.links;
  if (!Array.isArray(links)) return [];

  return links.filter(
    (item): item is BlockingLink =>
      typeof item === "object" && item !== null && !Array.isArray(item),
  );
}

function blockingLinkLabel(link: BlockingLink): string {
  const moduleLabel =
    typeof link.module_label === "string" && link.module_label.trim().length > 0
      ? link.module_label
      : typeof link.module_singular_label === "string" &&
          link.module_singular_label.trim().length > 0
        ? link.module_singular_label
        : typeof link.entity_type === "string" && link.entity_type.trim().length > 0
          ? link.entity_type
          : "Módulo";

  const recordLabel =
    typeof link.entity_label === "string" && link.entity_label.trim().length > 0
      ? link.entity_label
      : "Registro excluído";

  return `${moduleLabel}: ${recordLabel}`;
}

export interface FileErrorAlertProps {
  error: unknown;
  fallback: string;
}

/**
 * Alerta padrão para erros da Central de Arquivos (validação `422`, cota
 * excedida `413 STORAGE_QUOTA_EXCEEDED`, bloqueio por dependentes etc.).
 * Quando a exclusão de arquivo é bloqueada por vínculos ativos (`409`), lista
 * os registros vinculados retornados pela API para orientar a remoção.
 */
export function FileErrorAlert({ error, fallback }: FileErrorAlertProps) {
  if (!error) return null;

  const message = describeFileError(error, fallback);
  const dependents = dependentSummary(error);
  const links = blockingLinks(error);

  return (
    <div
      role="alert"
      className="flex items-start gap-2 rounded-lg border border-destructive/40 bg-destructive/10 px-3 py-2 text-sm text-destructive"
    >
      <CircleAlert className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
      <div className="min-w-0 space-y-1">
        <p>{message}</p>
        {dependents.length > 0 && <p className="text-xs">Dependentes: {dependents.join(", ")}.</p>}
        {links.length > 0 && (
          <div className="space-y-1 text-xs">
            <p className="font-medium">Vínculos ativos:</p>
            <ul className="list-disc space-y-0.5 pl-4">
              {links.map((link, index) => (
                <li key={typeof link.id === "string" ? link.id : index}>
                  {blockingLinkLabel(link)}
                </li>
              ))}
            </ul>
            <p>Remova os vínculos na seção “Vinculado a” do arquivo antes de excluir.</p>
          </div>
        )}
      </div>
    </div>
  );
}
