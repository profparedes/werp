import { createContext, useContext, useId, type ComponentProps } from "react";
import { ChevronDown } from "lucide-react";

import { cn } from "@/lib/utils";

interface AccordionItemContextValue {
  open: boolean;
  toggle: () => void;
  contentId: string;
  triggerId: string;
}

const AccordionItemContext = createContext<AccordionItemContextValue | null>(null);

function useAccordionItem(): AccordionItemContextValue {
  const context = useContext(AccordionItemContext);

  if (!context) {
    throw new Error(
      "AccordionTrigger/AccordionContent devem ser usados dentro de <AccordionItem>.",
    );
  }

  return context;
}

type AccordionItemProps = Omit<ComponentProps<"div">, "onChange"> & {
  open: boolean;
  onOpenChange: (open: boolean) => void;
};

/** Item controlado de acordeão (sem dependência adicional do Radix). */
function AccordionItem({ open, onOpenChange, className, children, ...props }: AccordionItemProps) {
  const baseId = useId();

  return (
    <AccordionItemContext.Provider
      value={{
        open,
        toggle: () => onOpenChange(!open),
        contentId: `${baseId}-content`,
        triggerId: `${baseId}-trigger`,
      }}
    >
      <div data-state={open ? "open" : "closed"} className={className} {...props}>
        {children}
      </div>
    </AccordionItemContext.Provider>
  );
}

function AccordionTrigger({ className, children, ...props }: ComponentProps<"button">) {
  const { open, toggle, triggerId, contentId } = useAccordionItem();

  return (
    <button
      type="button"
      id={triggerId}
      aria-expanded={open}
      aria-controls={contentId}
      onClick={toggle}
      className={cn("flex w-full items-center justify-between gap-3 text-left", className)}
      {...props}
    >
      {children}
      <ChevronDown
        className={cn(
          "size-4 shrink-0 text-muted-foreground transition-transform",
          open && "rotate-180",
        )}
        aria-hidden="true"
      />
    </button>
  );
}

function AccordionContent({ className, children, ...props }: ComponentProps<"div">) {
  const { open, contentId, triggerId } = useAccordionItem();

  if (!open) return null;

  return (
    <div id={contentId} role="region" aria-labelledby={triggerId} className={className} {...props}>
      {children}
    </div>
  );
}

export { AccordionContent, AccordionItem, AccordionTrigger };
