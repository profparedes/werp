import type { ModuleColumnDefinition, ModuleColumnOption } from "@werp/shared-types";

/**
 * Valores mantidos pelo `react-hook-form` para um campo do catálogo.
 *
 * Inputs HTML sempre trabalham com strings; apenas `boolean` usa booleano
 * nativo (interruptor). A conversão para os tipos enviados à API acontece em
 * {@link buildModuleFormPayload}.
 */
export type ModuleFormFieldValue = string | boolean;

/** Mapa de valores do formulário indexado pela chave da coluna. */
export type ModuleFormValues = Record<string, ModuleFormFieldValue>;

/** Valor aceito no payload enviado à API após a normalização do formulário. */
export type ModuleFormPayloadValue = string | number | boolean | null;

/** Payload pronto para `POST`/`PUT` (somente colunas visíveis e tipadas). */
export type ModuleFormPayload = Record<string, ModuleFormPayloadValue>;

/** Valores iniciais aceitos para edição (ex.: registro retornado pela API). */
export type ModuleFormInitialValues = Record<string, string | number | boolean | null | undefined>;

const DATE_PATTERN = /^\d{4}-\d{2}-\d{2}$/;

/**
 * Colunas exibidas no formulário: remove as chaves presentes em
 * `hidden_columns` do tenant. Colunas obrigatórias nunca são ocultáveis pela
 * API, mas a filtragem é aplicada a qualquer chave recebida para que o
 * formulário nunca renderize/envie um campo oculto.
 */
export function visibleFormColumns(
  columns: readonly ModuleColumnDefinition[],
  hiddenColumns: readonly string[] = [],
): ModuleColumnDefinition[] {
  if (hiddenColumns.length === 0) return [...columns];

  const hidden = new Set(hiddenColumns);
  return columns.filter((column) => !hidden.has(column.key));
}

/** `true` quando a data `YYYY-MM-DD` existe no calendário (ex.: rejeita 2026-02-30). */
export function isValidDateInput(value: string): boolean {
  if (!DATE_PATTERN.test(value)) return false;

  const date = new Date(`${value}T00:00:00Z`);
  return !Number.isNaN(date.getTime()) && date.toISOString().slice(0, 10) === value;
}

/**
 * Validação básica derivada do catálogo (obrigatoriedade e formato de
 * data/número/opção). A validação completa continua sendo a dos Form Requests
 * do Laravel, cujos erros `422` são mapeados pelo `ModuleFormDialog`.
 *
 * @param options Opções conhecidas para `select`/`reference` (padrão:
 * `column.options`). Referências dinâmicas podem fornecer opções próprias.
 * @returns Mensagem em português ou `undefined` quando o valor é válido.
 */
export function validateModuleField(
  column: ModuleColumnDefinition,
  value: ModuleFormFieldValue | undefined,
  options: readonly ModuleColumnOption[] = column.options,
): string | undefined {
  if (column.type === "boolean") {
    if (column.required && value !== true) return "Este campo deve ser marcado.";
    return undefined;
  }

  const text = typeof value === "string" ? value.trim() : "";

  if (!text) {
    return column.required ? `O campo ${column.label} é obrigatório.` : undefined;
  }

  switch (column.type) {
    case "date":
      return isValidDateInput(text) ? undefined : "Informe uma data válida (AAAA-MM-DD).";
    case "number":
      return Number.isFinite(Number(text)) ? undefined : "Informe um número válido.";
    case "select":
      if (options.length > 0 && !options.some((option) => option.value === text)) {
        return "Selecione uma opção válida.";
      }
      return undefined;
    case "reference":
      // Referências dinâmicas são validadas pela API (existência no tenant e
      // não deletado); as opções carregadas podem ser apenas um subconjunto
      // (busca paginada), então não restringimos o valor a elas aqui.
      return undefined;
    default:
      return undefined;
  }
}

/**
 * Converte valores iniciais da API (números, booleanos, `null`) no formato
 * interno do formulário. Campos ausentes ficam vazios (`""`) ou `false` para
 * `boolean`.
 */
export function formValuesFromInitialValues(
  columns: readonly ModuleColumnDefinition[],
  initialValues: ModuleFormInitialValues = {},
): ModuleFormValues {
  const values: ModuleFormValues = {};

  for (const column of columns) {
    const value = initialValues[column.key];

    if (column.type === "boolean") {
      values[column.key] = value === true || value === 1 || value === "1" || value === "true";
    } else {
      values[column.key] = value === null || value === undefined ? "" : String(value);
    }
  }

  return values;
}

/**
 * Monta o payload enviado à API a partir dos valores do formulário.
 *
 * - Inclui apenas as colunas informadas (o chamador passa as visíveis, então
 *   campos em `hidden_columns` nunca são enviados).
 * - `number` vira número, `boolean` vira booleano e os demais tipos viram
 *   string sem espaços nas pontas.
 * - Valores vazios opcionais viram `null` (o Laravel também converte strings
 *   vazias em `null`).
 */
export function buildModuleFormPayload(
  columns: readonly ModuleColumnDefinition[],
  values: ModuleFormValues,
): ModuleFormPayload {
  const payload: ModuleFormPayload = {};

  for (const column of columns) {
    const value = values[column.key];

    if (column.type === "boolean") {
      payload[column.key] = value === true;
      continue;
    }

    const text = typeof value === "string" ? value.trim() : "";

    if (!text) {
      payload[column.key] = null;
      continue;
    }

    payload[column.key] = column.type === "number" ? Number(text) : text;
  }

  return payload;
}

/** Mensagem do erro de validação do `react-hook-form` para um campo. */
export function formFieldMessage(
  errors: Partial<Record<string, { message?: unknown }>>,
  key: string,
): string | undefined {
  const message = errors[key]?.message;
  return typeof message === "string" ? message : undefined;
}

/** Normaliza uma lista de opções para uso em `<select>` (cópia defensiva). */
export function selectOptions(
  column: ModuleColumnDefinition,
  referenceOptions?: Partial<Record<string, readonly ModuleColumnOption[]>>,
): ModuleColumnOption[] {
  const options =
    column.type === "reference" && column.reference_module
      ? (referenceOptions?.[column.reference_module] ?? column.options)
      : column.options;

  return [...options];
}
