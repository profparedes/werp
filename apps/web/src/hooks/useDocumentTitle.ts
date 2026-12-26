import { useEffect } from "react";

export const BASE_DOCUMENT_TITLE = "WERP — Gestão de Soldagem";

/**
 * Updates `document.title` for the current page (`<title> — WERP`).
 * Passing `null`/`undefined` restores the base application title.
 */
export function useDocumentTitle(title?: string | null): void {
  useEffect(() => {
    document.title = title ? `${title} — WERP` : BASE_DOCUMENT_TITLE;
  }, [title]);
}
