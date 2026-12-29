import { ApiError } from "./api";

const DEPENDENT_LABELS: Record<string, [singular: string, plural: string]> = {
  inspections: ["1 inspeção", "inspeções"],
  eps: ["1 EPS", "EPS"],
  ieis: ["1 IEIS", "IEIS"],
  joints: ["1 junta", "juntas"],
};

/**
 * Extracts the readable list from `details.dependents` on a `409 CONFLICT`
 * (e.g. `{ inspections: 2 }` → `["2 inspeções"]`).
 */
export function dependentSummary(error: unknown): string[] {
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

/** Human-readable message for an API/unknown error. */
export function deleteErrorMessage(
  error: unknown,
  fallback = "Não foi possível excluir o registro. Tente novamente.",
): string {
  if (error instanceof Error) {
    const message = error.message.trim();
    if (message) return message;
  }

  if (typeof error === "string") {
    const message = error.trim();
    if (message) return message;
  }

  return fallback;
}
