import { formatModuleDate as formatLocaleModuleDate } from "../i18n/format";
import type { SupportedLocale } from "../i18n/locale";

/**
 * Formats a `YYYY-MM-DD`/ISO date according to the active locale (or the
 * explicit `locale`), preserving invalid values unchanged.
 */
export function formatModuleDate(value: string, locale?: SupportedLocale): string {
  return formatLocaleModuleDate(value, locale);
}
