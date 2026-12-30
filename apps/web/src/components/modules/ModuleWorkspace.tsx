import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import type {
  PaginationState,
  RowSelectionState,
  SortingState,
  VisibilityState,
} from "@tanstack/react-table";
import type { ModuleDefinition, ModuleKey } from "@werp/shared-types";
import { CheckCircle2, CircleAlert, Loader2, Pencil, Trash2, X } from "lucide-react";
import { useTranslation } from "react-i18next";
import { useSearchParams } from "react-router";

import { DataTable } from "@/components/data-table";
import { visibilityFromHiddenColumns } from "@/components/data-table/visibility";
import { AttachmentCountButton } from "@/components/files/AttachmentCountButton";
import {
  ModuleFormDialog,
  type ModuleFormInitialValues,
  type ModuleFormPayload,
} from "@/components/forms";
import { BulkDeleteModuleRecordsDialog } from "@/components/modules/BulkDeleteModuleRecordsDialog";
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
  bulkDeleteResultSummary,
  bulkDeleteSuccessMessage,
  keepSelectedIds,
  rowSelectionFromIds,
  selectedIdsFromRowSelection,
  type BulkDeleteResult,
} from "@/lib/bulk-delete";
import { formatInteger } from "@/i18n/format";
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
const EMPTY_ROW_SELECTION: RowSelectionState = {};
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
  const { t, i18n } = useTranslation();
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
  const [rowSelection, setRowSelection] = useState<RowSelectionState>({});
  const [bulkDeleteOpen, setBulkDeleteOpen] = useState(false);
  const [bulkDeleteResult, setBulkDeleteResult] = useState<BulkDeleteResult | null>(null);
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
  const { create, update, remove, removeMany } = useModuleMutations(module);
  const recordLookup = useModuleRecord(module, recordIdParam);
  const handledRecordParam = useRef<string | null>(null);
  const bulkDeleteInFlight = useRef(false);

  const rows = list.data?.data ?? EMPTY_ROWS;
  const rowIds = useMemo(() => rows.map((row) => row.id), [rows]);
  const selectedIds = useMemo(() => selectedIdsFromRowSelection(rowSelection), [rowSelection]);
  const selectedIdSet = useMemo(() => new Set(selectedIds), [selectedIds]);
  const selectedRecords = useMemo(
    () => rows.filter((row) => selectedIdSet.has(row.id)),
    [rows, selectedIdSet],
  );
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
    // Language changes change column labels (e.g. computed validity column).
    // eslint-disable-next-line react-hooks/exhaustive-deps -- i18n.resolvedLanguage invalidates translated labels
    [module, getReferenceLabel, canNavigateToReference, handleOpenReference, i18n.resolvedLanguage],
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

  // Selection only exists for writable users and never survives a module switch.
  useEffect(() => {
    setRowSelection({});
    setBulkDeleteOpen(false);
    setBulkDeleteResult(null);
  }, [module.key, writable]);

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
        message: t("modules.workspace.deepLinkNotFound"),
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
    t,
  ]);

  function resetToFirstPage() {
    setRowSelection({});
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

  function openBulkDelete() {
    if (!writable || selectedRecords.length === 0) return;

    removeMany.reset();
    setBulkDeleteResult(null);
    setFeedback(null);
    setBulkDeleteOpen(true);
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

  function closeBulkDelete(open: boolean) {
    if (open || removeMany.isPending) return;

    if (bulkDeleteResult && bulkDeleteResult.failures.length > 0) {
      setFeedback({
        type: "error",
        message: bulkDeleteResultSummary(bulkDeleteResult),
      });
    }

    setBulkDeleteOpen(false);
    setBulkDeleteResult(null);
    removeMany.reset();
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
      message: t("modules.workspace.savedSuccess", {
        label: module.singular_label.toLowerCase(),
      }),
    });

    return createdRecord;
  }

  async function handleDeleteConfirm() {
    if (!deleteTarget) return;

    const deletedId = deleteTarget.id;
    remove.reset();

    try {
      await remove.mutateAsync(deletedId);
    } catch {
      // The error (including 409 with dependents) stays visible in the dialog.
      return;
    }

    const deletedLastRowOnPage = rows.length === 1 && pagination.pageIndex > 0;

    setDeleteTarget(null);
    remove.reset();
    setRowSelection((current) =>
      keepSelectedIds(
        current,
        selectedIdsFromRowSelection(current).filter((id) => id !== deletedId),
      ),
    );
    setFeedback({
      type: "success",
      message: t("modules.workspace.deletedSuccess", {
        label: module.singular_label.toLowerCase(),
      }),
    });

    if (deletedLastRowOnPage) {
      setPagination((current) => ({ ...current, pageIndex: Math.max(0, current.pageIndex - 1) }));
    }
  }

  async function handleBulkDeleteConfirm() {
    if (!writable || removeMany.isPending || bulkDeleteInFlight.current) return;

    const ids = selectedRecords.map((record) => record.id);
    if (ids.length === 0) return;

    const previousResult = bulkDeleteResult;
    const previousDeletedIds = previousResult?.deletedIds ?? [];
    removeMany.reset();
    setBulkDeleteResult(null);
    bulkDeleteInFlight.current = true;

    let result: BulkDeleteResult;
    try {
      result = await removeMany.mutateAsync(ids);
    } catch {
      // Unexpected failure stays visible in the dialog; selection is preserved.
      setBulkDeleteResult(previousResult);
      return;
    } finally {
      bulkDeleteInFlight.current = false;
    }

    const mergedResult: BulkDeleteResult = {
      deletedIds: [...previousDeletedIds, ...result.deletedIds],
      failures: result.failures,
    };
    const deletedAllPageRows =
      result.failures.length === 0 && rows.length > 0 && result.deletedIds.length === rows.length;

    if (result.failures.length === 0) {
      setBulkDeleteOpen(false);
      setBulkDeleteResult(null);
      setRowSelection({});
      removeMany.reset();
      setFeedback({
        type: "success",
        message: bulkDeleteSuccessMessage(mergedResult.deletedIds.length, module.singular_label),
      });

      if (deletedAllPageRows && pagination.pageIndex > 0) {
        setPagination((current) => ({
          ...current,
          pageIndex: Math.max(0, current.pageIndex - 1),
        }));
      }
      return;
    }

    setBulkDeleteResult(mergedResult);
    setRowSelection(rowSelectionFromIds(result.failures.map((failure) => failure.id)));
  }

  function handlePaginationChange(next: PaginationState) {
    setRowSelection({});
    setPagination(next);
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
    ? t("modules.workspace.emptyFilteredTitle")
    : t("modules.workspace.emptyTitle", { label: singular.toLowerCase() });
  const emptyDescription = hasActiveSearch
    ? t("modules.workspace.emptyFilteredDescription")
    : writable
      ? t("modules.workspace.emptyWritableDescription", { label: singular })
      : t("modules.workspace.emptyReadOnlyDescription");

  return (
    <div className="space-y-6">
      <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div className="space-y-2">
          <Badge variant="secondary">{t("modules.workspace.badge")}</Badge>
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
              {t("modules.workspace.updating")}
            </Badge>
          )}
          {list.data && (
            <Badge variant="outline">
              {t("modules.workspace.recordCount", { count: total, value: formatInteger(total) })}
            </Badge>
          )}
          {!writable && <Badge variant="info">{t("modules.workspace.readOnly")}</Badge>}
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
            aria-label={t("modules.workspace.dismissFeedback")}
          >
            <X aria-hidden="true" />
          </Button>
        </div>
      )}

      {writable && selectedRecords.length > 1 && (
        <div
          role="region"
          aria-live="polite"
          aria-label={t("modules.workspace.bulkRegionAria")}
          className="flex flex-col gap-2 rounded-lg border border-destructive/30 bg-destructive/5 p-3 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between"
        >
          <div className="flex items-center gap-2 text-sm font-medium">
            <Trash2 className="size-4 shrink-0 text-destructive" aria-hidden="true" />
            <span>
              {t("modules.workspace.selectedCount", {
                count: selectedRecords.length,
                value: formatInteger(selectedRecords.length),
              })}
            </span>
          </div>
          <div className="flex flex-wrap gap-2">
            <Button
              type="button"
              variant="outline"
              size="sm"
              onClick={() => setRowSelection({})}
              disabled={removeMany.isPending}
            >
              <X aria-hidden="true" />
              {t("modules.workspace.clearSelection")}
            </Button>
            <Button
              type="button"
              variant="destructive"
              size="sm"
              onClick={openBulkDelete}
              disabled={removeMany.isPending}
            >
              <Trash2 aria-hidden="true" />
              {t("modules.workspace.deleteSelected")}
            </Button>
          </div>
        </div>
      )}

      <DataTable
        columns={columns}
        data={rows}
        getRowId={(row) => row.id}
        caption={t("modules.workspace.caption", { label: module.label })}
        searchPlaceholder={t("modules.workspace.searchPlaceholder", {
          label: module.label.toLowerCase(),
        })}
        searchAriaLabel={t("modules.workspace.searchAria", {
          label: module.label.toLowerCase(),
        })}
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
        onPaginationChange={handlePaginationChange}
        manualPagination
        enableRowSelection={writable}
        rowSelection={writable ? rowSelection : EMPTY_ROW_SELECTION}
        onRowSelectionChange={setRowSelection}
        rowSelectionLabel={(row) =>
          formatReferenceLabel(module.key, row.original, getReferenceLabel)
        }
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
              title={t("modules.workspace.addTitle", { label: singular.toLowerCase() })}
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
        extraColumnLabel={t("modules.workspace.attachmentsColumn")}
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
                        aria-label={t("modules.workspace.edit", { label: singular.toLowerCase() })}
                        title={t("modules.workspace.edit", { label: singular.toLowerCase() })}
                      >
                        <Pencil aria-hidden="true" />
                      </Button>
                      <Button
                        type="button"
                        variant="ghost"
                        size="icon-sm"
                        className="text-destructive hover:text-destructive"
                        onClick={() => openDelete(row.original)}
                        aria-label={t("modules.workspace.delete", {
                          label: singular.toLowerCase(),
                        })}
                        title={t("modules.workspace.delete", { label: singular.toLowerCase() })}
                      >
                        <Trash2 aria-hidden="true" />
                      </Button>
                    </>
                  )}
                </div>
              )
            : undefined
        }
        rowActionsHeader={t("modules.workspace.actionsColumn")}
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
            ? t("modules.workspace.formTitleEdit", { label: singular.toLowerCase() })
            : t("modules.workspace.formTitleCreate", { label: singular.toLowerCase() })
        }
        description={
          formState?.mode === "edit"
            ? t("modules.workspace.formDescriptionEdit")
            : t("modules.workspace.formDescriptionCreate")
        }
        submitLabel={
          formState?.mode === "edit"
            ? t("modules.workspace.submitEdit")
            : t("modules.workspace.submitCreate")
        }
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

      <BulkDeleteModuleRecordsDialog
        open={bulkDeleteOpen}
        onOpenChange={closeBulkDelete}
        module={module}
        records={selectedRecords}
        getRecordLabel={(record) => formatReferenceLabel(module.key, record, getReferenceLabel)}
        isPending={removeMany.isPending}
        result={bulkDeleteResult}
        error={removeMany.error}
        onConfirm={() => void handleBulkDeleteConfirm()}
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
