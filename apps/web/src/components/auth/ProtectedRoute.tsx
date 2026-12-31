import { useTranslation } from "react-i18next";
import { Navigate, Outlet, useLocation } from "react-router";

import { AuthLoading } from "@/components/auth/AuthLoading";
import { routes } from "@/lib/routes";
import { useAuthStore } from "@/store/auth-store";

export function ProtectedRoute() {
  const { t } = useTranslation();
  const status = useAuthStore((state) => state.status);
  const location = useLocation();

  if (status === "initializing") {
    return <AuthLoading label={t("auth.loading.validating")} />;
  }

  if (status !== "authenticated") {
    return (
      <Navigate
        to={routes.login}
        replace
        state={{ from: `${location.pathname}${location.search}${location.hash}` }}
      />
    );
  }

  return <Outlet />;
}
