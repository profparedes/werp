/**
 * Locale primitives shared by the i18next setup, IP detection and formatters.
 *
 * Only `pt-BR` and `en` are supported across the application (WERP-054).
 */
export const SUPPORTED_LOCALES = ["pt-BR", "en"] as const;

export type SupportedLocale = (typeof SUPPORTED_LOCALES)[number];

export const DEFAULT_LOCALE: SupportedLocale = "pt-BR";
export const FALLBACK_LOCALE: SupportedLocale = "pt-BR";

/** Strict check used for values read from `localStorage` and storage writes. */
export function isSupportedLocale(value: unknown): value is SupportedLocale {
  return value === "pt-BR" || value === "en";
}

/**
 * Normalizes BCP 47-like tags (`pt`, `pt_BR`, `pt-br`, `en-US`, `EN`) to one
 * of the supported locales. Returns `null` for unknown/empty values.
 */
export function normalizeLocale(value: unknown): SupportedLocale | null {
  if (typeof value !== "string") return null;

  const normalized = value.trim().replace(/_/g, "-").toLowerCase();
  if (!normalized) return null;

  if (normalized === "pt" || normalized === "pt-br") return "pt-BR";
  if (normalized === "en" || normalized.startsWith("en-")) return "en";

  return null;
}

/**
 * Maps the visitor country (ISO 3166-1 alpha-2) to the automatic locale:
 * only Brazil uses `pt-BR`; every other value/absence/error uses `en`.
 */
export function localeFromCountry(countryCode: string | null | undefined): SupportedLocale {
  return typeof countryCode === "string" && countryCode.trim().toUpperCase() === "BR"
    ? "pt-BR"
    : "en";
}

/** Intl locale used by `Intl.*` formatters for each supported UI language. */
export function getIntlLocale(locale: SupportedLocale): string {
  return normalizeLocale(locale) === "pt-BR" ? "pt-BR" : "en-US";
}

/** Keeps `<html lang>` in sync with the active UI locale. */
export function applyDocumentLanguage(locale: SupportedLocale): void {
  if (typeof document === "undefined") return;

  const root = document.documentElement;
  if (root && root.lang !== locale) {
    root.lang = locale;
  }
}
