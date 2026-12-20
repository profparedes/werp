import { ArrowRight, CircleAlert, FileText, LayoutGrid, RefreshCw, Settings2 } from "lucide-react";
import { Link } from "react-router";

import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { useEnabledModules } from "@/hooks/useModuleSettings";
import { features } from "@/lib/features";
import { moduleIcon } from "@/lib/module-icons";
import { useAuthStore } from "@/store/auth-store";

/**
 * Placeholder do Dashboard (WERP-011) dentro do AppShell.
 * Indicadores, alertas de vencimento e resumos reais entram em WERP-026.
 */
export function DashboardPage() {
  const user = useAuthStore((state) => state.user);
  const isAdmin = user?.role === "admin";
  const { modules, isPending, isError, isFetching, refetch } = useEnabledModules();
  const firstName = user?.name.trim().split(/\s+/)[0] ?? "";

  return (
    <div className="space-y-8">
      <section className="space-y-3">
        <Badge variant="info">Visão geral</Badge>
        <div className="space-y-2">
          <h1 className="text-3xl font-semibold tracking-tight">
            {firstName ? `Olá, ${firstName}` : "Painel"}
          </h1>
          <p className="max-w-2xl text-muted-foreground">
            Seu painel reúne os módulos habilitados para o tenant. Indicadores, alertas de
            vencimento e resumos serão construídos em WERP-026.
          </p>
        </div>
      </section>

      <section className="space-y-4" aria-labelledby="dashboard-modules">
        <div className="flex flex-wrap items-end justify-between gap-2">
          <div>
            <h2 id="dashboard-modules" className="text-lg font-semibold tracking-tight">
              Módulos habilitados
            </h2>
            <p className="text-sm text-muted-foreground">
              A navegação reflete a configuração de módulos do seu tenant.
            </p>
          </div>
          {!isPending && !isError && <Badge variant="secondary">{modules.length} ativos</Badge>}
        </div>

        {isPending ? (
          <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3" aria-hidden="true">
            {[0, 1, 2, 3, 4, 5].map((item) => (
              <div key={item} className="h-44 animate-pulse rounded-xl border bg-card" />
            ))}
          </div>
        ) : isError ? (
          <Card>
            <CardHeader>
              <CardTitle className="flex items-center gap-2">
                <CircleAlert className="size-5 text-destructive" aria-hidden="true" />
                Não foi possível carregar os módulos
              </CardTitle>
              <CardDescription>Verifique a conexão com a API e tente novamente.</CardDescription>
            </CardHeader>
            <CardContent>
              <Button variant="outline" onClick={() => void refetch()} disabled={isFetching}>
                <RefreshCw className={isFetching ? "animate-spin" : undefined} aria-hidden="true" />
                Tentar novamente
              </Button>
            </CardContent>
          </Card>
        ) : modules.length === 0 ? (
          <Card>
            <CardHeader>
              <CardTitle className="flex items-center gap-2">
                <LayoutGrid className="size-5 text-primary" aria-hidden="true" />
                Nenhum módulo habilitado
              </CardTitle>
              <CardDescription>
                {isAdmin
                  ? "Ative os módulos que sua equipe utiliza para montar a navegação."
                  : "Peça ao administrador do tenant para ativar os módulos da sua equipe."}
              </CardDescription>
            </CardHeader>
            {isAdmin && (
              <CardContent>
                <Button asChild>
                  <Link to="/configuracoes">
                    Abrir configurações
                    <ArrowRight />
                  </Link>
                </Button>
              </CardContent>
            )}
          </Card>
        ) : (
          <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            {modules.map((module) => {
              const Icon = moduleIcon(module.icon);
              return (
                <Card key={module.key} className="transition-shadow hover:shadow-md">
                  <CardHeader>
                    <span className="mb-1 flex size-10 items-center justify-center rounded-lg bg-primary/10 text-primary">
                      <Icon className="size-5" aria-hidden="true" />
                    </span>
                    <CardTitle>{module.label}</CardTitle>
                    <CardDescription>{module.description}</CardDescription>
                  </CardHeader>
                  <CardContent>
                    <Button variant="link" className="px-0" asChild>
                      <Link to={`/modulos/${module.key}`}>
                        Abrir módulo
                        <ArrowRight />
                      </Link>
                    </Button>
                  </CardContent>
                </Card>
              );
            })}
          </div>
        )}
      </section>

      <section className="space-y-4" aria-labelledby="dashboard-shortcuts">
        <h2 id="dashboard-shortcuts" className="text-lg font-semibold tracking-tight">
          Atalhos
        </h2>
        <div className="grid gap-4 sm:grid-cols-2">
          {features.files && (
            <Card>
              <CardHeader>
                <CardTitle className="flex items-center gap-2">
                  <FileText className="size-5 text-primary" aria-hidden="true" />
                  Central de Arquivos
                </CardTitle>
                <CardDescription>
                  Pastas, uploads e documentos vinculados aos registros.
                </CardDescription>
              </CardHeader>
              <CardContent>
                <Button variant="link" className="px-0" asChild>
                  <Link to="/arquivos">
                    Acessar
                    <ArrowRight />
                  </Link>
                </Button>
              </CardContent>
            </Card>
          )}

          {isAdmin && (
            <Card>
              <CardHeader>
                <CardTitle className="flex items-center gap-2">
                  <Settings2 className="size-5 text-primary" aria-hidden="true" />
                  Configurações
                </CardTitle>
                <CardDescription>
                  Ative módulos e defina colunas visíveis para o tenant.
                </CardDescription>
              </CardHeader>
              <CardContent>
                <Button variant="link" className="px-0" asChild>
                  <Link to="/configuracoes">
                    Acessar
                    <ArrowRight />
                  </Link>
                </Button>
              </CardContent>
            </Card>
          )}
        </div>
      </section>
    </div>
  );
}
