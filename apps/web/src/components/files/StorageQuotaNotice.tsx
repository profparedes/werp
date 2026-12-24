import { CircleAlert } from "lucide-react";

import { formatBytes, getStorageQuotaStatus } from "@/lib/files";
import { cn } from "@/lib/utils";
import { useAuthStore } from "@/store/auth-store";

export interface StorageQuotaNoticeProps {
  className?: string;
}

/**
 * Aviso de cota de armazenamento para fluxos de upload (Central de Arquivos e
 * `FilePickerModal`/anexos). Exibe alerta claro quando a cota está atingida ou
 * próxima do limite, usando os dados atualizados de `GET /api/auth/me`.
 */
export function StorageQuotaNotice({ className }: StorageQuotaNoticeProps) {
  const tenant = useAuthStore((state) => state.tenant);
  const quota = getStorageQuotaStatus(tenant);

  if (!quota.hasLimit || (!quota.isFull && !quota.isNearLimit)) return null;

  if (quota.isFull) {
    return (
      <div
        role="alert"
        className={cn(
          "flex items-start gap-2 rounded-lg border border-destructive/40 bg-destructive/10 px-3 py-2 text-sm text-destructive",
          className,
        )}
      >
        <CircleAlert className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
        <div className="space-y-0.5">
          <p className="font-medium">
            Cota de armazenamento atingida ({formatBytes(quota.usedBytes)} de{" "}
            {formatBytes(quota.limitBytes)}).
          </p>
          <p className="text-xs">
            Exclua arquivos para liberar espaço antes de enviar novos arquivos.
          </p>
        </div>
      </div>
    );
  }

  return (
    <div
      role="status"
      className={cn(
        "flex items-start gap-2 rounded-lg border border-warning/40 bg-warning/10 px-3 py-2 text-sm text-warning-foreground dark:text-warning",
        className,
      )}
    >
      <CircleAlert className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
      <p className="text-xs">
        Uso próximo do limite de armazenamento: {formatBytes(quota.availableBytes)} disponíveis de{" "}
        {formatBytes(quota.limitBytes)}.
      </p>
    </div>
  );
}
