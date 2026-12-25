import { CircleAlert, Loader2, Paperclip } from "lucide-react";

import { Button } from "@/components/ui/button";
import { cn } from "@/lib/utils";

export interface AttachmentCountButtonProps {
  count: number;
  isPending: boolean;
  isError: boolean;
  recordLabel: string;
  onClick: () => void;
}

/**
 * Compact attachment trigger for module table rows (WERP-031).
 *
 * Shows the record's link count; during loading displays a spinner and, on
 * error, an alert icon (clicking still opens the drawer's error state).
 */
export function AttachmentCountButton({
  count,
  isPending,
  isError,
  recordLabel,
  onClick,
}: AttachmentCountButtonProps) {
  const accessibleLabel = isPending
    ? `Carregando anexos de ${recordLabel}`
    : isError
      ? `Anexos de ${recordLabel}: contagem indisponível`
      : `Anexos de ${recordLabel}: ${count} ${count === 1 ? "arquivo" : "arquivos"}`;

  return (
    <Button
      type="button"
      variant="ghost"
      size="sm"
      onClick={onClick}
      aria-label={accessibleLabel}
      title={isError ? "Abrir anexos (falha ao carregar contagem)" : "Abrir anexos"}
      className={cn(
        "h-8 gap-1.5 px-2 text-muted-foreground hover:text-foreground",
        count > 0 && "text-primary",
      )}
    >
      {isPending ? (
        <Loader2 className="animate-spin" aria-hidden="true" />
      ) : isError ? (
        <CircleAlert className="text-destructive" aria-hidden="true" />
      ) : (
        <Paperclip aria-hidden="true" />
      )}
      {!isPending && !isError && <span className="text-xs tabular-nums">{count}</span>}
    </Button>
  );
}
