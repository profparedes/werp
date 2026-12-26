import { useId } from "react";
import type { ModuleDefinition } from "@werp/shared-types";
import {
  CheckCircle2,
  CircleAlert,
  Clock,
  Loader2,
  Paperclip,
  RefreshCw,
  Trash2,
  Unlink,
} from "lucide-react";

import { FileDropZone } from "@/components/files/FileDropZone";
import { FileErrorAlert } from "@/components/files/FileErrorAlert";
import { FileTypeIcon } from "@/components/files/FileTypeIcon";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import {
  attachmentMimeType,
  attachmentName,
  attachmentSizeBytes,
  isRetryableAttachment,
  type ModuleAttachmentsController,
  type ModuleAttachmentItem,
} from "@/hooks/useModuleAttachments";
import {
  describeFileError,
  fileTypeLabel,
  formatBytes,
  formatFileDateTime,
  storedFileFromLink,
} from "@/lib/files";

export interface ModuleAttachmentsSectionProps {
  module: Pick<ModuleDefinition, "files_folder">;
  mode: "create" | "edit";
  recordId: string | null;
  /** Set after the create request succeeds while failed attachments remain. */
  createdRecordId: string | null;
  canWrite: boolean;
  allowAdd?: boolean;
  attachments: ModuleAttachmentsController;
}

function statusLabel(item: ModuleAttachmentItem, mode: "create" | "edit"): string {
  switch (item.status) {
    case "pending":
      return mode === "create" ? "Aguardando salvar o registro" : "Aguardando envio";
    case "requesting":
      return "Solicitando URL de envio...";
    case "uploading":
      return `Enviando... ${item.progress}%`;
    case "confirming":
      return "Confirmando envio...";
    case "moving":
      return "Movendo para a pasta do módulo...";
    case "linking":
      return "Vinculando ao registro...";
    case "success":
      return "Anexado";
    case "error":
      return "Falha";
  }
}

function isInProgress(item: ModuleAttachmentItem): boolean {
  return (
    item.status === "requesting" ||
    item.status === "uploading" ||
    item.status === "confirming" ||
    item.status === "moving" ||
    item.status === "linking"
  );
}

/**
 * Attachments block embedded in `ModuleFormDialog` (WERP-038).
 *
 * Shows the drop zone (when writable and allowed), existing links in edit
 * mode (removable without deleting the file), and staged/new files with
 * per-item progress, errors, retry and removal.
 */
export function ModuleAttachmentsSection({
  module,
  mode,
  recordId,
  createdRecordId,
  canWrite,
  allowAdd = true,
  attachments,
}: ModuleAttachmentsSectionProps) {
  const headingId = useId();
  const retryEntityId = mode === "edit" ? recordId : createdRecordId;
  const canRetry = canWrite && retryEntityId !== null;
  const hasItems = attachments.items.length > 0;

  return (
    <section aria-labelledby={headingId} className="space-y-3 border-t pt-4">
      <div className="space-y-1">
        <h3 id={headingId} className="flex items-center gap-2 text-sm font-semibold">
          <Paperclip className="size-4 text-primary" aria-hidden="true" />
          Anexos
        </h3>
        <p className="text-xs text-muted-foreground">
          {mode === "edit"
            ? `Arquivos vinculados ao registro. Novos arquivos são enviados para a pasta “${module.files_folder}” e vinculados automaticamente.`
            : `Arraste arquivos do computador ou da Central de Arquivos. Arquivos do computador são enviados para a pasta “${module.files_folder}” somente após salvar o registro.`}
        </p>
      </div>

      {canWrite && allowAdd ? (
        <FileDropZone
          onLocalFiles={attachments.addLocalFiles}
          onExistingFile={attachments.addExistingFile}
          disabled={attachments.busy}
          busy={attachments.busy}
        />
      ) : !canWrite ? (
        <p className="rounded-lg border border-dashed px-3 py-2 text-xs text-muted-foreground">
          Perfil somente leitura: é possível visualizar os arquivos vinculados, mas não anexar nem
          remover vínculos.
        </p>
      ) : null}

      {mode === "create" && createdRecordId === null && allowAdd && hasItems && (
        <p className="text-xs text-muted-foreground">
          Os arquivos do computador ficam pendentes até o registro ser criado. Cancelar o formulário
          não envia nenhum arquivo.
        </p>
      )}

      {attachments.feedback && (
        <div
          role="status"
          className="flex items-start gap-2 rounded-lg border border-success/40 bg-success/10 px-3 py-2 text-sm text-success"
        >
          <CheckCircle2 className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
          <p>{attachments.feedback}</p>
        </div>
      )}

      {attachments.busy && (
        <p role="status" className="flex items-center gap-2 text-xs font-medium text-info">
          <Loader2 className="size-3.5 animate-spin" aria-hidden="true" />
          Processando anexos...
        </p>
      )}

      <FileErrorAlert
        error={attachments.removeLinkError}
        fallback="Não foi possível remover o vínculo do arquivo."
      />

      {mode === "edit" && (
        <div className="space-y-2">
          <div className="flex items-center justify-between gap-2">
            <h4 className="text-sm font-medium">Arquivos vinculados</h4>
            {!attachments.linksPending && !attachments.linksError && (
              <Badge variant="outline">
                {attachments.links.length === 1
                  ? "1 arquivo"
                  : `${attachments.links.length} arquivos`}
              </Badge>
            )}
          </div>

          {attachments.linksPending ? (
            <div className="space-y-2" aria-hidden="true">
              {[0, 1].map((item) => (
                <div key={item} className="h-14 animate-pulse rounded-lg bg-muted" />
              ))}
              <span role="status" className="sr-only">
                Carregando arquivos vinculados...
              </span>
            </div>
          ) : attachments.linksError ? (
            <div className="space-y-2 rounded-lg border border-destructive/30 bg-destructive/5 p-3">
              <p className="text-xs text-destructive">
                {describeFileError(
                  attachments.linksError,
                  "Não foi possível carregar os arquivos vinculados.",
                )}
              </p>
              <Button
                type="button"
                variant="outline"
                size="sm"
                onClick={attachments.refetchLinks}
                disabled={attachments.linksFetching}
              >
                <RefreshCw
                  className={attachments.linksFetching ? "animate-spin" : undefined}
                  aria-hidden="true"
                />
                Tentar novamente
              </Button>
            </div>
          ) : attachments.links.length === 0 ? (
            <p className="rounded-lg border border-dashed px-3 py-4 text-center text-xs text-muted-foreground">
              Nenhum arquivo vinculado a este registro ainda.
            </p>
          ) : (
            <ul className="space-y-2" aria-label="Arquivos vinculados ao registro">
              {attachments.links.map((link) => {
                const file = storedFileFromLink(link);
                const removing = attachments.removingLinkId === link.id;

                return (
                  <li key={link.id} className="rounded-lg border p-2.5">
                    <div className="flex items-start gap-2.5">
                      <span className="mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-md bg-muted">
                        <FileTypeIcon mimeType={file.mime_type} className="size-4" />
                      </span>
                      <div className="min-w-0 flex-1 space-y-0.5">
                        <p className="break-words text-sm font-medium" title={file.name}>
                          {file.name}
                        </p>
                        <p className="text-xs text-muted-foreground">
                          {fileTypeLabel(file.mime_type)}
                          {file.size_bytes > 0 && ` · ${formatBytes(file.size_bytes)}`}
                          {link.created_at &&
                            ` · Anexado em ${formatFileDateTime(link.created_at)}`}
                        </p>
                      </div>
                      {canWrite && (
                        <Button
                          type="button"
                          variant="ghost"
                          size="sm"
                          className="shrink-0 text-destructive hover:text-destructive"
                          onClick={() => void attachments.removeLink(link)}
                          disabled={attachments.busy}
                          aria-label={`Remover vínculo de ${file.name}`}
                          title="Remover vínculo (o arquivo permanece na Central de Arquivos)"
                        >
                          {removing ? (
                            <Loader2 className="animate-spin" aria-hidden="true" />
                          ) : (
                            <Unlink aria-hidden="true" />
                          )}
                          Remover
                        </Button>
                      )}
                    </div>
                  </li>
                );
              })}
            </ul>
          )}
        </div>
      )}

      {hasItems && (
        <div className="space-y-2">
          <h4 className="text-sm font-medium">
            {mode === "create" ? "Arquivos selecionados" : "Novos anexos"}
          </h4>
          <ul
            className="max-h-64 space-y-2 overflow-y-auto pr-1"
            aria-label="Arquivos aguardando envio ou com falha"
          >
            {attachments.items.map((item) => {
              const name = attachmentName(item);
              const mimeType = attachmentMimeType(item);
              const sizeBytes = attachmentSizeBytes(item);
              const inProgress = isInProgress(item);
              const retryAvailable =
                item.status === "error" && canRetry && isRetryableAttachment(item);

              return (
                <li key={item.id} className="space-y-2 rounded-lg border p-2.5">
                  <div className="flex items-start gap-2.5">
                    <FileTypeIcon mimeType={mimeType} className="mt-0.5" />
                    <div className="min-w-0 flex-1 space-y-0.5">
                      <div className="flex flex-wrap items-center gap-1.5">
                        <p className="break-words text-sm font-medium" title={name}>
                          {name}
                        </p>
                        {item.kind === "existing" && (
                          <Badge variant="secondary">Central de Arquivos</Badge>
                        )}
                      </div>
                      <p className="text-xs text-muted-foreground">
                        {item.kind === "local" && item.mimeType === null
                          ? "Tipo não permitido"
                          : fileTypeLabel(mimeType)}{" "}
                        · {formatBytes(sizeBytes)}
                      </p>
                    </div>

                    <div className="flex shrink-0 flex-wrap items-center justify-end gap-1">
                      {item.status === "success" && (
                        <span className="flex items-center gap-1 text-xs font-medium text-success">
                          <CheckCircle2 className="size-4" aria-hidden="true" />
                          Anexado
                        </span>
                      )}
                      {item.status === "error" && (
                        <span className="flex items-center gap-1 text-xs font-medium text-destructive">
                          <CircleAlert className="size-4" aria-hidden="true" />
                          Falha
                        </span>
                      )}
                      {inProgress && (
                        <span className="flex items-center gap-1 text-xs font-medium text-info">
                          <Loader2 className="size-4 animate-spin" aria-hidden="true" />
                          {statusLabel(item, mode)}
                        </span>
                      )}
                      {item.status === "pending" && (
                        <span className="flex items-center gap-1 text-xs font-medium text-muted-foreground">
                          <Clock className="size-4" aria-hidden="true" />
                          {statusLabel(item, mode)}
                        </span>
                      )}

                      {!attachments.busy && item.status !== "success" && (
                        <>
                          {retryAvailable && retryEntityId && (
                            <Button
                              type="button"
                              variant="outline"
                              size="sm"
                              onClick={() => void attachments.retryItem(item.id, retryEntityId)}
                              aria-label={`Tentar novamente ${name}`}
                            >
                              Tentar novamente
                            </Button>
                          )}
                          <Button
                            type="button"
                            variant="ghost"
                            size="icon-sm"
                            className="size-7 text-muted-foreground hover:text-destructive"
                            onClick={() => attachments.removeItem(item.id)}
                            disabled={attachments.busy}
                            aria-label={`Remover ${name} da lista de anexos`}
                            title="Remover da lista"
                          >
                            <Trash2 className="size-3.5" aria-hidden="true" />
                          </Button>
                        </>
                      )}
                    </div>
                  </div>

                  {(item.status === "uploading" || item.status === "confirming") && (
                    <div
                      role="progressbar"
                      aria-label={`Progresso do envio de ${name}`}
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
        </div>
      )}
    </section>
  );
}
