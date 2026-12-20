import type { ModuleColumnType } from "@werp/shared-types";

import type { UserRole } from "@/store/auth-store";

const ROLE_LABELS: Record<UserRole, string> = {
  admin: "Administrador",
  engineer: "Engenheiro",
  inspector: "Inspetor",
  viewer: "Visualizador",
};

/** Rótulo em português para o perfil do usuário retornado pela API. */
export function roleLabel(role: UserRole | null | undefined): string {
  return role ? (ROLE_LABELS[role] ?? "Usuário") : "Usuário";
}

const COLUMN_TYPE_LABELS: Record<ModuleColumnType, string> = {
  text: "Texto",
  textarea: "Texto longo",
  date: "Data",
  number: "Número",
  select: "Seleção",
  boolean: "Sim/Não",
  reference: "Referência",
};

/** Rótulo em português para o tipo de coluna do catálogo. */
export function columnTypeLabel(type: ModuleColumnType): string {
  return COLUMN_TYPE_LABELS[type] ?? type;
}

/** Iniciais para avatar textual (ex.: "Maria Silva" → "MS"). */
export function getInitials(name: string): string {
  const parts = name.trim().split(/\s+/).filter(Boolean);
  if (parts.length === 0) return "?";

  const first = parts[0][0] ?? "";
  const last = parts.length > 1 ? (parts[parts.length - 1][0] ?? "") : "";

  return `${first}${last}`.toUpperCase();
}
