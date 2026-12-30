import { CircleAlert } from "lucide-react";
import { useTranslation } from "react-i18next";

import { formatInteger } from "@/i18n/format";
import { ApiError } from "@/lib/api";
import { describeFileError } from "@/lib/files";

function blockingLinks(error: unknown): Record<string, unknown>[] {
  if (!(error instanceof ApiError) || error.status !== 409) return [];

  const links = error.details?.links;
  if (!Array.isArray(links)) return [];

  return links.filter(
    (item): item is Record<string, unknown> =>
      typeof item === "object" && item !== null && !Array.isArray(item),
  );
}

export interface FileErrorAlertProps {
  error: unknown;
  fallback: string;
}

/**
 * Standard alert for File Center errors (validation `422`, quota exceeded
 * `413 STORAGE_QUOTA_EXCEEDED`, dependent blocks, etc.). When file deletion is
 * blocked by active links (`409`), lists the linked records returned by the API
 * to guide removal.
 */
export function FileErrorAlert({ error, fallback }: FileErrorAlertProps) {
  const { t } = useTranslation();

  if (!error) return null;

  const message = describeFileError(error, fallback);

  const dependents =
    error instanceof ApiError && error.status === 409
      ? Object.entries(
          typeof error.details?.dependents === "object" &&
            error.details.dependents !== null &&
            !Array.isArray(error.details.dependents)
            ? (error.details.dependents as Record<string, unknown>)
            : {},
        )
          .filter(
            (entry): entry is [string, number] => typeof entry[1] === "number" && entry[1] > 0,
          )
          .map(([key, count]) => {
            const translationKeys: Record<string, string> = {
              folders: "files.dependents.folders",
              files: "files.dependents.files",
              file_links: "files.dependents.fileLinks",
            };
            const translationKey = translationKeys[key];
            if (!translationKey) return `${formatInteger(count)} ${key}`;

            return t(translationKey, { count, value: formatInteger(count) });
          })
      : [];

  const links = blockingLinks(error);

  function blockingLinkLabel(link: Record<string, unknown>): string {
    const moduleLabel =
      typeof link.module_label === "string" && link.module_label.trim().length > 0
        ? link.module_label
        : typeof link.module_singular_label === "string" &&
            link.module_singular_label.trim().length > 0
          ? link.module_singular_label
          : typeof link.entity_type === "string" && link.entity_type.trim().length > 0
            ? link.entity_type
            : t("files.dependents.unknownModule");

    const recordLabel =
      typeof link.entity_label === "string" && link.entity_label.trim().length > 0
        ? link.entity_label
        : t("files.deletedRecord");

    return `${moduleLabel}: ${recordLabel}`;
  }

  return (
    <div
      role="alert"
      className="flex items-start gap-2 rounded-lg border border-destructive/40 bg-destructive/10 px-3 py-2 text-sm text-destructive"
    >
      <CircleAlert className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
      <div className="min-w-0 space-y-1">
        <p>{message}</p>
        {dependents.length > 0 && (
          <p className="text-xs">
            {t("files.dependents.summary", { items: dependents.join(", ") })}
          </p>
        )}
        {links.length > 0 && (
          <div className="space-y-1 text-xs">
            <p className="font-medium">{t("files.activeLinks.title")}</p>
            <ul className="list-disc space-y-0.5 pl-4">
              {links.map((link, index) => (
                <li key={typeof link.id === "string" ? link.id : index}>
                  {blockingLinkLabel(link)}
                </li>
              ))}
            </ul>
            <p>{t("files.activeLinks.instruction")}</p>
          </div>
        )}
      </div>
    </div>
  );
}
