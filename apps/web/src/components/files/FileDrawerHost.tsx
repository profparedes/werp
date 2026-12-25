import { useEffect } from "react";
import { useLocation } from "react-router";

import { FileAttachmentsDrawer } from "@/components/files/FileAttachmentsDrawer";
import { PdfPreviewDrawer } from "@/components/files/PdfPreviewDrawer";
import {
  FILE_ATTACHMENTS_DRAWER_TYPE,
  PDF_PREVIEW_DRAWER_TYPE,
  isFileAttachmentsDrawerPayload,
  isPdfPreviewDrawerPayload,
  openPdfPreviewDrawer,
} from "@/lib/file-drawers";
import { useUiStore } from "@/store/ui-store";

/**
 * Global host for file drawers (WERP-031) in the `useUiStore.drawers` stack.
 *
 * Mounted in `AppShell` so the stack is independent of the page: the
 * attachments drawer (`z-50`) stays mounted under `PdfPreviewDrawer` (`z-[60]`)
 * to preserve context when closing/going back. Navigating to another route
 * closes open file drawers.
 */
export function FileDrawerHost() {
  const drawers = useUiStore((state) => state.drawers);
  const closeDrawer = useUiStore((state) => state.closeDrawer);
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
              onPreview={openPdfPreviewDrawer}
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
