import { useMutation } from "@tanstack/react-query";

import {
  DATA_BOOK_FILENAME_FALLBACK,
  dataBookApi,
  parseDataBookHeaders,
  triggerBlobDownload,
} from "@/lib/data-book";

export interface DataBookExportResult {
  filename: string;
  includedFiles: number;
  omittedFiles: number;
  warnings: string[];
  bytes: number;
}

/**
 * Exportação do Data Book de um projeto (`GET /api/projects/{id}/data-book`).
 *
 * Baixa o ZIP como blob autenticado, inicia o download no navegador e devolve
 * os metadados dos headers (`X-WERP-DataBook-*`) para o feedback da UI. Erros
 * da API são propagados como `ApiError` para o componente tratar (`401`,
 * `403`, `404`, timeout e falha de rede).
 */
export function useDataBookExport() {
  return useMutation<DataBookExportResult, Error, string>({
    mutationFn: async (projectId: string): Promise<DataBookExportResult> => {
      const response = await dataBookApi.exportProject(projectId);
      const metadata = parseDataBookHeaders(response.headers);
      const filename = response.filename?.trim() || DATA_BOOK_FILENAME_FALLBACK;

      triggerBlobDownload(response.blob, filename);

      return {
        filename,
        includedFiles: metadata.includedFiles ?? 0,
        omittedFiles: metadata.omittedFiles ?? 0,
        warnings: metadata.warnings,
        bytes: response.blob.size,
      };
    },
  });
}
