const DATE_PREFIX = /^(\d{4})-(\d{2})-(\d{2})(?:$|[T\s])/;
const dateFormatter = new Intl.DateTimeFormat("pt-BR", { timeZone: "UTC" });

/** Formata uma data `YYYY-MM-DD`/ISO como `DD/MM/AAAA` (mantém valores inválidos). */
export function formatModuleDate(value: string): string {
  const match = DATE_PREFIX.exec(value.trim());
  if (!match) return value;

  const [, year, month, day] = match;
  const date = new Date(Date.UTC(Number(year), Number(month) - 1, Number(day)));

  if (Number.isNaN(date.getTime())) return value;

  return dateFormatter.format(date);
}
