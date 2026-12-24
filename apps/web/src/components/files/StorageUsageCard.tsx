import { HardDrive } from "lucide-react";

import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { formatBytes } from "@/lib/files";
import { cn } from "@/lib/utils";
import { useAuthStore } from "@/store/auth-store";

/**
 * Indicador de uso de armazenamento do tenant (cota retornada em `/api/auth/me`).
 *
 * A cota é recarregada após uploads/exclusões via `refreshSession` do store de
 * autenticação, mantendo o indicador sincronizado com `tenants.storage_*`.
 */
export function StorageUsageCard() {
  const tenant = useAuthStore((state) => state.tenant);

  if (!tenant) return null;

  const used = Math.max(0, tenant.storage_used_bytes);
  const limit = Math.max(0, tenant.storage_limit_bytes);
  const hasLimit = limit > 0;
  const rawPercent = hasLimit ? (used / limit) * 100 : 0;
  const barPercent = Math.min(100, Math.max(0, rawPercent));
  const displayPercent = hasLimit ? Math.round(rawPercent) : null;
  const isFull = hasLimit && used >= limit;
  const isNearLimit = hasLimit && rawPercent >= 80 && !isFull;

  return (
    <Card className="w-full gap-3 py-4 lg:max-w-sm">
      <CardHeader className="px-4">
        <CardTitle className="flex items-center gap-2 text-sm">
          <HardDrive className="size-4 text-primary" aria-hidden="true" />
          Armazenamento
          {displayPercent !== null && (
            <span
              className={cn(
                "ml-auto text-xs font-medium",
                isFull
                  ? "text-destructive"
                  : isNearLimit
                    ? "text-warning-foreground dark:text-warning"
                    : "text-muted-foreground",
              )}
            >
              {displayPercent}%
            </span>
          )}
        </CardTitle>
      </CardHeader>
      <CardContent className="space-y-2 px-4">
        {hasLimit ? (
          <>
            <p className="text-xs text-muted-foreground">
              <span className="font-medium text-foreground">{formatBytes(used)}</span> de{" "}
              {formatBytes(limit)}
            </p>
            <div
              role="progressbar"
              aria-label="Uso de armazenamento do tenant"
              aria-valuemin={0}
              aria-valuemax={100}
              aria-valuenow={Math.round(barPercent)}
              className="h-2 w-full overflow-hidden rounded-full bg-muted"
            >
              <div
                className={cn(
                  "h-full rounded-full transition-all",
                  isFull ? "bg-destructive" : isNearLimit ? "bg-warning" : "bg-primary",
                )}
                style={{ width: `${barPercent}%` }}
              />
            </div>
            {isFull ? (
              <p className="text-xs font-medium text-destructive">
                Cota atingida — novos uploads serão bloqueados. Exclua arquivos para liberar espaço.
              </p>
            ) : isNearLimit ? (
              <p className="text-xs text-warning-foreground dark:text-warning">
                Uso próximo do limite de armazenamento.
              </p>
            ) : null}
          </>
        ) : (
          <p className="text-xs text-muted-foreground">
            {formatBytes(used)} utilizados. Limite de armazenamento não informado.
          </p>
        )}
      </CardContent>
    </Card>
  );
}
