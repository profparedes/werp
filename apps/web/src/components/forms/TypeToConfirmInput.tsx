import { useId } from "react";
import { Trans, useTranslation } from "react-i18next";

import { Input } from "@/components/ui/input";
import { useActiveLocale } from "@/hooks/useLocale";
import { getDeleteConfirmationWord, isDeleteConfirmationValid } from "@/lib/delete-confirmation";
import { cn } from "@/lib/utils";

export interface TypeToConfirmInputProps {
  /** Current input value (controlled). */
  value: string;
  /** Receives the next input value. */
  onValueChange: (value: string) => void;
  /** Word the user must type exactly. Defaults to the active locale word (`DELETAR`/`DELETE`). */
  expectedWord?: string;
  /** Disables the field (e.g. while the destructive action is pending). */
  disabled?: boolean;
  /** Optional field id; generated when omitted. */
  id?: string;
  /** Visible label; defaults to the localized delete confirmation label. */
  label?: string;
  /** Additional class for the wrapper. */
  className?: string;
}

/**
 * Controlled type-to-confirm field for destructive actions.
 *
 * Compares the trimmed value against the expected word (case-sensitive) and
 * exposes the instruction/feedback through `aria-describedby` so screen
 * readers announce what is required and when the text is invalid.
 */
export function TypeToConfirmInput({
  value,
  onValueChange,
  expectedWord,
  disabled = false,
  id,
  label,
  className,
}: TypeToConfirmInputProps) {
  const { t } = useTranslation();
  const locale = useActiveLocale();
  const generatedId = useId();
  const inputId = id ?? `${generatedId}-input`;
  const labelId = `${generatedId}-label`;
  const instructionId = `${generatedId}-instruction`;
  const feedbackId = `${generatedId}-feedback`;
  const resolvedWord = expectedWord ?? getDeleteConfirmationWord(locale);

  const isValid =
    expectedWord === undefined
      ? isDeleteConfirmationValid(value, locale)
      : value.trim() === expectedWord;
  const hasValue = value.length > 0;
  const isInvalid = hasValue && !isValid;
  const describedBy = isInvalid ? `${instructionId} ${feedbackId}` : instructionId;

  return (
    <div className={cn("space-y-1.5", className)}>
      <label id={labelId} htmlFor={inputId} className="text-sm leading-none font-medium">
        {label ?? t("modules.typeToConfirm.label")}
      </label>
      <p id={instructionId} className="text-xs text-muted-foreground">
        <Trans
          i18nKey="modules.typeToConfirm.instruction"
          values={{ word: resolvedWord }}
          components={{ strong: <strong className="font-semibold text-foreground" /> }}
        />
      </p>
      <Input
        id={inputId}
        value={value}
        onChange={(event) => onValueChange(event.target.value)}
        autoComplete="off"
        spellCheck={false}
        autoCapitalize="characters"
        disabled={disabled}
        aria-describedby={describedBy}
        aria-invalid={isInvalid || undefined}
        aria-labelledby={labelId}
        placeholder={resolvedWord}
        className="font-mono tracking-wide"
      />
      <p
        id={feedbackId}
        aria-live="polite"
        className={cn("min-h-4 text-xs", isInvalid ? "text-destructive" : "sr-only")}
      >
        {isInvalid ? t("modules.typeToConfirm.invalid", { word: resolvedWord }) : ""}
      </p>
    </div>
  );
}
