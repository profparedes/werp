import { ArrowLeft, ExternalLink, FileQuestion, Loader2, RefreshCw } from "lucide-react";

import { FileErrorAlert } from "@/components/files/FileErrorAlert";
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
import { useFileSignedUrl } from "@/hooks/useFiles";
import { fileKind, fileTypeLabel, formatBytes } from "@/lib/files";

export interface PdfPreviewDrawerProps {
  file: {
    id: string;
    name: string;
    mime_type: string;
    size_bytes?: number;
  };
  onClose: () => void;
}

/**
 * Visualizador lateral de arquivos usando URL assinada temporária
 * (`GET /api/files/{id}/url`).
 *
 * PDFs são embutidos em `<iframe>`, imagens em `<img>` e tipos não suportados
 * mostram um fallback com link externo. A gaveta é empilhada sobre a gaveta de
 * anexos via `useUiStore.drawers` (maior z-index), fechando apenas a si mesma
 * para manter o contexto da linha/registro aberto ao voltar.
 */
export function PdfPreviewDrawer({ file, onClose }: PdfPreviewDrawerProps) {
  const signedUrlQuery = useFileSignedUrl(file.id);
  const url = signedUrlQuery.data?.url ?? null;
  const kind = fileKind(file.mime_type);

  return (
    <Sheet
      open
      onOpenChange={(next) => {
        if (!next) onClose();
      }}
    >
      <SheetContent
        side="right"
        overlayClassName="z-[60]"
        className="z-[60] w-full gap-0 overflow-hidden p-0 sm:max-w-4xl"
      >
        <SheetHeader className="border-b pr-12">
          <SheetTitle className="break-words">{file.name}</SheetTitle>
          <SheetDescription className="flex flex-wrap items-center gap-2">
            <Badge variant="outline">{fileTypeLabel(file.mime_type)}</Badge>
            {typeof file.size_bytes === "number" && file.size_bytes > 0 && (
              <span>{formatBytes(file.size_bytes)}</span>
            )}
            <span>Pré-visualização com URL assinada temporária.</span>
          </SheetDescription>
        </SheetHeader>

        <div className="relative min-h-0 flex-1 overflow-auto bg-muted/30">
          {signedUrlQuery.isPending ? (
            <div className="flex h-full flex-col items-center justify-center gap-2 p-6 text-sm text-muted-foreground">
              <Loader2 className="size-6 animate-spin text-primary" aria-hidden="true" />
              <p role="status">Gerando link seguro do arquivo...</p>
            </div>
          ) : signedUrlQuery.isError ? (
            <div className="flex h-full flex-col items-center justify-center gap-3 p-6">
              <FileErrorAlert
                error={signedUrlQuery.error}
                fallback="Não foi possível gerar o link de visualização."
              />
              <Button
                type="button"
                variant="outline"
                size="sm"
                onClick={() => void signedUrlQuery.refetch()}
                disabled={signedUrlQuery.isFetching}
              >
                <RefreshCw
                  className={signedUrlQuery.isFetching ? "animate-spin" : undefined}
                  aria-hidden="true"
                />
                Tentar novamente
              </Button>
            </div>
          ) : !url ? (
            <div className="flex h-full flex-col items-center justify-center gap-2 p-6 text-center text-sm text-muted-foreground">
              <FileQuestion className="size-8" aria-hidden="true" />
              <p>Não foi possível obter a URL assinada deste arquivo.</p>
            </div>
          ) : kind === "pdf" ? (
            <iframe
              title={`Pré-visualização de ${file.name}`}
              src={`${url}#view=FitH`}
              className="absolute inset-0 h-full w-full border-0 bg-white"
            />
          ) : kind === "image" ? (
            <div className="flex min-h-full items-center justify-center p-4">
              <img
                src={url}
                alt={file.name}
                className="max-h-full max-w-full rounded-md bg-background object-contain shadow-sm"
              />
            </div>
          ) : (
            <div className="flex h-full flex-col items-center justify-center gap-3 p-6 text-center">
              <span className="flex size-12 items-center justify-center rounded-full bg-muted text-muted-foreground">
                <FileQuestion className="size-6" aria-hidden="true" />
              </span>
              <div className="space-y-1">
                <p className="text-sm font-medium">Pré-visualização não suportada</p>
                <p className="max-w-sm text-xs text-muted-foreground">
                  Este tipo de arquivo não pode ser exibido embutido. Use o link externo para
                  abri-lo em uma nova aba.
                </p>
              </div>
            </div>
          )}
        </div>

        <SheetFooter className="flex-row flex-wrap items-center justify-between gap-2 border-t p-4">
          <p className="text-xs text-muted-foreground">
            O link assinado é temporário (expira em 15 minutos).
          </p>
          <div className="flex flex-wrap items-center gap-2">
            {url ? (
              <Button type="button" variant="outline" size="sm" asChild>
                <a href={url} target="_blank" rel="noopener noreferrer">
                  <ExternalLink aria-hidden="true" />
                  Abrir em nova aba
                </a>
              </Button>
            ) : (
              <Button type="button" variant="outline" size="sm" disabled>
                <ExternalLink aria-hidden="true" />
                Abrir em nova aba
              </Button>
            )}
            <Button type="button" variant="secondary" size="sm" onClick={onClose}>
              <ArrowLeft aria-hidden="true" />
              Voltar aos anexos
            </Button>
          </div>
        </SheetFooter>
      </SheetContent>
    </Sheet>
  );
}
