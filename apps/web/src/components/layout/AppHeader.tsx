import { useState } from "react";
import { Building2, Loader2, LogOut, Menu } from "lucide-react";
import { useNavigate } from "react-router";

import { Button } from "@/components/ui/button";
import { getInitials, roleLabel } from "@/lib/labels";
import { useAuthStore } from "@/store/auth-store";

interface AppHeaderProps {
  onOpenMobileSidebar: () => void;
}

/**
 * Cabeçalho do layout autenticado: contexto do tenant, usuário/perfil,
 * toggle da sidebar mobile e logout (centralizado aqui desde WERP-011).
 */
export function AppHeader({ onOpenMobileSidebar }: AppHeaderProps) {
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
    <header className="sticky top-0 z-30 flex h-16 shrink-0 items-center gap-3 border-b bg-card/95 px-4 backdrop-blur sm:px-6 lg:px-8">
      <Button
        type="button"
        variant="ghost"
        size="icon"
        className="lg:hidden"
        onClick={onOpenMobileSidebar}
        aria-label="Abrir menu de navegação"
      >
        <Menu />
      </Button>

      <div className="flex min-w-0 items-center gap-2.5">
        <span className="hidden size-9 shrink-0 items-center justify-center rounded-lg bg-secondary text-secondary-foreground sm:flex">
          <Building2 className="size-4" aria-hidden="true" />
        </span>
        <div className="min-w-0 leading-tight">
          <p className="text-[11px] font-medium tracking-wide text-muted-foreground uppercase">
            Empresa
          </p>
          <p className="truncate text-sm font-semibold">{tenant?.name ?? "—"}</p>
        </div>
      </div>

      <div className="ml-auto flex items-center gap-3">
        {user && (
          <div className="flex min-w-0 items-center gap-2.5">
            <span
              aria-hidden="true"
              className="flex size-9 shrink-0 items-center justify-center rounded-full bg-primary/10 text-xs font-semibold text-primary"
            >
              {getInitials(user.name)}
            </span>
            <div className="hidden min-w-0 leading-tight sm:block">
              <p className="truncate text-sm font-medium">{user.name}</p>
              <p className="truncate text-xs text-muted-foreground">{roleLabel(user.role)}</p>
            </div>
            <span className="sr-only sm:hidden">
              {user.name} — {roleLabel(user.role)}
            </span>
          </div>
        )}

        <Button
          type="button"
          variant="outline"
          size="sm"
          onClick={() => void handleSignOut()}
          disabled={signingOut}
          aria-label="Sair da conta"
        >
          {signingOut ? (
            <Loader2 className="animate-spin" aria-hidden="true" />
          ) : (
            <LogOut aria-hidden="true" />
          )}
          <span className="hidden sm:inline">Sair</span>
        </Button>
      </div>
    </header>
  );
}
