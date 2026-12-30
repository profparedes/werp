import { CircleAlert } from "lucide-react";
import { useTranslation } from "react-i18next";

import { formatBytes, getStorageQuotaStatus } from "@/lib/files";
import { cn } from "@/lib/utils";
import { useAuthStore } from "@/store/auth-store";

export interface StorageQuotaNoticeProps {
  className?: string;
}

/**
 * Storage quota notice for upload flows (File Center and
 * `FilePickerModal`/attachments). Shows a clear alert when the quota is full or
 * near the limit, using updated data from `GET /api/auth/me`.
 */
export function StorageQuotaNotice({ className }: StorageQuotaNoticeProps) {
  const { t } = useTranslation();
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
            {t("files.quota.fullTitle", {
              used: formatBytes(quota.usedBytes),
              limit: formatBytes(quota.limitBytes),
            })}
          </p>
          <p className="text-xs">{t("files.quota.fullDescription")}</p>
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
        {t("files.quota.nearLimit", {
          available: formatBytes(quota.availableBytes),
          limit: formatBytes(quota.limitBytes),
        })}
      </p>
    </div>
  );
}
