import { CircleAlert, Loader2, Paperclip } from "lucide-react";
import { useTranslation } from "react-i18next";

import { Button } from "@/components/ui/button";
import { formatInteger } from "@/i18n/format";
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
  const { t } = useTranslation();

  const accessibleLabel = isPending
    ? t("files.attachments.loadingAria", { record: recordLabel })
    : isError
      ? t("files.attachments.errorAria", { record: recordLabel })
      : t("files.attachments.countAria", {
          record: recordLabel,
          count,
          value: formatInteger(count),
        });

  return (
    <Button
      type="button"
      variant="ghost"
      size="sm"
      onClick={onClick}
      aria-label={accessibleLabel}
      title={isError ? t("files.attachments.openErrorTitle") : t("files.attachments.openAria")}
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
      {!isPending && !isError && (
        <span className="text-xs tabular-nums">{formatInteger(count)}</span>
      )}
    </Button>
  );
}
