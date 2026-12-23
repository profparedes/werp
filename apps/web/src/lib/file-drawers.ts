import type { ModuleKey } from "@werp/shared-types";

import type { StoredFileItem } from "@/lib/files";

/** Tipos de entrada usados na pilha de drawers (`useUiStore.drawers`). */
export const FILE_ATTACHMENTS_DRAWER_TYPE = "file-attachments";
export const PDF_PREVIEW_DRAWER_TYPE = "pdf-preview";

export interface FileAttachmentsDrawerPayload {
  moduleKey: ModuleKey;
  moduleLabel: string;
  moduleSingularLabel: string;
  recordId: string;
  recordLabel: string;
  canWrite: boolean;
}

export interface PdfPreviewDrawerPayload {
  file: StoredFileItem;
}

function isRecord(value: unknown): value is Record<string, unknown> {
  return typeof value === "object" && value !== null && !Array.isArray(value);
}

export function isFileAttachmentsDrawerPayload(
  value: unknown,
): value is FileAttachmentsDrawerPayload {
  return (
    isRecord(value) &&
    typeof value.moduleKey === "string" &&
    typeof value.moduleLabel === "string" &&
    typeof value.moduleSingularLabel === "string" &&
    typeof value.recordId === "string" &&
    typeof value.recordLabel === "string" &&
    typeof value.canWrite === "boolean"
  );
}

export function isPdfPreviewDrawerPayload(value: unknown): value is PdfPreviewDrawerPayload {
  if (!isRecord(value)) return false;

  const file = value.file;
  return (
    isRecord(file) &&
    typeof file.id === "string" &&
    typeof file.name === "string" &&
    typeof file.mime_type === "string"
  );
}
