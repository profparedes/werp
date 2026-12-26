import type { ReactNode } from "react";
import type { LucideIcon } from "lucide-react";
import { ArrowLeft, CircleAlert, PowerOff, RefreshCw, SearchX, Settings2 } from "lucide-react";
import { Link, useParams } from "react-router";

import { ModuleWorkspace } from "@/components/modules/ModuleWorkspace";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { useDocumentTitle } from "@/hooks/useDocumentTitle";
import { useModuleSettings } from "@/hooks/useModuleSettings";
import { ApiError } from "@/lib/api";
import { canWriteModule } from "@/lib/permissions";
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
  return (
    <div className="space-y-6" aria-busy="true">
      <span role="status" className="sr-only">
        Carregando módulo...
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
 * Generic route `/modulos/:moduleKey` (WERP-024).
 *
 * Resolves the module from `GET /api/settings/modules` (catalog + tenant
 * settings). A missing or disabled module renders no data, even via direct URL;
 * a valid module delegates listing/CRUD to `ModuleWorkspace`.
 */
export function ModulePage() {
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
        ? "Módulo não encontrado"
        : !module.is_enabled
          ? `${module.label} (desativado)`
          : module.label,
  );

  if (isPending) {
    return <ModulePageSkeleton />;
  }

  if (isError) {
    const message =
      error instanceof ApiError
        ? error.message
        : "Não foi possível carregar a configuração dos módulos.";

    return (
      <ModulePageState
        icon={CircleAlert}
        title="Não foi possível carregar os módulos"
        description={message}
        tone="destructive"
      >
        <Button variant="outline" onClick={() => void refetch()} disabled={isFetching}>
          <RefreshCw className={isFetching ? "animate-spin" : undefined} aria-hidden="true" />
          Tentar novamente
        </Button>
      </ModulePageState>
    );
  }

  if (!module) {
    return (
      <ModulePageState
        icon={SearchX}
        title="Módulo não encontrado"
        description={`A rota “/modulos/${moduleKey ?? ""}” não corresponde a um módulo do catálogo.`}
        tone="destructive"
      >
        <Button asChild>
          <Link to="/">
            <ArrowLeft aria-hidden="true" />
            Voltar ao dashboard
          </Link>
        </Button>
      </ModulePageState>
    );
  }

  if (!module.is_enabled) {
    return (
      <ModulePageState
        icon={PowerOff}
        title={`${module.label} está desativado`}
        description="Este módulo foi desativado para a sua empresa e não pode ser acessado pela URL direta. Um administrador pode reativá-lo nas configurações."
      >
        <Button asChild variant="outline">
          <Link to="/">
            <ArrowLeft aria-hidden="true" />
            Voltar ao dashboard
          </Link>
        </Button>
        {isAdmin && (
          <Button asChild>
            <Link to="/configuracoes">
              <Settings2 aria-hidden="true" />
              Abrir configurações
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
