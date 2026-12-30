import { useEffect, useMemo, useState } from "react";
import type { LucideIcon } from "lucide-react";
import { useTranslation } from "react-i18next";
import {
  CalendarClock,
  CalendarDays,
  CheckCircle2,
  CircleAlert,
  ListFilter,
  Loader2,
  RefreshCw,
  X,
} from "lucide-react";
import { isModuleKey, type ModuleKey } from "@werp/shared-types";

import { RecordDetailsModal } from "@/components/modules/RecordDetailsModal";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { useDocumentTitle } from "@/hooks/useDocumentTitle";
import { useModuleSettings, type ModuleSetting } from "@/hooks/useModuleSettings";
import { useTimeline, type TimelineFilters } from "@/hooks/useTimeline";
import { formatInteger } from "@/i18n/format";
import { ApiError } from "@/lib/api";
import { formatModuleDate } from "@/lib/module-format";
import {
  describeTimelineError,
  formatDaysRemaining,
  groupTimelineItems,
  isTimelineBucket,
  TIMELINE_BUCKETS,
  timelineBucketDescription,
  timelineBucketFilterLabel,
  timelineBucketLabel,
  timelineHorizonLabel,
  timelineItemKey,
  timelineModuleLabel,
  timelineModuleOptions,
  timelineStatusLabel,
  timelineUrgencyVariant,
  type TimelineBucket,
  type TimelineItem,
} from "@/lib/timeline";
import { cn } from "@/lib/utils";
import { useAuthStore } from "@/store/auth-store";

const SELECT_CLASSNAME =
  "h-9 rounded-md border border-input bg-transparent px-2.5 text-sm shadow-xs outline-none transition-[color,box-shadow] focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-input/30";

const EMPTY_MODULES: ModuleSetting[] = [];

interface BucketCardConfig {
  bucket: TimelineBucket;
  icon: LucideIcon;
  iconClassName: string;
}

const BUCKET_CARDS: readonly BucketCardConfig[] = [
  {
    bucket: "overdue",
    icon: CircleAlert,
    iconClassName: "bg-destructive/10 text-destructive",
  },
  {
    bucket: "today",
    icon: CalendarClock,
    iconClassName: "bg-warning/20 text-warning-foreground dark:text-warning",
  },
  {
    bucket: "upcoming",
    icon: CalendarDays,
    iconClassName: "bg-info/15 text-info",
  },
];

const BUCKET_TABLE_STYLES: Record<
  TimelineBucket,
  { groupHeader: string; groupIcon: string; rowAccent: string }
> = {
  overdue: {
    groupHeader: "bg-destructive/5 text-destructive",
    groupIcon: "text-destructive",
    rowAccent: "border-l-destructive",
  },
  today: {
    groupHeader: "bg-warning/10 text-warning-foreground dark:text-warning",
    groupIcon: "text-warning-foreground dark:text-warning",
    rowAccent: "border-l-warning",
  },
  upcoming: {
    groupHeader: "bg-info/5 text-info",
    groupIcon: "text-info",
    rowAccent: "border-l-info",
  },
};

const BUCKET_ICONS: Record<TimelineBucket, LucideIcon> = {
  overdue: CircleAlert,
  today: CalendarClock,
  upcoming: CalendarDays,
};

function formatCount(value: number): string {
  return formatInteger(value);
}

function TimelineSkeleton() {
  const { t } = useTranslation();

  return (
    <div className="space-y-6" aria-busy="true">
      <span role="status" className="sr-only">
        {t("timeline.loading")}
      </span>
      <div className="grid gap-4 sm:grid-cols-3" aria-hidden="true">
        {BUCKET_CARDS.map((card) => (
          <div key={card.bucket} className="h-28 animate-pulse rounded-xl border bg-card" />
        ))}
      </div>
      <Card className="gap-0 overflow-hidden py-0" aria-hidden="true">
        <div className="space-y-3 border-b p-4 sm:p-5">
          <div className="h-5 w-40 animate-pulse rounded bg-muted" />
          <div className="h-9 w-full max-w-md animate-pulse rounded bg-muted" />
        </div>
        <div className="space-y-2 p-4 sm:p-5">
          {[0, 1, 2, 3, 4, 5].map((item) => (
            <div key={item} className="h-12 animate-pulse rounded-md bg-muted" />
          ))}
        </div>
      </Card>
    </div>
  );
}

interface TimelineErrorCardProps {
  error: unknown;
  retrying: boolean;
  onRetry: () => void;
}

function TimelineErrorCard({ error, retrying, onRetry }: TimelineErrorCardProps) {
  const { t } = useTranslation();

  return (
    <Card role="alert">
      <CardHeader>
        <CardTitle className="flex items-center gap-2">
          <CircleAlert className="size-5 text-destructive" aria-hidden="true" />
          {t("timeline.errorTitle")}
        </CardTitle>
        <CardDescription>{describeTimelineError(error)}</CardDescription>
      </CardHeader>
      <CardContent>
        <Button variant="outline" onClick={onRetry} disabled={retrying}>
          <RefreshCw className={cn(retrying && "animate-spin")} aria-hidden="true" />
          {t("common.retry")}
        </Button>
      </CardContent>
    </Card>
  );
}

interface TimelineTableViewProps {
  items: readonly TimelineItem[];
  modules: readonly ModuleSetting[];
  onOpenRecord: (item: TimelineItem) => void;
}

function TimelineTableView({ items, modules, onOpenRecord }: TimelineTableViewProps) {
  const { t } = useTranslation();
  const groups = groupTimelineItems(items);

  return (
    <div className="w-full overflow-x-auto">
      <table className="w-full min-w-[760px] text-sm">
        <caption className="sr-only">{t("timeline.table.caption")}</caption>
        <thead className="border-b bg-muted/40 text-left text-xs text-muted-foreground">
          <tr>
            <th scope="col" className="px-4 py-2.5 font-medium sm:px-5">
              {t("timeline.table.date")}
            </th>
            <th scope="col" className="px-4 py-2.5 font-medium">
              {t("timeline.table.item")}
            </th>
            <th scope="col" className="px-4 py-2.5 font-medium">
              {t("timeline.table.status")}
            </th>
            <th scope="col" className="px-4 py-2.5 font-medium sm:px-5">
              {t("timeline.table.urgency")}
            </th>
          </tr>
        </thead>
        {groups.map((group) => {
          const GroupIcon = BUCKET_ICONS[group.bucket];
          const styles = BUCKET_TABLE_STYLES[group.bucket];

          return (
            <tbody key={group.bucket} className="divide-y">
              <tr className={styles.groupHeader}>
                <th colSpan={4} scope="colgroup" className="px-4 py-2 text-left sm:px-5">
                  <span className="inline-flex items-center gap-2 text-xs font-semibold tracking-wide uppercase">
                    <GroupIcon
                      className={cn("size-4 shrink-0", styles.groupIcon)}
                      aria-hidden="true"
                    />
                    {timelineBucketLabel(group.bucket)}
                    <span className="font-normal normal-case">
                      ({formatCount(group.items.length)})
                    </span>
                  </span>
                </th>
              </tr>
              {group.items.map((item) => {
                const moduleLabel = timelineModuleLabel(
                  item.module_key,
                  modules,
                  item.module_label,
                );
                const statusLabel = timelineStatusLabel(modules, item.module_key, item.status);
                const urgencyVariant = timelineUrgencyVariant(item.bucket);
                const urgencyLabel = formatDaysRemaining(item.days_remaining);

                return (
                  <tr key={timelineItemKey(item)} className="transition-colors hover:bg-muted/30">
                    <td
                      className={cn(
                        "border-l-4 px-4 py-3 align-top whitespace-nowrap sm:px-5",
                        styles.rowAccent,
                      )}
                    >
                      <span className="block font-medium tabular-nums">
                        {formatModuleDate(item.date)}
                      </span>
                      <span className="block text-xs text-muted-foreground">{item.date_label}</span>
                    </td>
                    <td className="max-w-[420px] min-w-[220px] px-4 py-3 align-top">
                      <button
                        type="button"
                        onClick={() => onOpenRecord(item)}
                        aria-label={t("timeline.table.viewDetailsAria", { title: item.title })}
                        title={item.title}
                        className="line-clamp-2 cursor-pointer rounded-sm text-left font-medium break-words underline-offset-4 outline-none hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                      >
                        {item.title}
                      </button>
                      {item.subtitle && (
                        <p
                          className="mt-0.5 truncate text-xs text-muted-foreground"
                          title={item.subtitle}
                        >
                          {item.subtitle}
                        </p>
                      )}
                      <Badge variant="secondary" className="mt-1.5 max-w-full">
                        <span className="truncate">{moduleLabel}</span>
                      </Badge>
                    </td>
                    <td className="px-4 py-3 align-top">
                      {statusLabel === "—" ? (
                        <span className="text-muted-foreground">—</span>
                      ) : (
                        <Badge variant="outline">{statusLabel}</Badge>
                      )}
                    </td>
                    <td className="px-4 py-3 align-top sm:px-5">
                      <Badge variant={urgencyVariant}>{urgencyLabel}</Badge>
                    </td>
                  </tr>
                );
              })}
            </tbody>
          );
        })}
      </table>
    </div>
  );
}

/**
 * Deadlines Timeline (`/timeline`, WERP-046).
 *
 * Consumes `GET /api/timeline` via TanStack Query: summary cards by bucket
 * (clickable to filter), module/bucket filters sent to the API, grouped table
 * with urgency highlighting, and a reusable `RecordDetailsModal` to inspect
 * each deadline record without leaving the page.
 */
export function TimelinePage() {
  const { t } = useTranslation();
  useDocumentTitle(t("timeline.documentTitle"));

  const { data: modules = EMPTY_MODULES } = useModuleSettings();
  const refreshSession = useAuthStore((state) => state.refreshSession);
  const [moduleFilter, setModuleFilter] = useState<ModuleKey | null>(null);
  const [bucketFilter, setBucketFilter] = useState<TimelineBucket | null>(null);
  const [detailsTarget, setDetailsTarget] = useState<{
    moduleKey: ModuleKey;
    recordId: string;
  } | null>(null);

  const filters: TimelineFilters = { module: moduleFilter, bucket: bucketFilter };
  const timelineQuery = useTimeline(filters);
  const data = timelineQuery.data;
  const summary = data?.summary;
  const items = data?.items ?? [];
  const byModule = summary?.by_module;

  const moduleOptions = useMemo(
    () => timelineModuleOptions(byModule, modules),
    [byModule, modules],
  );
  const hasActiveFilters = moduleFilter !== null || bucketFilter !== null;

  const queryError = timelineQuery.error;
  useEffect(() => {
    if (queryError instanceof ApiError && queryError.isUnauthenticated) {
      void refreshSession();
    }
  }, [queryError, refreshSession]);

  useEffect(() => {
    if (!moduleFilter || !byModule) return;
    if (moduleOptions.some((option) => option.key === moduleFilter)) return;

    setModuleFilter(null);
  }, [byModule, moduleFilter, moduleOptions]);

  function clearFilters() {
    setModuleFilter(null);
    setBucketFilter(null);
  }

  function toggleBucketFilter(bucket: TimelineBucket) {
    setBucketFilter((current) => (current === bucket ? null : bucket));
  }

  function openRecordDetails(item: TimelineItem) {
    if (!isModuleKey(item.module_key) || !item.id.trim()) return;

    setDetailsTarget({ moduleKey: item.module_key, recordId: item.id });
  }

  function handleDetailsOpenChange(open: boolean) {
    if (open) return;

    setDetailsTarget(null);
  }

  return (
    <div className="space-y-8">
      <section className="space-y-3">
        <Badge variant="info">{t("timeline.badge")}</Badge>
        <div className="flex flex-wrap items-start justify-between gap-3">
          <div className="space-y-2">
            <h1 className="text-3xl font-semibold tracking-tight">{t("timeline.title")}</h1>
            <p className="max-w-2xl text-muted-foreground">{t("timeline.description")}</p>
          </div>
          {data && (
            <Badge variant="outline" className="gap-1.5 px-2.5 py-1">
              <CalendarClock className="size-3.5" aria-hidden="true" />
              {timelineHorizonLabel(data.window_days)}
            </Badge>
          )}
        </div>
      </section>

      {timelineQuery.isPending ? (
        <TimelineSkeleton />
      ) : timelineQuery.isError ? (
        <TimelineErrorCard
          error={timelineQuery.error}
          retrying={timelineQuery.isFetching}
          onRetry={() => void timelineQuery.refetch()}
        />
      ) : data && summary ? (
        <>
          <section className="space-y-3" aria-labelledby="timeline-summary-heading">
            <div className="space-y-1">
              <h2 id="timeline-summary-heading" className="text-lg font-semibold tracking-tight">
                {t("timeline.summary.title")}
              </h2>
              <p className="text-sm text-muted-foreground">{t("timeline.summary.description")}</p>
            </div>
            <div className="grid gap-4 sm:grid-cols-3">
              {BUCKET_CARDS.map((card) => {
                const Icon = card.icon;
                const count = summary[card.bucket];
                const active = bucketFilter === card.bucket;
                const label = timelineBucketLabel(card.bucket);

                return (
                  <button
                    key={card.bucket}
                    type="button"
                    aria-pressed={active}
                    aria-label={t(
                      active ? "timeline.summary.removeFilterAria" : "timeline.summary.filterAria",
                      { label, count, value: formatCount(count) },
                    )}
                    onClick={() => toggleBucketFilter(card.bucket)}
                    className={cn(
                      "flex cursor-pointer flex-col gap-3 rounded-xl border bg-card p-4 text-left shadow-sm transition-colors outline-none",
                      "hover:bg-muted/30 focus-visible:ring-[3px] focus-visible:ring-ring/50",
                      active && "border-primary ring-2 ring-primary/30",
                    )}
                  >
                    <span className="flex items-center justify-between gap-2">
                      <span className="flex items-center gap-2 text-sm font-medium">
                        <span
                          className={cn(
                            "flex size-8 shrink-0 items-center justify-center rounded-lg",
                            card.iconClassName,
                          )}
                        >
                          <Icon className="size-4" aria-hidden="true" />
                        </span>
                        <span>{label}</span>
                      </span>
                      {active && (
                        <Badge variant="secondary">{t("timeline.summary.activeFilter")}</Badge>
                      )}
                    </span>
                    <span className="text-3xl font-semibold tabular-nums">
                      {formatCount(count)}
                    </span>
                    <span className="text-xs text-muted-foreground">
                      {timelineBucketDescription(card.bucket)}
                    </span>
                  </button>
                );
              })}
            </div>
          </section>

          <Card className="gap-0 overflow-hidden py-0">
            <CardHeader className="space-y-4 border-b p-4 sm:p-5">
              <div className="flex flex-wrap items-start justify-between gap-2">
                <div className="space-y-1">
                  <h2 id="timeline-table-heading" className="text-lg font-semibold tracking-tight">
                    {t("timeline.table.title")}
                  </h2>
                  <p className="text-sm text-muted-foreground">{t("timeline.table.description")}</p>
                </div>
                {timelineQuery.isFetching && (
                  <span
                    role="status"
                    className="inline-flex items-center gap-1.5 text-xs text-muted-foreground"
                  >
                    <Loader2 className="size-3.5 animate-spin" aria-hidden="true" />
                    {t("timeline.table.updating")}
                  </span>
                )}
              </div>

              <div className="flex flex-wrap items-end gap-3">
                <div className="space-y-1">
                  <label
                    htmlFor="timeline-module-filter"
                    className="block text-xs font-medium text-muted-foreground"
                  >
                    {t("timeline.filters.module")}
                  </label>
                  <select
                    id="timeline-module-filter"
                    value={moduleFilter ?? ""}
                    onChange={(event) => {
                      const value = event.target.value;
                      setModuleFilter(isModuleKey(value) ? value : null);
                    }}
                    disabled={moduleOptions.length === 0}
                    className={cn(
                      SELECT_CLASSNAME,
                      "w-full min-w-48 sm:w-56",
                      moduleFilter && "border-primary/60",
                    )}
                  >
                    <option value="">{t("timeline.filters.allModules")}</option>
                    {moduleOptions.map((option) => (
                      <option key={option.key} value={option.key}>
                        {option.label}
                      </option>
                    ))}
                  </select>
                </div>

                <div className="space-y-1">
                  <label
                    htmlFor="timeline-bucket-filter"
                    className="block text-xs font-medium text-muted-foreground"
                  >
                    {t("timeline.filters.urgency")}
                  </label>
                  <select
                    id="timeline-bucket-filter"
                    value={bucketFilter ?? ""}
                    onChange={(event) => {
                      const value = event.target.value;
                      setBucketFilter(isTimelineBucket(value) ? value : null);
                    }}
                    className={cn(
                      SELECT_CLASSNAME,
                      "w-full min-w-40 sm:w-44",
                      bucketFilter && "border-primary/60",
                    )}
                  >
                    <option value="">{t("timeline.filters.all")}</option>
                    {TIMELINE_BUCKETS.map((bucket) => (
                      <option key={bucket} value={bucket}>
                        {timelineBucketFilterLabel(bucket)}
                      </option>
                    ))}
                  </select>
                </div>

                <div className="flex items-center gap-2">
                  <ListFilter
                    className="hidden size-4 text-muted-foreground sm:block"
                    aria-hidden="true"
                  />
                  {hasActiveFilters && (
                    <Button type="button" variant="ghost" size="sm" onClick={clearFilters}>
                      <X aria-hidden="true" />
                      {t("timeline.filters.clear")}
                    </Button>
                  )}
                </div>
              </div>
            </CardHeader>

            <CardContent className="p-0" aria-busy={timelineQuery.isFetching || undefined}>
              {items.length === 0 ? (
                <div className="flex flex-col items-center justify-center gap-3 px-6 py-12 text-center">
                  <span className="flex size-12 items-center justify-center rounded-full bg-muted text-muted-foreground">
                    {hasActiveFilters ? (
                      <ListFilter className="size-6" aria-hidden="true" />
                    ) : (
                      <CheckCircle2 className="size-6 text-success" aria-hidden="true" />
                    )}
                  </span>
                  <div className="space-y-1">
                    <p className="text-sm font-medium">
                      {hasActiveFilters
                        ? t("timeline.table.emptyFilteredTitle")
                        : t("timeline.table.emptyTitle")}
                    </p>
                    <p className="max-w-md text-xs text-muted-foreground">
                      {hasActiveFilters
                        ? t("timeline.table.emptyFilteredDescription")
                        : t("timeline.table.emptyDescription", {
                            horizon: timelineHorizonLabel(data.window_days),
                          })}
                    </p>
                  </div>
                  {hasActiveFilters && (
                    <Button type="button" variant="outline" size="sm" onClick={clearFilters}>
                      <X aria-hidden="true" />
                      {t("timeline.filters.clear")}
                    </Button>
                  )}
                </div>
              ) : (
                <TimelineTableView
                  items={items}
                  modules={modules}
                  onOpenRecord={openRecordDetails}
                />
              )}
            </CardContent>
          </Card>
        </>
      ) : null}

      <RecordDetailsModal
        open={detailsTarget !== null}
        onOpenChange={handleDetailsOpenChange}
        moduleKey={detailsTarget?.moduleKey ?? null}
        recordId={detailsTarget?.recordId ?? null}
      />
    </div>
  );
}
