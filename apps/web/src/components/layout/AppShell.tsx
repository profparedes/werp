import { useState } from "react";
import { Outlet } from "react-router";

import { AppHeader } from "@/components/layout/AppHeader";
import { SidebarNav } from "@/components/layout/SidebarNav";
import { FileDrawerHost } from "@/components/files/FileDrawerHost";
import { Sheet, SheetContent, SheetDescription, SheetTitle } from "@/components/ui/sheet";
import { cn } from "@/lib/utils";
import { useUiStore } from "@/store/ui-store";

/**
 * Main authenticated layout.
 *
 * Desktop: fixed sidebar, collapsible into an icon rail (`useUiStore.sidebarOpen`).
 * Mobile: the same navigation in a drawer (`Sheet`) opened by the header.
 * Child route content renders in `<Outlet />`.
 */
export function AppShell() {
  const sidebarOpen = useUiStore((state) => state.sidebarOpen);
  const toggleSidebar = useUiStore((state) => state.toggleSidebar);
  const [mobileSidebarOpen, setMobileSidebarOpen] = useState(false);

  function closeMobileSidebar() {
    setMobileSidebarOpen(false);
  }

  return (
    <div className="flex min-h-screen bg-background text-foreground">
      <aside
        aria-label="Barra lateral"
        className={cn(
          "sticky top-0 hidden h-screen shrink-0 border-r border-sidebar-border transition-[width] duration-200 lg:flex lg:flex-col",
          sidebarOpen ? "w-64" : "w-[4.75rem]",
        )}
      >
        <SidebarNav collapsed={!sidebarOpen} onToggleCollapsed={toggleSidebar} />
      </aside>

      <Sheet open={mobileSidebarOpen} onOpenChange={setMobileSidebarOpen}>
        <SheetContent
          side="left"
          showCloseButton={false}
          className="w-72 gap-0 border-sidebar-border bg-sidebar p-0 text-sidebar-foreground"
        >
          <SheetTitle className="sr-only">Navegação principal</SheetTitle>
          <SheetDescription className="sr-only">
            Atalhos e módulos habilitados para a sua empresa.
          </SheetDescription>
          <SidebarNav onNavigate={closeMobileSidebar} onRequestClose={closeMobileSidebar} />
        </SheetContent>
      </Sheet>

      <div className="flex min-w-0 flex-1 flex-col">
        <AppHeader onOpenMobileSidebar={() => setMobileSidebarOpen(true)} />

        <main className="flex-1 px-4 py-6 sm:px-6 lg:px-8">
          <Outlet />
        </main>

        <footer className="border-t px-4 py-4 text-center text-xs text-muted-foreground sm:px-6 lg:px-8">
          WERP — Gestão da qualidade e rastreabilidade em soldagem industrial.
        </footer>
      </div>

      <FileDrawerHost />
    </div>
  );
}
