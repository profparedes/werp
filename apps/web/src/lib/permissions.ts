import type { UserRole } from "@/store/auth-store";

/**
 * Roles allowed to write to modules.
 *
 * Mirrors Laravel's `CrudPolicy::writableRoles()` (admin, engineer, and
 * inspector). Final authorization remains in the API; this helper only avoids
 * showing actions that would return `403`.
 */
export const WRITABLE_ROLES: readonly UserRole[] = ["admin", "engineer", "inspector"];

export function canWriteModule(role: UserRole | null | undefined): boolean {
  return role !== null && role !== undefined && WRITABLE_ROLES.includes(role);
}
