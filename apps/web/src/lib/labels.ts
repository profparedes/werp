import type { ModuleColumnType } from "@werp/shared-types";

import { i18n } from "../i18n/config";
import type { UserRole } from "@/store/auth-store";

const ROLE_KEYS: Record<UserRole, string> = {
  admin: "labels.roles.admin",
  engineer: "labels.roles.engineer",
  inspector: "labels.roles.inspector",
  viewer: "labels.roles.viewer",
};

/** Localized label for the user role returned by the API. */
export function roleLabel(role: UserRole | null | undefined): string {
  if (!role) return i18n.t("labels.roles.user");
  const key = ROLE_KEYS[role];
  return key ? i18n.t(key) : i18n.t("labels.roles.user");
}

const COLUMN_TYPE_KEYS: Record<ModuleColumnType, string> = {
  text: "labels.columnTypes.text",
  textarea: "labels.columnTypes.textarea",
  date: "labels.columnTypes.date",
  number: "labels.columnTypes.number",
  select: "labels.columnTypes.select",
  boolean: "labels.columnTypes.boolean",
  reference: "labels.columnTypes.reference",
};

/** Localized label for the catalog column type. */
export function columnTypeLabel(type: ModuleColumnType): string {
  const key = COLUMN_TYPE_KEYS[type];
  return key ? i18n.t(key) : type;
}

/** Initials for text avatars (e.g., "Maria Silva" → "MS"). */
export function getInitials(name: string): string {
  const parts = name.trim().split(/\s+/).filter(Boolean);
  if (parts.length === 0) return "?";

  const first = parts[0][0] ?? "";
  const last = parts.length > 1 ? (parts[parts.length - 1][0] ?? "") : "";

  return `${first}${last}`.toUpperCase();
}
