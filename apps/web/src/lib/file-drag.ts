/**
 * Internal drag-and-drop contract from the File Center (`/arquivos`) to a
 * module form. External OS files arrive in `DataTransfer.files` (no internal
 * MIME), while internal files carry a typed JSON payload under this MIME.
 */
export const WERP_FILE_DRAG_MIME = "application/x-werp-file";

export interface WerpFileDragPayload {
  fileId: string;
  name: string;
  mimeType: string;
  sizeBytes: number;
  folderId: string | null;
}

export function serializeWerpFileDragPayload(payload: WerpFileDragPayload): string {
  return JSON.stringify({
    fileId: payload.fileId,
    name: payload.name,
    mimeType: payload.mimeType,
    sizeBytes: payload.sizeBytes,
    folderId: payload.folderId,
  });
}

/**
 * Parses and validates the internal drag payload. Malformed JSON or missing
 * fields return `null`, so the drop handler can safely fall back to external
 * files (or ignore the drop).
 */
export function parseWerpFileDragPayload(
  raw: string | null | undefined,
): WerpFileDragPayload | null {
  if (!raw) return null;

  try {
    const value: unknown = JSON.parse(raw);
    if (typeof value !== "object" || value === null || Array.isArray(value)) return null;

    const record = value as Record<string, unknown>;
    const fileId = record.fileId;
    const name = record.name;
    const mimeType = record.mimeType;
    const sizeBytes = record.sizeBytes;
    const folderId = record.folderId;

    if (typeof fileId !== "string" || fileId.trim().length === 0) return null;
    if (typeof name !== "string" || name.trim().length === 0) return null;
    if (typeof mimeType !== "string") return null;
    if (typeof sizeBytes !== "number" || !Number.isFinite(sizeBytes) || sizeBytes < 0) return null;
    if (folderId !== null && typeof folderId !== "string") return null;

    return { fileId, name, mimeType, sizeBytes, folderId };
  } catch {
    return null;
  }
}

export function getWerpFileDragPayload(
  dataTransfer: DataTransfer | null,
): WerpFileDragPayload | null {
  if (!dataTransfer) return null;
  return parseWerpFileDragPayload(dataTransfer.getData(WERP_FILE_DRAG_MIME));
}

export function hasWerpFileDragData(dataTransfer: DataTransfer | null): boolean {
  if (!dataTransfer) return false;
  return Array.from(dataTransfer.types ?? []).includes(WERP_FILE_DRAG_MIME);
}

export type WerpFileDropData =
  | { kind: "internal"; payload: WerpFileDragPayload }
  | { kind: "external"; files: File[] }
  | { kind: "none" };

/**
 * Distinguishes an internal WERP file drag from external OS files in a drop
 * event. Valid `application/x-werp-file` payloads win over `dataTransfer.files`;
 * malformed internal payloads fall back to external files (if any).
 */
export function readWerpFileDrop(dataTransfer: DataTransfer | null): WerpFileDropData {
  if (!dataTransfer) return { kind: "none" };

  const payload = getWerpFileDragPayload(dataTransfer);
  if (payload) return { kind: "internal", payload };

  const files = Array.from(dataTransfer.files ?? []);
  if (files.length > 0) return { kind: "external", files };

  return { kind: "none" };
}
