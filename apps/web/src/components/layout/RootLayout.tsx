import { useState } from "react";
import { Flame, Loader2, LogOut } from "lucide-react";
import { Link, NavLink, Outlet, useNavigate } from "react-router";

import { Button } from "@/components/ui/button";
import { cn } from "@/lib/utils";
import { useAuthStore } from "@/store/auth-store";

const navigation = [
  { to: "/", label: "Início" },
  { to: "/configuracoes", label: "Configurações" },
  { to: "/arquivos", label: "Arquivos" },
];

export function RootLayout() {
  const navigate = useNavigate();
  const user = useAuthStore((state) => state.user);
  const tenant = useAuthStore((state) => state.tenant);
  const signOut = useAuthStore((state) => state.signOut);
  const [signingOut, setSigningOut] = useState(false);

  async function handleSignOut() {
    if (signingOut) return;
    setSigningOut(true);
    try {
      await signOut();
    } finally {
      setSigningOut(false);
      navigate("/entrar", { replace: true });
    }
  }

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

            {/* Botão provisório de logout; será centralizado no AppShell em WERP-011. */}
            <div className="ml-2 flex items-center gap-3 border-l pl-3">
              {user && (
                <div className="hidden text-right text-xs leading-tight sm:block">
                  <div className="font-medium text-foreground">{user.name}</div>
                  {tenant && <div className="text-muted-foreground">{tenant.name}</div>}
                </div>
              )}
              <Button
                type="button"
                variant="outline"
                size="sm"
                onClick={() => void handleSignOut()}
                disabled={signingOut}
              >
                {signingOut ? (
                  <Loader2 className="animate-spin" aria-hidden="true" />
                ) : (
                  <LogOut aria-hidden="true" />
                )}
                Sair
              </Button>
            </div>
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
