import i18next from "i18next";
import { initReactI18next } from "react-i18next";

import en from "./locales/en";
import ptBR from "./locales/pt-BR";
import {
  applyDocumentLanguage,
  DEFAULT_LOCALE,
  FALLBACK_LOCALE,
  normalizeLocale,
  SUPPORTED_LOCALES,
} from "./locale";

export const resources = {
  "pt-BR": { translation: ptBR },
  en: { translation: en },
} as const;

export const i18n = i18next;

if (!i18n.isInitialized) {
  i18n.on("languageChanged", (language) => {
    applyDocumentLanguage(normalizeLocale(language) ?? DEFAULT_LOCALE);
  });

  void i18n.use(initReactI18next).init({
    resources,
    lng: DEFAULT_LOCALE,
    fallbackLng: FALLBACK_LOCALE,
    supportedLngs: [...SUPPORTED_LOCALES],
    defaultNS: "translation",
    ns: ["translation"],
    interpolation: {
      escapeValue: false,
    },
    // Locales are bundled, so initialization is synchronous (equivalent to awaiting before render).
    initAsync: false,
    react: {
      useSuspense: false,
    },
    returnNull: false,
  });

  applyDocumentLanguage(DEFAULT_LOCALE);
}

export default i18n;
