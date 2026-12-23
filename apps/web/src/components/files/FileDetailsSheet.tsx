import { useState } from "react";
import { Eye, ExternalLink, Loader2, Pencil, Trash2 } from "lucide-react";

import { FileErrorAlert } from "@/components/files/FileErrorAlert";
import { FileLinkedRecordsSection } from "@/components/files/FileLinkedRecordsSection";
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
import { openPdfPreviewDrawer } from "@/lib/file-drawers";
import {
  filesApi,
  fileTypeLabel,
  formatBytes,
  formatFileDateTime,
  getFolderLabel,
  type Folder,
  type StoredFileItem,
} from "@/lib/files";

export interface FileDetailsSheetProps {
  file: StoredFileItem;
  folders: Folder[];
  canWrite: boolean;
  onClose: () => void;
  onRename: (file: StoredFileItem) => void;
  onDelete: (file: StoredFileItem) => void;
}

/**
 * Detalhes do arquivo selecionado na listagem (gaveta lateral).
 *
 * Exibe metadados, pré-visualização embutida via `PdfPreviewDrawer` (pilha
 * global de drawers), abertura em nova aba com URL assinada temporária e a
 * seção "Vinculado a" (WERP-032) com os registros vinculados, atalhos para
 * abri-los e gestão de vínculos pelo lado do arquivo.
 */
export function FileDetailsSheet({
  file,
  folders,
  canWrite,
  onClose,
  onRename,
  onDelete,
}: FileDetailsSheetProps) {
  const [opening, setOpening] = useState(false);
  const [openError, setOpenError] = useState<unknown>(null);

  async function handleOpen() {
    if (opening) return;

    setOpenError(null);
    const popup = window.open("", "_blank");

    if (!popup) {
      setOpenError(
        new Error(
          "Não foi possível abrir uma nova aba. Permita pop-ups para este site e tente novamente.",
        ),
      );
      return;
    }

    popup.opener = null;
    setOpening(true);

    try {
      const response = await filesApi.signedUrl(file.id);
      popup.location.href = response.data.url;
    } catch (error) {
      popup.close();
      setOpenError(error);
    } finally {
      setOpening(false);
    }
  }

  return (
    <Sheet
      open
      onOpenChange={(next) => {
        if (!next) onClose();
      }}
    >
      <SheetContent side="right" className="w-full overflow-y-auto sm:max-w-lg">
        <SheetHeader>
          <SheetTitle>Detalhes do arquivo</SheetTitle>
          <SheetDescription>
            Metadados, pré-visualização e registros vinculados ao arquivo armazenado.
          </SheetDescription>
        </SheetHeader>

        <div className="space-y-5 px-4">
          <div className="flex items-start gap-3 rounded-lg border bg-muted/30 p-3">
            <span className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-background shadow-xs">
              <FileTypeIcon mimeType={file.mime_type} className="size-5" />
            </span>
            <div className="min-w-0 space-y-1">
              <p className="break-words text-sm font-semibold">{file.name}</p>
              <Badge variant="outline">{fileTypeLabel(file.mime_type)}</Badge>
            </div>
          </div>

          <dl className="grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-2 text-sm">
            <dt className="text-muted-foreground">Tipo</dt>
            <dd>{fileTypeLabel(file.mime_type)}</dd>

            <dt className="text-muted-foreground">Tamanho</dt>
            <dd>{formatBytes(file.size_bytes)}</dd>

            <dt className="text-muted-foreground">Pasta</dt>
            <dd className="break-words">{getFolderLabel(folders, file.folder_id)}</dd>

            <dt className="text-muted-foreground">Enviado em</dt>
            <dd>{formatFileDateTime(file.created_at)}</dd>

            <dt className="text-muted-foreground">Atualizado em</dt>
            <dd>{formatFileDateTime(file.updated_at)}</dd>

            <dt className="text-muted-foreground">ID</dt>
            <dd className="font-mono text-xs break-all text-muted-foreground">{file.id}</dd>
          </dl>

          <div className="space-y-2">
            <Button type="button" onClick={() => openPdfPreviewDrawer(file)} className="w-full">
              <Eye aria-hidden="true" />
              Pré-visualizar
            </Button>
            <Button
              type="button"
              variant="outline"
              onClick={() => void handleOpen()}
              disabled={opening}
              className="w-full"
            >
              {opening ? (
                <Loader2 className="animate-spin" aria-hidden="true" />
              ) : (
                <ExternalLink aria-hidden="true" />
              )}
              {opening ? "Gerando link..." : "Abrir em nova aba"}
            </Button>
            <p className="text-xs text-muted-foreground">
              Pré-visualize PDFs e imagens na própria tela ou abra o arquivo em uma nova aba com
              link assinado que expira em 15 minutos.
            </p>
          </div>

          <FileErrorAlert
            error={openError}
            fallback="Não foi possível gerar o link de visualização."
          />

          <FileLinkedRecordsSection file={file} canWrite={canWrite} />
        </div>

        {canWrite && (
          <SheetFooter className="gap-2">
            <Button
              type="button"
              variant="outline"
              className="w-full"
              onClick={() => onRename(file)}
            >
              <Pencil aria-hidden="true" />
              Renomear ou mover
            </Button>
            <Button
              type="button"
              variant="destructive"
              className="w-full"
              onClick={() => onDelete(file)}
            >
              <Trash2 aria-hidden="true" />
              Excluir arquivo
            </Button>
          </SheetFooter>
        )}
      </SheetContent>
    </Sheet>
  );
}
