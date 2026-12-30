import { useEffect } from "react";
import { useTranslation } from "react-i18next";

import { i18n } from "@/i18n/config";

/** Default application title in the active locale (kept for callers that need the raw value). */
export const BASE_DOCUMENT_TITLE = i18n.t("app.title");

/**
 * Updates `document.title` for the current page (`<title> — WERP`).
 * Passing `null`/`undefined` restores the base application title in the active locale.
 */
export function useDocumentTitle(title?: string | null): void {
  const { t, i18n } = useTranslation();

  useEffect(() => {
    document.title = title ? `${title} — WERP` : t("app.title");
  }, [title, t, i18n.resolvedLanguage]);
}
