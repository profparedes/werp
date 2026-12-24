import type { ModuleKey } from "@werp/shared-types";

import { ApiError, api } from "@/lib/api";

/**
 * Contratos e helpers da Central de Arquivos (`/api/folders`, `/api/files`).
 *
 * Os limites de tipo/tamanho espelham a allowlist de `StorageKey` e o default
 * de `config('storage.max_upload_bytes')` no Laravel (20 MiB). A API continua
 * sendo a autoridade final: o cliente valida antes de pedir a URL assinada
 * apenas para dar feedback imediato ao usuário.
 */
export const ALLOWED_FILE_MIME_TYPES = ["application/pdf", "image/png", "image/jpeg"] as const;
export type AllowedFileMimeType = (typeof ALLOWED_FILE_MIME_TYPES)[number];

export const MAX_UPLOAD_BYTES = 20 * 1024 * 1024;
export const FOLDER_NAME_MAX_LENGTH = 150;
export const FILE_NAME_MAX_LENGTH = 255;
export const STORAGE_QUOTA_EXCEEDED_CODE = "STORAGE_QUOTA_EXCEEDED";
export const STORAGE_QUOTA_EXCEEDED_MESSAGE = "Cota de armazenamento do tenant excedida.";

export interface StorageQuotaSnapshot {
  storage_used_bytes: number;
  storage_limit_bytes: number;
}

export interface StorageQuotaStatus {
  hasLimit: boolean;
  usedBytes: number;
  limitBytes: number;
  availableBytes: number;
  percentUsed: number;
  isFull: boolean;
  isNearLimit: boolean;
}

export interface StorageQuotaViolationDetails {
  used_bytes: number;
  requested_bytes: number;
  limit_bytes: number;
  available_bytes: number;
}

export interface StorageQuotaCheck {
  allowed: boolean;
  details: StorageQuotaViolationDetails | null;
  message: string | null;
}

/**
 * Calcula o estado da cota do tenant (`storage_used_bytes` ×
 * `storage_limit_bytes`). `extraUsedBytes` permite projetar o uso durante um
 * lote sequencial de uploads no cliente.
 */
export function getStorageQuotaStatus(
  tenant: StorageQuotaSnapshot | null | undefined,
  extraUsedBytes = 0,
): StorageQuotaStatus {
  const used = Math.max(0, (tenant?.storage_used_bytes ?? 0) + Math.max(0, extraUsedBytes));
  const limit = Math.max(0, tenant?.storage_limit_bytes ?? 0);
  const hasLimit = limit > 0;
  const available = hasLimit ? Math.max(0, limit - used) : 0;
  const percentUsed = hasLimit ? (used / limit) * 100 : 0;

  return {
    hasLimit,
    usedBytes: used,
    limitBytes: limit,
    availableBytes: available,
    percentUsed,
    isFull: hasLimit && used >= limit,
    isNearLimit: hasLimit && percentUsed >= 80 && used < limit,
  };
}

/**
 * Valida no cliente se o arquivo cabe na cota restante. A API revalida na
 * emissão da URL e na confirmação sob lock do tenant (autoridade final).
 */
export function checkStorageQuota(
  requestedBytes: number,
  tenant: StorageQuotaSnapshot | null | undefined,
  extraUsedBytes = 0,
): StorageQuotaCheck {
  const requested = Math.max(0, requestedBytes);
  const status = getStorageQuotaStatus(tenant, extraUsedBytes);

  if (!status.hasLimit || status.usedBytes + requested <= status.limitBytes) {
    return { allowed: true, details: null, message: null };
  }

  const available = Math.max(0, status.limitBytes - status.usedBytes);

  return {
    allowed: false,
    details: {
      used_bytes: status.usedBytes,
      requested_bytes: requested,
      limit_bytes: status.limitBytes,
      available_bytes: available,
    },
    message: `Cota de armazenamento insuficiente: uso atual ${formatBytes(status.usedBytes)}, solicitado ${formatBytes(requested)}, disponível ${formatBytes(available)}, limite ${formatBytes(status.limitBytes)}.`,
  };
}

export function storageQuotaFullMessage(
  tenant: StorageQuotaSnapshot | null | undefined,
): string | null {
  const status = getStorageQuotaStatus(tenant);

  if (!status.hasLimit || !status.isFull) return null;

  return `Cota de armazenamento atingida (${formatBytes(status.usedBytes)} de ${formatBytes(status.limitBytes)}). Exclua arquivos para liberar espaço antes de enviar novos arquivos.`;
}

const EXTENSION_MIME_TYPES: Record<string, AllowedFileMimeType> = {
  pdf: "application/pdf",
  png: "image/png",
  jpg: "image/jpeg",
  jpeg: "image/jpeg",
};

export interface Folder {
  id: string;
  tenant_id: string;
  parent_id: string | null;
  name: string;
  created_at: string | null;
  updated_at: string | null;
}

export interface StoredFileItem {
  id: string;
  tenant_id: string;
  folder_id: string | null;
  name: string;
  mime_type: string;
  size_bytes: number;
  uploaded_by: string | null;
  created_at: string | null;
  updated_at: string | null;
}

export interface FolderListResponse {
  data: Folder[];
  meta: { page: number; pageSize: number; total: number };
}

export interface FolderResponse {
  data: Folder;
}

export interface FileListResponse {
  data: StoredFileItem[];
  meta: { page: number; pageSize: number; total: number };
}

export interface FileResponse {
  data: StoredFileItem;
}

export interface CreateUploadUrlPayload {
  name: string;
  mime_type: AllowedFileMimeType;
  size_bytes: number;
}

export interface UploadUrlData {
  file_id: string;
  storage_key: string;
  name: string;
  mime_type: AllowedFileMimeType;
  size_bytes: number;
  url: string;
  method: string;
  headers: Record<string, string>;
  expires_in: number;
  expires_at: string;
  max_size_bytes: number;
}

export interface UploadUrlResponse {
  data: UploadUrlData;
}

export interface ConfirmFilePayload {
  file_id: string;
  storage_key: string;
  name: string;
  folder_id: string | null;
  mime_type: string;
  size_bytes: number;
}

export interface FileUpdatePayload {
  name?: string;
  folder_id?: string | null;
}

export interface FileSignedUrlData {
  url: string;
  expires_in: number;
  expires_at: string;
  file: StoredFileItem;
}

export interface FileSignedUrlResponse {
  data: FileSignedUrlData;
}

export interface FileLinkItem {
  id: string;
  tenant_id: string;
  file_id: string;
  entity_type: ModuleKey;
  module_label: string | null;
  module_singular_label: string | null;
  entity_id: string;
  entity_label: string | null;
  created_at: string | null;
  /** Presente em `GET /api/file-links` (relação `file` carregada). */
  file?: StoredFileItem | null;
}

export interface FileLinkListResponse {
  data: FileLinkItem[];
  meta: { total: number };
}

export interface FileLinkResponse {
  data: FileLinkItem;
}

export interface CreateFileLinkPayload {
  file_id: string;
  entity_type: ModuleKey;
  entity_id: string;
}

export interface FileListQueryParams {
  folder_id?: string;
  page?: number;
  pageSize?: number;
  search?: string;
}

export interface FolderTreeNode {
  folder: Folder;
  children: FolderTreeNode[];
}

export const foldersApi = {
  list: () => api.get<FolderListResponse>("/folders"),
  create: (payload: { name: string; parent_id?: string | null }) =>
    api.post<FolderResponse>("/folders", payload),
  update: (id: string, payload: { name?: string; parent_id?: string | null }) =>
    api.patch<FolderResponse>(`/folders/${encodeURIComponent(id)}`, payload),
  remove: (id: string) => api.delete<{ data: null }>(`/folders/${encodeURIComponent(id)}`),
};

export const filesApi = {
  list: (query: FileListQueryParams) =>
    api.get<FileListResponse>("/files", {
      query: {
        folder_id: query.folder_id,
        page: query.page,
        pageSize: query.pageSize,
        search: query.search,
      },
    }),
  uploadUrl: (payload: CreateUploadUrlPayload) =>
    api.post<UploadUrlResponse>("/files/upload-url", payload),
  confirm: (payload: ConfirmFilePayload) => api.post<FileResponse>("/files", payload),
  update: (id: string, payload: FileUpdatePayload) =>
    api.patch<FileResponse>(`/files/${encodeURIComponent(id)}`, payload),
  remove: (id: string) => api.delete<{ data: null }>(`/files/${encodeURIComponent(id)}`),
  signedUrl: (id: string) => api.get<FileSignedUrlResponse>(`/files/${encodeURIComponent(id)}/url`),
};

export const fileLinksApi = {
  listForEntity: (entityType: ModuleKey, entityId: string) =>
    api.get<FileLinkListResponse>("/file-links", {
      query: { entity_type: entityType, entity_id: entityId },
    }),
  /** Vínculos de um arquivo com metadados prontos para a seção "Vinculado a". */
  listForFile: (fileId: string) =>
    api.get<FileLinkListResponse>(`/files/${encodeURIComponent(fileId)}/links`),
  create: (payload: CreateFileLinkPayload) => api.post<FileLinkResponse>("/file-links", payload),
  remove: (id: string) => api.delete<{ data: null }>(`/file-links/${encodeURIComponent(id)}`),
};

/**
 * Metadados do arquivo de um vínculo. A API embute `file` na listagem por
 * entidade; o fallback mantém a UI resiliente caso a relação não venha no
 * payload (ex.: respostas antigas em cache).
 */
export function storedFileFromLink(link: FileLinkItem): StoredFileItem {
  if (link.file) return link.file;

  return {
    id: link.file_id,
    tenant_id: link.tenant_id,
    folder_id: null,
    name: "Arquivo",
    mime_type: "",
    size_bytes: 0,
    uploaded_by: null,
    created_at: link.created_at,
    updated_at: null,
  };
}

export function normalizeMimeType(value: string | null | undefined): string {
  if (!value) return "";
  return value.split(";", 1)[0].trim().toLowerCase();
}

export function isAllowedMimeType(value: string): value is AllowedFileMimeType {
  return (ALLOWED_FILE_MIME_TYPES as readonly string[]).includes(value);
}

function extensionOf(name: string): string {
  const index = name.lastIndexOf(".");
  if (index < 0 || index === name.length - 1) return "";
  return name
    .slice(index + 1)
    .trim()
    .toLowerCase();
}

/**
 * Resolve o MIME do arquivo a partir do tipo informado pelo navegador ou, se
 * ausente, da extensão do nome (útil em alguns sistemas/arquivos).
 */
export function resolveUploadMimeType(file: File): AllowedFileMimeType | null {
  const declared = normalizeMimeType(file.type);

  if (isAllowedMimeType(declared)) return declared;

  const inferred = EXTENSION_MIME_TYPES[extensionOf(file.name)];
  return inferred ?? null;
}

export interface UploadFileValidation {
  mimeType: AllowedFileMimeType | null;
  error: string | null;
}

export function validateUploadFile(file: File): UploadFileValidation {
  const name = file.name.trim();
  const mimeType = resolveUploadMimeType(file);

  if (!name) {
    return { mimeType: null, error: "Arquivo sem nome." };
  }

  if (name.length > FILE_NAME_MAX_LENGTH) {
    return {
      mimeType: null,
      error: `O nome deve ter no máximo ${FILE_NAME_MAX_LENGTH} caracteres.`,
    };
  }

  if (!mimeType) {
    return {
      mimeType: null,
      error: "Tipo de arquivo não permitido. Envie PDF, PNG ou JPG.",
    };
  }

  if (file.size <= 0) {
    return { mimeType: null, error: "O arquivo está vazio." };
  }

  if (file.size > MAX_UPLOAD_BYTES) {
    return {
      mimeType: null,
      error: `O arquivo excede o limite de ${formatBytes(MAX_UPLOAD_BYTES)}.`,
    };
  }

  return { mimeType, error: null };
}

const numberFormatter = new Intl.NumberFormat("pt-BR", { maximumFractionDigits: 1 });
const integerFormatter = new Intl.NumberFormat("pt-BR");
const dateTimeFormatter = new Intl.DateTimeFormat("pt-BR", {
  dateStyle: "short",
  timeStyle: "short",
});

const BYTE_UNITS = ["B", "KB", "MB", "GB", "TB"] as const;

export function formatBytes(bytes: number): string {
  if (!Number.isFinite(bytes)) return "—";

  const safe = Math.max(0, bytes);
  let value = safe;
  let unitIndex = 0;

  while (value >= 1024 && unitIndex < BYTE_UNITS.length - 1) {
    value /= 1024;
    unitIndex += 1;
  }

  if (unitIndex === 0) {
    return `${integerFormatter.format(value)} ${BYTE_UNITS[unitIndex]}`;
  }

  return `${numberFormatter.format(value)} ${BYTE_UNITS[unitIndex]}`;
}

export function formatFileDateTime(value: string | null | undefined): string {
  if (!value) return "—";

  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return "—";

  return dateTimeFormatter.format(date);
}

export function fileTypeLabel(mimeType: string): string {
  const normalized = normalizeMimeType(mimeType);

  if (normalized === "application/pdf") return "PDF";
  if (normalized === "image/png") return "PNG";
  if (normalized === "image/jpeg") return "JPEG";

  return normalized || "Arquivo";
}

export function fileKind(mimeType: string): "pdf" | "image" | "other" {
  const normalized = normalizeMimeType(mimeType);

  if (normalized === "application/pdf") return "pdf";
  if (normalized === "image/png" || normalized === "image/jpeg") return "image";
  return "other";
}

export function buildFolderTree(folders: readonly Folder[]): FolderTreeNode[] {
  const nodes = new Map<string, FolderTreeNode>();

  for (const folder of folders) {
    nodes.set(folder.id, { folder, children: [] });
  }

  const roots: FolderTreeNode[] = [];

  for (const folder of folders) {
    const node = nodes.get(folder.id);
    if (!node) continue;

    const parent = folder.parent_id ? nodes.get(folder.parent_id) : undefined;
    if (parent) {
      parent.children.push(node);
    } else {
      roots.push(node);
    }
  }

  const sortNodes = (list: FolderTreeNode[]) => {
    list.sort((a, b) =>
      a.folder.name.localeCompare(b.folder.name, "pt-BR", { sensitivity: "base" }),
    );
    for (const node of list) sortNodes(node.children);
  };

  sortNodes(roots);

  return roots;
}

export function getFolderPath(folders: readonly Folder[], folderId: string | null): Folder[] {
  if (!folderId) return [];

  const byId = new Map(folders.map((folder) => [folder.id, folder]));
  const path: Folder[] = [];
  const visited = new Set<string>();
  let current = byId.get(folderId);

  while (current && !visited.has(current.id)) {
    visited.add(current.id);
    path.unshift(current);
    current = current.parent_id ? byId.get(current.parent_id) : undefined;
  }

  return path;
}

export function getFolderLabel(folders: readonly Folder[], folderId: string | null): string {
  if (!folderId) return "Raiz";

  const path = getFolderPath(folders, folderId);
  if (path.length === 0) return "Raiz";

  return path.map((folder) => folder.name).join(" / ");
}

export interface FolderSelectOption {
  id: string;
  label: string;
}

export function buildFolderSelectOptions(folders: readonly Folder[]): FolderSelectOption[] {
  return folders
    .map((folder) => ({
      id: folder.id,
      label: getFolderLabel(folders, folder.id),
    }))
    .sort((a, b) => a.label.localeCompare(b.label, "pt-BR", { sensitivity: "base" }));
}

function quotaErrorSummary(error: ApiError): string | null {
  const isQuotaError =
    error.status === 413 || error.code === STORAGE_QUOTA_EXCEEDED_CODE || error.status === 409;

  if (!isQuotaError) return null;

  const details = error.details;
  if (!details) return null;

  const used = details.used_bytes;
  const requested = details.requested_bytes;
  const limit = details.limit_bytes;
  const available =
    typeof details.available_bytes === "number"
      ? details.available_bytes
      : typeof used === "number" && typeof limit === "number"
        ? Math.max(0, limit - used)
        : null;

  if (
    typeof used !== "number" ||
    typeof requested !== "number" ||
    typeof limit !== "number" ||
    available === null
  ) {
    return null;
  }

  return `Uso atual: ${formatBytes(used)}; solicitado: ${formatBytes(requested)}; disponível: ${formatBytes(available)}; limite: ${formatBytes(limit)}.`;
}

/**
 * Mensagem legível para erros de upload/ações da Central de Arquivos,
 * incluindo detalhes de cota (`413 STORAGE_QUOTA_EXCEEDED`) e erros de
 * validação por campo (`422`).
 */
export function describeFileError(error: unknown, fallback: string): string {
  if (error instanceof ApiError) {
    const quota = quotaErrorSummary(error);
    if (quota) return `${error.message} ${quota}`;

    const fieldMessages = Object.values(error.fieldErrors).flat();
    if (fieldMessages.length > 0) {
      return `${error.message} ${fieldMessages.join(" ")}`;
    }

    return error.message;
  }

  if (error instanceof Error && error.message) return error.message;

  return fallback;
}

export interface SignedUploadParams {
  url: string;
  method: string;
  headers: Record<string, string>;
  file: File;
  onProgress?: (progress: number) => void;
}

/**
 * Envia o binário diretamente para a URL assinada do Storage usando XHR para
 * expor o progresso real de upload. Não envia o token Bearer da API: a
 * autorização vem da própria assinatura da URL.
 */
export function uploadBinaryToSignedUrl({
  url,
  method,
  headers,
  file,
  onProgress,
}: SignedUploadParams): Promise<void> {
  return new Promise((resolve, reject) => {
    const xhr = new XMLHttpRequest();
    xhr.open(method || "PUT", url, true);

    for (const [key, value] of Object.entries(headers)) {
      if (key.toLowerCase() === "host") continue;
      xhr.setRequestHeader(key, value);
    }

    xhr.upload.onprogress = (event) => {
      if (!event.lengthComputable || event.total <= 0) return;
      onProgress?.(Math.min(100, Math.max(0, Math.round((event.loaded / event.total) * 100))));
    };

    xhr.onload = () => {
      if (xhr.status >= 200 && xhr.status < 300) {
        onProgress?.(100);
        resolve();
        return;
      }

      const snippet = xhr.responseText?.trim().slice(0, 200);
      reject(
        new ApiError(
          xhr.status,
          "UPLOAD_FAILED",
          `Falha ao enviar o arquivo para o armazenamento (HTTP ${xhr.status}).${snippet ? ` ${snippet}` : ""}`,
        ),
      );
    };

    xhr.onerror = () => {
      reject(
        new ApiError(
          0,
          "UPLOAD_NETWORK_ERROR",
          "Não foi possível enviar o arquivo ao armazenamento. Verifique a conexão e a configuração de CORS do bucket.",
        ),
      );
    };

    xhr.onabort = () => {
      reject(new ApiError(0, "UPLOAD_ABORTED", "Envio do arquivo cancelado."));
    };

    xhr.send(file);
  });
}
