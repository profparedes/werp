import { ArrowLeft, ExternalLink, FileQuestion, Loader2, RefreshCw } from "lucide-react";
import { useTranslation } from "react-i18next";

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
 * Side file viewer using a temporary signed URL (`GET /api/files/{id}/url`).
 *
 * Embeds PDFs in `<iframe>`, images in `<img>`, and shows an external-link
 * fallback for unsupported types. Stacked above the attachments drawer via
 * `useUiStore.drawers` (higher z-index) and closes only itself, keeping the
 * record context open when going back.
 */
export function PdfPreviewDrawer({ file, onClose }: PdfPreviewDrawerProps) {
  const { t } = useTranslation();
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
            <span>{t("files.preview.temporaryUrlNote")}</span>
          </SheetDescription>
        </SheetHeader>

        <div className="relative min-h-0 flex-1 overflow-auto bg-muted/30">
          {signedUrlQuery.isPending ? (
            <div className="flex h-full flex-col items-center justify-center gap-2 p-6 text-sm text-muted-foreground">
              <Loader2 className="size-6 animate-spin text-primary" aria-hidden="true" />
              <p role="status">{t("files.preview.generatingLink")}</p>
            </div>
          ) : signedUrlQuery.isError ? (
            <div className="flex h-full flex-col items-center justify-center gap-3 p-6">
              <FileErrorAlert
                error={signedUrlQuery.error}
                fallback={t("files.errors.generatePreviewLink")}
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
                {t("common.retry")}
              </Button>
            </div>
          ) : !url ? (
            <div className="flex h-full flex-col items-center justify-center gap-2 p-6 text-center text-sm text-muted-foreground">
              <FileQuestion className="size-8" aria-hidden="true" />
              <p>{t("files.preview.noUrl")}</p>
            </div>
          ) : kind === "pdf" ? (
            <iframe
              title={t("files.preview.frameTitle", { name: file.name })}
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
                <p className="text-sm font-medium">{t("files.preview.unsupportedTitle")}</p>
                <p className="max-w-sm text-xs text-muted-foreground">
                  {t("files.preview.unsupportedDescription")}
                </p>
              </div>
            </div>
          )}
        </div>

        <SheetFooter className="flex-row flex-wrap items-center justify-between gap-2 border-t p-4">
          <p className="text-xs text-muted-foreground">{t("files.preview.footerNote")}</p>
          <div className="flex flex-wrap items-center gap-2">
            {url ? (
              <Button type="button" variant="outline" size="sm" asChild>
                <a href={url} target="_blank" rel="noopener noreferrer">
                  <ExternalLink aria-hidden="true" />
                  {t("files.actions.openNewTab")}
                </a>
              </Button>
            ) : (
              <Button type="button" variant="outline" size="sm" disabled>
                <ExternalLink aria-hidden="true" />
                {t("files.actions.openNewTab")}
              </Button>
            )}
            <Button type="button" variant="secondary" size="sm" onClick={onClose}>
              <ArrowLeft aria-hidden="true" />
              {t("files.preview.backToAttachments")}
            </Button>
          </div>
        </SheetFooter>
      </SheetContent>
    </Sheet>
  );
}
