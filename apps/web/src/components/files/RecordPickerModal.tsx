import { useId, useState, type ChangeEvent } from "react";
import type { ModuleKey } from "@werp/shared-types";
import { CircleAlert, Link2, Loader2, RefreshCw } from "lucide-react";
import { Trans, useTranslation } from "react-i18next";

import { ReferenceSelect } from "@/components/forms/ReferenceSelect";
import { FileErrorAlert } from "@/components/files/FileErrorAlert";
import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { useEnabledModules } from "@/hooks/useModuleSettings";
import { useFileLinkMutationsForFile } from "@/hooks/useFileLinks";
import type { FileLinkItem, StoredFileItem } from "@/lib/files";

const SELECT_CLASSNAME =
  "flex h-9 w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-1 text-base shadow-xs outline-none transition-[color,box-shadow] focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-50 md:text-sm";

export interface RecordPickerModalProps {
  file: StoredFileItem;
  existingLinks: readonly FileLinkItem[];
  onClose: () => void;
  /** Notifies the created link (labels already resolved by the API). */
  onLinked?: (link: FileLinkItem) => void;
}

/**
 * Record picker for linking a File Center file (WERP-032), the inverse of
 * `FilePickerModal`.
 *
 * Selects a tenant-enabled module and searches active records via
 * `ReferenceSelect` (`useReferenceOptions`, the same debounced search used by
 * `ModuleFormDialog`). Creates the link with `POST /api/file-links`; duplicates
 * are blocked before submitting (the API also returns `409` as a safeguard).
 */
export function RecordPickerModal({
  file,
  existingLinks,
  onClose,
  onLinked,
}: RecordPickerModalProps) {
  const { t } = useTranslation();
  const moduleSelectId = useId();
  const recordInputId = useId();

  const {
    modules,
    isPending: modulesPending,
    isError: modulesError,
    error: modulesErrorValue,
    isFetching: modulesFetching,
    refetch: refetchModules,
  } = useEnabledModules();

  const [moduleKey, setModuleKey] = useState<ModuleKey | "">("");
  const [recordId, setRecordId] = useState("");

  const { create: createLink } = useFileLinkMutationsForFile(file.id);
  const pending = createLink.isPending;

  const alreadyLinked =
    moduleKey !== "" &&
    recordId !== "" &&
    existingLinks.some((link) => link.entity_type === moduleKey && link.entity_id === recordId);

  function handleModuleChange(event: ChangeEvent<HTMLSelectElement>) {
    const value = event.target.value;
    createLink.reset();
    setModuleKey(value ? (value as ModuleKey) : "");
    setRecordId("");
  }

  function handleRecordChange(value: string) {
    createLink.reset();
    setRecordId(value);
  }

  function handleSubmit() {
    if (moduleKey === "" || recordId === "" || alreadyLinked || pending) return;

    createLink.reset();
    createLink.mutate(
      { entity_type: moduleKey, entity_id: recordId },
      {
        onSuccess: (response) => {
          onLinked?.(response.data);
          onClose();
        },
      },
    );
  }

  return (
    <Dialog
      open
      onOpenChange={(next) => {
        if (!next && !pending) onClose();
      }}
    >
      <DialogContent className="z-[70] sm:max-w-lg" overlayClassName="z-[70]">
        <DialogHeader>
          <DialogTitle>{t("files.recordPicker.title")}</DialogTitle>
          <DialogDescription>
            <Trans
              i18nKey="files.recordPicker.description"
              values={{ fileName: file.name }}
              components={{ strong: <span className="font-medium text-foreground" /> }}
            />
          </DialogDescription>
        </DialogHeader>

        {modulesError ? (
          <div className="space-y-3">
            <FileErrorAlert
              error={modulesErrorValue}
              fallback={t("files.recordPicker.modulesError")}
            />
            <Button
              type="button"
              variant="outline"
              size="sm"
              onClick={() => void refetchModules()}
              disabled={modulesFetching}
            >
              <RefreshCw
                className={modulesFetching ? "animate-spin" : undefined}
                aria-hidden="true"
              />
              {t("common.retry")}
            </Button>
          </div>
        ) : modulesPending ? (
          <div className="space-y-2" role="status">
            <div className="h-9 animate-pulse rounded-md bg-muted" aria-hidden="true" />
            <div className="h-9 animate-pulse rounded-md bg-muted" aria-hidden="true" />
            <span className="sr-only">{t("files.recordPicker.loadingModules")}</span>
          </div>
        ) : modules.length === 0 ? (
          <div className="flex items-start gap-2 rounded-lg border border-dashed p-3 text-sm text-muted-foreground">
            <CircleAlert className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            <p>{t("files.recordPicker.noModules")}</p>
          </div>
        ) : (
          <div className="space-y-4">
            <div className="space-y-1.5">
              <label htmlFor={moduleSelectId} className="text-sm font-medium">
                {t("files.recordPicker.moduleLabel")}
              </label>
              <select
                id={moduleSelectId}
                value={moduleKey}
                onChange={handleModuleChange}
                disabled={pending}
                className={SELECT_CLASSNAME}
              >
                <option value="">{t("files.recordPicker.modulePlaceholder")}</option>
                {modules.map((module) => (
                  <option key={module.key} value={module.key}>
                    {module.label}
                  </option>
                ))}
              </select>
            </div>

            <div className="space-y-1.5">
              <label htmlFor={recordInputId} className="text-sm font-medium">
                {t("files.recordPicker.recordLabel")}
              </label>
              {moduleKey !== "" ? (
                <ReferenceSelect
                  key={moduleKey}
                  id={recordInputId}
                  moduleKey={moduleKey}
                  value={recordId}
                  onChange={handleRecordChange}
                  disabled={pending}
                  placeholder={t("files.recordPicker.recordSearchPlaceholder")}
                  aria-label={t("files.recordPicker.recordSearchAria")}
                />
              ) : (
                <Input
                  id={recordInputId}
                  value=""
                  disabled
                  readOnly
                  placeholder={t("files.recordPicker.selectModuleFirst")}
                />
              )}
              <p className="text-xs text-muted-foreground">{t("files.recordPicker.searchHint")}</p>
            </div>

            {alreadyLinked && (
              <p
                role="alert"
                className="flex items-start gap-2 rounded-lg border border-warning/40 bg-warning/10 px-3 py-2 text-xs text-warning-foreground dark:text-warning"
              >
                <CircleAlert className="mt-0.5 size-3.5 shrink-0" aria-hidden="true" />
                {t("files.recordPicker.alreadyLinked")}
              </p>
            )}
          </div>
        )}

        <FileErrorAlert error={createLink.error} fallback={t("files.errors.linkToRecord")} />

        <DialogFooter>
          <Button type="button" variant="outline" onClick={onClose} disabled={pending}>
            {t("common.cancel")}
          </Button>
          <Button
            type="button"
            onClick={handleSubmit}
            disabled={
              moduleKey === "" ||
              recordId === "" ||
              alreadyLinked ||
              pending ||
              modules.length === 0
            }
          >
            {pending ? (
              <Loader2 className="animate-spin" aria-hidden="true" />
            ) : (
              <Link2 aria-hidden="true" />
            )}
            {pending ? t("files.actions.linking") : t("files.recordPicker.submit")}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
