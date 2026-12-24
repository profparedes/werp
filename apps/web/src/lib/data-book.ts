import { ApiError, api } from "@/lib/api";

/**
 * Contratos e helpers da exportação básica de Data Book por Projeto/OS
 * (`GET /api/projects/{id}/data-book`, WERP-035).
 *
 * A API gera o ZIP sob demanda (PDF-resumo + manifesto de links assinados +
 * PDFs dentro dos limites do Render free tier) e informa nos headers
 * `X-WERP-DataBook-*` quantos PDFs entraram/ficaram fora e os avisos de
 * geração, que são exibidos no feedback da UI.
 */
export const DATA_BOOK_FILENAME_FALLBACK = "data-book.zip";
export const DATA_BOOK_EXPORT_TIMEOUT_MS = 120_000;

export interface DataBookHeaderMetadata {
  includedFiles: number | null;
  omittedFiles: number | null;
  warnings: string[];
}

function parseCountHeader(value: string | null | undefined): number | null {
  if (!value) return null;
  const trimmed = value.trim();
  if (!/^\d+$/.test(trimmed)) return null;
  const parsed = Number.parseInt(trimmed, 10);
  return Number.isFinite(parsed) ? parsed : null;
}

function decodeWarningsHeader(value: string | null | undefined): string[] {
  if (!value) return [];

  try {
    const binary = atob(value.trim());
    const bytes = Uint8Array.from(binary, (char) => char.charCodeAt(0));
    const decoded = new TextDecoder("utf-8").decode(bytes);
    const parsed: unknown = JSON.parse(decoded);

    if (!Array.isArray(parsed)) return [];

    return parsed
      .filter((item): item is string => typeof item === "string")
      .map((item) => item.trim())
      .filter((item) => item.length > 0);
  } catch {
    return [];
  }
}

export function parseDataBookHeaders(headers: Headers): DataBookHeaderMetadata {
  return {
    includedFiles: parseCountHeader(headers.get("x-werp-databook-files-included")),
    omittedFiles: parseCountHeader(headers.get("x-werp-databook-files-omitted")),
    warnings: decodeWarningsHeader(headers.get("x-werp-databook-warnings")),
  };
}

export function describeDataBookError(error: unknown, fallback: string): string {
  if (error instanceof ApiError) {
    if (error.isUnauthenticated) {
      return "Sua sessão expirou ou é inválida. Entre novamente para exportar o Data Book.";
    }

    if (error.status === 403) {
      return "Você não tem permissão para exportar o Data Book deste projeto.";
    }

    if (error.status === 404) {
      return "Projeto não encontrado ou indisponível para exportação.";
    }

    if (error.code === "TIMEOUT") {
      return "A exportação do Data Book excedeu o tempo limite. Tente novamente; o pacote pode estar grande demais.";
    }

    const fieldMessages = Object.values(error.fieldErrors).flat();
    if (fieldMessages.length > 0) {
      return `${error.message} ${fieldMessages.join(" ")}`;
    }

    return error.message;
  }

  if (error instanceof Error && error.message) return error.message;

  return fallback;
}

export function triggerBlobDownload(blob: Blob, filename: string): void {
  const url = URL.createObjectURL(blob);
  const anchor = document.createElement("a");
  anchor.href = url;
  anchor.download = filename;
  anchor.rel = "noopener";
  anchor.style.display = "none";
  document.body.appendChild(anchor);
  anchor.click();
  anchor.remove();
  URL.revokeObjectURL(url);
}

export const dataBookApi = {
  exportProject: (projectId: string, options: { signal?: AbortSignal } = {}) =>
    api.download(`/projects/${encodeURIComponent(projectId)}/data-book`, {
      headers: { Accept: "application/zip, application/json" },
      timeoutMs: DATA_BOOK_EXPORT_TIMEOUT_MS,
      signal: options.signal,
    }),
};
