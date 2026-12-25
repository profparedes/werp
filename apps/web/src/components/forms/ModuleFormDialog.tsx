import { useEffect, useId, useMemo, useRef, useState, type ChangeEvent } from "react";
import { Controller, useForm } from "react-hook-form";
import { CircleAlert, Loader2 } from "lucide-react";
import type {
  ModuleColumnDefinition,
  ModuleColumnOption,
  ModuleDefinition,
  ModuleKey,
} from "@werp/shared-types";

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
import { ApiError } from "@/lib/api";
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
   */
  onSubmit: (payload: ModuleFormPayload) => void | Promise<void>;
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
  initialValues = NO_INITIAL_VALUES,
  referenceOptions,
  onSubmit,
  isSubmitting = false,
  error,
  title,
  description,
  submitLabel = "Salvar",
  cancelLabel = "Cancelar",
  confirmDiscardMessage = "Descartar as alterações não salvas?",
}: ModuleFormDialogProps) {
  const formId = useId();
  const [localError, setLocalError] = useState<string | Error | null>(null);
  const wasOpen = useRef(open);
  const lastServerErrorSignature = useRef<string | null>(null);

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
  const pending = isSubmitting || isFormSubmitting;

  // Reset the form whenever the dialog reopens (react-hook-form state survives
  // closing because the component stays mounted).
  useEffect(() => {
    if (open && !wasOpen.current) {
      reset(formValuesFromInitialValues(visibleColumns, initialValues));
      setLocalError(null);
    }
    wasOpen.current = open;
  }, [open, reset, visibleColumns, initialValues]);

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

  function requestClose() {
    if (pending) return;

    if (isDirty && typeof window !== "undefined" && !window.confirm(confirmDiscardMessage)) {
      return;
    }

    reset();
    onOpenChange(false);
  }

  function handleOpenChange(next: boolean) {
    if (next) {
      onOpenChange(true);
      return;
    }

    requestClose();
  }

  const submit = handleSubmit(async (values) => {
    setLocalError(null);
    lastServerErrorSignature.current = null;

    try {
      await onSubmit(buildModuleFormPayload(visibleColumns, values));
      reset();
      onOpenChange(false);
    } catch (caught) {
      setLocalError(caught instanceof Error ? caught : "Não foi possível salvar o registro.");
    }
  });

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
                {column.required ? "Obrigatório" : "Opcional"}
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
            <option value="">{column.required ? "Selecione..." : "Não informado"}</option>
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
    (mode === "edit" ? `Editar registro — ${module.label}` : `Novo registro — ${module.label}`);
  const dialogDescription =
    description ??
    (mode === "edit"
      ? "Atualize os dados do registro. Campos com * são obrigatórios."
      : "Preencha os dados do novo registro. Campos com * são obrigatórios.");

  return (
    <Dialog open={open} onOpenChange={handleOpenChange}>
      <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
        <DialogHeader>
          <DialogTitle>{dialogTitle}</DialogTitle>
          <DialogDescription>{dialogDescription}</DialogDescription>
        </DialogHeader>

        <form noValidate onSubmit={submit} className="space-y-4" aria-busy={pending}>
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

          {visibleColumns.length > 0 ? (
            <div className="grid gap-4 sm:grid-cols-2">{visibleColumns.map(renderField)}</div>
          ) : (
            <p className="text-sm text-muted-foreground">
              Nenhum campo disponível: todas as colunas deste módulo estão ocultas na configuração
              do tenant.
            </p>
          )}

          <DialogFooter>
            {isDirty && (
              <span className="mr-auto text-xs text-muted-foreground">Alterações não salvas</span>
            )}
            <Button type="button" variant="outline" onClick={requestClose} disabled={pending}>
              {cancelLabel}
            </Button>
            <Button type="submit" disabled={pending}>
              {pending && <Loader2 className="animate-spin" aria-hidden="true" />}
              {pending ? "Salvando..." : submitLabel}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}
