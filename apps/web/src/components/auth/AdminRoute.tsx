import { Navigate, Outlet } from "react-router";

import { useAuthStore } from "@/store/auth-store";

/**
 * Restringe rotas administrativas (ex.: Configurações) ao perfil `admin`.
 *
 * A autorização real continua na API (Gate `manage-module-settings`); esta
 * guarda apenas evita renderizar uma tela que o usuário não pode operar.
 */
export function AdminRoute() {
  const role = useAuthStore((state) => state.user?.role);

  if (role !== "admin") {
    return <Navigate to="/" replace />;
  }

  return <Outlet />;
}
