import { FileDown, Loader2 } from "lucide-react";

import { Button } from "@/components/ui/button";
import { useDataBookExport } from "@/hooks/useDataBook";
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
  const { mutateAsync, isPending } = useDataBookExport();
  const refreshSession = useAuthStore((state) => state.refreshSession);

  async function handleExport(): Promise<void> {
    if (isPending) return;

    onFeedback(null);

    try {
      const result = await mutateAsync(projectId);
      const summary = [
        `${result.includedFiles} PDF(s) incluído(s) no ZIP`,
        result.omittedFiles > 0
          ? `${result.omittedFiles} PDF(s) fora do ZIP com link assinado no manifesto`
          : "nenhum PDF omitido",
      ].join(", ");

      const warningText =
        result.warnings.length > 0 ? ` Atenção: ${result.warnings.join(" ")}` : "";

      onFeedback({
        type: "success",
        message: `Data Book de ${projectLabel} exportado (${summary}).${warningText}`,
      });
    } catch (error) {
      if (error instanceof ApiError && error.isUnauthenticated) {
        void refreshSession();
      }

      onFeedback({
        type: "error",
        message: describeDataBookError(error, "Não foi possível exportar o Data Book."),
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
      aria-label={isPending ? "Exportando Data Book..." : `Exportar Data Book de ${projectLabel}`}
      title={isPending ? "Exportando Data Book..." : "Exportar Data Book"}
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
