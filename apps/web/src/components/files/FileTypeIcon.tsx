import { File, FileImage, FileText } from "lucide-react";

import { fileKind } from "@/lib/files";
import { cn } from "@/lib/utils";

export interface FileTypeIconProps {
  mimeType: string;
  className?: string;
}

/** Ícone/coloração consistente por tipo de arquivo (PDF, imagem ou genérico). */
export function FileTypeIcon({ mimeType, className }: FileTypeIconProps) {
  const kind = fileKind(mimeType);
  const Icon = kind === "pdf" ? FileText : kind === "image" ? FileImage : File;
  const tone =
    kind === "pdf" ? "text-destructive" : kind === "image" ? "text-info" : "text-muted-foreground";

  return <Icon className={cn("size-4 shrink-0", tone, className)} aria-hidden="true" />;
}
