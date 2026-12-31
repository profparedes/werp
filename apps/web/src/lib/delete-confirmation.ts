import type { SupportedLocale } from "../i18n/locale";

/** Exact word the user must type per supported locale (WERP-059). */
export const DELETE_CONFIRMATION_WORDS: Record<SupportedLocale, string> = {
  "pt-BR": "DELETAR",
  en: "DELETE",
};

/** Default confirmation word kept for backwards compatibility (`pt-BR`). */
export const DELETE_CONFIRMATION_WORD = DELETE_CONFIRMATION_WORDS["pt-BR"];

/**
 * Returns the confirmation word for `locale`, falling back safely to `pt-BR`
 * when the locale is omitted or not supported at runtime.
 */
export function getDeleteConfirmationWord(locale?: SupportedLocale | null): string {
  if (locale && Object.prototype.hasOwnProperty.call(DELETE_CONFIRMATION_WORDS, locale)) {
    return DELETE_CONFIRMATION_WORDS[locale];
  }

  return DELETE_CONFIRMATION_WORDS["pt-BR"];
}

/**
 * Returns `true` only when `value` matches the locale confirmation word after
 * trimming surrounding whitespace (case-sensitive). Defaults to `pt-BR`
 * (`DELETAR`) when `locale` is omitted.
 */
export function isDeleteConfirmationValid(
  value: string,
  locale: SupportedLocale = "pt-BR",
): boolean {
  return value.trim() === getDeleteConfirmationWord(locale);
}
