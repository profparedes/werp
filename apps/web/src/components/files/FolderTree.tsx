import { useMemo, useState } from "react";
import {
  ChevronRight,
  CircleAlert,
  Folder,
  FolderOpen,
  Pencil,
  RefreshCw,
  Trash2,
} from "lucide-react";
import { useTranslation } from "react-i18next";

import { Button } from "@/components/ui/button";
import { buildFolderTree, type Folder as FolderItem, type FolderTreeNode } from "@/lib/files";
import { cn } from "@/lib/utils";

export interface FolderTreeProps {
  folders: FolderItem[];
  currentFolderId: string | null;
  onSelect: (folderId: string | null) => void;
  canWrite: boolean;
  onRename: (folder: FolderItem) => void;
  onDelete: (folder: FolderItem) => void;
  isPending?: boolean;
  isError?: boolean;
  retrying?: boolean;
  onRetry?: () => void;
}

interface FolderTreeItemProps {
  node: FolderTreeNode;
  depth: number;
  currentFolderId: string | null;
  collapsed: Set<string>;
  onToggle: (folderId: string) => void;
  onSelect: (folderId: string | null) => void;
  canWrite: boolean;
  onRename: (folder: FolderItem) => void;
  onDelete: (folder: FolderItem) => void;
}

function FolderTreeItem({
  node,
  depth,
  currentFolderId,
  collapsed,
  onToggle,
  onSelect,
  canWrite,
  onRename,
  onDelete,
}: FolderTreeItemProps) {
  const { t } = useTranslation();
  const { folder, children } = node;
  const hasChildren = children.length > 0;
  const isCollapsed = collapsed.has(folder.id);
  const isActive = currentFolderId === folder.id;
  const FolderIcon = isActive ? FolderOpen : Folder;

  return (
    <li>
      <div
        className="group flex items-center gap-0.5 rounded-md pr-1"
        style={{ paddingLeft: `${depth * 14 + 4}px` }}
      >
        {hasChildren ? (
          <button
            type="button"
            onClick={() => onToggle(folder.id)}
            aria-label={
              isCollapsed
                ? t("files.folders.expandAria", { name: folder.name })
                : t("files.folders.collapseAria", { name: folder.name })
            }
            aria-expanded={!isCollapsed}
            className="flex size-6 shrink-0 items-center justify-center rounded text-muted-foreground transition-colors hover:bg-muted hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
          >
            <ChevronRight
              className={cn("size-3.5 transition-transform", !isCollapsed && "rotate-90")}
              aria-hidden="true"
            />
          </button>
        ) : (
          <span className="size-6 shrink-0" aria-hidden="true" />
        )}

        <button
          type="button"
          onClick={() => onSelect(folder.id)}
          aria-current={isActive ? "true" : undefined}
          title={folder.name}
          className={cn(
            "flex min-w-0 flex-1 items-center gap-2 rounded-md px-1.5 py-1.5 text-left text-sm transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none",
            isActive
              ? "bg-primary/10 font-medium text-primary"
              : "text-foreground/80 hover:bg-muted hover:text-foreground",
          )}
        >
          <FolderIcon className="size-4 shrink-0" aria-hidden="true" />
          <span className="truncate">{folder.name}</span>
        </button>

        {canWrite && (
          <span className="flex shrink-0 items-center gap-0.5 opacity-100 sm:opacity-0 sm:group-hover:opacity-100 sm:group-focus-within:opacity-100">
            <Button
              type="button"
              variant="ghost"
              size="icon-sm"
              className="size-7 text-muted-foreground hover:text-foreground"
              onClick={() => onRename(folder)}
              aria-label={t("files.folders.renameAria", { name: folder.name })}
              title={t("files.folders.renameTitle")}
            >
              <Pencil className="size-3.5" aria-hidden="true" />
            </Button>
            <Button
              type="button"
              variant="ghost"
              size="icon-sm"
              className="size-7 text-muted-foreground hover:text-destructive"
              onClick={() => onDelete(folder)}
              aria-label={t("files.folders.deleteAria", { name: folder.name })}
              title={t("files.folders.deleteTitle")}
            >
              <Trash2 className="size-3.5" aria-hidden="true" />
            </Button>
          </span>
        )}
      </div>

      {hasChildren && !isCollapsed && (
        <ul className="space-y-0.5">
          {children.map((child) => (
            <FolderTreeItem
              key={child.folder.id}
              node={child}
              depth={depth + 1}
              currentFolderId={currentFolderId}
              collapsed={collapsed}
              onToggle={onToggle}
              onSelect={onSelect}
              canWrite={canWrite}
              onRename={onRename}
              onDelete={onDelete}
            />
          ))}
        </ul>
      )}
    </li>
  );
}

/**
 * Recursive folder tree built from the flat `GET /api/folders` list.
 *
 * All folders start expanded; `collapsed` stores only user-collapsed nodes.
 * Rename/delete actions are shown for write-enabled profiles.
 */
export function FolderTree({
  folders,
  currentFolderId,
  onSelect,
  canWrite,
  onRename,
  onDelete,
  isPending = false,
  isError = false,
  retrying = false,
  onRetry,
}: FolderTreeProps) {
  const { t } = useTranslation();
  const tree = useMemo(() => buildFolderTree(folders), [folders]);
  const [collapsed, setCollapsed] = useState<Set<string>>(() => new Set());

  const toggle = (folderId: string) => {
    setCollapsed((current) => {
      const next = new Set(current);
      if (next.has(folderId)) {
        next.delete(folderId);
      } else {
        next.add(folderId);
      }
      return next;
    });
  };

  if (isPending) {
    return (
      <div className="space-y-1.5" aria-hidden="true">
        {[0, 1, 2, 3].map((item) => (
          <div key={item} className="h-8 animate-pulse rounded-md bg-muted" />
        ))}
      </div>
    );
  }

  if (isError) {
    return (
      <div className="space-y-2 rounded-lg border border-destructive/30 bg-destructive/5 p-3">
        <p className="flex items-center gap-1.5 text-xs font-medium text-destructive">
          <CircleAlert className="size-3.5" aria-hidden="true" />
          {t("files.folders.loadError")}
        </p>
        {onRetry && (
          <Button
            type="button"
            variant="outline"
            size="sm"
            className="h-7 w-full"
            onClick={onRetry}
            disabled={retrying}
          >
            <RefreshCw className={cn(retrying && "animate-spin")} aria-hidden="true" />
            {t("common.retry")}
          </Button>
        )}
      </div>
    );
  }

  return (
    <div className="space-y-1">
      <ul className="space-y-0.5">
        <li>
          <button
            type="button"
            onClick={() => onSelect(null)}
            aria-current={currentFolderId === null ? "true" : undefined}
            className={cn(
              "flex w-full items-center gap-2 rounded-md px-2 py-1.5 text-left text-sm transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none",
              currentFolderId === null
                ? "bg-primary/10 font-medium text-primary"
                : "text-foreground/80 hover:bg-muted hover:text-foreground",
            )}
          >
            {currentFolderId === null ? (
              <FolderOpen className="size-4 shrink-0" aria-hidden="true" />
            ) : (
              <Folder className="size-4 shrink-0" aria-hidden="true" />
            )}
            <span className="truncate">{t("files.root")}</span>
          </button>
        </li>

        {tree.map((node) => (
          <FolderTreeItem
            key={node.folder.id}
            node={node}
            depth={0}
            currentFolderId={currentFolderId}
            collapsed={collapsed}
            onToggle={toggle}
            onSelect={onSelect}
            canWrite={canWrite}
            onRename={onRename}
            onDelete={onDelete}
          />
        ))}
      </ul>

      {folders.length === 0 && (
        <p className="px-2 pt-1 text-xs text-muted-foreground">{t("files.folders.empty")}</p>
      )}
    </div>
  );
}
