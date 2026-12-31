import type { ReactNode } from "react";
import type { LucideIcon } from "lucide-react";
import {
  CalendarClock,
  CircleAlert,
  Flame,
  FolderOpen,
  LayoutDashboard,
  PanelLeftClose,
  PanelLeftOpen,
  RefreshCw,
  Settings2,
  X,
} from "lucide-react";
import { useTranslation } from "react-i18next";
import { Link, NavLink } from "react-router";

import { Button } from "@/components/ui/button";
import { useEnabledModules } from "@/hooks/useModuleSettings";
import { features } from "@/lib/features";
import { moduleIcon } from "@/lib/module-icons";
import { modulePath, routes } from "@/lib/routes";
import { cn } from "@/lib/utils";

interface SidebarNavProps {
  /** Icon-only rail mode used on collapsed desktop. */
  collapsed?: boolean;
  /** Closes the mobile menu after navigation. */
  onNavigate?: () => void;
  /** Toggles between rail and expanded sidebar (desktop). */
  onToggleCollapsed?: () => void;
  /** Closes the mobile drawer. */
  onRequestClose?: () => void;
}

interface SidebarLinkProps {
  to: string;
  label: string;
  icon: LucideIcon;
  end?: boolean;
  collapsed?: boolean;
  onNavigate?: () => void;
}

function SidebarLink({
  to,
  label,
  icon: Icon,
  end = false,
  collapsed = false,
  onNavigate,
}: SidebarLinkProps) {
  return (
    <NavLink
      to={to}
      end={end}
      onClick={onNavigate}
      title={collapsed ? label : undefined}
      className={({ isActive }) =>
        cn(
          "flex items-center gap-3 rounded-md px-3 py-2 text-sm font-medium transition-colors",
          "focus-visible:ring-2 focus-visible:ring-sidebar-ring focus-visible:outline-none",
          isActive
            ? "bg-sidebar-primary text-sidebar-primary-foreground shadow-xs"
            : "text-sidebar-foreground/75 hover:bg-sidebar-accent hover:text-sidebar-accent-foreground",
          collapsed && "justify-center px-0",
        )
      }
    >
      <Icon className="size-4 shrink-0" aria-hidden="true" />
      <span className={cn("truncate", collapsed && "sr-only")}>{label}</span>
    </NavLink>
  );
}

interface SidebarSectionProps {
  title: string;
  collapsed?: boolean;
  children: ReactNode;
}

function SidebarSection({ title, collapsed = false, children }: SidebarSectionProps) {
  return (
    <div className="space-y-1">
      <p
        className={cn(
          "px-3 pb-1 text-[11px] font-semibold tracking-wide text-sidebar-foreground/50 uppercase",
          collapsed && "hidden",
        )}
      >
        {title}
      </p>
      {children}
    </div>
  );
}

function ModuleSkeleton({ collapsed }: { collapsed: boolean }) {
  return (
    <div className="space-y-1" aria-hidden="true">
      {[0, 1, 2, 3].map((item) => (
        <div
          key={item}
          className={cn("flex items-center gap-3 rounded-md px-3 py-2", collapsed && "px-0")}
        >
          <span className="size-4 shrink-0 animate-pulse rounded bg-sidebar-foreground/10" />
          <span
            className={cn(
              "h-3.5 flex-1 animate-pulse rounded bg-sidebar-foreground/10",
              collapsed && "hidden",
            )}
          />
        </div>
      ))}
    </div>
  );
}

interface ModulesErrorProps {
  collapsed: boolean;
  retrying: boolean;
  onRetry: () => void;
}

function ModulesError({ collapsed, retrying, onRetry }: ModulesErrorProps) {
  const { t } = useTranslation();

  if (collapsed) {
    return (
      <button
        type="button"
        onClick={onRetry}
        title={t("nav.modulesErrorRetry")}
        aria-label={t("nav.modulesErrorRetry")}
        className="flex w-full justify-center rounded-md px-0 py-2 text-sidebar-foreground/70 transition-colors hover:bg-sidebar-accent hover:text-sidebar-accent-foreground"
      >
        <CircleAlert className="size-4" aria-hidden="true" />
      </button>
    );
  }

  return (
    <div className="mx-1 space-y-2 rounded-md border border-sidebar-border bg-sidebar-accent/40 p-3">
      <p className="flex items-center gap-1.5 text-xs font-medium">
        <CircleAlert className="size-3.5" aria-hidden="true" />
        {t("nav.modulesErrorTitle")}
      </p>
      <p className="text-xs text-sidebar-foreground/70">{t("nav.modulesErrorDescription")}</p>
      <Button
        type="button"
        variant="outline"
        size="sm"
        className="h-7 w-full"
        onClick={onRetry}
        disabled={retrying}
      >
        <RefreshCw className={cn(retrying && "animate-spin")} aria-hidden="true" />
        {t("common.retry")}
      </Button>
    </div>
  );
}

/**
 * Sidebar navigation content (shared between desktop and mobile drawer).
 *
 * The module list comes from `GET /api/settings/modules`: only `is_enabled`
 * modules are rendered. Configurações is available to every authenticated user
 * since WERP-054 (language is a personal preference; module/column settings
 * inside the page remain admin-only). Central de Arquivos respects the
 * `features.files` feature flag.
 */
export function SidebarNav({
  collapsed = false,
  onNavigate,
  onToggleCollapsed,
  onRequestClose,
}: SidebarNavProps) {
  const { t } = useTranslation();
  const { modules, isPending, isError, isFetching, refetch } = useEnabledModules();

  return (
    <div className="flex h-full flex-col bg-sidebar text-sidebar-foreground">
      <div
        className={cn(
          "flex h-16 shrink-0 items-center gap-2 border-b border-sidebar-border px-3",
          collapsed && "justify-center px-0",
        )}
      >
        <Link
          to={routes.dashboard}
          onClick={onNavigate}
          aria-label={t("nav.brandAria")}
          className="flex min-w-0 items-center gap-2.5 rounded-md focus-visible:ring-2 focus-visible:ring-sidebar-ring focus-visible:outline-none"
        >
          <span className="flex size-9 shrink-0 items-center justify-center rounded-lg bg-sidebar-primary text-sidebar-primary-foreground shadow-xs">
            <Flame className="size-5" aria-hidden="true" />
          </span>
          <span className={cn("flex min-w-0 flex-col leading-none", collapsed && "sr-only")}>
            <span className="text-base font-semibold tracking-tight">WERP</span>
            <span className="truncate text-[11px] font-medium tracking-wide text-sidebar-foreground/60 uppercase">
              {t("app.brandTagline")}
            </span>
          </span>
        </Link>

        {onRequestClose && (
          <Button
            type="button"
            variant="ghost"
            size="icon-sm"
            className="ml-auto"
            onClick={onRequestClose}
            aria-label={t("nav.closeMenu")}
          >
            <X />
          </Button>
        )}
      </div>

      <nav className="flex-1 space-y-6 overflow-y-auto px-3 py-4" aria-label={t("nav.mainAria")}>
        <SidebarSection title={t("nav.sections.overview")} collapsed={collapsed}>
          <SidebarLink
            to={routes.dashboard}
            end
            icon={LayoutDashboard}
            label={t("nav.items.dashboard")}
            collapsed={collapsed}
            onNavigate={onNavigate}
          />
          <SidebarLink
            to={routes.timeline}
            icon={CalendarClock}
            label={t("nav.items.timeline")}
            collapsed={collapsed}
            onNavigate={onNavigate}
          />
        </SidebarSection>

        <SidebarSection title={t("nav.sections.modules")} collapsed={collapsed}>
          {isPending ? (
            <ModuleSkeleton collapsed={collapsed} />
          ) : isError ? (
            <ModulesError
              collapsed={collapsed}
              retrying={isFetching}
              onRetry={() => void refetch()}
            />
          ) : modules.length === 0 ? (
            <p className={cn("px-3 text-xs text-sidebar-foreground/60", collapsed && "sr-only")}>
              {t("nav.noActiveModules")}
            </p>
          ) : (
            modules.map((module) => (
              <SidebarLink
                key={module.key}
                to={modulePath(module.key)}
                icon={moduleIcon(module.icon)}
                label={module.label}
                collapsed={collapsed}
                onNavigate={onNavigate}
              />
            ))
          )}
        </SidebarSection>

        <SidebarSection title={t("nav.sections.system")} collapsed={collapsed}>
          {features.files && (
            <SidebarLink
              to={routes.files}
              icon={FolderOpen}
              label={t("nav.items.files")}
              collapsed={collapsed}
              onNavigate={onNavigate}
            />
          )}
          <SidebarLink
            to={routes.settings}
            icon={Settings2}
            label={t("nav.items.settings")}
            collapsed={collapsed}
            onNavigate={onNavigate}
          />
        </SidebarSection>
      </nav>

      {onToggleCollapsed && (
        <div className="shrink-0 border-t border-sidebar-border p-3">
          <Button
            type="button"
            variant="ghost"
            size="sm"
            onClick={onToggleCollapsed}
            title={collapsed ? t("nav.expandTitle") : t("nav.collapseTitle")}
            aria-label={collapsed ? t("nav.expandTitle") : t("nav.collapseTitle")}
            className={cn(
              "w-full justify-start gap-2 text-sidebar-foreground/70 hover:bg-sidebar-accent hover:text-sidebar-accent-foreground",
              collapsed && "justify-center px-0",
            )}
          >
            {collapsed ? <PanelLeftOpen /> : <PanelLeftClose />}
            <span className={cn(collapsed && "sr-only")}>
              {collapsed ? t("nav.expand") : t("nav.collapse")}
            </span>
          </Button>
        </div>
      )}
    </div>
  );
}
