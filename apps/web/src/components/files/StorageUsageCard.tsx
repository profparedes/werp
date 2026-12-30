import { HardDrive } from "lucide-react";
import { useTranslation } from "react-i18next";

import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { formatInteger } from "@/i18n/format";
import { formatBytes } from "@/lib/files";
import { cn } from "@/lib/utils";
import { useAuthStore } from "@/store/auth-store";

/**
 * Tenant storage usage indicator (quota returned by `/api/auth/me`).
 *
 * Quota is reloaded after uploads/deletions via the auth store's
 * `refreshSession`, keeping the indicator in sync with `tenants.storage_*`.
 */
export function StorageUsageCard() {
  const { t } = useTranslation();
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
          {t("files.storage.title")}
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
              {t("files.storage.percent", { value: formatInteger(displayPercent) })}
            </span>
          )}
        </CardTitle>
      </CardHeader>
      <CardContent className="space-y-2 px-4">
        {hasLimit ? (
          <>
            <p className="text-xs text-muted-foreground">
              <span className="font-medium text-foreground">{formatBytes(used)}</span>{" "}
              {t("files.storage.ofLimit", { limit: formatBytes(limit) })}
            </p>
            <div
              role="progressbar"
              aria-label={t("files.storage.usageAria")}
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
                {t("files.storage.fullNotice")}
              </p>
            ) : isNearLimit ? (
              <p className="text-xs text-warning-foreground dark:text-warning">
                {t("files.storage.nearNotice")}
              </p>
            ) : null}
          </>
        ) : (
          <p className="text-xs text-muted-foreground">
            {t("files.storage.noLimit", { used: formatBytes(used) })}
          </p>
        )}
      </CardContent>
    </Card>
  );
}
