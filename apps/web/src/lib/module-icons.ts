import {
  Award,
  Building2,
  ClipboardCheck,
  FileCheck,
  FileCog,
  FileText,
  FolderKanban,
  GitBranch,
  HardHat,
  Layers,
  Package,
  SearchCheck,
  Wrench,
  type LucideIcon,
} from "lucide-react";

/**
 * Maps the API catalog's `icon` field (`GET /api/catalog`) to lucide-react
 * icons. The Laravel catalog remains the source of truth; an unknown icon
 * falls back to `Layers`.
 */
const MODULE_ICONS: Record<string, LucideIcon> = {
  "building-2": Building2,
  "folder-kanban": FolderKanban,
  "hard-hat": HardHat,
  award: Award,
  "search-check": SearchCheck,
  wrench: Wrench,
  package: Package,
  "file-text": FileText,
  "file-cog": FileCog,
  "file-check": FileCheck,
  "git-branch": GitBranch,
  "clipboard-check": ClipboardCheck,
};

export function moduleIcon(icon: string): LucideIcon {
  return MODULE_ICONS[icon] ?? Layers;
}
