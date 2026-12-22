import type { UserRole } from "@/store/auth-store";

/**
 * Perfis com permissão de escrita nos módulos.
 *
 * Espelha `CrudPolicy::writableRoles()` do Laravel (admin, engineer e
 * inspector). A autorização definitiva continua na API; este helper apenas
 * evita exibir ações que retornariam `403`.
 */
export const WRITABLE_ROLES: readonly UserRole[] = ["admin", "engineer", "inspector"];

export function canWriteModule(role: UserRole | null | undefined): boolean {
  return role !== null && role !== undefined && WRITABLE_ROLES.includes(role);
}
