import { i18n } from "../i18n/config";
import { formatInteger } from "../i18n/format";

/** Window (in days) in which an RQS is considered "expiring soon". */
export const RQS_EXPIRING_SOON_DAYS = 30;

export type RqsValidityStatus = "valid" | "expiring" | "expired" | "unknown";

export type RqsValidityBadgeVariant = "success" | "warning" | "destructive" | "outline";

export interface RqsValidity {
  status: RqsValidityStatus;
  /** Days until expiration (negative if already expired); `null` when no valid date. */
  daysRemaining: number | null;
  label: string;
  variant: RqsValidityBadgeVariant;
}

const DATE_PREFIX = /^(\d{4})-(\d{2})-(\d{2})(?:$|[T\s])/;
const MS_PER_DAY = 86_400_000;

function utcDayStart(date: Date): number {
  return Date.UTC(date.getUTCFullYear(), date.getUTCMonth(), date.getUTCDate());
}

function parseDateDayStart(value: unknown): number | null {
  if (typeof value !== "string") return null;

  const match = DATE_PREFIX.exec(value.trim());
  if (!match) return null;

  const [, year, month, day] = match;
  const timestamp = Date.UTC(Number(year), Number(month) - 1, Number(day));
  if (Number.isNaN(timestamp)) return null;

  // Reject dates that overflow the calendar (e.g., 2026-02-30).
  const normalized = new Date(timestamp).toISOString().slice(0, 10);
  if (normalized !== `${year}-${month}-${day}`) return null;

  return timestamp;
}

/**
 * Calculates RQS validity status from `expiration_date` (`YYYY-MM-DD` date,
 * compared in UTC against the current day):
 *
 * - expired: expiration before today;
 * - expiring soon: from today through {@link RQS_EXPIRING_SOON_DAYS} days;
 * - valid: more than {@link RQS_EXPIRING_SOON_DAYS} days.
 */
export function rqsValidity(
  expirationDate: unknown,
  referenceDate: Date = new Date(),
): RqsValidity {
  const expiration = parseDateDayStart(expirationDate);

  if (expiration === null) {
    return {
      status: "unknown",
      daysRemaining: null,
      label: i18n.t("modules.validity.unknown"),
      variant: "outline",
    };
  }

  const daysRemaining = Math.round((expiration - utcDayStart(referenceDate)) / MS_PER_DAY);

  if (daysRemaining < 0) {
    return {
      status: "expired",
      daysRemaining,
      label: i18n.t("modules.validity.expired"),
      variant: "destructive",
    };
  }

  if (daysRemaining === 0) {
    return {
      status: "expiring",
      daysRemaining,
      label: i18n.t("modules.validity.today"),
      variant: "warning",
    };
  }

  if (daysRemaining <= RQS_EXPIRING_SOON_DAYS) {
    return {
      status: "expiring",
      daysRemaining,
      label: i18n.t("modules.validity.expiring", {
        count: daysRemaining,
        value: formatInteger(daysRemaining),
      }),
      variant: "warning",
    };
  }

  return {
    status: "valid",
    daysRemaining,
    label: i18n.t("modules.validity.valid"),
    variant: "success",
  };
}
