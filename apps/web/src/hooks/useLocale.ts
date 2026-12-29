import { useTranslation } from "react-i18next";

import { FALLBACK_LOCALE, normalizeLocale, type SupportedLocale } from "@/i18n/locale";

/** Subscribes the component to language changes and returns the active locale. */
export function useActiveLocale(): SupportedLocale {
  const { i18n } = useTranslation();

  return (
    normalizeLocale(i18n.resolvedLanguage) ?? normalizeLocale(i18n.language) ?? FALLBACK_LOCALE
  );
}
