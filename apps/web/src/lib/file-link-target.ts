import { isModuleKey, type ModuleKey } from "@werp/shared-types";

export interface FileLinkOpenTarget {
  moduleKey: ModuleKey;
  recordId: string;
}

export interface FileLinkTargetInput {
  entity_type: string | null | undefined;
  entity_id: string | null | undefined;
  entity_label: string | null | undefined;
}

/**
 * Resolves the details-modal target for a linked record in the File Center.
 *
 * Soft-deleted links (`entity_label = null`) and legacy/unknown entity types
 * return `null` so the UI never renders a dead or invalid trigger (WERP-044).
 */
export function resolveFileLinkOpenTarget(link: FileLinkTargetInput): FileLinkOpenTarget | null {
  const entityType = typeof link.entity_type === "string" ? link.entity_type.trim() : "";
  const recordId = typeof link.entity_id === "string" ? link.entity_id.trim() : "";
  const label = link.entity_label?.trim() ?? "";

  if (!label || !recordId || !isModuleKey(entityType)) return null;

  return { moduleKey: entityType, recordId };
}
