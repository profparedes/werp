import { useMemo, useState } from "react";
import {
  CheckCircle2,
  CircleAlert,
  ExternalLink,
  Link2,
  Plus,
  RefreshCw,
  Unlink,
} from "lucide-react";

import { ConfirmDeleteDialog } from "@/components/files/ConfirmDeleteDialog";
import { FileErrorAlert } from "@/components/files/FileErrorAlert";
import { RecordPickerModal } from "@/components/files/RecordPickerModal";
import { RecordDetailsModal } from "@/components/modules/RecordDetailsModal";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { useFileLinkMutationsForFile, useFileLinksForFile } from "@/hooks/useFileLinks";
import { useModuleSettings } from "@/hooks/useModuleSettings";
import { resolveFileLinkOpenTarget, type FileLinkOpenTarget } from "@/lib/file-link-target";
import {
  describeFileError,
  formatFileDateTime,
  type FileLinkItem,
  type StoredFileItem,
} from "@/lib/files";
import { referenceFallbackLabel } from "@/lib/reference-labels";
import { cn } from "@/lib/utils";

const EMPTY_LINKS: FileLinkItem[] = [];

export interface FileLinkedRecordsSectionProps {
  file: StoredFileItem;
  canWrite: boolean;
}

function isDeletedLink(link: FileLinkItem): boolean {
  return !link.entity_label || link.entity_label.trim().length === 0;
}

function linkModuleLabel(link: FileLinkItem): string {
  return link.module_label ?? link.module_singular_label ?? link.entity_type;
}

function linkRecordLabel(link: FileLinkItem): string {
  return link.entity_label && link.entity_label.trim().length > 0
    ? link.entity_label
    : "Registro excluído";
}

/**
 * "Vinculado a" section in the File Center details panel (WERP-032).
 *
 * Reads `GET /api/files/{id}/links`, shows the catalog module label and the
 * friendly record label resolved by the Laravel API, opens the linked record
 * in the shared `RecordDetailsModal` without leaving the File Center (WERP-044),
 * removes links, and links the file to another record via `RecordPickerModal`.
 * Soft-deleted records arrive with `entity_label = null`: they are marked
 * "Registro excluído", have no trigger, and can still be unlinked. Legacy or
 * unknown entity types likewise have no trigger and keep the link removable.
 */
export function FileLinkedRecordsSection({ file, canWrite }: FileLinkedRecordsSectionProps) {
  const linksQuery = useFileLinksForFile(file.id);
  const { remove: removeLink } = useFileLinkMutationsForFile(file.id);
  const { data: modules = [], isPending: modulesPending } = useModuleSettings();
  const modulesByKey = useMemo(
    () => new Map(modules.map((module) => [module.key, module])),
    [modules],
  );

  const [pickerOpen, setPickerOpen] = useState(false);
  const [removeTarget, setRemoveTarget] = useState<FileLinkItem | null>(null);
  const [detailsTarget, setDetailsTarget] = useState<FileLinkOpenTarget | null>(null);
  const [feedback, setFeedback] = useState<string | null>(null);

  const links = linksQuery.data ?? EMPTY_LINKS;
  const pendingRemoval = removeLink.isPending;

  function openPicker() {
    setFeedback(null);
    setPickerOpen(true);
  }

  function openRemove(link: FileLinkItem) {
    removeLink.reset();
    setFeedback(null);
    setRemoveTarget(link);
  }

  function closeRemove() {
    if (pendingRemoval) return;
    setRemoveTarget(null);
    removeLink.reset();
  }

  function confirmRemove() {
    if (!removeTarget) return;

    const target = removeTarget;
    const recordDescription = isDeletedLink(target)
      ? "o registro excluído"
      : `"${target.entity_label}"`;

    removeLink.mutate(target, {
      onSuccess: () => {
        setRemoveTarget(null);
        setFeedback(
          `Vínculo com ${recordDescription} removido. O arquivo permanece na Central de Arquivos.`,
        );
      },
    });
  }

  function handleLinked(link: FileLinkItem) {
    const moduleLabel = (link.module_singular_label ?? "registro").toLowerCase();
    setFeedback(`Vínculo criado com ${moduleLabel} "${link.entity_label ?? link.entity_id}".`);
  }

  function handleDetailsOpenChange(open: boolean) {
    if (open) return;

    setDetailsTarget(null);
  }

  const removeTargetDeleted = removeTarget ? isDeletedLink(removeTarget) : false;
  const removeTargetModule = removeTarget
    ? (removeTarget.module_singular_label ?? removeTarget.module_label ?? "registro").toLowerCase()
    : "";
  const removeTargetRecord = removeTarget
    ? removeTargetDeleted
      ? "o registro excluído"
      : `"${removeTarget.entity_label}"`
    : "";
  const removeDescription = removeTargetDeleted
    ? `O registro vinculado foi excluído. Remover o vínculo de "${file.name}" com este registro? O arquivo continuará disponível na Central de Arquivos.`
    : `O arquivo "${file.name}" deixará de estar vinculado a ${removeTargetModule} ${removeTargetRecord}, mas continuará disponível na Central de Arquivos.`;

  return (
    <section aria-labelledby="file-linked-records-heading" className="space-y-3 border-t pt-4">
      <div className="flex flex-wrap items-start justify-between gap-2">
        <div className="space-y-1">
          <h3
            id="file-linked-records-heading"
            className="flex items-center gap-2 text-sm font-semibold"
          >
            <Link2 className="size-4 text-primary" aria-hidden="true" />
            Vinculado a
          </h3>
          <p className="text-xs text-muted-foreground">
            Registros de módulos que possuem este arquivo anexado.
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          {!linksQuery.isPending && !linksQuery.isError && (
            <Badge variant="secondary">
              {links.length === 1 ? "1 registro" : `${links.length} registros`}
            </Badge>
          )}
          {canWrite && (
            <Button type="button" variant="outline" size="sm" onClick={openPicker}>
              <Plus aria-hidden="true" />
              Vincular registro
            </Button>
          )}
        </div>
      </div>

      {feedback && (
        <div
          role="status"
          className="flex items-start gap-2 rounded-lg border border-success/40 bg-success/10 px-3 py-2 text-sm text-success"
        >
          <CheckCircle2 className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
          <p>{feedback}</p>
        </div>
      )}

      {removeLink.error && !removeTarget && (
        <FileErrorAlert
          error={removeLink.error}
          fallback="Não foi possível remover o vínculo do arquivo."
        />
      )}

      {linksQuery.isPending ? (
        <div className="space-y-2" aria-hidden="true">
          {[0, 1].map((item) => (
            <div key={item} className="h-24 animate-pulse rounded-lg bg-muted" />
          ))}
          <span role="status" className="sr-only">
            Carregando registros vinculados...
          </span>
        </div>
      ) : linksQuery.isError ? (
        <div className="space-y-3 rounded-lg border border-destructive/30 bg-destructive/5 p-3">
          <div className="flex items-start gap-2 text-sm text-destructive">
            <CircleAlert className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            <div className="space-y-0.5">
              <p className="font-medium">Não foi possível carregar os vínculos</p>
              <p className="text-xs">
                {describeFileError(linksQuery.error, "Verifique a conexão e tente novamente.")}
              </p>
            </div>
          </div>
          <Button
            type="button"
            variant="outline"
            size="sm"
            onClick={() => void linksQuery.refetch()}
            disabled={linksQuery.isFetching}
          >
            <RefreshCw
              className={linksQuery.isFetching ? "animate-spin" : undefined}
              aria-hidden="true"
            />
            Tentar novamente
          </Button>
        </div>
      ) : links.length === 0 ? (
        <div className="flex flex-col items-center justify-center gap-2 rounded-lg border border-dashed px-4 py-8 text-center">
          <span className="flex size-10 items-center justify-center rounded-full bg-muted text-muted-foreground">
            <Link2 className="size-5" aria-hidden="true" />
          </span>
          <p className="text-sm font-medium">Nenhum registro vinculado</p>
          <p className="max-w-xs text-xs text-muted-foreground">
            {canWrite
              ? "Use “Vincular registro” para anexar este arquivo a uma empresa, projeto, registro operacional ou outro registro dos módulos."
              : "Este arquivo ainda não está vinculado a nenhum registro dos módulos."}
          </p>
        </div>
      ) : (
        <ul className="space-y-2" aria-label="Registros vinculados ao arquivo">
          {links.map((link) => {
            const deleted = isDeletedLink(link);
            const openTarget = deleted ? null : resolveFileLinkOpenTarget(link);
            const module = openTarget ? modulesByKey.get(openTarget.moduleKey) : undefined;
            const moduleLabel = module?.label ?? linkModuleLabel(link);
            const recordLabel = linkRecordLabel(link);
            const canOpen = openTarget !== null && module !== undefined;
            const moduleUnavailable = !deleted && !canOpen && !modulesPending;

            return (
              <li
                key={link.id}
                className={cn("rounded-lg border p-3", deleted && "border-dashed bg-muted/30")}
              >
                <div className="flex flex-wrap items-center gap-2">
                  <Badge variant="outline">{moduleLabel}</Badge>
                  {deleted && <Badge variant="destructive">Registro excluído</Badge>}
                </div>

                <p
                  className={cn(
                    "mt-1.5 text-sm font-medium break-words",
                    deleted && "text-muted-foreground",
                  )}
                  title={deleted ? link.entity_id : recordLabel}
                >
                  {deleted
                    ? `Registro excluído (${referenceFallbackLabel(link.entity_id)})`
                    : recordLabel}
                </p>

                {deleted ? (
                  <p className="mt-0.5 text-xs text-muted-foreground">
                    O registro vinculado foi excluído ou não está mais disponível. O vínculo ainda
                    pode ser removido.
                  </p>
                ) : (
                  <p className="mt-0.5 text-xs text-muted-foreground">
                    {link.entity_id} · Vinculado em {formatFileDateTime(link.created_at)}
                  </p>
                )}

                {moduleUnavailable && (
                  <p className="mt-0.5 text-xs text-muted-foreground">
                    Módulo do vínculo indisponível para abertura dos detalhes. O vínculo ainda pode
                    ser removido.
                  </p>
                )}

                <div className="mt-2 flex flex-wrap justify-end gap-1">
                  {!deleted && canOpen && openTarget && (
                    <Button
                      type="button"
                      variant="outline"
                      size="sm"
                      onClick={() => setDetailsTarget(openTarget)}
                      aria-label={`Abrir ${recordLabel} em ${moduleLabel}`}
                    >
                      <ExternalLink aria-hidden="true" />
                      Abrir registro
                    </Button>
                  )}
                  {canWrite && (
                    <Button
                      type="button"
                      variant="ghost"
                      size="sm"
                      className="text-destructive hover:text-destructive"
                      onClick={() => openRemove(link)}
                      aria-label={`Remover vínculo com ${recordLabel}`}
                    >
                      <Unlink aria-hidden="true" />
                      Remover vínculo
                    </Button>
                  )}
                </div>
              </li>
            );
          })}
        </ul>
      )}

      {!canWrite && (
        <p className="text-xs text-muted-foreground">
          Perfil somente leitura: é possível abrir os registros vinculados, mas não criar nem
          remover vínculos.
        </p>
      )}

      {pickerOpen && (
        <RecordPickerModal
          file={file}
          existingLinks={links}
          onClose={() => setPickerOpen(false)}
          onLinked={handleLinked}
        />
      )}

      {removeTarget && (
        <ConfirmDeleteDialog
          title="Remover vínculo?"
          description={removeDescription}
          confirmLabel="Remover vínculo"
          isPending={pendingRemoval}
          error={removeLink.error}
          onClose={closeRemove}
          onConfirm={confirmRemove}
        />
      )}

      <RecordDetailsModal
        open={detailsTarget !== null}
        onOpenChange={handleDetailsOpenChange}
        moduleKey={detailsTarget?.moduleKey ?? null}
        recordId={detailsTarget?.recordId ?? null}
      />
    </section>
  );
}
