import { useEffect } from "react";
import { BrowserRouter, Route, Routes } from "react-router";

import { AdminRoute } from "@/components/auth/AdminRoute";
import { ProtectedRoute } from "@/components/auth/ProtectedRoute";
import { AppShell } from "@/components/layout/AppShell";
import { DashboardPage } from "@/pages/DashboardPage";
import { FilesPage } from "@/pages/FilesPage";
import { LoginPage } from "@/pages/LoginPage";
import { ModulePage } from "@/pages/ModulePage";
import { NotFoundPage } from "@/pages/NotFoundPage";
import { SettingsPage } from "@/pages/SettingsPage";
import { TimelinePage } from "@/pages/TimelinePage";
import { useAuthStore } from "@/store/auth-store";

function App() {
  const initialize = useAuthStore((state) => state.initialize);

  useEffect(() => {
    void initialize();
  }, [initialize]);

  return (
    <BrowserRouter>
      <Routes>
        <Route element={<ProtectedRoute />}>
          <Route element={<AppShell />}>
            <Route index element={<DashboardPage />} />
            <Route path="timeline" element={<TimelinePage />} />
            <Route element={<AdminRoute />}>
              <Route path="configuracoes" element={<SettingsPage />} />
            </Route>
            <Route path="arquivos" element={<FilesPage />} />
            <Route path="modulos/:moduleKey" element={<ModulePage />} />
            <Route path="*" element={<NotFoundPage />} />
          </Route>
        </Route>
        <Route path="entrar" element={<LoginPage />} />
      </Routes>
    </BrowserRouter>
  );
}

export default App;
