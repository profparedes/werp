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
 * Ação de linha "Exportar Data Book" do módulo Projetos/OS (WERP-035).
 *
 * Fica disponível para todos os perfis autenticados (a rota Laravel exige
 * apenas `view` no projeto). Durante a exportação o botão fica desabilitado
 * com spinner; ao concluir, informa quantos PDFs entraram/ficaram fora do ZIP
 * e os avisos de limite, e trata erro de autenticação recarregando a sessão.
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
