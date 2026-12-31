import type { ReactNode } from "react";
import type { LucideIcon } from "lucide-react";
import { ArrowLeft, CircleAlert, PowerOff, RefreshCw, SearchX, Settings2 } from "lucide-react";
import { useTranslation } from "react-i18next";
import { Link, useParams } from "react-router";

import { ModuleWorkspace } from "@/components/modules/ModuleWorkspace";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { useDocumentTitle } from "@/hooks/useDocumentTitle";
import { useModuleSettings } from "@/hooks/useModuleSettings";
import { ApiError } from "@/lib/api";
import { canWriteModule } from "@/lib/permissions";
import { routes } from "@/lib/routes";
import { useAuthStore } from "@/store/auth-store";

interface ModulePageStateProps {
  icon: LucideIcon;
  title: string;
  description: string;
  tone?: "default" | "destructive";
  children?: ReactNode;
}

function ModulePageState({
  icon: Icon,
  title,
  description,
  tone = "default",
  children,
}: ModulePageStateProps) {
  return (
    <div className="mx-auto max-w-3xl">
      <Card>
        <CardHeader>
          <CardTitle className="flex items-center gap-2">
            <Icon
              className={tone === "destructive" ? "size-5 text-destructive" : "size-5 text-primary"}
              aria-hidden="true"
            />
            {title}
          </CardTitle>
          <CardDescription>{description}</CardDescription>
        </CardHeader>
        {children && <CardContent className="flex flex-wrap gap-2">{children}</CardContent>}
      </Card>
    </div>
  );
}

function ModulePageSkeleton() {
  const { t } = useTranslation();

  return (
    <div className="space-y-6" aria-busy="true">
      <span role="status" className="sr-only">
        {t("modules.page.loading")}
      </span>
      <div className="space-y-3">
        <div className="h-5 w-24 animate-pulse rounded bg-muted" />
        <div className="h-9 w-64 animate-pulse rounded bg-muted" />
        <div className="h-4 w-full max-w-xl animate-pulse rounded bg-muted" />
      </div>
      <div className="h-96 animate-pulse rounded-xl border bg-card" />
    </div>
  );
}

/**
 * Generic route `/modules/:moduleKey` (WERP-024, canonical URL since WERP-060).
 *
 * Resolves the module from `GET /api/settings/modules` (catalog + tenant
 * settings). A missing or disabled module renders no data, even via direct URL;
 * a valid module delegates listing/CRUD to `ModuleWorkspace`.
 */
export function ModulePage() {
  const { t } = useTranslation();
  const { moduleKey } = useParams<{ moduleKey: string }>();
  const role = useAuthStore((state) => state.user?.role);
  const canWrite = canWriteModule(role);
  const isAdmin = role === "admin";

  const {
    data: modules = [],
    isPending,
    isError,
    error,
    isFetching,
    refetch,
  } = useModuleSettings();
  const module = moduleKey ? modules.find((item) => item.key === moduleKey) : undefined;
  useDocumentTitle(
    isPending
      ? null
      : !module
        ? t("modules.page.notFoundDocumentTitle")
        : !module.is_enabled
          ? t("modules.page.disabledDocumentTitle", { label: module.label })
          : module.label,
  );

  if (isPending) {
    return <ModulePageSkeleton />;
  }

  if (isError) {
    const message = error instanceof ApiError ? error.message : t("modules.page.loadErrorFallback");

    return (
      <ModulePageState
        icon={CircleAlert}
        title={t("modules.page.loadErrorTitle")}
        description={message}
        tone="destructive"
      >
        <Button variant="outline" onClick={() => void refetch()} disabled={isFetching}>
          <RefreshCw className={isFetching ? "animate-spin" : undefined} aria-hidden="true" />
          {t("common.retry")}
        </Button>
      </ModulePageState>
    );
  }

  if (!module) {
    return (
      <ModulePageState
        icon={SearchX}
        title={t("modules.page.notFoundTitle")}
        description={t("modules.page.notFoundDescription", { moduleKey: moduleKey ?? "" })}
        tone="destructive"
      >
        <Button asChild>
          <Link to={routes.dashboard}>
            <ArrowLeft aria-hidden="true" />
            {t("modules.page.backToDashboard")}
          </Link>
        </Button>
      </ModulePageState>
    );
  }

  if (!module.is_enabled) {
    return (
      <ModulePageState
        icon={PowerOff}
        title={t("modules.page.disabledTitle", { label: module.label })}
        description={t("modules.page.disabledDescription")}
      >
        <Button asChild variant="outline">
          <Link to={routes.dashboard}>
            <ArrowLeft aria-hidden="true" />
            {t("modules.page.backToDashboard")}
          </Link>
        </Button>
        {isAdmin && (
          <Button asChild>
            <Link to={routes.settings}>
              <Settings2 aria-hidden="true" />
              {t("modules.page.openSettings")}
            </Link>
          </Button>
        )}
      </ModulePageState>
    );
  }

  return (
    <ModuleWorkspace
      key={`${module.key}:${module.hidden_columns.join(",")}`}
      module={module}
      canWrite={canWrite}
    />
  );
}
