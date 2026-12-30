import { useEffect, useId, useMemo, useRef, useState, type ChangeEvent } from "react";
import { Controller, useForm } from "react-hook-form";
import { CheckCircle2, CircleAlert, Loader2 } from "lucide-react";
import { useTranslation } from "react-i18next";
import type {
  ModuleColumnDefinition,
  ModuleColumnOption,
  ModuleDefinition,
  ModuleKey,
} from "@werp/shared-types";

import { ModuleAttachmentsSection } from "@/components/files/ModuleAttachmentsSection";
import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Switch } from "@/components/ui/switch";
import { isRetryableAttachment, useModuleAttachments } from "@/hooks/useModuleAttachments";
import { ApiError } from "@/lib/api";
import type { ModuleRecord } from "@/lib/module-endpoints";
import { cn } from "@/lib/utils";

import { ReferenceSelect } from "./ReferenceSelect";
import {
  buildModuleFormPayload,
  formFieldMessage,
  formValuesFromInitialValues,
  selectOptions,
  validateModuleField,
  visibleFormColumns,
  type ModuleFormInitialValues,
  type ModuleFormPayload,
  type ModuleFormValues,
} from "./form-values";

export type ModuleFormMode = "create" | "edit";

export interface ModuleFormDialogProps {
  /** Controls dialog visibility (state owned by the parent). */
  open: boolean;
  /** Receives the next open state (close via Esc/X/Cancel). */
  onOpenChange: (open: boolean) => void;

  /** Catalog module (`ModuleDefinition` from `GET /api/catalog`). */
  module: ModuleDefinition;
  /** Effective tenant `hidden_columns`; these fields are neither displayed nor submitted. */
  hiddenColumns?: readonly string[];

  /** `create` (default) or `edit`, used in default titles/labels. */
  mode?: ModuleFormMode;
  /** Record id in edit mode; required to list/remove its file links. */
  recordId?: string | null;
  /** Whether the current role can attach/remove files (viewer is read-only). */
  canWrite?: boolean;
  /** Initial values for editing (e.g. a record loaded from the API). */
  initialValues?: ModuleFormInitialValues;
  /**
   * Static options for `reference` columns per referenced module. By default
   * (without this prop) `ReferenceSelect` fetches real options from the
   * Laravel API with debounced search and keeps the selected record loaded by
   * ID (WERP-025).
   */
  referenceOptions?: Partial<Record<ModuleKey, readonly ModuleColumnOption[]>>;

  /**
   * Called with the normalized payload of visible columns (`number` as
   * number, `boolean` as boolean, empty values as `null`). If it returns a
   * promise, the dialog stays open until it resolves and closes on success; on
   * rejection, the error is shown at the top (or use the `error` prop).
   * Create mode returns the created record so attachments can be linked to it.
   */
  onSubmit: (payload: ModuleFormPayload) => void | ModuleRecord | Promise<void | ModuleRecord>;
  /** External submitting state (e.g. `mutation.isPending`). */
  isSubmitting?: boolean;
  /**
   * General/API error. An `ApiError` with `422` has its `details` mapped to
   * fields; other errors (including `409`) appear at the top of the form.
   */
  error?: string | Error | null;

  title?: string;
  description?: string;
  submitLabel?: string;
  cancelLabel?: string;
  /** `window.confirm` message when closing with unsaved changes. */
  confirmDiscardMessage?: string;
}

const NO_HIDDEN_COLUMNS: readonly string[] = [];
const NO_INITIAL_VALUES: ModuleFormInitialValues = {};

const CONTROL_CLASSNAME =
  "flex h-9 w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-1 text-base shadow-xs outline-none transition-[color,box-shadow] selection:bg-primary selection:text-primary-foreground placeholder:text-muted-foreground disabled:pointer-events-none disabled:cursor-not-allowed disabled:opacity-50 aria-invalid:border-destructive aria-invalid:ring-destructive/20 dark:bg-input/30 dark:aria-invalid:ring-destructive/40 md:text-sm";

/**
 * Standard catalog module CRUD form in a dialog.
 *
 * Renders fields from `ModuleDefinition.columns`, hides fields in
 * `hidden_columns`, applies basic validation derived from the catalog, and
 * maps Laravel `422` errors (`ApiError.details`) to fields via
 * `react-hook-form`. Business validation remains the API's responsibility.
 */
export function ModuleFormDialog({
  open,
  onOpenChange,
  module,
  hiddenColumns = NO_HIDDEN_COLUMNS,
  mode = "create",
  recordId = null,
  canWrite = true,
  initialValues = NO_INITIAL_VALUES,
  referenceOptions,
  onSubmit,
  isSubmitting = false,
  error,
  title,
  description,
  submitLabel,
  cancelLabel,
  confirmDiscardMessage,
}: ModuleFormDialogProps) {
  const { t } = useTranslation();
  const resolvedSubmitLabel = submitLabel ?? t("modules.forms.save");
  const resolvedCancelLabel = cancelLabel ?? t("common.cancel");
  const resolvedConfirmDiscard = confirmDiscardMessage ?? t("modules.forms.confirmDiscard");
  const formId = useId();
  const [localError, setLocalError] = useState<string | Error | null>(null);
  const [createdRecord, setCreatedRecord] = useState<ModuleRecord | null>(null);
  const wasOpen = useRef(open);
  const lastServerErrorSignature = useRef<string | null>(null);

  const attachments = useModuleAttachments({
    moduleKey: module.key,
    recordId: mode === "edit" ? recordId : null,
    canWrite,
  });
  const { reset: resetAttachments } = attachments;

  const visibleColumns = useMemo(
    () => visibleFormColumns(module.columns, hiddenColumns),
    [module.columns, hiddenColumns],
  );

  const defaultValues = useMemo(
    () => formValuesFromInitialValues(visibleColumns, initialValues),
    [visibleColumns, initialValues],
  );

  const {
    control,
    register,
    handleSubmit,
    reset,
    clearErrors,
    setError,
    formState: { errors, isDirty, isSubmitting: isFormSubmitting },
  } = useForm<ModuleFormValues>({
    defaultValues,
    mode: "onTouched",
    reValidateMode: "onChange",
    shouldFocusError: true,
  });

  const activeError = error ?? localError;
  const apiError = activeError instanceof ApiError ? activeError : null;
  const validationError = apiError?.isValidationError ? apiError : null;
  const pending = isSubmitting || isFormSubmitting || attachments.busy;

  // Reset the form/attachments whenever the dialog opens or closes
  // (react-hook-form and attachment state survive closing because the
  // component stays mounted).
  useEffect(() => {
    if (open && !wasOpen.current) {
      reset(formValuesFromInitialValues(visibleColumns, initialValues));
      setLocalError(null);
      setCreatedRecord(null);
      resetAttachments();
    } else if (!open && wasOpen.current) {
      setCreatedRecord(null);
      resetAttachments();
    }
    wasOpen.current = open;
  }, [open, reset, visibleColumns, initialValues, resetAttachments]);

  // Dropping files outside the drop zone must never navigate away/open the file.
  useEffect(() => {
    if (!open) return;

    const preventFileDrop = (event: DragEvent) => {
      event.preventDefault();
    };

    window.addEventListener("dragover", preventFileDrop);
    window.addEventListener("drop", preventFileDrop);

    return () => {
      window.removeEventListener("dragover", preventFileDrop);
      window.removeEventListener("drop", preventFileDrop);
    };
  }, [open]);

  // Map Laravel `422` (`ApiError.details`) to visible fields.
  useEffect(() => {
    if (!(activeError instanceof ApiError) || !activeError.isValidationError) {
      lastServerErrorSignature.current = null;
      return;
    }

    // Avoid repeatedly remapping/focusing when the parent recreates the error with the same data.
    const signature = JSON.stringify([activeError.message, activeError.fieldErrors]);
    if (lastServerErrorSignature.current === signature) return;
    lastServerErrorSignature.current = signature;

    const fieldErrors = activeError.fieldErrors;
    clearErrors();

    let shouldFocus = true;
    for (const column of visibleColumns) {
      const message = fieldErrors[column.key]?.[0];
      if (!message) continue;

      setError(column.key, { type: "server", message }, { shouldFocus });
      shouldFocus = false;
    }
  }, [activeError, visibleColumns, clearErrors, setError]);

  const visibleKeys = useMemo(
    () => new Set(visibleColumns.map((column) => column.key)),
    [visibleColumns],
  );

  // `422` errors that do not match any visible field (e.g. a record-level
  // business rule) appear at the top; the rest stay inline.
  const unmatchedValidationMessages = validationError
    ? Object.entries(validationError.fieldErrors)
        .filter(([key]) => !visibleKeys.has(key))
        .flatMap(([, messages]) => messages)
    : [];

  const errorMessage = activeError
    ? typeof activeError === "string"
      ? activeError
      : activeError.message
    : null;

  const generalMessage = activeError
    ? validationError
      ? unmatchedValidationMessages.length > 0
        ? errorMessage
        : null
      : errorMessage
    : null;

  function closeAfterSave() {
    reset();
    setLocalError(null);
    setCreatedRecord(null);
    resetAttachments();
    onOpenChange(false);
  }

  function requestClose() {
    if (pending) return;

    if (
      !createdRecord &&
      isDirty &&
      typeof window !== "undefined" &&
      !window.confirm(resolvedConfirmDiscard)
    ) {
      return;
    }

    reset();
    setLocalError(null);
    setCreatedRecord(null);
    resetAttachments();
    onOpenChange(false);
  }

  function handleOpenChange(next: boolean) {
    if (next) {
      onOpenChange(true);
      return;
    }

    requestClose();
  }

  async function handleRetryAttachments() {
    if (!createdRecord || pending) return;

    setLocalError(null);
    try {
      const allDone = await attachments.commitCreate(createdRecord.id);
      if (allDone) closeAfterSave();
    } catch (caught) {
      setLocalError(caught instanceof Error ? caught : t("modules.forms.attachError"));
    }
  }

  const submit = handleSubmit(async (values) => {
    setLocalError(null);
    lastServerErrorSignature.current = null;

    try {
      let record = createdRecord;

      if (!record) {
        const created = await onSubmit(buildModuleFormPayload(visibleColumns, values));
        if (mode === "create" && created) record = created;
      }

      if (mode === "create" && record && attachments.items.length > 0) {
        setCreatedRecord(record);
        const allDone = await attachments.commitCreate(record.id);
        if (!allDone) return;
      }

      closeAfterSave();
    } catch (caught) {
      setLocalError(caught instanceof Error ? caught : t("modules.forms.saveError"));
    }
  });

  const hasRetryableFailed = attachments.items.some(
    (item) => item.status === "error" && isRetryableAttachment(item),
  );

  function clearServerError(columnKey: string) {
    const fieldError = errors[columnKey];
    if (fieldError?.type === "server") clearErrors(columnKey);
  }

  function renderField(column: ModuleColumnDefinition) {
    const id = `${formId}-${column.key}`;
    const hintId = `${id}-hint`;
    const errorId = `${id}-error`;
    const options = selectOptions(column, referenceOptions);
    const message = formFieldMessage(errors, column.key);
    const describedBy = message ? errorId : undefined;

    const rules = {
      validate: (value: ModuleFormValues[string]) =>
        validateModuleField(column, value, options) ?? true,
    };

    if (column.type === "boolean") {
      return (
        <div key={column.key} className="space-y-1.5 sm:col-span-2">
          <div className="flex items-start justify-between gap-4 rounded-md border px-3 py-2.5">
            <div className="space-y-0.5">
              <label htmlFor={id} className="text-sm font-medium">
                {column.label}
                {column.required && (
                  <span className="ml-1 text-destructive" aria-hidden="true">
                    *
                  </span>
                )}
              </label>
              <p id={hintId} className="text-xs text-muted-foreground">
                {column.required ? t("modules.forms.required") : t("modules.forms.optional")}
              </p>
            </div>

            <Controller
              control={control}
              name={column.key}
              rules={rules}
              render={({ field }) => (
                <Switch
                  id={id}
                  checked={field.value === true}
                  onCheckedChange={(checked) => {
                    field.onChange(checked);
                    clearServerError(column.key);
                  }}
                  onBlur={field.onBlur}
                  disabled={pending}
                  aria-invalid={message ? true : undefined}
                  aria-describedby={describedBy || undefined}
                />
              )}
            />
          </div>

          {message && (
            <p id={errorId} role="alert" className="text-sm text-destructive">
              {message}
            </p>
          )}
        </div>
      );
    }

    if (column.type === "reference" && column.reference_module) {
      const referenceModule = column.reference_module;

      return (
        <div key={column.key} className="space-y-1.5">
          <label htmlFor={id} className="text-sm font-medium">
            {column.label}
            {column.required && (
              <span className="ml-1 text-destructive" aria-hidden="true">
                *
              </span>
            )}
          </label>

          <Controller
            control={control}
            name={column.key}
            rules={rules}
            render={({ field }) => (
              <ReferenceSelect
                id={id}
                moduleKey={referenceModule}
                value={typeof field.value === "string" ? field.value : ""}
                onChange={(nextValue) => {
                  field.onChange(nextValue);
                  clearServerError(column.key);
                }}
                onBlur={field.onBlur}
                inputRef={field.ref}
                disabled={pending}
                required={column.required}
                staticOptions={referenceOptions?.[referenceModule]}
                aria-required={column.required || undefined}
                aria-invalid={message ? true : undefined}
                aria-describedby={describedBy}
              />
            )}
          />

          {message && (
            <p id={errorId} role="alert" className="text-sm text-destructive">
              {message}
            </p>
          )}
        </div>
      );
    }

    const registration = register(column.key, rules);
    const { onChange, ...fieldProps } = registration;

    function handleChange(
      event: ChangeEvent<HTMLInputElement | HTMLTextAreaElement | HTMLSelectElement>,
    ) {
      onChange(event);
      clearServerError(column.key);
    }

    const commonProps = {
      id,
      "aria-required": column.required || undefined,
      "aria-invalid": message ? true : undefined,
      "aria-describedby": describedBy || undefined,
      disabled: pending,
      onChange: handleChange,
      ...fieldProps,
    };

    return (
      <div
        key={column.key}
        className={cn("space-y-1.5", column.type === "textarea" && "sm:col-span-2")}
      >
        <label htmlFor={id} className="text-sm font-medium">
          {column.label}
          {column.required && (
            <span className="ml-1 text-destructive" aria-hidden="true">
              *
            </span>
          )}
        </label>

        {column.type === "textarea" && (
          <textarea
            rows={3}
            className={cn(CONTROL_CLASSNAME, "h-auto min-h-20 py-2")}
            {...commonProps}
          />
        )}

        {column.type === "select" && (
          <select
            className={cn(CONTROL_CLASSNAME, "pr-8")}
            {...commonProps}
            disabled={pending || options.length === 0}
          >
            <option value="">
              {column.required
                ? t("modules.forms.selectPlaceholder")
                : t("modules.forms.optionalPlaceholder")}
            </option>
            {options.map((option) => (
              <option key={option.value} value={option.value}>
                {option.label}
              </option>
            ))}
          </select>
        )}

        {(column.type === "text" || column.type === "date" || column.type === "number") && (
          <Input
            type={column.type === "date" ? "date" : column.type === "number" ? "number" : "text"}
            inputMode={column.type === "number" ? "decimal" : undefined}
            step={column.type === "number" ? "any" : undefined}
            {...commonProps}
          />
        )}

        {message && (
          <p id={errorId} role="alert" className="text-sm text-destructive">
            {message}
          </p>
        )}
      </div>
    );
  }

  const dialogTitle =
    title ??
    t(mode === "edit" ? "modules.forms.titleEdit" : "modules.forms.titleCreate", {
      label: module.label,
    });
  const dialogDescription =
    description ??
    t(mode === "edit" ? "modules.forms.descriptionEdit" : "modules.forms.descriptionCreate");

  return (
    <Dialog open={open} onOpenChange={handleOpenChange}>
      <DialogContent
        className="flex max-h-[90vh] flex-col gap-0 overflow-hidden p-0 sm:max-w-2xl"
        onDragOver={(event) => event.preventDefault()}
        onDrop={(event) => event.preventDefault()}
      >
        <DialogHeader className="shrink-0 border-b bg-background py-4 pr-12 pl-5 sm:py-5 sm:pr-12 sm:pl-6">
          <DialogTitle className="break-words text-lg leading-snug">{dialogTitle}</DialogTitle>
          <DialogDescription className="break-words">{dialogDescription}</DialogDescription>
        </DialogHeader>

        <form
          noValidate
          onSubmit={submit}
          className="min-h-0 flex-1 space-y-4 overflow-y-auto overscroll-contain p-5 sm:p-6"
          aria-busy={pending}
        >
          {generalMessage && (
            <div
              role="alert"
              className="flex items-start gap-2 rounded-lg border border-destructive/40 bg-destructive/10 px-3 py-2 text-sm text-destructive"
            >
              <CircleAlert className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
              <div className="space-y-1">
                <p className="font-medium">{generalMessage}</p>
                {unmatchedValidationMessages.length > 0 && (
                  <ul className="list-disc space-y-0.5 pl-4 text-xs">
                    {unmatchedValidationMessages.map((message, index) => (
                      <li key={`${index}-${message}`}>{message}</li>
                    ))}
                  </ul>
                )}
              </div>
            </div>
          )}

          {createdRecord && (
            <div
              role="status"
              className="flex items-start gap-2 rounded-lg border border-success/40 bg-success/10 px-3 py-2 text-sm text-success"
            >
              <CheckCircle2 className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
              <p>
                {attachments.items.length > 0
                  ? t("modules.forms.createdWithAttachments")
                  : t("modules.forms.createdSuccess")}
              </p>
            </div>
          )}

          {!createdRecord &&
            (visibleColumns.length > 0 ? (
              <div className="grid gap-4 sm:grid-cols-2">{visibleColumns.map(renderField)}</div>
            ) : (
              <p className="text-sm text-muted-foreground">{t("modules.forms.noFields")}</p>
            ))}

          <ModuleAttachmentsSection
            module={module}
            mode={mode}
            recordId={mode === "edit" ? recordId : null}
            createdRecordId={createdRecord?.id ?? null}
            canWrite={canWrite}
            allowAdd={createdRecord === null}
            attachments={attachments}
          />

          <DialogFooter>
            {createdRecord ? (
              <>
                <span className="mr-auto text-xs text-muted-foreground">
                  {attachments.items.length === 0
                    ? t("modules.forms.createdSuccess")
                    : hasRetryableFailed
                      ? t("modules.forms.createdRetryFailed")
                      : t("modules.forms.createdInvalidFiles")}
                </span>
                <Button type="button" variant="outline" onClick={requestClose} disabled={pending}>
                  {t("modules.forms.close")}
                </Button>
                {hasRetryableFailed ? (
                  <Button
                    type="button"
                    onClick={() => void handleRetryAttachments()}
                    disabled={pending}
                  >
                    {pending && <Loader2 className="animate-spin" aria-hidden="true" />}
                    {pending ? t("modules.forms.attaching") : t("modules.forms.retryAttachments")}
                  </Button>
                ) : (
                  <Button type="button" onClick={requestClose} disabled={pending}>
                    {t("modules.forms.finish")}
                  </Button>
                )}
              </>
            ) : (
              <>
                {isDirty && (
                  <span className="mr-auto text-xs text-muted-foreground">
                    {t("modules.forms.unsavedChanges")}
                  </span>
                )}
                <Button type="button" variant="outline" onClick={requestClose} disabled={pending}>
                  {resolvedCancelLabel}
                </Button>
                <Button type="submit" disabled={pending}>
                  {pending && <Loader2 className="animate-spin" aria-hidden="true" />}
                  {pending ? t("modules.forms.saving") : resolvedSubmitLabel}
                </Button>
              </>
            )}
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}
