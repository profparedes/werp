import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import type { PaginationState, SortingState, VisibilityState } from "@tanstack/react-table";
import type { ModuleDefinition, ModuleKey } from "@werp/shared-types";
import { CheckCircle2, CircleAlert, Loader2, Pencil, Trash2, X } from "lucide-react";
import { useSearchParams } from "react-router";

import { DataTable } from "@/components/data-table";
import { visibilityFromHiddenColumns } from "@/components/data-table/visibility";
import { AttachmentCountButton } from "@/components/files/AttachmentCountButton";
import {
  ModuleFormDialog,
  type ModuleFormInitialValues,
  type ModuleFormPayload,
} from "@/components/forms";
import { DataBookExportButton } from "@/components/modules/DataBookExportButton";
import { DeleteModuleRecordDialog } from "@/components/modules/DeleteModuleRecordDialog";
import { ModuleFilters } from "@/components/modules/ModuleFilters";
import { buildModuleColumns } from "@/components/modules/module-columns";
import { RecordDetailsModal } from "@/components/modules/RecordDetailsModal";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { useDebouncedValue } from "@/hooks/useDebouncedValue";
import { useFileLinkCounts } from "@/hooks/useFileLinks";
import { useModuleList, useModuleRecord } from "@/hooks/useModuleList";
import { useModuleMutations } from "@/hooks/useModuleMutations";
import { useModuleSettings, type ModuleSetting } from "@/hooks/useModuleSettings";
import { useReferenceLabels } from "@/hooks/useReferenceOptions";
import {
  FILE_ATTACHMENTS_DRAWER_TYPE,
  PDF_PREVIEW_DRAWER_TYPE,
  type FileAttachmentsDrawerPayload,
} from "@/lib/file-drawers";
import type { ModuleListParams, ModuleRecord } from "@/lib/module-endpoints";
import { moduleIcon } from "@/lib/module-icons";
import { canWriteModule } from "@/lib/permissions";
import {
  collectReferenceIds,
  formatReferenceLabel,
  referenceSearchTerm,
} from "@/lib/reference-labels";
import { useAuthStore } from "@/store/auth-store";
import { useUiStore } from "@/store/ui-store";

const EMPTY_INITIAL_VALUES: ModuleFormInitialValues = {};
const EMPTY_ROWS: ModuleRecord[] = [];
const PAGE_SIZE_OPTIONS = [10, 20, 25, 50, 100] as const;

type FormState = { mode: "create" } | { mode: "edit"; record: ModuleRecord };

interface Feedback {
  type: "success" | "error";
  message: string;
}

export interface ModuleWorkspaceProps {
  module: ModuleSetting;
  canWrite: boolean;
}

function initialValuesFromRecord(
  module: ModuleDefinition,
  record: ModuleRecord,
): ModuleFormInitialValues {
  const values: ModuleFormInitialValues = {};

  for (const column of module.columns) {
    const value = record[column.key];

    if (
      typeof value === "string" ||
      typeof value === "number" ||
      typeof value === "boolean" ||
      value === null ||
      value === undefined
    ) {
      values[column.key] = value;
    }
  }

  return values;
}

/**
 * Generic module listing + CRUD (WERP-024).
 *
 * Pagination/search/sorting/filters run server-side; columns come from the
 * catalog (respecting `hidden_columns`); includes the contextual `+ <Singular>`
 * button, `ModuleFormDialog`, and delete confirmation. Writes are enabled only
 * for admin/engineer/inspector (same rule as Laravel Policies); `viewer` sees
 * the table only.
 */
export function ModuleWorkspace({ module, canWrite }: ModuleWorkspaceProps) {
  const role = useAuthStore((state) => state.user?.role);
  const writable = canWrite && canWriteModule(role);

  const [search, setSearch] = useState("");
  const debouncedSearch = useDebouncedValue(search, 300);
  const [filters, setFilters] = useState<Record<string, string>>({});
  const [sorting, setSorting] = useState<SortingState>([]);
  const [pagination, setPagination] = useState<PaginationState>({
    pageIndex: 0,
    pageSize: 20,
  });
  const [columnVisibility, setColumnVisibility] = useState<VisibilityState>(() =>
    visibilityFromHiddenColumns(module.hidden_columns),
  );

  const [formState, setFormState] = useState<FormState | null>(null);
  const [deleteTarget, setDeleteTarget] = useState<ModuleRecord | null>(null);
  const [detailsTarget, setDetailsTarget] = useState<{
    moduleKey: ModuleKey;
    recordId: string;
  } | null>(null);
  const [feedback, setFeedback] = useState<Feedback | null>(null);
  const [highlightedRecordId, setHighlightedRecordId] = useState<string | null>(null);
  const [searchParams, setSearchParams] = useSearchParams();
  const recordIdParam = searchParams.get("record");

  const listParams = useMemo<ModuleListParams>(
    () => ({
      page: pagination.pageIndex + 1,
      pageSize: pagination.pageSize,
      search: debouncedSearch.trim() || undefined,
      sort: sorting[0]?.id,
      direction: sorting[0] ? (sorting[0].desc ? "desc" : "asc") : undefined,
      filters,
    }),
    [pagination.pageIndex, pagination.pageSize, debouncedSearch, sorting, filters],
  );

  const list = useModuleList(module, listParams);
  const { create, update, remove } = useModuleMutations(module);
  const recordLookup = useModuleRecord(module, recordIdParam);
  const handledRecordParam = useRef<string | null>(null);

  const rows = list.data?.data ?? EMPTY_ROWS;
  const rowIds = useMemo(() => rows.map((row) => row.id), [rows]);
  const attachmentCounts = useFileLinkCounts(module.key, rowIds);

  // Friendly reference labels for the current page: groups IDs by module and
  // fetches in batches (one query per module, not per row).
  const referenceRequests = useMemo(
    () => collectReferenceIds(module.columns, rows),
    [module.columns, rows],
  );
  const { getLabel: getReferenceLabel } = useReferenceLabels(referenceRequests);

  const { data: settingsModules = [] } = useModuleSettings();
  const enabledModules = useMemo(
    () => new Set(settingsModules.filter((item) => item.is_enabled).map((item) => item.key)),
    [settingsModules],
  );

  const canNavigateToReference = useCallback(
    (moduleKey: ModuleKey) => enabledModules.has(moduleKey),
    [enabledModules],
  );
  const handleOpenReference = useCallback((moduleKey: ModuleKey, id: string) => {
    setDetailsTarget({ moduleKey, recordId: id });
  }, []);

  const columns = useMemo(
    () =>
      buildModuleColumns(module, {
        getReferenceLabel,
        canNavigateToReference,
        onOpenReference: handleOpenReference,
      }),
    [module, getReferenceLabel, canNavigateToReference, handleOpenReference],
  );
  const total = list.data?.meta.total ?? 0;
  const pageCount = Math.max(1, Math.ceil(total / pagination.pageSize));
  const hasActiveFilters = Object.keys(filters).length > 0;
  const hasActiveSearch = search.trim().length > 0 || hasActiveFilters;

  const formInitialValues = useMemo(
    () =>
      formState?.mode === "edit"
        ? initialValuesFromRecord(module, formState.record)
        : EMPTY_INITIAL_VALUES,
    [formState, module],
  );

  // Compatible deep link (`/modulos/<module>?record=<id>`): cross-module
  // references and the "Vinculado a" section open the details modal (WERP-044);
  // when the deep link is used directly, it opens the record in the edit form
  // for writable users or filters/highlights the row for read-only users.
  useEffect(() => {
    if (!recordIdParam) {
      handledRecordParam.current = null;
      return;
    }

    if (handledRecordParam.current === recordIdParam) return;

    if (recordLookup.isError) {
      handledRecordParam.current = recordIdParam;
      setHighlightedRecordId(null);
      setFeedback({
        type: "error",
        message: "Registro relacionado não encontrado ou sem acesso.",
      });
      setSearchParams(
        (current) => {
          const next = new URLSearchParams(current);
          next.delete("record");
          return next;
        },
        { replace: true },
      );
      return;
    }

    const record = recordLookup.data?.data;
    if (!record) return;

    handledRecordParam.current = recordIdParam;
    create.reset();
    update.reset();
    setFeedback(null);

    if (writable) {
      setHighlightedRecordId(null);
      setFormState({ mode: "edit", record });
    } else {
      setHighlightedRecordId(record.id);
      setSearch(referenceSearchTerm(module.key, record));
      setPagination((current) =>
        current.pageIndex === 0 ? current : { ...current, pageIndex: 0 },
      );
    }

    setSearchParams(
      (current) => {
        const next = new URLSearchParams(current);
        next.delete("record");
        return next;
      },
      { replace: true },
    );
  }, [
    recordIdParam,
    recordLookup.isError,
    recordLookup.data,
    writable,
    module.key,
    create,
    update,
    setSearchParams,
  ]);

  function resetToFirstPage() {
    setPagination((current) => (current.pageIndex === 0 ? current : { ...current, pageIndex: 0 }));
  }

  function openCreate() {
    create.reset();
    update.reset();
    setFeedback(null);
    setHighlightedRecordId(null);
    setFormState({ mode: "create" });
  }

  function openEdit(record: ModuleRecord) {
    create.reset();
    update.reset();
    setFeedback(null);
    setHighlightedRecordId(null);
    setFormState({ mode: "edit", record });
  }

  function openDelete(record: ModuleRecord) {
    remove.reset();
    setFeedback(null);
    setDeleteTarget(record);
  }

  function openAttachments(record: ModuleRecord) {
    const payload: FileAttachmentsDrawerPayload = {
      moduleKey: module.key,
      moduleLabel: module.label,
      moduleSingularLabel: singular,
      recordId: record.id,
      recordLabel: formatReferenceLabel(module.key, record, getReferenceLabel),
      canWrite: writable,
    };
    const store = useUiStore.getState();

    // Close previous file drawers to open this record's drawer.
    for (const drawer of store.drawers) {
      if (drawer.type === FILE_ATTACHMENTS_DRAWER_TYPE || drawer.type === PDF_PREVIEW_DRAWER_TYPE) {
        store.closeDrawer(drawer.id);
      }
    }

    store.pushDrawer({ type: FILE_ATTACHMENTS_DRAWER_TYPE, payload });
  }

  function closeForm(open: boolean) {
    if (open) return;

    setFormState(null);
    create.reset();
    update.reset();
  }

  function closeDelete(open: boolean) {
    if (open) return;

    setDeleteTarget(null);
    remove.reset();
  }

  function handleDetailsOpenChange(open: boolean) {
    if (open) return;

    setDetailsTarget(null);
  }

  async function handleFormSubmit(payload: ModuleFormPayload): Promise<ModuleRecord | void> {
    if (!formState) return;

    let createdRecord: ModuleRecord | undefined;

    if (formState.mode === "create") {
      create.reset();
      const response = await create.mutateAsync(payload);
      createdRecord = response.data;
    } else {
      update.reset();
      await update.mutateAsync({ id: formState.record.id, payload });
    }

    setFeedback({
      type: "success",
      message: `Registro de ${module.singular_label.toLowerCase()} salvo com sucesso.`,
    });

    return createdRecord;
  }

  async function handleDeleteConfirm() {
    if (!deleteTarget) return;

    remove.reset();

    try {
      await remove.mutateAsync(deleteTarget.id);
    } catch {
      // The error (including 409 with dependents) stays visible in the dialog.
      return;
    }

    const deletedLastRowOnPage = rows.length === 1 && pagination.pageIndex > 0;

    setDeleteTarget(null);
    remove.reset();
    setFeedback({
      type: "success",
      message: `Registro de ${module.singular_label.toLowerCase()} excluído com sucesso.`,
    });

    if (deletedLastRowOnPage) {
      setPagination((current) => ({ ...current, pageIndex: Math.max(0, current.pageIndex - 1) }));
    }
  }

  function handleSearchChange(value: string) {
    setSearch(value);
    setHighlightedRecordId(null);
    resetToFirstPage();
  }

  function handleFilterChange(columnKey: string, value: string) {
    setFilters((current) => {
      const next = { ...current };

      if (value) {
        next[columnKey] = value;
      } else {
        delete next[columnKey];
      }

      return next;
    });
    resetToFirstPage();
  }

  function clearFilters() {
    setFilters({});
    resetToFirstPage();
  }

  function handleSortingChange(next: SortingState) {
    setSorting(next);
    resetToFirstPage();
  }

  const Icon = moduleIcon(module.icon);
  const singular = module.singular_label;
  const isProjectsModule = module.key === "projects";
  const emptyTitle = hasActiveSearch
    ? "Nenhum resultado encontrado"
    : `Nenhum ${singular.toLowerCase()} cadastrado`;
  const emptyDescription = hasActiveSearch
    ? "Ajuste a busca ou os filtros para encontrar os registros desejados."
    : writable
      ? `Use o botão “+ ${singular}” para cadastrar o primeiro registro.`
      : "Ainda não há registros para exibir neste módulo.";

  return (
    <div className="space-y-6">
      <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div className="space-y-2">
          <Badge variant="secondary">Módulo</Badge>
          <h1 className="flex items-center gap-2 text-3xl font-semibold tracking-tight">
            <Icon className="size-7 text-primary" aria-hidden="true" />
            {module.label}
          </h1>
          <p className="max-w-2xl text-muted-foreground">{module.description}</p>
        </div>

        <div className="flex flex-wrap items-center gap-2 sm:justify-end">
          {list.isFetching && !list.isPending && (
            <Badge variant="outline" className="gap-1.5">
              <Loader2 className="animate-spin" aria-hidden="true" />
              Atualizando
            </Badge>
          )}
          {list.data && (
            <Badge variant="outline">{total === 1 ? "1 registro" : `${total} registros`}</Badge>
          )}
          {!writable && <Badge variant="info">Somente leitura</Badge>}
        </div>
      </div>

      {feedback && (
        <div
          role={feedback.type === "success" ? "status" : "alert"}
          className={
            feedback.type === "success"
              ? "flex items-start gap-2 rounded-lg border border-success/40 bg-success/10 px-3 py-2 text-sm text-success"
              : "flex items-start gap-2 rounded-lg border border-destructive/40 bg-destructive/10 px-3 py-2 text-sm text-destructive"
          }
        >
          {feedback.type === "success" ? (
            <CheckCircle2 className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
          ) : (
            <CircleAlert className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
          )}
          <p className="flex-1">{feedback.message}</p>
          <Button
            type="button"
            variant="ghost"
            size="icon-sm"
            onClick={() => setFeedback(null)}
            aria-label="Fechar aviso"
          >
            <X aria-hidden="true" />
          </Button>
        </div>
      )}

      <DataTable
        columns={columns}
        data={rows}
        getRowId={(row) => row.id}
        caption={`${module.label} cadastrados`}
        searchPlaceholder={`Buscar em ${module.label.toLowerCase()}...`}
        searchAriaLabel={`Buscar em ${module.label.toLowerCase()}`}
        globalFilter={search}
        onGlobalFilterChange={handleSearchChange}
        manualFiltering
        toolbarFilters={
          <ModuleFilters
            module={module}
            values={filters}
            onChange={handleFilterChange}
            onClear={clearFilters}
          />
        }
        sorting={sorting}
        onSortingChange={handleSortingChange}
        manualSorting
        pagination={pagination}
        onPaginationChange={setPagination}
        manualPagination
        getRowClassName={(row) =>
          row.original.id === highlightedRecordId ? "bg-primary/10 hover:bg-primary/15" : ""
        }
        pageSizeOptions={PAGE_SIZE_OPTIONS}
        pageCount={pageCount}
        rowCount={total}
        columnVisibility={columnVisibility}
        onColumnVisibilityChange={setColumnVisibility}
        isLoading={list.isPending}
        error={list.isError ? list.error : null}
        onRetry={() => void list.refetch()}
        emptyTitle={emptyTitle}
        emptyDescription={emptyDescription}
        toolbarActions={
          writable ? (
            <Button
              type="button"
              onClick={openCreate}
              title={`Adicionar ${singular.toLowerCase()}`}
            >
              + {singular}
            </Button>
          ) : undefined
        }
        renderRowExtra={(row) => {
          const countState = attachmentCounts.get(row.original.id);

          return (
            <AttachmentCountButton
              count={countState?.count ?? 0}
              isPending={countState?.isPending ?? true}
              isError={countState?.isError ?? false}
              recordLabel={formatReferenceLabel(module.key, row.original, getReferenceLabel)}
              onClick={() => openAttachments(row.original)}
            />
          );
        }}
        extraColumnLabel="Anexos"
        renderRowActions={
          writable || isProjectsModule
            ? (row) => (
                <div className="flex justify-end gap-1">
                  {isProjectsModule && (
                    <DataBookExportButton
                      projectId={row.original.id}
                      projectLabel={formatReferenceLabel(
                        module.key,
                        row.original,
                        getReferenceLabel,
                      )}
                      onFeedback={setFeedback}
                    />
                  )}
                  {writable && (
                    <>
                      <Button
                        type="button"
                        variant="ghost"
                        size="icon-sm"
                        onClick={() => openEdit(row.original)}
                        aria-label={`Editar ${singular.toLowerCase()}`}
                        title={`Editar ${singular.toLowerCase()}`}
                      >
                        <Pencil aria-hidden="true" />
                      </Button>
                      <Button
                        type="button"
                        variant="ghost"
                        size="icon-sm"
                        className="text-destructive hover:text-destructive"
                        onClick={() => openDelete(row.original)}
                        aria-label={`Excluir ${singular.toLowerCase()}`}
                        title={`Excluir ${singular.toLowerCase()}`}
                      >
                        <Trash2 aria-hidden="true" />
                      </Button>
                    </>
                  )}
                </div>
              )
            : undefined
        }
        rowActionsHeader="Ações"
      />

      <ModuleFormDialog
        open={formState !== null}
        onOpenChange={closeForm}
        module={module}
        hiddenColumns={module.hidden_columns}
        mode={formState?.mode ?? "create"}
        recordId={formState?.mode === "edit" ? formState.record.id : null}
        canWrite={writable}
        initialValues={formInitialValues}
        onSubmit={handleFormSubmit}
        isSubmitting={create.isPending || update.isPending}
        error={formState?.mode === "edit" ? update.error : create.error}
        title={
          formState?.mode === "edit"
            ? `Editar ${singular.toLowerCase()}`
            : `Novo ${singular.toLowerCase()}`
        }
        description={
          formState?.mode === "edit"
            ? "Atualize os dados do registro. Campos com * são obrigatórios."
            : "Preencha os dados do novo registro. Campos com * são obrigatórios."
        }
        submitLabel={formState?.mode === "edit" ? "Salvar alterações" : "Criar"}
      />

      <DeleteModuleRecordDialog
        open={deleteTarget !== null}
        onOpenChange={closeDelete}
        module={module}
        record={deleteTarget}
        isPending={remove.isPending}
        error={remove.error}
        onConfirm={() => void handleDeleteConfirm()}
      />

      <RecordDetailsModal
        open={detailsTarget !== null}
        onOpenChange={handleDetailsOpenChange}
        moduleKey={detailsTarget?.moduleKey ?? null}
        recordId={detailsTarget?.recordId ?? null}
      />
    </div>
  );
}
