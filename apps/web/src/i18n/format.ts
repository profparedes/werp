import { i18n } from "./config";
import { FALLBACK_LOCALE, getIntlLocale, normalizeLocale, type SupportedLocale } from "./locale";

const DATE_PREFIX = /^(\d{4})-(\d{2})-(\d{2})(?:$|[T\s])/;
const BYTE_UNITS = ["B", "KB", "MB", "GB", "TB"] as const;

const moduleDateFormatters = new Map<string, Intl.DateTimeFormat>();
const dateTimeFormatters = new Map<string, Intl.DateTimeFormat>();

/** Returns the normalized active UI locale, falling back to `pt-BR`. */
export function getActiveLocale(): SupportedLocale {
  return (
    normalizeLocale(i18n.resolvedLanguage) ??
    normalizeLocale(i18n.language) ??
    normalizeLocale(FALLBACK_LOCALE) ??
    "pt-BR"
  );
}

function getModuleDateFormatter(locale: SupportedLocale): Intl.DateTimeFormat {
  const intlLocale = getIntlLocale(locale);
  let formatter = moduleDateFormatters.get(intlLocale);
  if (!formatter) {
    formatter = new Intl.DateTimeFormat(intlLocale, { timeZone: "UTC" });
    moduleDateFormatters.set(intlLocale, formatter);
  }
  return formatter;
}

/**
 * Formats a `YYYY-MM-DD`/ISO date according to the active locale (invalid
 * values are returned unchanged). UTC avoids timezone shifts on date-only values.
 */
export function formatModuleDate(
  value: string,
  locale: SupportedLocale = getActiveLocale(),
): string {
  const match = DATE_PREFIX.exec(value.trim());
  if (!match) return value;

  const [, year, month, day] = match;
  const date = new Date(Date.UTC(Number(year), Number(month) - 1, Number(day)));

  if (Number.isNaN(date.getTime())) return value;

  return getModuleDateFormatter(locale).format(date);
}

/** Locale-aware decimal number formatter. */
export function formatNumber(
  value: number,
  options: Intl.NumberFormatOptions = {},
  locale: SupportedLocale = getActiveLocale(),
): string {
  return new Intl.NumberFormat(getIntlLocale(locale), options).format(value);
}

/** Locale-aware integer/count formatter (same grouping as counters). */
export function formatInteger(value: number, locale: SupportedLocale = getActiveLocale()): string {
  return new Intl.NumberFormat(getIntlLocale(locale)).format(value);
}

/** Locale-aware short date+time formatter, returning `—` for missing/invalid values. */
export function formatDateTime(
  value: string | number | Date | null | undefined,
  locale: SupportedLocale = getActiveLocale(),
): string {
  if (value === null || value === undefined || value === "") return "—";

  const date = value instanceof Date ? value : new Date(value);
  if (Number.isNaN(date.getTime())) return "—";

  const intlLocale = getIntlLocale(locale);
  let formatter = dateTimeFormatters.get(intlLocale);
  if (!formatter) {
    formatter = new Intl.DateTimeFormat(intlLocale, {
      dateStyle: "short",
      timeStyle: "short",
    });
    dateTimeFormatters.set(intlLocale, formatter);
  }

  return formatter.format(date);
}

/** Locale-aware byte size formatter (`B`, `KB`, `MB`, `GB`, `TB`). */
export function formatByteSize(bytes: number, locale: SupportedLocale = getActiveLocale()): string {
  if (!Number.isFinite(bytes)) return "—";

  const safe = Math.max(0, bytes);
  let value = safe;
  let unitIndex = 0;

  while (value >= 1024 && unitIndex < BYTE_UNITS.length - 1) {
    value /= 1024;
    unitIndex += 1;
  }

  if (unitIndex === 0) {
    return `${formatInteger(value, locale)} ${BYTE_UNITS[unitIndex]}`;
  }

  return `${formatNumber(value, { maximumFractionDigits: 1 }, locale)} ${BYTE_UNITS[unitIndex]}`;
}
