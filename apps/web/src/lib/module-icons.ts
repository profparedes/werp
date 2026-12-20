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
 * Mapa entre o campo `icon` do catálogo da API (`GET /api/catalog`) e os
 * ícones do lucide-react. A fonte de verdade continua no Laravel; um ícone
 * desconhecido cai no fallback `Layers`.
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
