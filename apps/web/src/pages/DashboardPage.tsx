import { useState } from "react";
import type { TFunction } from "i18next";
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
import { useTranslation } from "react-i18next";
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
import { formatInteger } from "@/i18n/format";
import { ApiError } from "@/lib/api";
import { features } from "@/lib/features";
import { formatModuleDate } from "@/lib/module-format";
import { moduleIcon } from "@/lib/module-icons";
import { modulePath, routes } from "@/lib/routes";
import { cn } from "@/lib/utils";
import { useAuthStore } from "@/store/auth-store";

const moduleCardsGridClassName = "grid grid-cols-[repeat(auto-fill,minmax(220px,1fr))] gap-3";

const clickableCardClassName =
  "group flex cursor-pointer flex-col rounded-xl border bg-card text-card-foreground shadow-sm outline-none transition-[border-color,box-shadow,background-color,transform] duration-200 ease-out hover:-translate-y-0.5 hover:border-primary/40 hover:bg-muted/30 hover:shadow-md focus-visible:border-ring focus-visible:bg-muted/30 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background motion-reduce:hover:translate-y-0";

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
  key: "pending" | "welded" | "approved" | "rejected";
  variant: StatusVariant;
}> = [
  { key: "pending", variant: "outline" },
  { key: "welded", variant: "info" },
  { key: "approved", variant: "success" },
  { key: "rejected", variant: "destructive" },
];

const INSPECTION_RESULT_ITEMS: ReadonlyArray<{
  key: "approved" | "rejected" | "pending";
  variant: StatusVariant;
}> = [
  { key: "approved", variant: "success" },
  { key: "rejected", variant: "destructive" },
  { key: "pending", variant: "warning" },
];

function formatCount(value: number): string {
  return formatInteger(value);
}

function daysRemainingLabel(daysRemaining: number, t: TFunction): string {
  if (daysRemaining < 0) {
    const days = Math.abs(daysRemaining);
    return t("dashboard.expirations.daysRemaining.overdue", {
      count: days,
      value: formatInteger(days),
    });
  }

  if (daysRemaining === 0) return t("dashboard.expirations.daysRemaining.today");

  return t("dashboard.expirations.daysRemaining.upcoming", {
    count: daysRemaining,
    value: formatInteger(daysRemaining),
  });
}

function toRqsRow(item: RqsExpirationItem, t: TFunction): ExpirationRow {
  return {
    id: item.id,
    title: item.code,
    subtitle: item.welder_name
      ? t("dashboard.subtitles.rqsWelder", { name: item.welder_name })
      : null,
    date: item.expiration_date,
    daysRemaining: item.days_remaining,
  };
}

function toInspectorRow(item: InspectorExpirationItem, t: TFunction): ExpirationRow {
  return {
    id: item.id,
    title: item.name,
    subtitle: item.registration_code
      ? t("dashboard.subtitles.inspectorRegistration", { code: item.registration_code })
      : null,
    date: item.expiration_date,
    daysRemaining: item.days_remaining,
  };
}

function toEquipmentRow(item: EquipmentExpirationItem, t: TFunction): ExpirationRow {
  return {
    id: item.id,
    title: item.name,
    subtitle: t("dashboard.subtitles.equipmentSerial", { serial: item.serial_number }),
    date: item.calibration_expiration_date,
    daysRemaining: item.days_remaining,
  };
}

function normalizeRqsExpirations(
  bucket: DashboardExpirationBucket<RqsExpirationItem>,
  t: TFunction,
): NormalizedExpiration {
  return {
    expiringSoon: bucket.expiring_soon,
    expired: bucket.expired,
    expiringSoonItems: bucket.expiring_soon_items.map((item) => toRqsRow(item, t)),
    expiredItems: bucket.expired_items.map((item) => toRqsRow(item, t)),
  };
}

function normalizeInspectorExpirations(
  bucket: DashboardExpirationBucket<InspectorExpirationItem>,
  t: TFunction,
): NormalizedExpiration {
  return {
    expiringSoon: bucket.expiring_soon,
    expired: bucket.expired,
    expiringSoonItems: bucket.expiring_soon_items.map((item) => toInspectorRow(item, t)),
    expiredItems: bucket.expired_items.map((item) => toInspectorRow(item, t)),
  };
}

function normalizeEquipmentExpirations(
  bucket: DashboardExpirationBucket<EquipmentExpirationItem>,
  t: TFunction,
): NormalizedExpiration {
  return {
    expiringSoon: bucket.expiring_soon,
    expired: bucket.expired,
    expiringSoonItems: bucket.expiring_soon_items.map((item) => toEquipmentRow(item, t)),
    expiredItems: bucket.expired_items.map((item) => toEquipmentRow(item, t)),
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
  const { t } = useTranslation();

  return (
    <div className="space-y-2">
      <div className="flex items-center justify-between gap-2">
        <h3 className="text-sm font-medium">{title}</h3>
        {total > rows.length && (
          <span className="text-xs text-muted-foreground">
            {t("dashboard.expirations.showing", {
              shown: formatCount(rows.length),
              total: formatCount(total),
            })}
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
                title={t("dashboard.expirations.openDetails", { title: row.title })}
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
                    {daysRemainingLabel(row.daysRemaining, t)}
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
  icon: Icon,
  moduleKey,
  linkLabel,
  windowDays,
  expiration,
  upcomingEmptyMessage,
  expiredEmptyMessage,
  onOpenRecord,
}: ExpirationCardProps) {
  const { t } = useTranslation();

  return (
    <Card className="gap-4">
      <CardHeader>
        <div className="flex flex-wrap items-center justify-between gap-2">
          <CardTitle className="flex items-center gap-2">
            <Icon className="size-5 text-primary" aria-hidden="true" />
            {title}
          </CardTitle>
          <Button variant="link" className="h-auto px-0" asChild>
            <Link to={modulePath(moduleKey)}>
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
              {t("dashboard.expirations.expiringSoon", {
                count: windowDays,
                value: formatInteger(windowDays),
              })}
            </p>
            <p className="mt-1 text-3xl font-semibold tabular-nums text-warning-foreground dark:text-warning">
              {formatCount(expiration.expiringSoon)}
            </p>
          </div>
          <div className="rounded-lg border bg-muted/30 p-4">
            <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
              {t("dashboard.expirations.expired")}
            </p>
            <p className="mt-1 text-3xl font-semibold tabular-nums text-destructive">
              {formatCount(expiration.expired)}
            </p>
          </div>
        </div>

        <ExpirationSection
          title={t("dashboard.expirations.upcoming")}
          moduleKey={moduleKey}
          rows={expiration.expiringSoonItems}
          total={expiration.expiringSoon}
          emptyMessage={upcomingEmptyMessage}
          onOpenRecord={onOpenRecord}
        />

        {expiration.expired > 0 && (
          <ExpirationSection
            title={t("dashboard.expirations.expired")}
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
  const { t } = useTranslation();

  return (
    <div className="space-y-8" aria-busy="true">
      <span role="status" className="sr-only">
        {t("dashboard.loading")}
      </span>
      <div className={moduleCardsGridClassName}>
        {[0, 1, 2, 3, 4, 5, 6, 7].map((item) => (
          <div key={item} className="h-28 animate-pulse rounded-xl border bg-card" />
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
  const { t } = useTranslation();
  const user = useAuthStore((state) => state.user);
  const isAdmin = user?.role === "admin";
  const firstName = user?.name.trim().split(/\s+/)[0] ?? "";
  useDocumentTitle(t("dashboard.documentTitle"));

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
    (summaryQuery.error ? t("dashboard.loadErrorSummary") : undefined) ??
    (modulesError ? t("dashboard.loadErrorModules") : undefined);

  const retry = () => {
    if (summaryQuery.isError) void summaryQuery.refetch();
    if (modulesError) void refetchModules();
  };

  const rqsExpiration = summary ? normalizeRqsExpirations(summary.expirations.rqs, t) : null;
  const inspectorExpiration = summary
    ? normalizeInspectorExpirations(summary.expirations.inspectors, t)
    : null;
  const equipmentExpiration = summary
    ? normalizeEquipmentExpirations(summary.expirations.equipments, t)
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
        <Badge variant="info">{t("dashboard.badge")}</Badge>
        <div className="space-y-2">
          <h1 className="text-3xl font-semibold tracking-tight">
            {firstName ? t("dashboard.greeting", { name: firstName }) : t("dashboard.title")}
          </h1>
          <p className="max-w-2xl text-muted-foreground">{t("dashboard.description")}</p>
        </div>
      </section>

      {isPending ? (
        <DashboardSkeleton />
      ) : isError || !summary || !rqsExpiration || !inspectorExpiration || !equipmentExpiration ? (
        <Card>
          <CardHeader>
            <CardTitle className="flex items-center gap-2">
              <CircleAlert className="size-5 text-destructive" aria-hidden="true" />
              {t("dashboard.loadErrorTitle")}
            </CardTitle>
            <CardDescription>{errorMessage ?? t("dashboard.loadErrorFallback")}</CardDescription>
          </CardHeader>
          <CardContent>
            <Button variant="outline" onClick={retry} disabled={isFetching}>
              <RefreshCw className={isFetching ? "animate-spin" : undefined} aria-hidden="true" />
              {t("common.retry")}
            </Button>
          </CardContent>
        </Card>
      ) : (
        <>
          <section className="space-y-4" aria-labelledby="dashboard-modules">
            <div className="flex flex-wrap items-end justify-between gap-2">
              <div>
                <h2 id="dashboard-modules" className="text-lg font-semibold tracking-tight">
                  {t("dashboard.indicators.title")}
                </h2>
                <p className="text-sm text-muted-foreground">
                  {t("dashboard.indicators.description")}
                </p>
              </div>
              {modules.length > 0 && (
                <Badge variant="secondary">
                  {t("dashboard.indicators.activeBadge", {
                    count: modules.length,
                    value: formatCount(modules.length),
                  })}
                </Badge>
              )}
            </div>

            {modules.length === 0 ? (
              <Card>
                <CardHeader>
                  <CardTitle className="flex items-center gap-2">
                    <LayoutGrid className="size-5 text-primary" aria-hidden="true" />
                    {t("dashboard.indicators.emptyTitle")}
                  </CardTitle>
                  <CardDescription>
                    {isAdmin
                      ? t("dashboard.indicators.emptyAdmin")
                      : t("dashboard.indicators.emptyUser")}
                  </CardDescription>
                </CardHeader>
                {isAdmin && (
                  <CardContent>
                    <Button asChild>
                      <Link to={routes.settings}>
                        {t("dashboard.indicators.openSettings")}
                        <ArrowRight />
                      </Link>
                    </Button>
                  </CardContent>
                )}
              </Card>
            ) : (
              <div className={moduleCardsGridClassName}>
                {modules.map((module) => {
                  const Icon = moduleIcon(module.icon);
                  return (
                    <Link
                      key={module.key}
                      to={modulePath(module.key)}
                      className={cn(clickableCardClassName, "gap-2 p-4")}
                    >
                      <div className="flex items-start justify-between gap-3">
                        <div className="min-w-0 space-y-1">
                          <p className="truncate text-xs font-medium tracking-wide text-muted-foreground uppercase">
                            {module.label}
                          </p>
                          <p className="text-3xl font-semibold tracking-tight tabular-nums">
                            {formatCount(summary.counts[module.key] ?? 0)}
                          </p>
                          <p className="text-xs text-muted-foreground">
                            {t("dashboard.indicators.activeRecords")}
                          </p>
                        </div>
                        <span className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary transition-colors group-hover:bg-primary/15">
                          <Icon className="size-5" aria-hidden="true" />
                        </span>
                      </div>
                    </Link>
                  );
                })}
              </div>
            )}
          </section>

          {showAnyExpirations && (
            <section className="space-y-4" aria-labelledby="dashboard-expirations">
              <div>
                <h2 id="dashboard-expirations" className="text-lg font-semibold tracking-tight">
                  {t("dashboard.expirations.title")}
                </h2>
                <p className="text-sm text-muted-foreground">
                  {t("dashboard.expirations.description", {
                    count: summary.window_days,
                    days: formatCount(summary.window_days),
                  })}
                </p>
              </div>
              <div className="grid gap-4 lg:grid-cols-2 xl:grid-cols-3">
                {showRqsExpirations && (
                  <ExpirationCard
                    title={t("dashboard.expirations.rqs.title")}
                    icon={Wrench}
                    moduleKey="rqs"
                    linkLabel={t("dashboard.expirations.rqs.open")}
                    windowDays={summary.window_days}
                    expiration={rqsExpiration}
                    upcomingEmptyMessage={t("dashboard.expirations.rqs.upcomingEmpty", {
                      count: summary.window_days,
                      value: formatCount(summary.window_days),
                    })}
                    expiredEmptyMessage={t("dashboard.expirations.rqs.expiredEmpty")}
                    onOpenRecord={openRecordDetails}
                  />
                )}
                {showInspectorExpirations && (
                  <ExpirationCard
                    title={t("dashboard.expirations.inspectors.title")}
                    icon={UserCheck}
                    moduleKey="inspectors"
                    linkLabel={t("dashboard.expirations.inspectors.open")}
                    windowDays={summary.window_days}
                    expiration={inspectorExpiration}
                    upcomingEmptyMessage={t("dashboard.expirations.inspectors.upcomingEmpty", {
                      count: summary.window_days,
                      value: formatCount(summary.window_days),
                    })}
                    expiredEmptyMessage={t("dashboard.expirations.inspectors.expiredEmpty")}
                    onOpenRecord={openRecordDetails}
                  />
                )}
                {showEquipmentExpirations && (
                  <ExpirationCard
                    title={t("dashboard.expirations.equipments.title")}
                    icon={ClipboardCheck}
                    moduleKey="equipments"
                    linkLabel={t("dashboard.expirations.equipments.open")}
                    windowDays={summary.window_days}
                    expiration={equipmentExpiration}
                    upcomingEmptyMessage={t("dashboard.expirations.equipments.upcomingEmpty", {
                      count: summary.window_days,
                      value: formatCount(summary.window_days),
                    })}
                    expiredEmptyMessage={t("dashboard.expirations.equipments.expiredEmpty")}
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
              aria-label={t("dashboard.totals.sectionAria")}
            >
              {showJointsTotals && (
                <Card>
                  <CardHeader>
                    <div className="flex flex-wrap items-start justify-between gap-2">
                      <div className="space-y-1.5">
                        <CardTitle className="flex items-center gap-2">
                          <GitBranch className="size-5 text-primary" aria-hidden="true" />
                          {t("dashboard.totals.joints.title")}
                        </CardTitle>
                        <CardDescription>
                          {t("dashboard.totals.joints.description")}
                        </CardDescription>
                      </div>
                      <Button variant="link" className="h-auto px-0" asChild>
                        <Link to={modulePath("joints")}>
                          {t("dashboard.totals.joints.open")}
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
                            <Badge variant={item.variant}>
                              {t(`dashboard.totals.joints.statuses.${item.key}`)}
                            </Badge>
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
                          {t("dashboard.totals.inspections.title")}
                        </CardTitle>
                        <CardDescription>
                          {t("dashboard.totals.inspections.description")}
                        </CardDescription>
                      </div>
                      <Button variant="link" className="h-auto px-0" asChild>
                        <Link to={modulePath("inspections")}>
                          {t("dashboard.totals.inspections.open")}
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
                            <Badge variant={item.variant}>
                              {t(`dashboard.totals.inspections.results.${item.key}`)}
                            </Badge>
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
          {t("dashboard.shortcuts.title")}
        </h2>
        <div className="grid gap-4 sm:grid-cols-2">
          {features.files && (
            <Link to={routes.files} className={cn(clickableCardClassName, "gap-2 p-4")}>
              <div className="space-y-1.5">
                <div className="flex items-center gap-2 text-base leading-none font-semibold tracking-tight">
                  <FileText className="size-5 text-primary" aria-hidden="true" />
                  {t("dashboard.shortcuts.files.title")}
                </div>
                <p className="text-sm text-muted-foreground">
                  {t("dashboard.shortcuts.files.description")}
                </p>
              </div>
            </Link>
          )}

          {isAdmin && (
            <Link to={routes.settings} className={cn(clickableCardClassName, "gap-2 p-4")}>
              <div className="space-y-1.5">
                <div className="flex items-center gap-2 text-base leading-none font-semibold tracking-tight">
                  <Settings2 className="size-5 text-primary" aria-hidden="true" />
                  {t("dashboard.shortcuts.settings.title")}
                </div>
                <p className="text-sm text-muted-foreground">
                  {t("dashboard.shortcuts.settings.description")}
                </p>
              </div>
            </Link>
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
