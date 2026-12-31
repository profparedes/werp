import { Navigate, Outlet } from "react-router";

import { routes } from "@/lib/routes";
import { useAuthStore } from "@/store/auth-store";

/**
 * Restricts admin-only routes to the `admin` role.
 *
 * Since WERP-054, `/settings` is available to every authenticated user
 * (the language card is personal and module/column settings are rendered only
 * for admins). This guard remains available for future admin-only routes.
 * Authorization remains enforced by the API (`manage-module-settings` gate).
 */
export function AdminRoute() {
  const role = useAuthStore((state) => state.user?.role);

  if (role !== "admin") {
    return <Navigate to={routes.dashboard} replace />;
  }

  return <Outlet />;
}
