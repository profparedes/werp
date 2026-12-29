import { i18n } from "../i18n/config";
import { getActiveLocale } from "../i18n/format";
import { getIntlLocale, type SupportedLocale } from "../i18n/locale";

const EMPTY_VALUE = "—";

const PLAN_KEYS: Record<string, string> = {
  mvp: "labels.plans.mvp",
  free: "labels.plans.free",
  starter: "labels.plans.starter",
  basic: "labels.plans.basic",
  pro: "labels.plans.professional",
  professional: "labels.plans.professional",
  enterprise: "labels.plans.enterprise",
};

/** Formats a CNPJ as `00.000.000/0000-00` or returns the localized unknown value. */
export function formatCnpj(cnpj: string | null | undefined): string {
  const raw = cnpj?.trim();
  if (!raw) return i18n.t("common.notInformed");

  const digits = raw.replace(/\D/g, "");
  if (digits.length === 14) {
    return digits.replace(/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})$/, "$1.$2.$3/$4-$5");
  }

  return raw;
}

/** Friendly localized label for the tenant plan, falling back to the raw API value. */
export function formatPlan(plan: string | null | undefined): string {
  const raw = plan?.trim();
  if (!raw) return EMPTY_VALUE;

  const key = PLAN_KEYS[raw.toLowerCase()];
  return key ? i18n.t(key) : raw;
}

/** Formats an ISO timestamp as a short date in the active locale or `—` when invalid. */
export function formatMemberSince(
  value: string | null | undefined,
  locale: SupportedLocale = getActiveLocale(),
): string {
  if (!value) return EMPTY_VALUE;

  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return EMPTY_VALUE;

  return new Intl.DateTimeFormat(getIntlLocale(locale), {
    dateStyle: "short",
    timeZone: "UTC",
  }).format(date);
}

/** Localized label for the user active flag. */
export function formatUserStatus(isActive: boolean): string {
  return i18n.t(isActive ? "common.active" : "common.inactive");
}
