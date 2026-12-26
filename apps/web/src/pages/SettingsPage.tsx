import { useState } from "react";
import type { ModuleColumnDefinition } from "@werp/shared-types";
import {
  CheckCircle2,
  CircleAlert,
  Columns3,
  Eye,
  EyeOff,
  Info,
  Lock,
  RefreshCw,
  RotateCcw,
  Save,
  Settings2,
  ShieldAlert,
} from "lucide-react";
import { Link } from "react-router";

import { AccordionContent, AccordionItem, AccordionTrigger } from "@/components/ui/accordion";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Switch } from "@/components/ui/switch";
import {
  useModuleSettings,
  useUpdateModuleSetting,
  type ModuleSetting,
} from "@/hooks/useModuleSettings";
import { useDocumentTitle } from "@/hooks/useDocumentTitle";
import { ApiError } from "@/lib/api";
import { columnTypeLabel } from "@/lib/labels";
import { moduleIcon } from "@/lib/module-icons";
import { cn } from "@/lib/utils";
import { useAuthStore } from "@/store/auth-store";

/** Compares column-key lists regardless of order. */
function sameColumnKeys(a: string[], b: string[]): boolean {
  if (a.length !== b.length) return false;

  const keys = new Set(a);
  return b.every((key) => keys.has(key));
}

/**
 * Settings page (WERP-012).
 *
 * Consumes `GET /api/settings/modules` and persists each module via
 * `PUT /api/settings/modules/{moduleKey}`. Saving is per module, with a local
 * draft, discard changes, and success/error feedback. Invalidating
 * `queryKeys.settings.modules()` keeps the sidebar in sync.
 */
export function SettingsPage() {
  const role = useAuthStore((state) => state.user?.role);
  const isAdmin = role === "admin";
  useDocumentTitle("Configurações");
  const {
    data: modules = [],
    isPending,
    isError,
    error,
    isFetching,
    refetch,
  } = useModuleSettings();

  if (!isAdmin) {
    return (
      <div className="mx-auto max-w-3xl">
        <Card>
          <CardHeader>
            <CardTitle className="flex items-center gap-2">
              <ShieldAlert className="size-5 text-destructive" aria-hidden="true" />
              Acesso restrito
            </CardTitle>
            <CardDescription>
              Somente administradores podem ativar módulos e escolher colunas ocultas da empresa.
            </CardDescription>
          </CardHeader>
          <CardContent>
            <Button asChild>
              <Link to="/">Voltar ao painel</Link>
            </Button>
          </CardContent>
        </Card>
      </div>
    );
  }

  const enabledCount = modules.filter((module) => module.is_enabled).length;
  const hiddenCount = modules.reduce((total, module) => total + module.hidden_columns.length, 0);
  const queryErrorMessage =
    error instanceof ApiError
      ? error.message
      : "Não foi possível carregar a configuração de módulos.";

  return (
    <div className="mx-auto max-w-5xl space-y-8">
      <section className="space-y-3">
        <Badge variant="secondary">Administração</Badge>
        <div className="space-y-2">
          <h1 className="text-3xl font-semibold tracking-tight">Configurações de módulos</h1>
          <p className="max-w-2xl text-muted-foreground">
            Ative os módulos que sua equipe utiliza e escolha quais colunas opcionais ficam
            visíveis. As alterações valem para todos os usuários da empresa.
          </p>
        </div>

        {!isPending && !isError && (
          <div className="flex flex-wrap gap-2">
            <Badge variant="info">
              {enabledCount} de {modules.length} módulos ativos
            </Badge>
            <Badge variant="outline">
              {hiddenCount === 1 ? "1 coluna oculta" : `${hiddenCount} colunas ocultas`}
            </Badge>
          </div>
        )}
      </section>

      {isPending ? (
        <div className="space-y-4" aria-hidden="true">
          {[0, 1, 2, 3].map((item) => (
            <div key={item} className="h-40 animate-pulse rounded-xl border bg-card" />
          ))}
        </div>
      ) : isError ? (
        <Card>
          <CardHeader>
            <CardTitle className="flex items-center gap-2">
              <CircleAlert className="size-5 text-destructive" aria-hidden="true" />
              Não foi possível carregar os módulos
            </CardTitle>
            <CardDescription>{queryErrorMessage}</CardDescription>
          </CardHeader>
          <CardContent>
            <Button variant="outline" onClick={() => void refetch()} disabled={isFetching}>
              <RefreshCw className={isFetching ? "animate-spin" : undefined} aria-hidden="true" />
              Tentar novamente
            </Button>
          </CardContent>
        </Card>
      ) : modules.length === 0 ? (
        <Card>
          <CardHeader>
            <CardTitle className="flex items-center gap-2">
              <Settings2 className="size-5 text-primary" aria-hidden="true" />
              Nenhum módulo disponível
            </CardTitle>
            <CardDescription>
              O catálogo oficial não retornou módulos para configurar.
            </CardDescription>
          </CardHeader>
        </Card>
      ) : (
        <section className="space-y-4" aria-label="Módulos da empresa">
          {modules.map((module) => (
            <ModuleSettingCard key={module.key} module={module} />
          ))}
        </section>
      )}

      <p className="flex items-start gap-2 text-xs text-muted-foreground">
        <Info className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
        Colunas obrigatórias não podem ser ocultadas. Módulos desativados deixam de aparecer na
        navegação, mas mantêm a configuração de colunas para quando forem reativados.
      </p>
    </div>
  );
}

interface ModuleSettingCardProps {
  module: ModuleSetting;
}

function ModuleSettingCard({ module }: ModuleSettingCardProps) {
  const [expanded, setExpanded] = useState(false);
  const [enabled, setEnabled] = useState(module.is_enabled);
  const [hiddenColumns, setHiddenColumns] = useState<string[]>(module.hidden_columns);
  const [saved, setSaved] = useState(false);
  const mutation = useUpdateModuleSetting();

  const Icon = moduleIcon(module.icon);
  const requiredColumns = module.columns.filter((column) => column.required);
  const optionalColumns = module.columns.filter((column) => column.hideable);
  const hiddenCount = hiddenColumns.filter((key) =>
    optionalColumns.some((column) => column.key === key),
  ).length;
  const isDirty =
    enabled !== module.is_enabled || !sameColumnKeys(hiddenColumns, module.hidden_columns);
  const apiError = mutation.error instanceof ApiError ? mutation.error : null;
  const fieldErrors = apiError ? Object.values(apiError.fieldErrors).flat() : [];
  const genericError =
    mutation.isError && !apiError ? "Não foi possível salvar as configurações." : null;

  function changeEnabled(next: boolean) {
    setEnabled(next);
    setSaved(false);
    mutation.reset();
  }

  function changeColumn(columnKey: string, visible: boolean) {
    setHiddenColumns((current) => {
      if (visible) return current.filter((key) => key !== columnKey);
      return current.includes(columnKey) ? current : [...current, columnKey];
    });
    setSaved(false);
    mutation.reset();
  }

  function discardChanges() {
    setEnabled(module.is_enabled);
    setHiddenColumns(module.hidden_columns);
    setSaved(false);
    mutation.reset();
  }

  function saveChanges() {
    mutation.mutate(
      {
        moduleKey: module.key,
        is_enabled: enabled,
        hidden_columns: hiddenColumns,
      },
      {
        onSuccess: (updated) => {
          setEnabled(updated.is_enabled);
          setHiddenColumns(updated.hidden_columns);
          setSaved(true);
        },
      },
    );
  }

  return (
    <Card className={cn("gap-4", !enabled && "border-dashed")}>
      <CardHeader>
        <div className="flex flex-wrap items-start justify-between gap-4">
          <div className="flex min-w-0 items-start gap-3">
            <span
              className={cn(
                "flex size-10 shrink-0 items-center justify-center rounded-lg",
                enabled ? "bg-primary/10 text-primary" : "bg-muted text-muted-foreground",
              )}
            >
              <Icon className="size-5" aria-hidden="true" />
            </span>
            <div className="min-w-0 space-y-1">
              <CardTitle>{module.label}</CardTitle>
              <CardDescription>{module.description}</CardDescription>
              <div className="flex flex-wrap gap-2 pt-1">
                <Badge variant={enabled ? "success" : "secondary"}>
                  {enabled ? "Ativo" : "Inativo"}
                </Badge>
                <Badge variant="outline">
                  {hiddenCount === 1 ? "1 coluna oculta" : `${hiddenCount} colunas ocultas`}
                </Badge>
                <Badge variant="outline">
                  {optionalColumns.length === 1
                    ? "1 coluna opcional"
                    : `${optionalColumns.length} colunas opcionais`}
                </Badge>
              </div>
            </div>
          </div>

          <div className="flex items-center gap-2">
            <span className="text-sm font-medium">{enabled ? "Ativo" : "Inativo"}</span>
            <Switch
              checked={enabled}
              onCheckedChange={changeEnabled}
              disabled={mutation.isPending}
              aria-label={`Habilitar módulo ${module.label}`}
            />
          </div>
        </div>
      </CardHeader>

      <CardContent className="space-y-4">
        <AccordionItem open={expanded} onOpenChange={setExpanded}>
          <AccordionTrigger className="rounded-md py-1 text-sm font-medium text-muted-foreground transition-colors hover:text-foreground">
            <span className="flex items-center gap-2">
              <Columns3 className="size-4" aria-hidden="true" />
              Configurar colunas
              <span className="text-xs font-normal">({module.columns.length})</span>
            </span>
          </AccordionTrigger>

          <AccordionContent className="pt-4">
            <div className="space-y-5">
              <p className="text-sm text-muted-foreground">
                Colunas obrigatórias são sempre exibidas. Use os interruptores para ocultar ou
                exibir as colunas opcionais nas tabelas deste módulo.
              </p>

              {requiredColumns.length > 0 && (
                <div className="space-y-2">
                  <h3 className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                    Obrigatórias
                  </h3>
                  <ul className="divide-y rounded-lg border">
                    {requiredColumns.map((column) => (
                      <ColumnRow key={column.key} column={column} locked />
                    ))}
                  </ul>
                </div>
              )}

              {optionalColumns.length > 0 ? (
                <div className="space-y-2">
                  <h3 className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                    Opcionais
                  </h3>
                  <ul className="divide-y rounded-lg border">
                    {optionalColumns.map((column) => {
                      const visible = !hiddenColumns.includes(column.key);

                      return (
                        <ColumnRow
                          key={column.key}
                          column={column}
                          visible={visible}
                          disabled={mutation.isPending}
                          onVisibleChange={(next) => changeColumn(column.key, next)}
                        />
                      );
                    })}
                  </ul>
                </div>
              ) : (
                <p className="text-sm text-muted-foreground">
                  Este módulo não possui colunas opcionais.
                </p>
              )}

              {!enabled && (
                <p className="flex items-start gap-2 rounded-lg bg-muted px-3 py-2 text-xs text-muted-foreground">
                  <Info className="mt-0.5 size-3.5 shrink-0" aria-hidden="true" />
                  Módulo desativado: as colunas continuam configuráveis e serão aplicadas quando ele
                  for reativado.
                </p>
              )}
            </div>
          </AccordionContent>
        </AccordionItem>

        {apiError && (
          <div
            role="alert"
            className="flex items-start gap-2 rounded-lg border border-destructive/40 bg-destructive/10 px-3 py-2 text-sm text-destructive"
          >
            <CircleAlert className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            <div className="space-y-1">
              <p className="font-medium">{apiError.message}</p>
              {fieldErrors.length > 0 && (
                <ul className="list-disc space-y-0.5 pl-4 text-xs">
                  {fieldErrors.map((message, index) => (
                    <li key={`${index}-${message}`}>{message}</li>
                  ))}
                </ul>
              )}
            </div>
          </div>
        )}

        {genericError && (
          <p role="alert" className="flex items-center gap-2 text-sm text-destructive">
            <CircleAlert className="size-4 shrink-0" aria-hidden="true" />
            {genericError}
          </p>
        )}

        {saved && !isDirty && (
          <p role="status" className="flex items-center gap-2 text-sm text-success">
            <CheckCircle2 className="size-4 shrink-0" aria-hidden="true" />
            Configurações salvas.
          </p>
        )}

        <div className="flex flex-wrap items-center justify-end gap-2 border-t pt-4">
          {isDirty && (
            <span className="mr-auto text-xs text-muted-foreground">Alterações não salvas</span>
          )}
          <Button
            variant="ghost"
            size="sm"
            onClick={discardChanges}
            disabled={!isDirty || mutation.isPending}
          >
            <RotateCcw aria-hidden="true" />
            Descartar
          </Button>
          <Button size="sm" onClick={saveChanges} disabled={!isDirty || mutation.isPending}>
            {mutation.isPending ? (
              <RefreshCw className="animate-spin" aria-hidden="true" />
            ) : (
              <Save aria-hidden="true" />
            )}
            {mutation.isPending ? "Salvando..." : "Salvar alterações"}
          </Button>
        </div>
      </CardContent>
    </Card>
  );
}

interface ColumnRowProps {
  column: ModuleColumnDefinition;
  locked?: boolean;
  visible?: boolean;
  disabled?: boolean;
  onVisibleChange?: (visible: boolean) => void;
}

function ColumnRow({
  column,
  locked = false,
  visible = true,
  disabled = false,
  onVisibleChange,
}: ColumnRowProps) {
  return (
    <li className="flex items-center justify-between gap-3 px-3 py-2">
      <div className="min-w-0 space-y-0.5">
        <p className="flex flex-wrap items-center gap-2 text-sm font-medium">
          {locked && <Lock className="size-3.5 text-muted-foreground" aria-hidden="true" />}
          {column.label}
          <span className="text-xs font-normal text-muted-foreground">
            {columnTypeLabel(column.type)}
          </span>
        </p>
        <p className="text-xs text-muted-foreground">
          {locked ? "Sempre visível" : visible ? "Visível" : "Oculta"}
        </p>
      </div>

      {locked ? (
        <Badge variant="secondary">Obrigatória</Badge>
      ) : (
        <div className="flex items-center gap-2">
          {visible ? (
            <Eye className="size-4 text-muted-foreground" aria-hidden="true" />
          ) : (
            <EyeOff className="size-4 text-muted-foreground" aria-hidden="true" />
          )}
          <Switch
            checked={visible}
            onCheckedChange={(next) => onVisibleChange?.(next)}
            disabled={disabled}
            aria-label={`${visible ? "Ocultar" : "Exibir"} coluna ${column.label}`}
          />
        </div>
      )}
    </li>
  );
}
