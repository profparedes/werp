import { useState } from "react";
import type { ModuleKey } from "@werp/shared-types";
import {
  CheckCircle2,
  CircleAlert,
  Eye,
  Paperclip,
  Plus,
  RefreshCw,
  Unlink,
} from "lucide-react";

import { ConfirmDeleteDialog } from "@/components/files/ConfirmDeleteDialog";
import { FileErrorAlert } from "@/components/files/FileErrorAlert";
import { FilePickerModal } from "@/components/files/FilePickerModal";
import { FileTypeIcon } from "@/components/files/FileTypeIcon";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import {
  Sheet,
  SheetContent,
  SheetDescription,
  SheetFooter,
  SheetHeader,
  SheetTitle,
} from "@/components/ui/sheet";
import { useFileLinkMutations, useFileLinks } from "@/hooks/useFileLinks";
import {
  describeFileError,
  fileTypeLabel,
  formatBytes,
  formatFileDateTime,
  storedFileFromLink,
  type FileLinkItem,
  type StoredFileItem,
} from "@/lib/files";

const EMPTY_LINKS: FileLinkItem[] = [];

export interface FileAttachmentsDrawerProps {
  moduleKey: ModuleKey;
  moduleLabel: string;
  moduleSingularLabel: string;
  recordId: string;
  recordLabel: string;
  canWrite: boolean;
  onClose: () => void;
  onPreview: (file: StoredFileItem) => void;
}

/**
 * Gaveta lateral de anexos de um registro de módulo (WERP-031).
 *
 * Lista os vínculos (`GET /api/file-links?entity_type=&entity_id=`), permite
 * visualizar arquivos (abrindo o `PdfPreviewDrawer` empilhado), anexar
 * arquivo existente/novo via `FilePickerModal` e remover o vínculo sem apagar
 * o arquivo da Central de Arquivos. Perfis somente leitura veem/baixam, mas não
 * anexam nem removem vínculos.
 */
export function FileAttachmentsDrawer({
  moduleKey,
  moduleLabel,
  moduleSingularLabel,
  recordId,
  recordLabel,
  canWrite,
  onClose,
  onPreview,
}: FileAttachmentsDrawerProps) {
  const linksQuery = useFileLinks(moduleKey, recordId);
  const { remove: removeLink } = useFileLinkMutations(moduleKey, recordId);

  const [pickerOpen, setPickerOpen] = useState(false);
  const [removeTarget, setRemoveTarget] = useState<FileLinkItem | null>(null);
  const [feedback, setFeedback] = useState<string | null>(null);

  const links = linksQuery.data ?? EMPTY_LINKS;
  const linkedFileIds = links.map((link) => link.file_id);
  const pendingRemoval = removeLink.isPending;

  function openPicker() {
    setFeedback(null);
    setPickerOpen(true);
  }

  function openRemove(link: FileLinkItem) {
    removeLink.reset();
    setFeedback(null);
    setRemoveTarget(link);
  }

  function closeRemove() {
    if (pendingRemoval) return;
    setRemoveTarget(null);
    removeLink.reset();
  }

  function confirmRemove() {
    if (!removeTarget) return;

    const target = removeTarget;
    const fileName = storedFileFromLink(target).name;

    removeLink.mutate(target.id, {
      onSuccess: () => {
        setRemoveTarget(null);
        setFeedback(
          `Vínculo de "${fileName}" removido. O arquivo permanece na Central de Arquivos.`,
        );
      },
    });
  }

  function handlePreview(file: StoredFileItem) {
    setFeedback(null);
    onPreview(file);
  }

  return (
    <>
      <Sheet
        open
        onOpenChange={(next) => {
          if (!next && (pickerOpen || removeTarget || pendingRemoval)) return;
          if (!next) onClose();
        }}
      >
        <SheetContent side="right" className="w-full gap-0 p-0 sm:max-w-lg">
          <SheetHeader className="border-b pr-12">
            <SheetTitle className="flex items-center gap-2">
              <Paperclip className="size-4 text-primary" aria-hidden="true" />
              Anexos
            </SheetTitle>
            <SheetDescription>
              Arquivos vinculados a{" "}
              <span className="font-medium text-foreground">
                {moduleSingularLabel} {recordLabel}
              </span>
              .
            </SheetDescription>
          </SheetHeader>

          <div className="min-h-0 flex-1 space-y-3 overflow-y-auto px-4 py-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <Badge variant="secondary">{moduleLabel}</Badge>
              {!linksQuery.isPending && !linksQuery.isError && (
                <span className="text-xs text-muted-foreground">
                  {links.length === 1 ? "1 arquivo anexado" : `${links.length} arquivos anexados`}
                </span>
              )}
            </div>

            {feedback && (
              <div
                role="status"
                className="flex items-start gap-2 rounded-lg border border-success/40 bg-success/10 px-3 py-2 text-sm text-success"
              >
                <CheckCircle2 className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                <p>{feedback}</p>
              </div>
            )}

            {removeLink.error && !removeTarget && (
              <FileErrorAlert
                error={removeLink.error}
                fallback="Não foi possível remover o vínculo do arquivo."
              />
            )}

            {linksQuery.isPending ? (
              <div className="space-y-2" aria-hidden="true">
                {[0, 1, 2].map((item) => (
                  <div key={item} className="h-20 animate-pulse rounded-lg bg-muted" />
                ))}
                <span role="status" className="sr-only">
                  Carregando anexos...
                </span>
              </div>
            ) : linksQuery.isError ? (
              <div className="space-y-3 rounded-lg border border-destructive/30 bg-destructive/5 p-3">
                <div className="flex items-start gap-2 text-sm text-destructive">
                  <CircleAlert className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                  <div className="space-y-0.5">
                    <p className="font-medium">Não foi possível carregar os anexos</p>
                    <p className="text-xs">
                      {describeFileError(
                        linksQuery.error,
                        "Verifique a conexão e tente novamente.",
                      )}
                    </p>
                  </div>
                </div>
                <Button
                  type="button"
                  variant="outline"
                  size="sm"
                  onClick={() => void linksQuery.refetch()}
                  disabled={linksQuery.isFetching}
                >
                  <RefreshCw
                    className={linksQuery.isFetching ? "animate-spin" : undefined}
                    aria-hidden="true"
                  />
                  Tentar novamente
                </Button>
              </div>
            ) : links.length === 0 ? (
              <div className="flex flex-col items-center justify-center gap-2 rounded-lg border border-dashed px-4 py-10 text-center">
                <span className="flex size-10 items-center justify-center rounded-full bg-muted text-muted-foreground">
                  <Paperclip className="size-5" aria-hidden="true" />
                </span>
                <p className="text-sm font-medium">Nenhum arquivo anexado</p>
                <p className="max-w-xs text-xs text-muted-foreground">
                  {canWrite
                    ? "Use “Anexar arquivo” para vincular um arquivo já existente na Central de Arquivos ou enviar um novo."
                    : "Este registro ainda não possui arquivos vinculados."}
                </p>
              </div>
            ) : (
              <ul className="space-y-2" aria-label="Arquivos vinculados ao registro">
                {links.map((link) => {
                  const file = storedFileFromLink(link);

                  return (
                    <li key={link.id} className="rounded-lg border p-3">
                      <div className="flex items-start gap-3">
                        <span className="flex size-9 shrink-0 items-center justify-center rounded-md bg-muted">
                          <FileTypeIcon mimeType={file.mime_type} className="size-4.5" />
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
                      </div>

                      <div className="mt-2 flex flex-wrap justify-end gap-1">
                        <Button
                          type="button"
                          variant="outline"
                          size="sm"
                          onClick={() => handlePreview(file)}
                          aria-label={`Visualizar ${file.name}`}
                        >
                          <Eye aria-hidden="true" />
                          Visualizar
                        </Button>
                        {canWrite && (
                          <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            className="text-destructive hover:text-destructive"
                            onClick={() => openRemove(link)}
                            aria-label={`Remover vínculo de ${file.name}`}
                          >
                            <Unlink aria-hidden="true" />
                            Remover vínculo
                          </Button>
                        )}
                      </div>
                    </li>
                  );
                })}
              </ul>
            )}
          </div>

          <SheetFooter className="border-t">
            {canWrite ? (
              <Button type="button" onClick={openPicker} className="w-full">
                <Plus aria-hidden="true" />
                Anexar arquivo
              </Button>
            ) : (
              <p className="text-xs text-muted-foreground">
                Perfil somente leitura: é possível visualizar e baixar os arquivos, mas não anexar
                nem remover vínculos.
              </p>
            )}
          </SheetFooter>
        </SheetContent>
      </Sheet>

      {pickerOpen && (
        <FilePickerModal
          entityType={moduleKey}
          entityId={recordId}
          recordLabel={recordLabel}
          linkedFileIds={linkedFileIds}
          onClose={() => setPickerOpen(false)}
          onLinked={(count) => {
            setFeedback(
              count === 1
                ? "1 arquivo anexado ao registro."
                : `${count} arquivos anexados ao registro.`,
            );
          }}
        />
      )}

      {removeTarget && (
        <ConfirmDeleteDialog
          title="Remover vínculo?"
          description={`O arquivo "${storedFileFromLink(removeTarget).name}" deixará de estar vinculado a ${moduleSingularLabel.toLowerCase()} ${recordLabel}, mas continuará disponível na Central de Arquivos.`}
          confirmLabel="Remover vínculo"
          isPending={pendingRemoval}
          error={removeLink.error}
          onClose={closeRemove}
          onConfirm={confirmRemove}
        />
      )}
    </>
  );
}
