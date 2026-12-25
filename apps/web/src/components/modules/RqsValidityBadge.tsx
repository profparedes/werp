import { Badge } from "@/components/ui/badge";
import { formatModuleDate } from "@/lib/module-format";
import { rqsValidity } from "@/lib/rqs-validity";

export interface RqsValidityBadgeProps {
  expirationDate: unknown;
}

/** RQS validity badge (valid, expires in X days, expired). */
export function RqsValidityBadge({ expirationDate }: RqsValidityBadgeProps) {
  const validity = rqsValidity(expirationDate);
  const title =
    typeof expirationDate === "string" && expirationDate.trim()
      ? `Validade: ${formatModuleDate(expirationDate)}`
      : undefined;

  return (
    <Badge variant={validity.variant} title={title}>
      {validity.label}
    </Badge>
  );
}
