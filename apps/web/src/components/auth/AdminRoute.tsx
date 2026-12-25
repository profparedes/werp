import { Navigate, Outlet } from "react-router";

import { useAuthStore } from "@/store/auth-store";

/**
 * Restricts admin-only routes (e.g. Configurações) to the `admin` role.
 *
 * Authorization remains enforced by the API (`manage-module-settings` gate);
 * this guard only avoids rendering a screen the user cannot operate.
 */
export function AdminRoute() {
  const role = useAuthStore((state) => state.user?.role);

  if (role !== "admin") {
    return <Navigate to="/" replace />;
  }

  return <Outlet />;
}
