import { useId, useRef, useState, type ChangeEvent, type DragEvent } from "react";
import { Loader2, Paperclip, Upload } from "lucide-react";

import { Button } from "@/components/ui/button";
import { hasWerpFileDragData, readWerpFileDrop, type WerpFileDragPayload } from "@/lib/file-drag";
import { ALLOWED_FILE_MIME_TYPES, formatBytes, MAX_UPLOAD_BYTES } from "@/lib/files";
import { cn } from "@/lib/utils";

export interface FileDropZoneProps {
  onLocalFiles: (files: File[]) => void;
  onExistingFile: (payload: WerpFileDragPayload) => void;
  disabled?: boolean;
  busy?: boolean;
  className?: string;
}

function transferHasFiles(dataTransfer: DataTransfer | null): boolean {
  if (!dataTransfer) return false;
  return Array.from(dataTransfer.types ?? []).includes("Files");
}

/**
 * Reusable drag-and-drop/file-picker area for attaching files to a module
 * record (WERP-038). Accepts external OS files (multiple) and internal files
 * dragged from the File Center (`application/x-werp-file`). The browser
 * default drop behavior is prevented so dropping outside the area never
 * navigates away from the app.
 */
export function FileDropZone({
  onLocalFiles,
  onExistingFile,
  disabled = false,
  busy = false,
  className,
}: FileDropZoneProps) {
  const inputId = useId();
  const helperId = useId();
  const inputRef = useRef<HTMLInputElement>(null);
  const dragDepth = useRef(0);
  const [dragActive, setDragActive] = useState(false);
  const isBlocked = disabled || busy;

  function handleDragEnter(event: DragEvent<HTMLDivElement>) {
    event.preventDefault();
    if (isBlocked) return;

    if (hasWerpFileDragData(event.dataTransfer) || transferHasFiles(event.dataTransfer)) {
      dragDepth.current += 1;
      setDragActive(true);
    }
  }

  function handleDragOver(event: DragEvent<HTMLDivElement>) {
    event.preventDefault();
    if (isBlocked) return;

    if (event.dataTransfer) {
      event.dataTransfer.dropEffect = "copy";
    }
  }

  function handleDragLeave(event: DragEvent<HTMLDivElement>) {
    event.preventDefault();
    if (isBlocked) return;

    dragDepth.current = Math.max(0, dragDepth.current - 1);
    if (dragDepth.current === 0) setDragActive(false);
  }

  function handleDrop(event: DragEvent<HTMLDivElement>) {
    event.preventDefault();
    event.stopPropagation();
    dragDepth.current = 0;
    setDragActive(false);
    if (isBlocked) return;

    const drop = readWerpFileDrop(event.dataTransfer);
    if (drop.kind === "internal") {
      onExistingFile(drop.payload);
      return;
    }
    if (drop.kind === "external") {
      onLocalFiles(drop.files);
    }
  }

  function handleFileInput(event: ChangeEvent<HTMLInputElement>) {
    const files = Array.from(event.target.files ?? []);
    event.target.value = "";
    if (files.length > 0) onLocalFiles(files);
  }

  return (
    <div
      role="group"
      aria-label="Anexar arquivos"
      aria-describedby={helperId}
      aria-busy={busy || undefined}
      className={cn(
        "rounded-lg border border-dashed p-4 transition-colors",
        dragActive
          ? "border-primary bg-primary/5 ring-2 ring-primary/20"
          : "border-input bg-muted/20",
        isBlocked && "opacity-60",
        className,
      )}
      onDragEnter={handleDragEnter}
      onDragOver={handleDragOver}
      onDragLeave={handleDragLeave}
      onDrop={handleDrop}
      data-dragging={dragActive || undefined}
      data-werp-file-dropzone="true"
    >
      <input
        ref={inputRef}
        id={inputId}
        type="file"
        multiple
        className="sr-only"
        accept={`${ALLOWED_FILE_MIME_TYPES.join(",")},.pdf,.png,.jpg,.jpeg`}
        onChange={handleFileInput}
        disabled={isBlocked}
        tabIndex={-1}
      />

      <div className="flex flex-col items-start gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div className="flex items-start gap-3">
          <span
            className={cn(
              "mt-0.5 flex size-9 shrink-0 items-center justify-center rounded-md",
              dragActive ? "bg-primary/15 text-primary" : "bg-muted text-muted-foreground",
            )}
          >
            <Paperclip className="size-4" aria-hidden="true" />
          </span>
          <div className="space-y-1">
            <p className="text-sm font-medium">
              {dragActive
                ? "Solte para anexar"
                : "Arraste arquivos aqui ou selecione do computador"}
            </p>
            <p id={helperId} className="text-xs text-muted-foreground">
              PDF, PNG ou JPG até {formatBytes(MAX_UPLOAD_BYTES)}. Você também pode arrastar
              arquivos da Central de Arquivos.
            </p>
          </div>
        </div>

        <Button
          type="button"
          variant="outline"
          size="sm"
          className="shrink-0"
          onClick={() => inputRef.current?.click()}
          disabled={isBlocked}
          aria-controls={inputId}
        >
          {busy ? (
            <Loader2 className="animate-spin" aria-hidden="true" />
          ) : (
            <Upload aria-hidden="true" />
          )}
          Escolher arquivos
        </Button>
      </div>

      <span className="sr-only" aria-live="polite">
        {dragActive
          ? "Solte os arquivos para anexar."
          : "Área de anexos. Aceita arquivos do computador ou arquivos arrastados da Central de Arquivos."}
      </span>
    </div>
  );
}
