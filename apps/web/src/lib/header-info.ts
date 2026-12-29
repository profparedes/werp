const EMPTY_VALUE = "—";
const CNPJ_NOT_INFORMED = "Não informado";

const PLAN_LABELS: Record<string, string> = {
  mvp: "MVP",
  free: "Gratuito",
  starter: "Inicial",
  basic: "Básico",
  pro: "Profissional",
  professional: "Profissional",
  enterprise: "Empresa",
};

const memberSinceFormatter = new Intl.DateTimeFormat("pt-BR", {
  dateStyle: "short",
  timeZone: "UTC",
});

/** Formats a CNPJ as `00.000.000/0000-00` or returns "Não informado" when absent. */
export function formatCnpj(cnpj: string | null | undefined): string {
  const raw = cnpj?.trim();
  if (!raw) return CNPJ_NOT_INFORMED;

  const digits = raw.replace(/\D/g, "");
  if (digits.length === 14) {
    return digits.replace(/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})$/, "$1.$2.$3/$4-$5");
  }

  return raw;
}

/** Friendly label for the tenant plan, falling back to the raw API value. */
export function formatPlan(plan: string | null | undefined): string {
  const raw = plan?.trim();
  if (!raw) return EMPTY_VALUE;

  return PLAN_LABELS[raw.toLowerCase()] ?? raw;
}

/** Formats an ISO timestamp as a pt-BR date or `—` when null/invalid. */
export function formatMemberSince(value: string | null | undefined): string {
  if (!value) return EMPTY_VALUE;

  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return EMPTY_VALUE;

  return memberSinceFormatter.format(date);
}

/** Portuguese label for the user active flag. */
export function formatUserStatus(isActive: boolean): string {
  return isActive ? "Ativo" : "Inativo";
}
