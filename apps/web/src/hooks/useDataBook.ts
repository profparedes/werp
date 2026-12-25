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
 * Exports a project's Data Book (`GET /api/projects/{id}/data-book`).
 *
 * Downloads the ZIP as an authenticated blob, triggers the browser download,
 * and returns the `X-WERP-DataBook-*` header metadata for UI feedback. API errors
 * propagate as `ApiError` for the component to handle (`401`, `403`, `404`,
 * timeout, and network failure).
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
