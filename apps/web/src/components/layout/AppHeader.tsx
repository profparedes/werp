import { useId, useState, type ReactNode } from "react";
import { Building2, Loader2, LogOut, Menu } from "lucide-react";
import { useTranslation } from "react-i18next";
import { useNavigate } from "react-router";

import { InfoDropdown } from "@/components/layout/InfoDropdown";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { formatBytes } from "@/lib/files";
import { formatCnpj, formatMemberSince, formatPlan, formatUserStatus } from "@/lib/header-info";
import { getInitials, roleLabel } from "@/lib/labels";
import { routes } from "@/lib/routes";
import { cn } from "@/lib/utils";
import { useAuthStore } from "@/store/auth-store";

interface AppHeaderProps {
  onOpenMobileSidebar: () => void;
}

type OpenDropdown = "tenant" | "user" | null;

interface InfoFieldProps {
  label: string;
  mono?: boolean;
  children: ReactNode;
}

function InfoField({ label, mono = false, children }: InfoFieldProps) {
  return (
    <div className="min-w-0 space-y-0.5">
      <dt className="text-[11px] font-medium tracking-wide text-muted-foreground uppercase">
        {label}
      </dt>
      <dd
        className={cn("text-sm break-words text-foreground", mono && "font-mono text-xs break-all")}
      >
        {children}
      </dd>
    </div>
  );
}

/**
 * Authenticated layout header: tenant/user info dropdowns, mobile sidebar
 * toggle, and centralized logout confirmation (logout centralized here since WERP-011).
 */
export function AppHeader({ onOpenMobileSidebar }: AppHeaderProps) {
  const { t } = useTranslation();
  const navigate = useNavigate();
  const user = useAuthStore((state) => state.user);
  const tenant = useAuthStore((state) => state.tenant);
  const signOut = useAuthStore((state) => state.signOut);
  const [openDropdown, setOpenDropdown] = useState<OpenDropdown>(null);
  const [logoutDialogOpen, setLogoutDialogOpen] = useState(false);
  const [signingOut, setSigningOut] = useState(false);
  const tenantDropdownId = useId();
  const userDropdownId = useId();

  function handleDropdownOpenChange(kind: Exclude<OpenDropdown, null>, open: boolean) {
    setOpenDropdown((current) => (open ? kind : current === kind ? null : current));
  }

  function requestSignOut() {
    if (signingOut) return;
    setOpenDropdown(null);
    setLogoutDialogOpen(true);
  }

  function handleLogoutDialogOpenChange(open: boolean) {
    if (signingOut) return;
    setLogoutDialogOpen(open);
  }

  async function handleSignOut() {
    if (signingOut) return;
    setSigningOut(true);
    try {
      await signOut();
    } finally {
      setSigningOut(false);
      setLogoutDialogOpen(false);
      navigate(routes.login, { replace: true });
    }
  }

  return (
    <>
      <header className="sticky top-0 z-30 flex h-16 shrink-0 items-center gap-3 border-b bg-card/95 px-4 backdrop-blur sm:px-6 lg:px-8">
        <Button
          type="button"
          variant="ghost"
          size="icon"
          className="lg:hidden"
          onClick={onOpenMobileSidebar}
          aria-label={t("header.mobileMenuAria")}
        >
          <Menu />
        </Button>

        <InfoDropdown
          id={tenantDropdownId}
          open={openDropdown === "tenant"}
          onOpenChange={(open) => handleDropdownOpenChange("tenant", open)}
          panelLabel={t("header.tenant.panelLabel")}
          panelAlign="left"
          triggerClassName="gap-2.5 rounded-lg px-1.5 py-1"
          trigger={
            <>
              <span className="flex size-9 shrink-0 items-center justify-center rounded-lg bg-secondary text-secondary-foreground">
                <Building2 className="size-4" aria-hidden="true" />
              </span>
              <span className="flex min-w-0 flex-col text-left leading-tight">
                <span className="text-[11px] font-medium tracking-wide text-muted-foreground uppercase">
                  {t("header.tenant.triggerLabel")}
                </span>
                <span className="min-w-0 truncate text-sm font-semibold">
                  {tenant?.name ?? "—"}
                </span>
              </span>
            </>
          }
        >
          <p className="mb-3 text-sm font-semibold">{t("header.tenant.title")}</p>
          <dl className="space-y-3">
            <InfoField label={t("header.tenant.name")}>{tenant?.name ?? "—"}</InfoField>
            <InfoField label={t("header.tenant.cnpj")}>{formatCnpj(tenant?.cnpj)}</InfoField>
            <InfoField label={t("header.tenant.plan")}>
              <Badge variant="secondary">{formatPlan(tenant?.plan)}</Badge>
            </InfoField>
            <InfoField label={t("header.tenant.storage")}>
              {t("header.tenant.storageValue", {
                used: formatBytes(tenant?.storage_used_bytes ?? 0),
                limit: formatBytes(tenant?.storage_limit_bytes ?? 0),
              })}
            </InfoField>
            <InfoField label={t("header.tenant.memberSince")}>
              {formatMemberSince(tenant?.created_at)}
            </InfoField>
            <InfoField label={t("header.tenant.id")} mono>
              {tenant?.id ?? "—"}
            </InfoField>
          </dl>
        </InfoDropdown>

        <div className="ml-auto flex items-center gap-3">
          {user && (
            <InfoDropdown
              id={userDropdownId}
              open={openDropdown === "user"}
              onOpenChange={(open) => handleDropdownOpenChange("user", open)}
              panelLabel={t("header.user.panelLabel")}
              panelAlign="right"
              triggerClassName="gap-2.5 rounded-lg px-1.5 py-1"
              trigger={
                <>
                  <span
                    aria-hidden="true"
                    className="flex size-9 shrink-0 items-center justify-center rounded-full bg-primary/10 text-xs font-semibold text-primary"
                  >
                    {getInitials(user.name)}
                  </span>
                  <span className="hidden min-w-0 flex-col text-left leading-tight sm:flex">
                    <span className="truncate text-sm font-medium">{user.name}</span>
                    <span className="truncate text-xs text-muted-foreground">
                      {roleLabel(user.role)}
                    </span>
                  </span>
                  <span className="sr-only sm:hidden">
                    {user.name} — {roleLabel(user.role)}
                  </span>
                </>
              }
            >
              <p className="mb-3 text-sm font-semibold">{t("header.user.title")}</p>
              <dl className="space-y-3">
                <InfoField label={t("header.user.name")}>{user.name}</InfoField>
                <InfoField label={t("header.user.email")}>{user.email}</InfoField>
                <InfoField label={t("header.user.role")}>{roleLabel(user.role)}</InfoField>
                <InfoField label={t("header.user.status")}>
                  <Badge variant={user.is_active ? "success" : "secondary"}>
                    {formatUserStatus(user.is_active)}
                  </Badge>
                </InfoField>
                <InfoField label={t("header.user.memberSince")}>
                  {formatMemberSince(user.created_at)}
                </InfoField>
                <InfoField label={t("header.user.company")}>{tenant?.name ?? "—"}</InfoField>
              </dl>
            </InfoDropdown>
          )}

          <Button
            type="button"
            variant="outline"
            size="sm"
            onClick={requestSignOut}
            disabled={signingOut}
            aria-label={t("header.signOutAria")}
          >
            {signingOut ? (
              <Loader2 className="animate-spin" aria-hidden="true" />
            ) : (
              <LogOut aria-hidden="true" />
            )}
            <span className="hidden sm:inline">{t("common.logout")}</span>
          </Button>
        </div>
      </header>

      <Dialog open={logoutDialogOpen} onOpenChange={handleLogoutDialogOpenChange}>
        <DialogContent closeDisabled={signingOut}>
          <DialogHeader>
            <DialogTitle>{t("auth.logout.title")}</DialogTitle>
            <DialogDescription>{t("auth.logout.description")}</DialogDescription>
          </DialogHeader>
          <DialogFooter>
            <Button
              type="button"
              variant="outline"
              onClick={() => handleLogoutDialogOpenChange(false)}
              disabled={signingOut}
            >
              {t("common.cancel")}
            </Button>
            <Button
              type="button"
              onClick={() => void handleSignOut()}
              disabled={signingOut}
              aria-busy={signingOut}
            >
              {signingOut && <Loader2 className="animate-spin" aria-hidden="true" />}
              {signingOut ? t("auth.logout.signingOut") : t("common.logout")}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </>
  );
}
