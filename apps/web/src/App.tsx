import { BrowserRouter, Route, Routes } from "react-router";

import { RootLayout } from "@/components/layout/RootLayout";
import { DashboardPage } from "@/pages/DashboardPage";
import { FilesPage } from "@/pages/FilesPage";
import { LoginPage } from "@/pages/LoginPage";
import { ModulePage } from "@/pages/ModulePage";
import { NotFoundPage } from "@/pages/NotFoundPage";
import { SettingsPage } from "@/pages/SettingsPage";

function App() {
  return (
    <BrowserRouter>
      <Routes>
        <Route element={<RootLayout />}>
          <Route index element={<DashboardPage />} />
          <Route path="configuracoes" element={<SettingsPage />} />
          <Route path="arquivos" element={<FilesPage />} />
          <Route path="modulos/:moduleKey" element={<ModulePage />} />
          <Route path="*" element={<NotFoundPage />} />
        </Route>
        <Route path="entrar" element={<LoginPage />} />
      </Routes>
    </BrowserRouter>
  );
}

export default App;
