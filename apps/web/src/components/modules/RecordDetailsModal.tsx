import { useMemo, useRef, type ReactNode } from "react";
import type { ModuleKey } from "@werp/shared-types";
import { CircleAlert, Loader2, RefreshCw } from "lucide-react";
import { useTranslation } from "react-i18next";
import { useNavigate } from "react-router";

import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { useModuleRecord } from "@/hooks/useModuleList";
import { useModuleSettings, type ModuleSetting } from "@/hooks/useModuleSettings";
import { useReferenceLabels } from "@/hooks/useReferenceOptions";
import { ApiError } from "@/lib/api";
import type { ModuleRecord } from "@/lib/module-endpoints";
import {
  formatRecordFieldValue,
  RECORD_DETAILS_EMPTY_VALUE,
  recordDisplayTitle,
} from "@/lib/record-details";
import {
  collectReferenceIds,
  referenceFallbackLabel,
  type ReferenceLabelResolver,
} from "@/lib/reference-labels";
import { modulePath } from "@/lib/routes";
import { cn } from "@/lib/utils";

import { RqsValidityBadge } from "./RqsValidityBadge";

export interface RecordDetailsModalProps {
  /** Controls dialog visibility (state owned by the parent). */
  open: boolean;
  /** Receives the next open state (close via Esc/X/backdrop/buttons). */
  onOpenChange: (open: boolean) => void;
  /** Module the record belongs to (`null` closes/clears the target). */
  moduleKey: ModuleKey | null;
  /** Record ID to display (`null` clears the target). */
  recordId: string | null;
}

function RecordDetailsLoading() {
  const { t } = useTranslation();
  const loadingText = t("modules.recordDetails.loading");

  return (
    <div role="status" aria-busy="true" aria-live="polite" className="space-y-3">
      <span className="sr-only">{loadingText}</span>
      <div aria-hidden="true" className="flex items-center gap-2 text-sm text-muted-foreground">
        <Loader2 className="size-4 animate-spin text-primary" />
        <span>{loadingText}</span>
      </div>
      <div aria-hidden="true" className="grid gap-3 sm:grid-cols-2">
        {[0, 1, 2, 3].map((item) => (
          <div key={item} className="space-y-2 rounded-md border bg-muted/20 px-3 py-2">
            <div className="h-3 w-1/3 animate-pulse rounded bg-muted" />
            <div className="h-4 w-2/3 animate-pulse rounded bg-muted" />
          </div>
        ))}
      </div>
    </div>
  );
}

function RecordDetailsMessage({ children }: { children: string }) {
  return (
    <div
      role="alert"
      className="flex items-start gap-2 rounded-lg border border-destructive/40 bg-destructive/10 px-3 py-2 text-sm text-destructive"
    >
      <CircleAlert className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
      <p>{children}</p>
    </div>
  );
}

interface RecordDetailsFieldsProps {
  module: ModuleSetting;
  record: ModuleRecord;
  getReferenceLabel: ReferenceLabelResolver;
}

function RecordDetailsFields({ module, record, getReferenceLabel }: RecordDetailsFieldsProps) {
  const { t } = useTranslation();
  const rows = module.columns.map((column) => {
    const value = record[column.key];
    const text = formatRecordFieldValue(column, value, getReferenceLabel);
    const isEmpty = text === RECORD_DETAILS_EMPTY_VALUE;
    const raw =
      typeof value === "string"
        ? value
        : value === null || value === undefined
          ? ""
          : String(value);

    return {
      key: column.key,
      label: column.label,
      wide: column.type === "textarea",
      content: (
        <span
          className={cn(
            column.type === "textarea" && "whitespace-pre-wrap",
            isEmpty && "text-muted-foreground",
          )}
          title={column.type === "reference" && raw ? raw : undefined}
        >
          {text}
        </span>
      ),
    };
  });

  if (module.key === "rqs") {
    const validityRow = {
      key: "__rqs_validity",
      label: t("modules.recordDetails.validity"),
      wide: false,
      content: <RqsValidityBadge expirationDate={record.expiration_date} />,
    };
    const expirationIndex = rows.findIndex((row) => row.key === "expiration_date");

    if (expirationIndex >= 0) {
      rows.splice(expirationIndex + 1, 0, validityRow);
    } else {
      rows.push(validityRow);
    }
  }

  return (
    <dl className="grid gap-3 sm:grid-cols-2">
      {rows.map((row) => (
        <div
          key={row.key}
          className={cn(
            "min-w-0 rounded-md border bg-muted/20 px-3 py-2",
            row.wide && "sm:col-span-2",
          )}
        >
          <dt className="text-xs font-medium tracking-wide text-muted-foreground">{row.label}</dt>
          <dd className="mt-1 text-sm break-words text-foreground">{row.content}</dd>
        </div>
      ))}
    </dl>
  );
}

/**
 * Reusable read-only record details dialog (WERP-043).
 *
 * Resolves the module from `useModuleSettings()`, fetches the record with
 * `useModuleRecord` and renders every catalog column (including tenant-hidden
 * ones) with type-aware formatting and resolved reference labels. Used from
 * module tables in place of direct cross-module links; the explicit
 * "Ir para a tabela" action only opens the module table.
 */
export function RecordDetailsModal({
  open,
  onOpenChange,
  moduleKey,
  recordId,
}: RecordDetailsModalProps) {
  const { t } = useTranslation();
  const navigate = useNavigate();
  const { data: modules = [] } = useModuleSettings();
  // Keep the last open target while the dialog animates out so parents that
  // clear `moduleKey`/`recordId` on close don't flash an error/loading state.
  const lastTargetRef = useRef<{ moduleKey: ModuleKey | null; recordId: string | null }>({
    moduleKey,
    recordId,
  });
  if (open) {
    lastTargetRef.current = { moduleKey, recordId };
  }
  const displayModuleKey = open ? moduleKey : lastTargetRef.current.moduleKey;
  const displayRecordId = open ? recordId : lastTargetRef.current.recordId;

  const module = useMemo(
    () => (displayModuleKey ? modules.find((item) => item.key === displayModuleKey) : undefined),
    [modules, displayModuleKey],
  );
  const targetId = displayRecordId?.trim() ?? "";
  const recordQuery = useModuleRecord(module, targetId);
  const record = recordQuery.data?.data;

  const referenceRequests = useMemo(
    () => (module && record ? collectReferenceIds(module.columns, [record]) : {}),
    [module, record],
  );
  const { getLabel: getReferenceLabel } = useReferenceLabels(referenceRequests);

  const previousFocusRef = useRef<HTMLElement | null>(null);
  const openRef = useRef(open);
  openRef.current = open;

  const queryError = recordQuery.error;
  const missingRecordId = targetId.length === 0;
  const isNotFoundError = queryError instanceof ApiError && queryError.status === 404;
  const recordUnavailable = missingRecordId || isNotFoundError;
  const errorMessage =
    queryError instanceof ApiError ? queryError.message : t("modules.recordDetails.loadError");

  const friendlyLabel = module
    ? record
      ? recordDisplayTitle(module.key, record)
      : targetId
        ? referenceFallbackLabel(targetId)
        : null
    : null;

  const showNavigation = Boolean(module && !recordUnavailable);
  const canNavigateToTable = Boolean(
    module && module.is_enabled && recordQuery.isSuccess && record,
  );

  let body: ReactNode;

  if (!module) {
    body = <RecordDetailsMessage>{t("modules.recordDetails.moduleNotFound")}</RecordDetailsMessage>;
  } else if (recordUnavailable) {
    body = <RecordDetailsMessage>{t("modules.recordDetails.recordNotFound")}</RecordDetailsMessage>;
  } else if (recordQuery.isPending) {
    body = <RecordDetailsLoading />;
  } else if (recordQuery.isError) {
    body = (
      <div
        role="alert"
        className="flex items-start gap-2 rounded-lg border border-destructive/40 bg-destructive/10 px-3 py-2 text-sm text-destructive"
      >
        <CircleAlert className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
        <div className="space-y-2">
          <p>{errorMessage}</p>
          <Button
            type="button"
            variant="outline"
            size="sm"
            onClick={() => void recordQuery.refetch()}
            disabled={recordQuery.isFetching}
          >
            {recordQuery.isFetching ? (
              <Loader2 className="animate-spin" aria-hidden="true" />
            ) : (
              <RefreshCw aria-hidden="true" />
            )}
            {t("common.retry")}
          </Button>
        </div>
      </div>
    );
  } else if (record) {
    body = (
      <RecordDetailsFields module={module} record={record} getReferenceLabel={getReferenceLabel} />
    );
  } else {
    body = <RecordDetailsLoading />;
  }

  function handleOpenAutoFocus() {
    if (previousFocusRef.current?.isConnected) return;

    const active = document.activeElement;
    if (
      active instanceof HTMLElement &&
      active !== document.body &&
      !active.closest("[data-slot='dialog-content']")
    ) {
      previousFocusRef.current = active;
    }
  }

  function handleCloseAutoFocus(event: Event) {
    // Ignore StrictMode's simulated unmount while the dialog content remains mounted.
    if (openRef.current && document.querySelector("[data-slot='dialog-content']")) return;

    event.preventDefault();
    const previous = previousFocusRef.current;
    previousFocusRef.current = null;
    if (previous?.isConnected) previous.focus();
  }

  function handleGoToTable() {
    if (!module || !module.is_enabled || !record || !recordQuery.isSuccess) return;

    onOpenChange(false);
    navigate(modulePath(module.key));
  }

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent
        className="flex max-h-[90vh] flex-col gap-4 overflow-hidden sm:max-w-2xl"
        onOpenAutoFocus={handleOpenAutoFocus}
        onCloseAutoFocus={handleCloseAutoFocus}
      >
        <DialogHeader className="shrink-0 pr-8 text-left">
          <DialogTitle className="text-xl leading-tight break-words">
            {module ? (
              <>
                <span className="block text-sm font-medium text-muted-foreground">
                  {module.label}
                </span>
                <span className="block">{friendlyLabel ?? t("modules.recordDetails.title")}</span>
              </>
            ) : (
              t("modules.recordDetails.title")
            )}
          </DialogTitle>
          <DialogDescription className="text-xs break-words text-muted-foreground">
            {module ? (
              targetId ? (
                <span className="font-mono break-all">
                  {t("modules.recordDetails.id", { id: targetId })}
                </span>
              ) : (
                module.description
              )
            ) : (
              t("modules.recordDetails.descriptionFallback")
            )}
          </DialogDescription>
        </DialogHeader>

        <div className="min-h-0 flex-1 space-y-4 overflow-y-auto pr-1">
          {module && !module.is_enabled && (
            <div
              role="status"
              className="flex items-start gap-2 rounded-lg border border-warning/40 bg-warning/10 px-3 py-2 text-sm text-warning-foreground dark:text-warning"
            >
              <CircleAlert className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
              <p>{t("modules.recordDetails.disabledNotice")}</p>
            </div>
          )}

          {body}
        </div>

        <DialogFooter className="shrink-0 border-t pt-4">
          <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
            {t("common.close")}
          </Button>
          {showNavigation && module && (
            <Button type="button" onClick={handleGoToTable} disabled={!canNavigateToTable}>
              {t("modules.recordDetails.goToTable", { label: module.label })}
            </Button>
          )}
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
