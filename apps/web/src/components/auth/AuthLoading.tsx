import { Loader2 } from "lucide-react";
import { useTranslation } from "react-i18next";

interface AuthLoadingProps {
  label?: string;
}

export function AuthLoading({ label }: AuthLoadingProps) {
  const { t } = useTranslation();
  const resolvedLabel = label ?? t("auth.loading.default");

  return (
    <div
      className="flex min-h-screen items-center justify-center bg-background px-4 text-foreground"
      role="status"
      aria-live="polite"
    >
      <div className="flex flex-col items-center gap-3 text-center">
        <Loader2 className="size-7 animate-spin text-primary" aria-hidden="true" />
        <p className="text-sm text-muted-foreground">{resolvedLabel}</p>
      </div>
    </div>
  );
}
