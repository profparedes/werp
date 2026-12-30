import {
  useCallback,
  useEffect,
  useId,
  useMemo,
  useRef,
  useState,
  type ChangeEvent,
  type FocusEvent,
  type KeyboardEvent,
} from "react";
import type { ModuleColumnOption, ModuleKey } from "@werp/shared-types";
import { Check, ChevronDown, CircleAlert, Loader2, X } from "lucide-react";
import { useTranslation } from "react-i18next";

import { useReferenceOption, useReferenceOptions } from "@/hooks/useReferenceOptions";
import { referenceFallbackLabel } from "@/lib/reference-labels";
import { cn } from "@/lib/utils";

const CONTROL_CLASSNAME =
  "flex h-9 w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-1 text-base shadow-xs outline-none transition-[color,box-shadow] selection:bg-primary selection:text-primary-foreground placeholder:text-muted-foreground disabled:pointer-events-none disabled:cursor-not-allowed disabled:opacity-50 focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive aria-invalid:ring-destructive/20 dark:bg-input/30 dark:aria-invalid:ring-destructive/40 md:text-sm";

export interface ReferenceSelectProps {
  moduleKey: ModuleKey;
  /** Selected record ID (`""` when empty). */
  value: string;
  onChange: (value: string) => void;
  onBlur?: () => void;
  /** `<input>` ref used by `react-hook-form` to focus errors. */
  inputRef?: (node: HTMLInputElement | null) => void;
  id?: string;
  disabled?: boolean;
  required?: boolean;
  placeholder?: string;
  /** Static options (override dynamic API search). */
  staticOptions?: readonly ModuleColumnOption[];
  className?: string;
  "aria-label"?: string;
  "aria-required"?: boolean;
  "aria-invalid"?: boolean;
  "aria-describedby"?: string;
}

/**
 * Searchable select for catalog `reference` columns (WERP-025).
 *
 * Fetches real options for the referenced module from the Laravel API with
 * debounce (300 ms), displays friendly labels, and keeps the current value
 * visible even when it is not in the first page of results (loads the selected
 * record by ID). Laravel `422` errors are mapped to the field by
 * `ModuleFormDialog`; here we only keep the value and show the received message.
 */
export function ReferenceSelect({
  moduleKey,
  value,
  onChange,
  onBlur,
  inputRef,
  id,
  disabled = false,
  required = false,
  placeholder,
  staticOptions,
  className,
  "aria-label": ariaLabel,
  "aria-required": ariaRequired,
  "aria-invalid": ariaInvalid,
  "aria-describedby": ariaDescribedBy,
}: ReferenceSelectProps) {
  const { t } = useTranslation();
  const resolvedPlaceholder = placeholder ?? t("modules.referenceSelect.placeholder");
  const containerRef = useRef<HTMLDivElement>(null);
  const localInputRef = useRef<HTMLInputElement | null>(null);
  const suppressOpenOnFocusRef = useRef(false);
  const listboxId = useId();

  const [open, setOpen] = useState(false);
  const [search, setSearch] = useState("");
  const [highlightedIndex, setHighlightedIndex] = useState(0);

  const isStatic = staticOptions !== undefined;
  const dynamicEnabled = open && !isStatic;

  const {
    options: dynamicOptions,
    hasModule,
    isModulePending,
    isPending,
    isFetching,
    isError,
    refetch,
  } = useReferenceOptions(moduleKey, search, dynamicEnabled);

  const selectedQuery = useReferenceOption(moduleKey, isStatic ? "" : value);

  const setInputNode = useCallback(
    (node: HTMLInputElement | null) => {
      localInputRef.current = node;
      inputRef?.(node);
    },
    [inputRef],
  );

  const filteredStaticOptions = useMemo(() => {
    if (!staticOptions) return [];
    const term = search.trim().toLowerCase();
    if (!term) return [...staticOptions];

    return staticOptions.filter((option) => option.label.toLowerCase().includes(term));
  }, [staticOptions, search]);

  const baseOptions = isStatic ? filteredStaticOptions : dynamicOptions;

  const selectedOption = useMemo(() => {
    if (!value) return undefined;

    return (
      staticOptions?.find((option) => option.value === value) ??
      dynamicOptions.find((option) => option.value === value) ??
      selectedQuery.option
    );
  }, [value, staticOptions, dynamicOptions, selectedQuery.option]);

  const listOptions = useMemo(() => {
    const searching = search.trim().length > 0;

    if (
      searching ||
      !value ||
      !selectedOption ||
      baseOptions.some((option) => option.value === value)
    ) {
      return baseOptions;
    }

    return [selectedOption, ...baseOptions];
  }, [baseOptions, value, selectedOption, search]);

  const activeIndex =
    listOptions.length === 0 ? -1 : Math.min(highlightedIndex, listOptions.length - 1);

  const selectedLabel = value
    ? (selectedOption?.label ??
      (isStatic
        ? value
        : selectedQuery.isLoading
          ? t("modules.referenceSelect.loading")
          : selectedQuery.notFound
            ? t("modules.referenceSelect.notFound")
            : referenceFallbackLabel(value)))
    : "";

  const inputValue = open ? search : selectedLabel;
  const showLoadingRow =
    !isStatic && listOptions.length === 0 && (isModulePending || isPending || isFetching);
  const showEmptyRow =
    !isStatic && !showLoadingRow && !isError && hasModule && listOptions.length === 0;
  const showMissingModuleRow = !isStatic && !hasModule && !isModulePending;

  const openDropdown = useCallback(() => {
    if (disabled) return;
    setOpen(true);
    setSearch("");
    setHighlightedIndex(0);
  }, [disabled]);

  const closeDropdown = useCallback(() => {
    setOpen(false);
    setSearch("");
    setHighlightedIndex(0);
  }, []);

  const selectOption = useCallback(
    (option: ModuleColumnOption) => {
      onChange(option.value);
      closeDropdown();
      localInputRef.current?.focus();
    },
    [onChange, closeDropdown],
  );

  useEffect(() => {
    if (!open) return;

    function handlePointerDown(event: MouseEvent) {
      if (containerRef.current && !containerRef.current.contains(event.target as Node)) {
        closeDropdown();
      }
    }

    document.addEventListener("mousedown", handlePointerDown);
    return () => document.removeEventListener("mousedown", handlePointerDown);
  }, [open, closeDropdown]);

  function handleInputChange(event: ChangeEvent<HTMLInputElement>) {
    setSearch(event.target.value);
    setHighlightedIndex(0);
    if (!open) setOpen(true);
  }

  function handleKeyDown(event: KeyboardEvent<HTMLInputElement>) {
    if (disabled) return;

    if (event.key === "ArrowDown") {
      event.preventDefault();
      if (!open) {
        openDropdown();
        return;
      }
      if (listOptions.length > 0) {
        setHighlightedIndex((activeIndex + 1) % listOptions.length);
      }
      return;
    }

    if (event.key === "ArrowUp") {
      event.preventDefault();
      if (!open) {
        openDropdown();
        return;
      }
      if (listOptions.length > 0) {
        setHighlightedIndex((activeIndex - 1 + listOptions.length) % listOptions.length);
      }
      return;
    }

    if (event.key === "Enter") {
      if (!open) return;

      event.preventDefault();
      const option = listOptions[activeIndex];
      if (option) {
        selectOption(option);
      } else {
        closeDropdown();
      }
      return;
    }

    if (event.key === "Escape" && open) {
      event.preventDefault();
      closeDropdown();
    }
  }

  function handleBlur(event: FocusEvent<HTMLInputElement>) {
    onBlur?.();

    const next = event.relatedTarget;
    if (next instanceof Node && containerRef.current?.contains(next)) return;

    closeDropdown();
  }

  function handleClear() {
    onChange("");
    closeDropdown();

    const input = localInputRef.current;
    if (input && document.activeElement !== input) {
      suppressOpenOnFocusRef.current = true;
      input.focus();
    }
  }

  return (
    <div ref={containerRef} className={cn("relative", className)}>
      <input
        ref={setInputNode}
        id={id}
        type="text"
        role="combobox"
        aria-label={ariaLabel}
        aria-expanded={open}
        aria-haspopup="listbox"
        aria-controls={
          open && !showMissingModuleRow && !(isError && !isStatic) ? listboxId : undefined
        }
        aria-autocomplete="list"
        aria-activedescendant={
          open && activeIndex >= 0 ? `${listboxId}-option-${activeIndex}` : undefined
        }
        aria-required={ariaRequired ?? (required || undefined)}
        aria-invalid={ariaInvalid}
        aria-describedby={ariaDescribedBy}
        autoComplete="off"
        spellCheck={false}
        value={inputValue}
        placeholder={value ? selectedLabel : resolvedPlaceholder}
        disabled={disabled}
        onChange={handleInputChange}
        onFocus={() => {
          if (suppressOpenOnFocusRef.current) {
            suppressOpenOnFocusRef.current = false;
            return;
          }
          if (!open) openDropdown();
        }}
        onClick={() => {
          if (!open) openDropdown();
        }}
        onKeyDown={handleKeyDown}
        onBlur={handleBlur}
        className={cn(CONTROL_CLASSNAME, value ? "pr-14" : "pr-8")}
      />

      {value && !disabled && (
        <button
          type="button"
          onMouseDown={(event) => event.preventDefault()}
          onClick={handleClear}
          aria-label={t("modules.referenceSelect.clearSelection")}
          className="absolute top-1/2 right-8 flex size-5 -translate-y-1/2 cursor-pointer items-center justify-center rounded-sm text-muted-foreground transition-colors outline-none hover:bg-muted hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring/50"
        >
          <X className="size-3.5" aria-hidden="true" />
        </button>
      )}

      {!isStatic && isFetching ? (
        <Loader2
          className="pointer-events-none absolute top-1/2 right-2.5 size-4 -translate-y-1/2 animate-spin text-muted-foreground"
          aria-hidden="true"
        />
      ) : (
        <ChevronDown
          className="pointer-events-none absolute top-1/2 right-2.5 size-4 -translate-y-1/2 text-muted-foreground"
          aria-hidden="true"
        />
      )}

      {open && (
        <div className="absolute z-50 mt-1 w-full min-w-56 overflow-hidden rounded-md border bg-popover text-popover-foreground shadow-md">
          {showMissingModuleRow ? (
            <p className="px-3 py-2 text-xs text-muted-foreground">
              {t("modules.referenceSelect.missingModule")}
            </p>
          ) : isError && !isStatic ? (
            <div role="alert" className="flex items-start gap-2 px-3 py-2 text-xs text-destructive">
              <CircleAlert className="mt-0.5 size-3.5 shrink-0" aria-hidden="true" />
              <div className="space-y-1">
                <p>{t("modules.referenceSelect.loadError")}</p>
                <button
                  type="button"
                  onMouseDown={(event) => event.preventDefault()}
                  onClick={refetch}
                  className="cursor-pointer font-medium underline underline-offset-2"
                >
                  {t("common.retry")}
                </button>
              </div>
            </div>
          ) : (
            <ul
              id={listboxId}
              role="listbox"
              aria-label={ariaLabel ?? t("modules.referenceSelect.optionsAria")}
              className="max-h-60 overflow-y-auto p-1"
            >
              {showLoadingRow ? (
                <li
                  role="presentation"
                  className="flex items-center gap-2 px-2 py-1.5 text-sm text-muted-foreground"
                >
                  <Loader2 className="size-3.5 animate-spin" aria-hidden="true" />
                  {t("modules.referenceSelect.loadingOptions")}
                </li>
              ) : showEmptyRow ? (
                <li role="presentation" className="px-2 py-1.5 text-sm text-muted-foreground">
                  {t("modules.referenceSelect.emptyOptions")}
                </li>
              ) : (
                listOptions.map((option, index) => (
                  <li
                    key={option.value}
                    id={`${listboxId}-option-${index}`}
                    role="option"
                    aria-selected={option.value === value}
                    onMouseDown={(event) => event.preventDefault()}
                    onMouseEnter={() => setHighlightedIndex(index)}
                    onClick={() => selectOption(option)}
                    className={cn(
                      "flex cursor-pointer items-center justify-between gap-2 rounded-sm px-2 py-1.5 text-sm transition-colors",
                      index === activeIndex && "bg-accent text-accent-foreground",
                      option.value === value && "font-medium",
                    )}
                  >
                    <span className="truncate">{option.label}</span>
                    {option.value === value && (
                      <Check className="size-4 shrink-0" aria-hidden="true" />
                    )}
                  </li>
                ))
              )}
            </ul>
          )}
        </div>
      )}
    </div>
  );
}
