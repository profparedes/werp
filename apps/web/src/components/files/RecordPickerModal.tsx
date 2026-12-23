import { useId, useState, type ChangeEvent } from "react";
import type { ModuleKey } from "@werp/shared-types";
import { CircleAlert, Link2, Loader2, RefreshCw } from "lucide-react";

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
  /** Notifica o vínculo criado (já com labels resolvidos pela API). */
  onLinked?: (link: FileLinkItem) => void;
}

/**
 * Seletor de registros para vincular um arquivo da Central de Arquivos
 * (WERP-032) — fluxo inverso do `FilePickerModal`.
 *
 * Escolhe o módulo habilitado do tenant e busca registros ativos via
 * `ReferenceSelect` (`useReferenceOptions`, a mesma busca debounced da
 * `ModuleFormDialog`). O vínculo é criado com `POST /api/file-links` pelos
 * mesmos hooks/mutações usados pela linha da tabela; duplicidades são
 * bloqueadas antes do envio (a API também responde `409` como defesa extra).
 */
export function RecordPickerModal({
  file,
  existingLinks,
  onClose,
  onLinked,
}: RecordPickerModalProps) {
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
          <DialogTitle>Vincular a outro registro</DialogTitle>
          <DialogDescription>
            Escolha o módulo e o registro existente que deve receber o arquivo{" "}
            <span className="font-medium text-foreground">{file.name}</span>.
          </DialogDescription>
        </DialogHeader>

        {modulesError ? (
          <div className="space-y-3">
            <FileErrorAlert
              error={modulesErrorValue}
              fallback="Não foi possível carregar os módulos disponíveis."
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
              Tentar novamente
            </Button>
          </div>
        ) : modulesPending ? (
          <div className="space-y-2" role="status">
            <div className="h-9 animate-pulse rounded-md bg-muted" aria-hidden="true" />
            <div className="h-9 animate-pulse rounded-md bg-muted" aria-hidden="true" />
            <span className="sr-only">Carregando módulos...</span>
          </div>
        ) : modules.length === 0 ? (
          <div className="flex items-start gap-2 rounded-lg border border-dashed p-3 text-sm text-muted-foreground">
            <CircleAlert className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            <p>
              Nenhum módulo está habilitado para este tenant. Peça a um administrador para ativar um
              módulo em Configurações antes de vincular arquivos.
            </p>
          </div>
        ) : (
          <div className="space-y-4">
            <div className="space-y-1.5">
              <label htmlFor={moduleSelectId} className="text-sm font-medium">
                Módulo
              </label>
              <select
                id={moduleSelectId}
                value={moduleKey}
                onChange={handleModuleChange}
                disabled={pending}
                className={SELECT_CLASSNAME}
              >
                <option value="">Selecione um módulo...</option>
                {modules.map((module) => (
                  <option key={module.key} value={module.key}>
                    {module.label}
                  </option>
                ))}
              </select>
            </div>

            <div className="space-y-1.5">
              <label htmlFor={recordInputId} className="text-sm font-medium">
                Registro
              </label>
              {moduleKey !== "" ? (
                <ReferenceSelect
                  key={moduleKey}
                  id={recordInputId}
                  moduleKey={moduleKey}
                  value={recordId}
                  onChange={handleRecordChange}
                  disabled={pending}
                  placeholder="Buscar registro por nome ou código..."
                  aria-label="Buscar registro existente"
                />
              ) : (
                <Input
                  id={recordInputId}
                  value=""
                  disabled
                  readOnly
                  placeholder="Selecione um módulo primeiro"
                />
              )}
              <p className="text-xs text-muted-foreground">
                A busca considera apenas registros ativos do tenant (excluídos não podem receber
                novos vínculos).
              </p>
            </div>

            {alreadyLinked && (
              <p
                role="alert"
                className="flex items-start gap-2 rounded-lg border border-warning/40 bg-warning/10 px-3 py-2 text-xs text-warning-foreground dark:text-warning"
              >
                <CircleAlert className="mt-0.5 size-3.5 shrink-0" aria-hidden="true" />
                Este registro já está vinculado ao arquivo. Escolha outro registro ou feche o modal.
              </p>
            )}
          </div>
        )}

        <FileErrorAlert
          error={createLink.error}
          fallback="Não foi possível vincular o arquivo ao registro."
        />

        <DialogFooter>
          <Button type="button" variant="outline" onClick={onClose} disabled={pending}>
            Cancelar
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
            {pending ? "Vinculando..." : "Vincular"}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
