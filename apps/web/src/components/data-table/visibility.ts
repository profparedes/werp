import type { VisibilityState } from "@tanstack/react-table";

/**
 * Converte a lista `hidden_columns` do tenant (vinda de
 * `GET /api/settings/modules`) no formato `columnVisibility` do TanStack Table.
 *
 * Chaves ausentes permanecem visíveis (o TanStack considera visível por padrão).
 * As colunas ocultas devem ser apenas opcionais/ocultáveis, conforme validado
 * pela API; colunas obrigatórias nunca entram nessa lista.
 *
 * @example
 * const visibility = visibilityFromHiddenColumns(["email", "notes"]);
 * // { email: false, notes: false }
 */
export function visibilityFromHiddenColumns(hiddenColumns: readonly string[]): VisibilityState {
  return Object.fromEntries(hiddenColumns.map((key) => [key, false]));
}

/**
 * Caminho inverso de {@link visibilityFromHiddenColumns}: retorna as chaves
 * marcadas explicitamente como `false` em `columnVisibility`.
 */
export function hiddenColumnsFromVisibility(visibility: VisibilityState): string[] {
  return Object.entries(visibility)
    .filter(([, visible]) => visible === false)
    .map(([key]) => key);
}
