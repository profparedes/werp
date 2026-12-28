import { useState } from "react";
import type { LucideIcon } from "lucide-react";
import {
  ArrowRight,
  CheckCircle2,
  CircleAlert,
  ClipboardCheck,
  FileText,
  GitBranch,
  LayoutGrid,
  RefreshCw,
  Settings2,
  UserCheck,
  Wrench,
} from "lucide-react";
import { Link } from "react-router";
import type { ModuleKey } from "@werp/shared-types";

import { RecordDetailsModal } from "@/components/modules/RecordDetailsModal";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import {
  useDashboardSummary,
  type DashboardExpirationBucket,
  type EquipmentExpirationItem,
  type InspectorExpirationItem,
  type RqsExpirationItem,
} from "@/hooks/useDashboard";
import { useDocumentTitle } from "@/hooks/useDocumentTitle";
import { useEnabledModules } from "@/hooks/useModuleSettings";
import { ApiError } from "@/lib/api";
import { features } from "@/lib/features";
import { formatModuleDate } from "@/lib/module-format";
import { moduleIcon } from "@/lib/module-icons";
import { cn } from "@/lib/utils";
import { useAuthStore } from "@/store/auth-store";

const numberFormatter = new Intl.NumberFormat("pt-BR");

interface ExpirationRow {
  id: string;
  title: string;
  subtitle: string | null;
  date: string;
  daysRemaining: number;
}

interface NormalizedExpiration {
  expiringSoon: number;
  expired: number;
  expiringSoonItems: ExpirationRow[];
  expiredItems: ExpirationRow[];
}

type StatusVariant = "outline" | "info" | "success" | "warning" | "destructive";

const JOINT_STATUS_ITEMS: ReadonlyArray<{
  key: string;
  label: string;
  variant: StatusVariant;
}> = [
  { key: "pending", label: "Pendentes", variant: "outline" },
  { key: "welded", label: "Soldadas", variant: "info" },
  { key: "approved", label: "Aprovadas", variant: "success" },
  { key: "rejected", label: "Reprovadas", variant: "destructive" },
];

const INSPECTION_RESULT_ITEMS: ReadonlyArray<{
  key: string;
  label: string;
  variant: StatusVariant;
}> = [
  { key: "approved", label: "Aprovadas", variant: "success" },
  { key: "rejected", label: "Reprovadas", variant: "destructive" },
  { key: "pending", label: "Pendentes", variant: "warning" },
];

function formatCount(value: number): string {
  return numberFormatter.format(value);
}

function daysRemainingLabel(daysRemaining: number): string {
  if (daysRemaining < 0) {
    const days = Math.abs(daysRemaining);
    return `Vencida há ${days} ${days === 1 ? "dia" : "dias"}`;
  }

  if (daysRemaining === 0) return "Vence hoje";

  return `Vence em ${daysRemaining} ${daysRemaining === 1 ? "dia" : "dias"}`;
}

function toRqsRow(item: RqsExpirationItem): ExpirationRow {
  return {
    id: item.id,
    title: item.code,
    subtitle: item.welder_name ? `Soldador: ${item.welder_name}` : null,
    date: item.expiration_date,
    daysRemaining: item.days_remaining,
  };
}

function toInspectorRow(item: InspectorExpirationItem): ExpirationRow {
  return {
    id: item.id,
    title: item.name,
    subtitle: item.registration_code ? `Registro: ${item.registration_code}` : null,
    date: item.expiration_date,
    daysRemaining: item.days_remaining,
  };
}

function toEquipmentRow(item: EquipmentExpirationItem): ExpirationRow {
  return {
    id: item.id,
    title: item.name,
    subtitle: `Nº de série: ${item.serial_number}`,
    date: item.calibration_expiration_date,
    daysRemaining: item.days_remaining,
  };
}

function normalizeRqsExpirations(
  bucket: DashboardExpirationBucket<RqsExpirationItem>,
): NormalizedExpiration {
  return {
    expiringSoon: bucket.expiring_soon,
    expired: bucket.expired,
    expiringSoonItems: bucket.expiring_soon_items.map(toRqsRow),
    expiredItems: bucket.expired_items.map(toRqsRow),
  };
}

function normalizeInspectorExpirations(
  bucket: DashboardExpirationBucket<InspectorExpirationItem>,
): NormalizedExpiration {
  return {
    expiringSoon: bucket.expiring_soon,
    expired: bucket.expired,
    expiringSoonItems: bucket.expiring_soon_items.map(toInspectorRow),
    expiredItems: bucket.expired_items.map(toInspectorRow),
  };
}

function normalizeEquipmentExpirations(
  bucket: DashboardExpirationBucket<EquipmentExpirationItem>,
): NormalizedExpiration {
  return {
    expiringSoon: bucket.expiring_soon,
    expired: bucket.expired,
    expiringSoonItems: bucket.expiring_soon_items.map(toEquipmentRow),
    expiredItems: bucket.expired_items.map(toEquipmentRow),
  };
}

interface ExpirationSectionProps {
  title: string;
  moduleKey: ModuleKey;
  rows: ExpirationRow[];
  total: number;
  emptyMessage: string;
  onOpenRecord: (moduleKey: ModuleKey, recordId: string) => void;
}

function ExpirationSection({
  title,
  moduleKey,
  rows,
  total,
  emptyMessage,
  onOpenRecord,
}: ExpirationSectionProps) {
  return (
    <div className="space-y-2">
      <div className="flex items-center justify-between gap-2">
        <h3 className="text-sm font-medium">{title}</h3>
        {total > rows.length && (
          <span className="text-xs text-muted-foreground">
            Mostrando {rows.length} de {formatCount(total)}
          </span>
        )}
      </div>

      {rows.length === 0 ? (
        <div className="flex items-center gap-2 rounded-lg border border-dashed px-3 py-3 text-sm text-muted-foreground">
          <CheckCircle2 className="size-4 shrink-0 text-success" aria-hidden="true" />
          {emptyMessage}
        </div>
      ) : (
        <ul className="divide-y overflow-hidden rounded-lg border">
          {rows.map((row) => (
            <li key={row.id}>
              <button
                type="button"
                onClick={() => onOpenRecord(moduleKey, row.id)}
                title={`Abrir detalhes de ${row.title}`}
                className="flex w-full cursor-pointer flex-wrap items-center justify-between gap-2 px-3 py-2.5 text-left text-sm transition-colors outline-none hover:bg-muted/50 focus-visible:bg-muted/50 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset"
              >
                <span className="min-w-0">
                  <span className="block truncate font-medium">{row.title}</span>
                  {row.subtitle && (
                    <span className="block truncate text-xs text-muted-foreground">
                      {row.subtitle}
                    </span>
                  )}
                </span>
                <span className="flex shrink-0 items-center gap-2">
                  <span className="text-xs text-muted-foreground">
                    {formatModuleDate(row.date)}
                  </span>
                  <Badge variant={row.daysRemaining < 0 ? "destructive" : "warning"}>
                    {daysRemainingLabel(row.daysRemaining)}
                  </Badge>
                </span>
              </button>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}

interface ExpirationCardProps {
  title: string;
  description: string;
  icon: LucideIcon;
  moduleKey: ModuleKey;
  linkLabel: string;
  windowDays: number;
  expiration: NormalizedExpiration;
  upcomingEmptyMessage: string;
  expiredEmptyMessage: string;
  onOpenRecord: (moduleKey: ModuleKey, recordId: string) => void;
}

function ExpirationCard({
  title,
  description,
  icon: Icon,
  moduleKey,
  linkLabel,
  windowDays,
  expiration,
  upcomingEmptyMessage,
  expiredEmptyMessage,
  onOpenRecord,
}: ExpirationCardProps) {
  return (
    <Card className="gap-4">
      <CardHeader>
        <div className="flex flex-wrap items-start justify-between gap-2">
          <div className="space-y-1.5">
            <CardTitle className="flex items-center gap-2">
              <Icon className="size-5 text-primary" aria-hidden="true" />
              {title}
            </CardTitle>
            <CardDescription>{description}</CardDescription>
          </div>
          <Button variant="link" className="h-auto px-0" asChild>
            <Link to={`/modulos/${moduleKey}`}>
              {linkLabel}
              <ArrowRight />
            </Link>
          </Button>
        </div>
      </CardHeader>
      <CardContent className="space-y-5">
        <div className="grid grid-cols-2 gap-3">
          <div className="rounded-lg border bg-muted/30 p-4">
            <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
              Vencem em até {windowDays} dias
            </p>
            <p className="mt-1 text-3xl font-semibold tabular-nums text-warning-foreground dark:text-warning">
              {formatCount(expiration.expiringSoon)}
            </p>
          </div>
          <div className="rounded-lg border bg-muted/30 p-4">
            <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
              Vencidas
            </p>
            <p className="mt-1 text-3xl font-semibold tabular-nums text-destructive">
              {formatCount(expiration.expired)}
            </p>
          </div>
        </div>

        <ExpirationSection
          title="Próximos vencimentos"
          moduleKey={moduleKey}
          rows={expiration.expiringSoonItems}
          total={expiration.expiringSoon}
          emptyMessage={upcomingEmptyMessage}
          onOpenRecord={onOpenRecord}
        />

        {expiration.expired > 0 && (
          <ExpirationSection
            title="Vencidas"
            moduleKey={moduleKey}
            rows={expiration.expiredItems}
            total={expiration.expired}
            emptyMessage={expiredEmptyMessage}
            onOpenRecord={onOpenRecord}
          />
        )}
      </CardContent>
    </Card>
  );
}

function DashboardSkeleton() {
  return (
    <div className="space-y-8" aria-busy="true">
      <span role="status" className="sr-only">
        Carregando indicadores do dashboard...
      </span>
      <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        {[0, 1, 2, 3, 4, 5, 6, 7].map((item) => (
          <div key={item} className="h-40 animate-pulse rounded-xl border bg-card" />
        ))}
      </div>
      <div className="grid gap-4 lg:grid-cols-2">
        {[0, 1].map((item) => (
          <div key={item} className="h-80 animate-pulse rounded-xl border bg-card" />
        ))}
      </div>
    </div>
  );
}

/**
 * Real dashboard (WERP-026) inside AppShell.
 *
 * Consumes `GET /api/dashboard/summary` via TanStack Query to show counters for
 * enabled modules, RQS/calibration expirations, and joint/inspection totals,
 * always with data from the authenticated tenant.
 */
export function DashboardPage() {
  const user = useAuthStore((state) => state.user);
  const isAdmin = user?.role === "admin";
  const firstName = user?.name.trim().split(/\s+/)[0] ?? "";
  useDocumentTitle("Dashboard");

  const summaryQuery = useDashboardSummary();
  const {
    modules,
    isPending: modulesPending,
    isError: modulesError,
    isFetching: modulesFetching,
    refetch: refetchModules,
  } = useEnabledModules();
  const [detailsTarget, setDetailsTarget] = useState<{
    moduleKey: ModuleKey;
    recordId: string;
  } | null>(null);

  const isPending = summaryQuery.isPending || modulesPending;
  const isError = summaryQuery.isError || modulesError;
  const isFetching = summaryQuery.isFetching || modulesFetching;
  const summary = summaryQuery.data;

  const errorMessage =
    (summaryQuery.error instanceof ApiError ? summaryQuery.error.message : undefined) ??
    (summaryQuery.error ? "Não foi possível carregar os indicadores do dashboard." : undefined) ??
    (modulesError ? "Não foi possível carregar a configuração dos módulos." : undefined);

  const retry = () => {
    if (summaryQuery.isError) void summaryQuery.refetch();
    if (modulesError) void refetchModules();
  };

  const rqsExpiration = summary ? normalizeRqsExpirations(summary.expirations.rqs) : null;
  const inspectorExpiration = summary
    ? normalizeInspectorExpirations(summary.expirations.inspectors)
    : null;
  const equipmentExpiration = summary
    ? normalizeEquipmentExpirations(summary.expirations.equipments)
    : null;

  const enabledModuleKeys = new Set(modules.map((module) => module.key));
  const showRqsExpirations = enabledModuleKeys.has("rqs");
  const showInspectorExpirations = enabledModuleKeys.has("inspectors");
  const showEquipmentExpirations = enabledModuleKeys.has("equipments");
  const showAnyExpirations =
    showRqsExpirations || showInspectorExpirations || showEquipmentExpirations;
  const showJointsTotals = enabledModuleKeys.has("joints");
  const showInspectionsTotals = enabledModuleKeys.has("inspections");

  function openRecordDetails(moduleKey: ModuleKey, recordId: string) {
    if (!enabledModuleKeys.has(moduleKey)) return;

    setDetailsTarget({ moduleKey, recordId });
  }

  function handleDetailsOpenChange(open: boolean) {
    if (open) return;

    setDetailsTarget(null);
  }

  return (
    <div className="space-y-8">
      <section className="space-y-3">
        <Badge variant="info">Visão geral</Badge>
        <div className="space-y-2">
          <h1 className="text-3xl font-semibold tracking-tight">
            {firstName ? `Olá, ${firstName}` : "Painel"}
          </h1>
          <p className="max-w-2xl text-muted-foreground">
            Acompanhe os indicadores da sua empresa, os vencimentos de RQS, certificados e
            calibrações e o andamento das juntas e inspeções.
          </p>
        </div>
      </section>

      {isPending ? (
        <DashboardSkeleton />
      ) : isError || !summary || !rqsExpiration || !inspectorExpiration || !equipmentExpiration ? (
        <Card>
          <CardHeader>
            <CardTitle className="flex items-center gap-2">
              <CircleAlert className="size-5 text-destructive" aria-hidden="true" />
              Não foi possível carregar o dashboard
            </CardTitle>
            <CardDescription>
              {errorMessage ?? "Verifique a conexão com a API e tente novamente."}
            </CardDescription>
          </CardHeader>
          <CardContent>
            <Button variant="outline" onClick={retry} disabled={isFetching}>
              <RefreshCw className={isFetching ? "animate-spin" : undefined} aria-hidden="true" />
              Tentar novamente
            </Button>
          </CardContent>
        </Card>
      ) : (
        <>
          <section className="space-y-4" aria-labelledby="dashboard-modules">
            <div className="flex flex-wrap items-end justify-between gap-2">
              <div>
                <h2 id="dashboard-modules" className="text-lg font-semibold tracking-tight">
                  Indicadores por módulo
                </h2>
                <p className="text-sm text-muted-foreground">
                  Registros ativos (não excluídos) de cada módulo habilitado na sua empresa.
                </p>
              </div>
              {modules.length > 0 && <Badge variant="secondary">{modules.length} ativos</Badge>}
            </div>

            {modules.length === 0 ? (
              <Card>
                <CardHeader>
                  <CardTitle className="flex items-center gap-2">
                    <LayoutGrid className="size-5 text-primary" aria-hidden="true" />
                    Nenhum módulo ativo
                  </CardTitle>
                  <CardDescription>
                    {isAdmin
                      ? "Ative os módulos que sua equipe utiliza para acompanhar indicadores e montar a navegação."
                      : "Peça ao administrador da empresa para ativar os módulos da sua equipe."}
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
              <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                {modules.map((module) => {
                  const Icon = moduleIcon(module.icon);
                  return (
                    <Card key={module.key} className="gap-4 transition-shadow hover:shadow-md">
                      <CardHeader>
                        <div className="flex items-start justify-between gap-3">
                          <div className="min-w-0 space-y-1">
                            <CardDescription className="text-xs font-medium tracking-wide uppercase">
                              {module.label}
                            </CardDescription>
                            <p className="text-4xl font-semibold tracking-tight tabular-nums">
                              {formatCount(summary.counts[module.key] ?? 0)}
                            </p>
                            <p className="text-xs text-muted-foreground">registros ativos</p>
                          </div>
                          <span className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary">
                            <Icon className="size-5" aria-hidden="true" />
                          </span>
                        </div>
                      </CardHeader>
                      <CardContent>
                        <Button variant="link" className="h-auto px-0" asChild>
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

          {showAnyExpirations && (
            <section className="space-y-4" aria-labelledby="dashboard-expirations">
              <div>
                <h2 id="dashboard-expirations" className="text-lg font-semibold tracking-tight">
                  Vencimentos
                </h2>
                <p className="text-sm text-muted-foreground">
                  RQS, certificados de inspetores e calibrações de equipamentos vencidos ou vencendo
                  nos próximos {summary.window_days} dias.
                </p>
              </div>
              <div className="grid gap-4 lg:grid-cols-2 xl:grid-cols-3">
                {showRqsExpirations && (
                  <ExpirationCard
                    title="RQS"
                    description="Qualificações de soldadores com validade próxima ou vencida."
                    icon={Wrench}
                    moduleKey="rqs"
                    linkLabel="Abrir RQS"
                    windowDays={summary.window_days}
                    expiration={rqsExpiration}
                    upcomingEmptyMessage={`Nenhuma RQS vence nos próximos ${summary.window_days} dias.`}
                    expiredEmptyMessage="Nenhuma RQS vencida."
                    onOpenRecord={openRecordDetails}
                  />
                )}
                {showInspectorExpirations && (
                  <ExpirationCard
                    title="Inspetores"
                    description="Certificados de inspetores vencendo ou vencidos."
                    icon={UserCheck}
                    moduleKey="inspectors"
                    linkLabel="Abrir inspetores"
                    windowDays={summary.window_days}
                    expiration={inspectorExpiration}
                    upcomingEmptyMessage={`Nenhum certificado vence nos próximos ${summary.window_days} dias.`}
                    expiredEmptyMessage="Nenhum certificado vencido."
                    onOpenRecord={openRecordDetails}
                  />
                )}
                {showEquipmentExpirations && (
                  <ExpirationCard
                    title="Equipamentos"
                    description="Calibrações de equipamentos vencendo ou vencidas."
                    icon={ClipboardCheck}
                    moduleKey="equipments"
                    linkLabel="Abrir equipamentos"
                    windowDays={summary.window_days}
                    expiration={equipmentExpiration}
                    upcomingEmptyMessage={`Nenhuma calibração vence nos próximos ${summary.window_days} dias.`}
                    expiredEmptyMessage="Nenhuma calibração vencida."
                    onOpenRecord={openRecordDetails}
                  />
                )}
              </div>
            </section>
          )}

          {(showJointsTotals || showInspectionsTotals) && (
            <section
              className={cn(
                "grid gap-4",
                showJointsTotals && showInspectionsTotals && "lg:grid-cols-2",
              )}
              aria-label="Totais de juntas e inspeções"
            >
              {showJointsTotals && (
                <Card>
                  <CardHeader>
                    <div className="flex flex-wrap items-start justify-between gap-2">
                      <div className="space-y-1.5">
                        <CardTitle className="flex items-center gap-2">
                          <GitBranch className="size-5 text-primary" aria-hidden="true" />
                          Juntas por status
                        </CardTitle>
                        <CardDescription>
                          Distribuição das juntas ativas no mapa de solda.
                        </CardDescription>
                      </div>
                      <Button variant="link" className="h-auto px-0" asChild>
                        <Link to="/modulos/joints">
                          Abrir juntas
                          <ArrowRight />
                        </Link>
                      </Button>
                    </div>
                  </CardHeader>
                  <CardContent>
                    <dl className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                      {JOINT_STATUS_ITEMS.map((item) => (
                        <div key={item.key} className="rounded-lg border bg-muted/30 p-3">
                          <dt>
                            <Badge variant={item.variant}>{item.label}</Badge>
                          </dt>
                          <dd className="mt-2 text-2xl font-semibold tabular-nums">
                            {formatCount(summary.joints_by_status[item.key] ?? 0)}
                          </dd>
                        </div>
                      ))}
                    </dl>
                  </CardContent>
                </Card>
              )}

              {showInspectionsTotals && (
                <Card>
                  <CardHeader>
                    <div className="flex flex-wrap items-start justify-between gap-2">
                      <div className="space-y-1.5">
                        <CardTitle className="flex items-center gap-2">
                          <ClipboardCheck className="size-5 text-primary" aria-hidden="true" />
                          Inspeções por resultado
                        </CardTitle>
                        <CardDescription>
                          Resultado consolidado dos laudos de inspeção e END.
                        </CardDescription>
                      </div>
                      <Button variant="link" className="h-auto px-0" asChild>
                        <Link to="/modulos/inspections">
                          Abrir inspeções
                          <ArrowRight />
                        </Link>
                      </Button>
                    </div>
                  </CardHeader>
                  <CardContent>
                    <dl className="grid grid-cols-3 gap-3">
                      {INSPECTION_RESULT_ITEMS.map((item) => (
                        <div key={item.key} className="rounded-lg border bg-muted/30 p-3">
                          <dt>
                            <Badge variant={item.variant}>{item.label}</Badge>
                          </dt>
                          <dd className="mt-2 text-2xl font-semibold tabular-nums">
                            {formatCount(summary.inspections_by_result[item.key] ?? 0)}
                          </dd>
                        </div>
                      ))}
                    </dl>
                  </CardContent>
                </Card>
              )}
            </section>
          )}
        </>
      )}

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
                  Ative módulos e defina colunas visíveis para a empresa.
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

      <RecordDetailsModal
        open={detailsTarget !== null}
        onOpenChange={handleDetailsOpenChange}
        moduleKey={detailsTarget?.moduleKey ?? null}
        recordId={detailsTarget?.recordId ?? null}
      />
    </div>
  );
}
