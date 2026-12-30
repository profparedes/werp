import { isModuleKey } from "@werp/shared-types";
import type { ModuleDefinition, ModuleKey } from "@werp/shared-types";

import { i18n } from "../i18n/config";
import { formatInteger } from "../i18n/format";
import { ApiError } from "./api";

/**
 * Pure contracts and formatting helpers for the Timeline page (WERP-046).
 *
 * The API (`GET /api/timeline`, WERP-045) remains the source of truth for
 * buckets, ordering and filters; these helpers only group, label and format
 * what the API returns.
 */

export const TIMELINE_BUCKETS = ["overdue", "today", "upcoming"] as const;

export type TimelineBucket = (typeof TIMELINE_BUCKETS)[number];

export const TIMELINE_EMPTY_VALUE = "—";

export interface TimelineItem {
  id: string;
  module_key: ModuleKey;
  module_label: string;
  title: string;
  subtitle: string | null;
  date: string;
  date_field: string;
  date_label: string;
  days_remaining: number;
  bucket: TimelineBucket;
  status: string | null;
}

export interface TimelineBucketCounts {
  overdue: number;
  today: number;
  upcoming: number;
  total: number;
}

export interface TimelineSummary extends TimelineBucketCounts {
  by_module: Record<string, TimelineBucketCounts>;
}

export interface TimelineResponse {
  generated_at: string;
  today: string;
  window_days: number;
  filters: {
    module: ModuleKey | null;
    bucket: TimelineBucket | null;
  };
  summary: TimelineSummary;
  items: TimelineItem[];
}

export interface TimelineGroup {
  bucket: TimelineBucket;
  items: TimelineItem[];
}

export interface TimelineModuleOption {
  key: ModuleKey;
  label: string;
}

export interface TimelineModuleOptionSource {
  key: string;
  label?: string | null;
  is_enabled?: boolean;
}

export type TimelineModuleLike = Pick<ModuleDefinition, "key" | "label"> &
  Partial<Pick<ModuleDefinition, "columns">> & { is_enabled?: boolean };

export type TimelineModuleDetails = Pick<ModuleDefinition, "key" | "columns">;

export type TimelineUrgencyVariant = "destructive" | "warning" | "info";

export function isTimelineBucket(value: string | null | undefined): value is TimelineBucket {
  return Boolean(value && (TIMELINE_BUCKETS as readonly string[]).includes(value));
}

/** Summary card/group label for a bucket. */
export function timelineBucketLabel(bucket: TimelineBucket): string {
  return i18n.t(`timeline.buckets.${bucket}.label`);
}

/** Short filter option label for a bucket. */
export function timelineBucketFilterLabel(bucket: TimelineBucket): string {
  return i18n.t(`timeline.buckets.${bucket}.filterLabel`);
}

/** Short helper text explaining each bucket. */
export function timelineBucketDescription(bucket: TimelineBucket): string {
  return i18n.t(`timeline.buckets.${bucket}.description`);
}

export function timelineHorizonLabel(windowDays: number): string {
  const days = Number.isFinite(windowDays) ? Math.max(0, Math.trunc(windowDays)) : 0;

  if (days === 0) return i18n.t("timeline.horizon.today");

  return i18n.t("timeline.horizon.next", { count: days, value: formatInteger(days) });
}

/** Human-readable urgency text for a deadline item. */
export function formatDaysRemaining(daysRemaining: number): string {
  const days = Math.max(0, Math.trunc(Math.abs(daysRemaining)));
  const value = formatInteger(days);

  if (daysRemaining < 0) {
    return i18n.t("timeline.daysRemaining.overdue", { count: days, value });
  }

  if (daysRemaining === 0) return i18n.t("timeline.daysRemaining.today");

  return i18n.t("timeline.daysRemaining.upcoming", { count: days, value });
}

export function timelineUrgencyVariant(bucket: TimelineBucket): TimelineUrgencyVariant {
  switch (bucket) {
    case "overdue":
      return "destructive";
    case "today":
      return "warning";
    case "upcoming":
      return "info";
  }
}

/** Stable React key for a Timeline item (`module_key:id`). */
export function timelineItemKey(item: Pick<TimelineItem, "module_key" | "id">): string {
  return `${item.module_key}:${item.id}`;
}

/**
 * Groups items into the fixed bucket order (`overdue → today → upcoming`),
 * preserving the API ordering inside each group and skipping empty buckets.
 */
export function groupTimelineItems(items: readonly TimelineItem[]): TimelineGroup[] {
  const groups: TimelineGroup[] = [];

  for (const bucket of TIMELINE_BUCKETS) {
    const bucketItems = items.filter((item) => item.bucket === bucket);
    if (bucketItems.length > 0) {
      groups.push({ bucket, items: bucketItems });
    }
  }

  return groups;
}

/**
 * Module filter options derived from `summary.by_module`, ordered by the
 * official catalog order and labeled with the catalog labels. Disabled catalog
 * modules are skipped; unknown keys fall back to the raw key.
 */
export function timelineModuleOptions(
  byModule: Record<string, unknown> | null | undefined,
  modules: readonly TimelineModuleOptionSource[],
): TimelineModuleOption[] {
  const presentKeys = Object.keys(byModule ?? {}).filter(isModuleKey);
  if (presentKeys.length === 0) return [];

  const present = new Set<string>(presentKeys);
  const sourceByKey = new Map<string, TimelineModuleOptionSource>();
  for (const module of modules) sourceByKey.set(module.key, module);

  const options: TimelineModuleOption[] = [];
  const handled = new Set<string>();

  for (const module of modules) {
    if (!present.has(module.key) || handled.has(module.key)) continue;

    handled.add(module.key);
    if (module.is_enabled === false) continue;

    const label = module.label?.trim();
    options.push({ key: module.key as ModuleKey, label: label ? label : module.key });
  }

  for (const key of presentKeys) {
    if (handled.has(key)) continue;

    const source = sourceByKey.get(key);
    if (source?.is_enabled === false) {
      handled.add(key);
      continue;
    }

    const label = source?.label?.trim();
    options.push({ key, label: label ? label : key });
    handled.add(key);
  }

  return options;
}

/** Catalog label for a module with fallbacks to the API label and raw key. */
export function timelineModuleLabel(
  moduleKey: string,
  modules: readonly TimelineModuleLike[],
  fallbackLabel?: string | null,
): string {
  const catalogLabel = modules.find((module) => module.key === moduleKey)?.label?.trim();
  if (catalogLabel) return catalogLabel;

  const fallback = fallbackLabel?.trim();
  if (fallback) return fallback;

  return moduleKey;
}

/**
 * Friendly status label from the catalog select options (`status` column),
 * falling back to the raw value or `—` when empty/unknown.
 */
export function timelineStatusLabel(
  modules: readonly TimelineModuleDetails[],
  moduleKey: string,
  status: string | null | undefined,
): string {
  const raw = status?.trim();
  if (!raw) return TIMELINE_EMPTY_VALUE;

  const statusColumn = modules
    .find((module) => module.key === moduleKey)
    ?.columns.find((column) => column.key === "status");
  const option = statusColumn?.options.find((item) => item.value === raw);

  return option?.label?.trim() || raw;
}

/** Localized fallback message for unexpected Timeline errors. */
export function timelineErrorFallback(): string {
  return i18n.t("timeline.errors.fallback");
}

/** Maps API/network errors to localized friendly messages. */
export function describeTimelineError(error: unknown): string {
  if (error instanceof ApiError) {
    if (error.isUnauthenticated) {
      return i18n.t("timeline.errors.sessionExpired");
    }

    if (error.isValidationError) {
      const details = Object.values(error.fieldErrors).flat();
      if (details.length > 0) return `${error.message} ${details.join(" ")}`;

      return i18n.t("timeline.errors.validationFallback");
    }

    if (error.code === "NETWORK_ERROR") {
      return i18n.t("timeline.errors.network");
    }

    if (error.code === "TIMEOUT") {
      return i18n.t("timeline.errors.timeout");
    }

    return error.message || timelineErrorFallback();
  }

  if (error instanceof Error && error.message) return error.message;

  return timelineErrorFallback();
}
