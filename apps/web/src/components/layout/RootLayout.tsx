import { Flame } from "lucide-react";
import { Link, NavLink, Outlet } from "react-router";

import { cn } from "@/lib/utils";

const navigation = [
  { to: "/", label: "Início" },
  { to: "/configuracoes", label: "Configurações" },
  { to: "/arquivos", label: "Arquivos" },
];

export function RootLayout() {
  return (
    <div className="flex min-h-screen flex-col bg-background text-foreground">
      <header className="border-b bg-card">
        <div className="mx-auto flex h-16 w-full max-w-6xl items-center justify-between gap-4 px-4 sm:px-6">
          <Link to="/" className="flex items-center gap-2.5">
            <span className="flex size-9 items-center justify-center rounded-lg bg-primary text-primary-foreground shadow-xs">
              <Flame className="size-5" aria-hidden="true" />
            </span>
            <span className="flex flex-col leading-none">
              <span className="text-base font-semibold tracking-tight">WERP</span>
              <span className="text-[11px] font-medium tracking-wide text-muted-foreground uppercase">
                Gestão de soldagem
              </span>
            </span>
          </Link>

          <nav className="flex items-center gap-1 text-sm" aria-label="Navegação principal">
            {navigation.map((item) => (
              <NavLink
                key={item.to}
                to={item.to}
                end={item.to === "/"}
                className={({ isActive }) =>
                  cn(
                    "rounded-md px-3 py-1.5 font-medium text-muted-foreground transition-colors hover:text-foreground",
                    isActive && "bg-secondary text-secondary-foreground",
                  )
                }
              >
                {item.label}
              </NavLink>
            ))}
            <NavLink
              to="/entrar"
              className="ml-2 rounded-md border px-3 py-1.5 font-medium text-foreground transition-colors hover:bg-secondary"
            >
              Entrar
            </NavLink>
          </nav>
        </div>
      </header>

      <main className="mx-auto w-full max-w-6xl flex-1 px-4 py-8 sm:px-6">
        <Outlet />
      </main>

      <footer className="border-t py-4 text-center text-xs text-muted-foreground">
        WERP — Gestão da qualidade e rastreabilidade em soldagem industrial.
      </footer>
    </div>
  );
}
