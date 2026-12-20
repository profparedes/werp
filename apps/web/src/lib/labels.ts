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

/** Iniciais para avatar textual (ex.: "Maria Silva" → "MS"). */
export function getInitials(name: string): string {
  const parts = name.trim().split(/\s+/).filter(Boolean);
  if (parts.length === 0) return "?";

  const first = parts[0][0] ?? "";
  const last = parts.length > 1 ? (parts[parts.length - 1][0] ?? "") : "";

  return `${first}${last}`.toUpperCase();
}
