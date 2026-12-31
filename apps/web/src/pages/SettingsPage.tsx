import { useEffect, useState } from "react";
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
import { useTranslation } from "react-i18next";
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
import { useActiveLocale } from "@/hooks/useLocale";
import { useDocumentTitle } from "@/hooks/useDocumentTitle";
import { changeUserLocale, hasPendingLocaleChange } from "@/i18n/resolve-locale";
import type { SupportedLocale } from "@/i18n/locale";
import { ApiError } from "@/lib/api";
import { columnTypeLabel } from "@/lib/labels";
import { moduleIcon } from "@/lib/module-icons";
import { routes } from "@/lib/routes";
import { cn } from "@/lib/utils";
import { useAuthStore } from "@/store/auth-store";

/** Compares column-key lists regardless of order. */
function sameColumnKeys(a: string[], b: string[]): boolean {
  if (a.length !== b.length) return false;

  const keys = new Set(a);
  return b.every((key) => keys.has(key));
}

const LANGUAGE_OPTIONS: ReadonlyArray<{ value: SupportedLocale; key: string }> = [
  { value: "pt-BR", key: "settings.language.options.ptBR" },
  { value: "en", key: "settings.language.options.en" },
];

function LanguageSettingsCard() {
  const { t } = useTranslation();
  const locale = useActiveLocale();
  const userId = useAuthStore((state) => state.user?.id);
  const [draftLocale, setDraftLocale] = useState<SupportedLocale>(locale);
  const [isSaving, setIsSaving] = useState(false);
  const [saved, setSaved] = useState(false);
  const [saveError, setSaveError] = useState(false);
  const descriptionId = "settings-language-description";
  const pendingChange = hasPendingLocaleChange(userId, locale, draftLocale);
  const controlsDisabled = !userId || isSaving;

  // Keep the draft aligned with the active locale after saves or session changes.
  useEffect(() => {
    setDraftLocale(locale);
  }, [locale]);

  function handleDraftChange(next: SupportedLocale) {
    if (isSaving) return;
    setDraftLocale(next);
    setSaved(false);
    setSaveError(false);
  }

  function handleDiscard() {
    if (isSaving) return;
    setDraftLocale(locale);
    setSaved(false);
    setSaveError(false);
  }

  async function handleSave() {
    if (!userId || isSaving || !hasPendingLocaleChange(userId, locale, draftLocale)) return;

    setIsSaving(true);
    setSaved(false);
    setSaveError(false);

    try {
      const applied = await changeUserLocale(userId, draftLocale);
      setDraftLocale(applied);
      setSaved(true);
    } catch {
      // Persistence failure keeps the active language and leaves the draft pending.
      setSaveError(true);
    } finally {
      setIsSaving(false);
    }
  }

  return (
    <Card>
      <CardHeader>
        <CardTitle>{t("settings.language.title")}</CardTitle>
        <CardDescription id={descriptionId}>{t("settings.language.description")}</CardDescription>
      </CardHeader>
      <CardContent>
        <fieldset aria-describedby={descriptionId} disabled={controlsDisabled}>
          <legend className="sr-only">{t("settings.language.legend")}</legend>
          <div className="grid gap-2 sm:grid-cols-2">
            {LANGUAGE_OPTIONS.map((option) => {
              const checked = draftLocale === option.value;
              return (
                <label
                  key={option.value}
                  className={cn(
                    "flex cursor-pointer items-center gap-3 rounded-lg border px-3 py-2.5 text-sm font-medium transition-colors",
                    checked
                      ? "border-primary bg-primary/5 text-foreground"
                      : "border-input hover:bg-muted/40",
                    controlsDisabled && "cursor-not-allowed opacity-60",
                  )}
                >
                  <input
                    type="radio"
                    name="werp-locale"
                    value={option.value}
                    checked={checked}
                    onChange={() => handleDraftChange(option.value)}
                    className="size-4 shrink-0 accent-primary"
                  />
                  <span>{t(option.key)}</span>
                </label>
              );
            })}
          </div>
        </fieldset>

        {saveError && (
          <p role="alert" className="mt-3 flex items-start gap-2 text-sm text-destructive">
            <CircleAlert className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            {t("settings.language.saveError")}
          </p>
        )}

        {saved && !pendingChange && !saveError && (
          <p role="status" className="mt-3 flex items-center gap-2 text-sm text-success">
            <CheckCircle2 className="size-4 shrink-0" aria-hidden="true" />
            {t("settings.language.saved")}
          </p>
        )}

        <div className="mt-4 flex flex-wrap items-center justify-end gap-2 border-t pt-4">
          {pendingChange && (
            <span className="mr-auto text-xs text-muted-foreground">
              {t("settings.language.pending")}
            </span>
          )}
          <Button
            variant="ghost"
            size="sm"
            onClick={handleDiscard}
            disabled={!pendingChange || isSaving}
          >
            <RotateCcw aria-hidden="true" />
            {t("settings.language.discard")}
          </Button>
          <Button size="sm" onClick={() => void handleSave()} disabled={!pendingChange || isSaving}>
            {isSaving ? (
              <RefreshCw className="animate-spin" aria-hidden="true" />
            ) : (
              <Save aria-hidden="true" />
            )}
            {isSaving ? t("settings.language.saving") : t("settings.language.save")}
          </Button>
        </div>
      </CardContent>
    </Card>
  );
}

/**
 * Settings page (WERP-012, expanded in WERP-054).
 *
 * Every authenticated user can manage their personal interface language here.
 * Module/column settings consume `GET /api/settings/modules` and persist each
 * module via `PUT /api/settings/modules/{moduleKey}` for admins only. Saving is
 * per module, with a local draft, discard changes, and success/error feedback.
 * Invalidating `queryKeys.settings.modules()` keeps the sidebar in sync.
 */
export function SettingsPage() {
  const { t } = useTranslation();
  const role = useAuthStore((state) => state.user?.role);
  const isAdmin = role === "admin";
  useDocumentTitle(t("settings.documentTitle"));
  const {
    data: modules = [],
    isPending,
    isError,
    error,
    isFetching,
    refetch,
  } = useModuleSettings();

  const enabledCount = modules.filter((module) => module.is_enabled).length;
  const hiddenCount = modules.reduce((total, module) => total + module.hidden_columns.length, 0);
  const queryErrorMessage =
    error instanceof ApiError ? error.message : t("settings.modules.loadErrorFallback");

  return (
    <div className="mx-auto max-w-5xl space-y-8">
      <section className="space-y-3">
        <Badge variant="secondary">
          {isAdmin ? t("settings.badgeAdmin") : t("settings.badgeAccount")}
        </Badge>
        <div className="space-y-2">
          <h1 className="text-3xl font-semibold tracking-tight">{t("settings.title")}</h1>
          <p className="max-w-2xl text-muted-foreground">
            {isAdmin ? t("settings.descriptionAdmin") : t("settings.descriptionUser")}
          </p>
        </div>
      </section>

      <LanguageSettingsCard />

      {!isAdmin ? (
        <Card>
          <CardHeader>
            <CardTitle className="flex items-center gap-2">
              <ShieldAlert className="size-5 text-destructive" aria-hidden="true" />
              {t("settings.restricted.title")}
            </CardTitle>
            <CardDescription>{t("settings.restricted.description")}</CardDescription>
          </CardHeader>
          <CardContent>
            <Button asChild>
              <Link to={routes.dashboard}>{t("common.backToDashboard")}</Link>
            </Button>
          </CardContent>
        </Card>
      ) : (
        <>
          <section className="space-y-4">
            <div className="space-y-2">
              <h2 className="text-2xl font-semibold tracking-tight">
                {t("settings.modules.heading")}
              </h2>
              <p className="max-w-2xl text-muted-foreground">{t("settings.modules.description")}</p>
            </div>

            {!isPending && !isError && (
              <div className="flex flex-wrap gap-2">
                <Badge variant="info">
                  {t("settings.modules.summary.active", {
                    active: enabledCount,
                    total: modules.length,
                  })}
                </Badge>
                <Badge variant="outline">
                  {t("settings.modules.summary.hidden", { count: hiddenCount })}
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
                  {t("settings.modules.loadErrorTitle")}
                </CardTitle>
                <CardDescription>{queryErrorMessage}</CardDescription>
              </CardHeader>
              <CardContent>
                <Button variant="outline" onClick={() => void refetch()} disabled={isFetching}>
                  <RefreshCw
                    className={isFetching ? "animate-spin" : undefined}
                    aria-hidden="true"
                  />
                  {t("common.retry")}
                </Button>
              </CardContent>
            </Card>
          ) : modules.length === 0 ? (
            <Card>
              <CardHeader>
                <CardTitle className="flex items-center gap-2">
                  <Settings2 className="size-5 text-primary" aria-hidden="true" />
                  {t("settings.modules.emptyTitle")}
                </CardTitle>
                <CardDescription>{t("settings.modules.emptyDescription")}</CardDescription>
              </CardHeader>
            </Card>
          ) : (
            <section className="space-y-4" aria-label={t("settings.modules.listAria")}>
              {modules.map((module) => (
                <ModuleSettingCard key={module.key} module={module} />
              ))}
            </section>
          )}

          <p className="flex items-start gap-2 text-xs text-muted-foreground">
            <Info className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            {t("settings.modules.footnote")}
          </p>
        </>
      )}
    </div>
  );
}

interface ModuleSettingCardProps {
  module: ModuleSetting;
}

function ModuleSettingCard({ module }: ModuleSettingCardProps) {
  const { t } = useTranslation();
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
  const genericError = mutation.isError && !apiError ? t("settings.modules.card.saveError") : null;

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
                  {enabled ? t("common.active") : t("common.inactive")}
                </Badge>
                <Badge variant="outline">
                  {t("settings.modules.summary.hidden", { count: hiddenCount })}
                </Badge>
                <Badge variant="outline">
                  {t("settings.modules.summary.optional", { count: optionalColumns.length })}
                </Badge>
              </div>
            </div>
          </div>

          <div className="flex items-center gap-2">
            <span className="text-sm font-medium">
              {enabled ? t("common.active") : t("common.inactive")}
            </span>
            <Switch
              checked={enabled}
              onCheckedChange={changeEnabled}
              disabled={mutation.isPending}
              aria-label={t("settings.modules.card.enableAria", { label: module.label })}
            />
          </div>
        </div>
      </CardHeader>

      <CardContent className="space-y-4">
        <AccordionItem open={expanded} onOpenChange={setExpanded}>
          <AccordionTrigger className="rounded-md py-1 text-sm font-medium text-muted-foreground transition-colors hover:text-foreground">
            <span className="flex items-center gap-2">
              <Columns3 className="size-4" aria-hidden="true" />
              {t("settings.modules.card.configureColumns")}
              <span className="text-xs font-normal">({module.columns.length})</span>
            </span>
          </AccordionTrigger>

          <AccordionContent className="pt-4">
            <div className="space-y-5">
              <p className="text-sm text-muted-foreground">
                {t("settings.modules.card.columnsHint")}
              </p>

              {requiredColumns.length > 0 && (
                <div className="space-y-2">
                  <h3 className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                    {t("settings.modules.card.required")}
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
                    {t("settings.modules.card.optional")}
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
                  {t("settings.modules.card.noOptionalColumns")}
                </p>
              )}

              {!enabled && (
                <p className="flex items-start gap-2 rounded-lg bg-muted px-3 py-2 text-xs text-muted-foreground">
                  <Info className="mt-0.5 size-3.5 shrink-0" aria-hidden="true" />
                  {t("settings.modules.card.disabledNote")}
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
            {t("settings.modules.card.saved")}
          </p>
        )}

        <div className="flex flex-wrap items-center justify-end gap-2 border-t pt-4">
          {isDirty && (
            <span className="mr-auto text-xs text-muted-foreground">
              {t("settings.modules.card.unsavedChanges")}
            </span>
          )}
          <Button
            variant="ghost"
            size="sm"
            onClick={discardChanges}
            disabled={!isDirty || mutation.isPending}
          >
            <RotateCcw aria-hidden="true" />
            {t("settings.modules.card.discard")}
          </Button>
          <Button size="sm" onClick={saveChanges} disabled={!isDirty || mutation.isPending}>
            {mutation.isPending ? (
              <RefreshCw className="animate-spin" aria-hidden="true" />
            ) : (
              <Save aria-hidden="true" />
            )}
            {mutation.isPending
              ? t("settings.modules.card.saving")
              : t("settings.modules.card.save")}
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
  const { t } = useTranslation();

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
          {locked
            ? t("settings.modules.card.columnAlwaysVisible")
            : visible
              ? t("settings.modules.card.columnVisible")
              : t("settings.modules.card.columnHidden")}
        </p>
      </div>

      {locked ? (
        <Badge variant="secondary">{t("settings.modules.card.columnRequired")}</Badge>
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
            aria-label={t(
              visible
                ? "settings.modules.card.columnToggleHide"
                : "settings.modules.card.columnToggleShow",
              { label: column.label },
            )}
          />
        </div>
      )}
    </li>
  );
}
