import { useEffect } from "react";
import { BrowserRouter, Navigate, Route, Routes, useLocation } from "react-router";

import { ProtectedRoute } from "@/components/auth/ProtectedRoute";
import { AppShell } from "@/components/layout/AppShell";
import { DashboardPage } from "@/pages/DashboardPage";
import { FilesPage } from "@/pages/FilesPage";
import { LoginPage } from "@/pages/LoginPage";
import { ModulePage } from "@/pages/ModulePage";
import { NotFoundPage } from "@/pages/NotFoundPage";
import { SettingsPage } from "@/pages/SettingsPage";
import { TimelinePage } from "@/pages/TimelinePage";
import { legacyRedirectTarget, legacyRoutes, routePattern, routes } from "@/lib/routes";
import { useAuthStore } from "@/store/auth-store";

function LegacyRedirect() {
  const location = useLocation();
  const target = legacyRedirectTarget(location);

  return <Navigate to={target ?? routes.dashboard} replace />;
}

function App() {
  const initialize = useAuthStore((state) => state.initialize);

  useEffect(() => {
    void initialize();
  }, [initialize]);

  return (
    <BrowserRouter>
      <Routes>
        <Route path={routePattern(legacyRoutes.login)} element={<LegacyRedirect />} />
        <Route path={routePattern(legacyRoutes.settings)} element={<LegacyRedirect />} />
        <Route path={routePattern(legacyRoutes.files)} element={<LegacyRedirect />} />
        <Route path={routePattern(legacyRoutes.modules)} element={<LegacyRedirect />} />
        <Route path={routePattern(legacyRoutes.module)} element={<LegacyRedirect />} />
        <Route element={<ProtectedRoute />}>
          <Route element={<AppShell />}>
            <Route index element={<DashboardPage />} />
            <Route path={routePattern(routes.timeline)} element={<TimelinePage />} />
            <Route path={routePattern(routes.settings)} element={<SettingsPage />} />
            <Route path={routePattern(routes.files)} element={<FilesPage />} />
            <Route path={routePattern(routes.module)} element={<ModulePage />} />
            <Route path={routePattern(routes.notFound)} element={<NotFoundPage />} />
          </Route>
        </Route>
        <Route path={routePattern(routes.login)} element={<LoginPage />} />
      </Routes>
    </BrowserRouter>
  );
}

export default App;
