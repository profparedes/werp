import { useEffect } from "react";
import { useTranslation } from "react-i18next";

export const BASE_DOCUMENT_TITLE = "WERP — Gestão de Soldagem";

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
