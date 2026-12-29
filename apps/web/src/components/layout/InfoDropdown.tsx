import { useEffect, useRef, type ReactNode } from "react";

import { cn } from "@/lib/utils";

interface InfoDropdownProps {
  id: string;
  open: boolean;
  onOpenChange: (open: boolean) => void;
  panelLabel: string;
  trigger: ReactNode;
  children: ReactNode;
  panelAlign?: "left" | "right";
  triggerClassName?: string;
  panelClassName?: string;
  className?: string;
}

/**
 * Controlled informational dropdown for the header (no extra popover dependency).
 *
 * The trigger is a real button with `aria-haspopup`/`aria-expanded`/`aria-controls`.
 * Clicking outside or pressing `Escape` closes the panel; `Escape` returns focus
 * to the trigger. The panel is non-modal and purely informational.
 */
export function InfoDropdown({
  id,
  open,
  onOpenChange,
  panelLabel,
  trigger,
  children,
  panelAlign = "left",
  triggerClassName,
  panelClassName,
  className,
}: InfoDropdownProps) {
  const containerRef = useRef<HTMLDivElement>(null);
  const triggerRef = useRef<HTMLButtonElement>(null);

  useEffect(() => {
    if (!open) return;

    function handlePointerDown(event: PointerEvent) {
      if (!containerRef.current?.contains(event.target as Node)) {
        onOpenChange(false);
      }
    }

    function handleKeyDown(event: KeyboardEvent) {
      if (event.key === "Escape") {
        onOpenChange(false);
        triggerRef.current?.focus();
      }
    }

    document.addEventListener("pointerdown", handlePointerDown);
    document.addEventListener("keydown", handleKeyDown);

    return () => {
      document.removeEventListener("pointerdown", handlePointerDown);
      document.removeEventListener("keydown", handleKeyDown);
    };
  }, [open, onOpenChange]);

  return (
    <div ref={containerRef} className={cn("relative min-w-0", className)}>
      <button
        ref={triggerRef}
        type="button"
        aria-haspopup="dialog"
        aria-expanded={open}
        aria-controls={id}
        onClick={() => onOpenChange(!open)}
        className={cn(
          "flex min-w-0 cursor-pointer items-center gap-2 rounded-md text-left outline-none transition-colors hover:bg-accent hover:text-accent-foreground focus-visible:ring-2 focus-visible:ring-ring/50 focus-visible:ring-offset-2 focus-visible:ring-offset-background",
          triggerClassName,
        )}
      >
        {trigger}
      </button>

      {open && (
        <div
          id={id}
          role="dialog"
          aria-label={panelLabel}
          aria-modal="false"
          className={cn(
            "fixed top-[4.5rem] right-4 left-4 z-40 max-h-[calc(100vh-6rem)] w-auto max-w-[calc(100vw-2rem)] overflow-y-auto rounded-lg border bg-popover p-4 text-popover-foreground shadow-lg",
            "sm:absolute sm:top-full sm:mt-2 sm:w-80",
            panelAlign === "left" ? "sm:right-auto sm:left-0" : "sm:right-0 sm:left-auto",
            panelClassName,
          )}
        >
          {children}
        </div>
      )}
    </div>
  );
}
