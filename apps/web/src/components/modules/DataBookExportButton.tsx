import { FileDown, Loader2 } from "lucide-react";
import { useTranslation } from "react-i18next";

import { Button } from "@/components/ui/button";
import { useDataBookExport } from "@/hooks/useDataBook";
import { formatInteger } from "@/i18n/format";
import { ApiError } from "@/lib/api";
import { describeDataBookError } from "@/lib/data-book";
import { useAuthStore } from "@/store/auth-store";

export interface DataBookExportFeedback {
  type: "success" | "error";
  message: string;
}

export interface DataBookExportButtonProps {
  projectId: string;
  projectLabel: string;
  onFeedback: (feedback: DataBookExportFeedback | null) => void;
}

/**
 * Row action "Exportar Data Book" for the Projects/OS module (WERP-035).
 *
 * Available to all authenticated profiles (the Laravel route only requires
 * `view` on the project). While exporting, the button is disabled with a
 * spinner; on completion it reports how many PDFs were included/omitted from
 * the ZIP and any limit warnings, and handles auth errors by refreshing the
 * session.
 */
export function DataBookExportButton({
  projectId,
  projectLabel,
  onFeedback,
}: DataBookExportButtonProps) {
  const { t } = useTranslation();
  const { mutateAsync, isPending } = useDataBookExport();
  const refreshSession = useAuthStore((state) => state.refreshSession);

  async function handleExport(): Promise<void> {
    if (isPending) return;

    onFeedback(null);

    try {
      const result = await mutateAsync(projectId);
      const included = t("modules.dataBook.included", {
        count: result.includedFiles,
        value: formatInteger(result.includedFiles),
      });
      const omitted = t("modules.dataBook.omitted", {
        count: result.omittedFiles,
        value: formatInteger(result.omittedFiles),
      });
      const baseMessage = t("modules.dataBook.success", {
        project: projectLabel,
        included,
        omitted,
      });
      const message =
        result.warnings.length > 0
          ? t("modules.dataBook.successWithWarnings", {
              base: baseMessage,
              warnings: result.warnings.join(" "),
            })
          : baseMessage;

      onFeedback({ type: "success", message });
    } catch (error) {
      if (error instanceof ApiError && error.isUnauthenticated) {
        void refreshSession();
      }

      onFeedback({
        type: "error",
        message: describeDataBookError(error),
      });
    }
  }

  return (
    <Button
      type="button"
      variant="ghost"
      size="icon-sm"
      onClick={() => void handleExport()}
      disabled={isPending}
      aria-label={
        isPending
          ? t("modules.dataBook.exporting")
          : t("modules.dataBook.exportAria", { project: projectLabel })
      }
      title={isPending ? t("modules.dataBook.exporting") : t("modules.dataBook.exportTitle")}
      aria-busy={isPending || undefined}
    >
      {isPending ? (
        <Loader2 className="animate-spin" aria-hidden="true" />
      ) : (
        <FileDown aria-hidden="true" />
      )}
    </Button>
  );
}
