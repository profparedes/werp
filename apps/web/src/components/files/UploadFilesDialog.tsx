import { useRef, useState, type ChangeEvent } from "react";
import { CheckCircle2, CircleAlert, Clock, Loader2, Upload, X } from "lucide-react";

import { FileErrorAlert } from "@/components/files/FileErrorAlert";
import { FileTypeIcon } from "@/components/files/FileTypeIcon";
import { StorageQuotaNotice } from "@/components/files/StorageQuotaNotice";
import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import {
  useUploadFiles,
  type UploadItemStatus,
  type UploadProgressPatch,
  type UploadFilesResult,
} from "@/hooks/useFiles";
import {
  ALLOWED_FILE_MIME_TYPES,
  checkStorageQuota,
  fileTypeLabel,
  formatBytes,
  getStorageQuotaStatus,
  MAX_UPLOAD_BYTES,
  validateUploadFile,
  type AllowedFileMimeType,
} from "@/lib/files";
import { useAuthStore } from "@/store/auth-store";

interface UploadDialogItem {
  id: string;
  file: File;
  mimeType: AllowedFileMimeType | null;
  status: UploadItemStatus;
  progress: number;
  error: string | null;
}

export interface UploadFilesDialogProps {
  folderId: string | null;
  folderLabel: string;
  onClose: () => void;
  onCompleted?: (result: UploadFilesResult) => void;
}

function statusLabel(item: UploadDialogItem): string {
  switch (item.status) {
    case "queued":
      return "Aguardando envio";
    case "requesting":
      return "Solicitando URL assinada...";
    case "uploading":
      return `Enviando... ${item.progress}%`;
    case "confirming":
      return "Confirmando metadados...";
    case "success":
      return "Enviado";
    case "error":
      return "Falha no envio";
  }
}

/**
 * Dialog de upload em lote para a pasta atual.
 *
 * Valida tipo/tamanho no cliente antes de chamar a API, mostra o estado e o
 * progresso real de cada arquivo e mantém os erros por item visíveis (inclusive
 * cota excedida na confirmação). Ao final, a lista e a cota do tenant são
 * invalidadas pelo hook `useUploadFiles`.
 */
export function UploadFilesDialog({
  folderId,
  folderLabel,
  onClose,
  onCompleted,
}: UploadFilesDialogProps) {
  const upload = useUploadFiles();
  const tenant = useAuthStore((state) => state.tenant);
  const idCounter = useRef(0);
  const [items, setItems] = useState<UploadDialogItem[]>([]);

  const quotaStatus = getStorageQuotaStatus(tenant);
  const quotaFull = quotaStatus.hasLimit && quotaStatus.isFull;
  const uploadable = items.filter((item) => item.mimeType !== null && item.status !== "success");

  function handleEntryChange(id: string, patch: UploadProgressPatch) {
    setItems((current) =>
      current.map((item) =>
        item.id === id
          ? {
              ...item,
              ...(patch.status !== undefined ? { status: patch.status } : {}),
              ...(patch.progress !== undefined ? { progress: patch.progress } : {}),
              ...(patch.error !== undefined ? { error: patch.error } : {}),
            }
          : item,
      ),
    );
  }

  function handleFilesSelected(event: ChangeEvent<HTMLInputElement>) {
    const files = Array.from(event.target.files ?? []);
    if (files.length === 0) return;

    const nextItems: UploadDialogItem[] = files.map((file) => {
      idCounter.current += 1;
      const validation = validateUploadFile(file);
      const quotaCheck = validation.error ? null : checkStorageQuota(file.size, tenant);
      const error = validation.error ?? quotaCheck?.message ?? null;
      return {
        id: `upload-${idCounter.current}`,
        file,
        mimeType: validation.mimeType,
        status: error ? "error" : "queued",
        progress: 0,
        error,
      };
    });

    setItems((current) => [...current, ...nextItems]);
    event.target.value = "";
  }

  function removeItem(id: string) {
    setItems((current) => current.filter((item) => item.id !== id));
  }

  function handleUpload() {
    if (upload.isPending || uploadable.length === 0) return;

    const entries = uploadable.map((item) => ({
      id: item.id,
      file: item.file,
      mimeType: item.mimeType as AllowedFileMimeType,
    }));
    const entryIds = new Set(entries.map((entry) => entry.id));

    setItems((current) =>
      current.map((item) =>
        entryIds.has(item.id) ? { ...item, status: "queued", progress: 0, error: null } : item,
      ),
    );

    upload.mutate(
      { entries, folderId, onEntryChange: handleEntryChange },
      {
        onSuccess: (result) => {
          if (result.succeeded > 0) onCompleted?.(result);
        },
      },
    );
  }

  const acceptTypes = ALLOWED_FILE_MIME_TYPES.join(",");
  const summary = upload.data;

  return (
    <Dialog
      open
      onOpenChange={(next) => {
        if (!next && !upload.isPending) onClose();
      }}
    >
      <DialogContent className="sm:max-w-lg">
        <DialogHeader>
          <DialogTitle>Enviar arquivos</DialogTitle>
          <DialogDescription>
            Os arquivos serão enviados para <span className="font-medium">{folderLabel}</span>.
            Tipos permitidos: PDF, PNG e JPG, até {formatBytes(MAX_UPLOAD_BYTES)} por arquivo.
          </DialogDescription>
        </DialogHeader>

        <StorageQuotaNotice />

        <div className="space-y-2">
          <label htmlFor="upload-files-input" className="text-sm font-medium">
            Selecionar arquivos
          </label>
          <Input
            id="upload-files-input"
            type="file"
            multiple
            accept={`${acceptTypes},.pdf,.png,.jpg,.jpeg`}
            onChange={handleFilesSelected}
            disabled={upload.isPending}
          />
          <p className="text-xs text-muted-foreground">
            Você pode selecionar vários arquivos; eles serão enviados em sequência com progresso
            individual.
          </p>
        </div>

        {items.length > 0 && (
          <ul
            className="max-h-72 space-y-2 overflow-y-auto pr-1"
            aria-label="Arquivos selecionados"
          >
            {items.map((item) => {
              const isInProgress =
                item.status === "requesting" ||
                item.status === "uploading" ||
                item.status === "confirming";

              return (
                <li key={item.id} className="space-y-2 rounded-lg border p-3">
                  <div className="flex items-start gap-2">
                    <FileTypeIcon mimeType={item.mimeType ?? item.file.type} className="mt-0.5" />
                    <div className="min-w-0 flex-1 space-y-0.5">
                      <p className="truncate text-sm font-medium" title={item.file.name}>
                        {item.file.name}
                      </p>
                      <p className="text-xs text-muted-foreground">
                        {item.mimeType ? fileTypeLabel(item.mimeType) : "Tipo inválido"} ·{" "}
                        {formatBytes(item.file.size)}
                      </p>
                    </div>

                    <div className="flex shrink-0 items-center gap-1">
                      {item.status === "success" && (
                        <span className="flex items-center gap-1 text-xs font-medium text-success">
                          <CheckCircle2 className="size-4" aria-hidden="true" />
                          Enviado
                        </span>
                      )}
                      {item.status === "error" && (
                        <span className="flex items-center gap-1 text-xs font-medium text-destructive">
                          <CircleAlert className="size-4" aria-hidden="true" />
                          Falha
                        </span>
                      )}
                      {isInProgress && (
                        <span className="flex items-center gap-1 text-xs font-medium text-info">
                          <Loader2 className="size-4 animate-spin" aria-hidden="true" />
                          {statusLabel(item)}
                        </span>
                      )}
                      {item.status === "queued" && (
                        <span className="flex items-center gap-1 text-xs font-medium text-muted-foreground">
                          <Clock className="size-4" aria-hidden="true" />
                          {statusLabel(item)}
                        </span>
                      )}
                      {!upload.isPending && !isInProgress && (
                        <Button
                          type="button"
                          variant="ghost"
                          size="icon-sm"
                          className="size-7 text-muted-foreground hover:text-foreground"
                          onClick={() => removeItem(item.id)}
                          aria-label={`Remover ${item.file.name} da lista`}
                        >
                          <X className="size-3.5" aria-hidden="true" />
                        </Button>
                      )}
                    </div>
                  </div>

                  {(item.status === "uploading" || item.status === "confirming") && (
                    <div
                      role="progressbar"
                      aria-label={`Progresso do envio de ${item.file.name}`}
                      aria-valuemin={0}
                      aria-valuemax={100}
                      aria-valuenow={item.progress}
                      className="h-1.5 w-full overflow-hidden rounded-full bg-muted"
                    >
                      <div
                        className="h-full rounded-full bg-primary transition-all"
                        style={{ width: `${item.progress}%` }}
                      />
                    </div>
                  )}

                  {item.status === "error" && item.error && (
                    <p className="text-xs text-destructive">{item.error}</p>
                  )}
                </li>
              );
            })}
          </ul>
        )}

        {summary && (
          <p
            role="status"
            className={
              summary.failed > 0
                ? "text-sm font-medium text-warning-foreground dark:text-warning"
                : "text-sm font-medium text-success"
            }
          >
            {summary.succeeded === 1
              ? "1 arquivo enviado com sucesso."
              : `${summary.succeeded} arquivos enviados com sucesso.`}
            {summary.failed > 0 &&
              ` ${summary.failed} ${summary.failed === 1 ? "arquivo falhou" : "arquivos falharam"}.`}
          </p>
        )}

        <FileErrorAlert error={upload.error} fallback="Não foi possível concluir o envio." />

        <DialogFooter>
          <Button type="button" variant="outline" onClick={onClose} disabled={upload.isPending}>
            {summary ? "Fechar" : "Cancelar"}
          </Button>
          {uploadable.length > 0 && (
            <Button type="button" onClick={handleUpload} disabled={upload.isPending || quotaFull}>
              {upload.isPending ? (
                <Loader2 className="animate-spin" aria-hidden="true" />
              ) : (
                <Upload aria-hidden="true" />
              )}
              {upload.isPending
                ? "Enviando..."
                : `Enviar ${uploadable.length} ${uploadable.length === 1 ? "arquivo" : "arquivos"}`}
            </Button>
          )}
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
