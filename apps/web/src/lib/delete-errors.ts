import { formatInteger } from "../i18n/format";
import { i18n } from "../i18n/config";
import { ApiError } from "./api";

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
      if (key === "inspections" || key === "eps" || key === "ieis" || key === "joints") {
        return i18n.t(`modules.deleteErrors.dependents.${key}`, {
          count,
          value: formatInteger(count),
        });
      }

      return `${formatInteger(count)} ${key}`;
    });
}

/** Localized human-readable message for an API/unknown error. */
export function deleteErrorMessage(
  error: unknown,
  fallback = i18n.t("modules.deleteErrors.fallback"),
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
