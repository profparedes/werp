import { useEffect, useRef, type ComponentProps } from "react";
import { Check, Minus } from "lucide-react";

import { cn } from "@/lib/utils";

type CheckboxProps = Omit<ComponentProps<"input">, "type"> & {
  /** Shows the mixed/indeterminate visual state (also set on the DOM node). */
  indeterminate?: boolean;
  /** Receives the next checked state. */
  onCheckedChange?: (checked: boolean) => void;
};

/**
 * Accessible native checkbox with visible focus and indeterminate support.
 *
 * Consumers must provide an accessible label via `aria-label` or
 * `aria-labelledby`.
 */
function Checkbox({
  checked,
  indeterminate = false,
  onCheckedChange,
  onChange,
  className,
  disabled,
  ...props
}: CheckboxProps) {
  const inputRef = useRef<HTMLInputElement>(null);

  useEffect(() => {
    if (inputRef.current) {
      inputRef.current.indeterminate = indeterminate;
    }
  }, [indeterminate]);

  const isFilled = Boolean(checked) || indeterminate;

  return (
    <span
      className={cn(
        "relative inline-flex size-5 shrink-0 items-center justify-center align-middle",
        className,
      )}
    >
      <input
        ref={inputRef}
        type="checkbox"
        checked={checked}
        onChange={(event) => {
          onChange?.(event);
          onCheckedChange?.(event.target.checked);
        }}
        disabled={disabled}
        className={cn(
          "peer size-5 cursor-pointer appearance-none rounded-[5px] border border-input bg-background shadow-xs outline-none transition-colors focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-50",
          isFilled && "border-primary bg-primary",
        )}
        {...props}
      />
      <Minus
        aria-hidden="true"
        className={cn(
          "pointer-events-none absolute size-3.5 text-primary-foreground transition-opacity",
          indeterminate ? "opacity-100" : "opacity-0",
        )}
      />
      <Check
        aria-hidden="true"
        className={cn(
          "pointer-events-none absolute size-3.5 text-primary-foreground transition-opacity",
          checked && !indeterminate ? "opacity-100" : "opacity-0",
        )}
      />
    </span>
  );
}

export { Checkbox };
export type { CheckboxProps };
