import { useEffect } from "react";
import { useLocation } from "react-router";

import { FileAttachmentsDrawer } from "@/components/files/FileAttachmentsDrawer";
import { PdfPreviewDrawer } from "@/components/files/PdfPreviewDrawer";
import {
  FILE_ATTACHMENTS_DRAWER_TYPE,
  PDF_PREVIEW_DRAWER_TYPE,
  isFileAttachmentsDrawerPayload,
  isPdfPreviewDrawerPayload,
} from "@/lib/file-drawers";
import { useUiStore } from "@/store/ui-store";

/**
 * Hospedeiro global das gavetas de arquivos (WERP-031) na pilha de
 * `useUiStore.drawers`.
 *
 * Renderizar no `AppShell` mantém a pilha independente da página: a gaveta de
 * anexos (`z-50`) permanece montada quando o `PdfPreviewDrawer` (`z-[60]`) é
 * empilhado por cima, preservando o contexto ao fechar/voltar. Ao navegar para
 * outra rota, as gavetas de arquivos abertas são fechadas.
 */
export function FileDrawerHost() {
  const drawers = useUiStore((state) => state.drawers);
  const closeDrawer = useUiStore((state) => state.closeDrawer);
  const pushDrawer = useUiStore((state) => state.pushDrawer);
  const { pathname } = useLocation();

  useEffect(
    () => () => {
      const store = useUiStore.getState();
      for (const drawer of store.drawers) {
        if (
          drawer.type === FILE_ATTACHMENTS_DRAWER_TYPE ||
          drawer.type === PDF_PREVIEW_DRAWER_TYPE
        ) {
          store.closeDrawer(drawer.id);
        }
      }
    },
    [pathname],
  );

  function openPreview(file: Parameters<typeof PdfPreviewDrawer>[0]["file"]) {
    const store = useUiStore.getState();

    for (const drawer of store.drawers) {
      if (drawer.type === PDF_PREVIEW_DRAWER_TYPE) store.closeDrawer(drawer.id);
    }

    pushDrawer({ type: PDF_PREVIEW_DRAWER_TYPE, payload: { file } });
  }

  return (
    <>
      {drawers.map((entry) => {
        if (
          entry.type === FILE_ATTACHMENTS_DRAWER_TYPE &&
          isFileAttachmentsDrawerPayload(entry.payload)
        ) {
          return (
            <FileAttachmentsDrawer
              key={entry.id}
              moduleKey={entry.payload.moduleKey}
              moduleLabel={entry.payload.moduleLabel}
              moduleSingularLabel={entry.payload.moduleSingularLabel}
              recordId={entry.payload.recordId}
              recordLabel={entry.payload.recordLabel}
              canWrite={entry.payload.canWrite}
              onClose={() => closeDrawer(entry.id)}
              onPreview={openPreview}
            />
          );
        }

        if (entry.type === PDF_PREVIEW_DRAWER_TYPE && isPdfPreviewDrawerPayload(entry.payload)) {
          return (
            <PdfPreviewDrawer
              key={entry.id}
              file={entry.payload.file}
              onClose={() => closeDrawer(entry.id)}
            />
          );
        }

        return null;
      })}
    </>
  );
}
