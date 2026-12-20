/**
 * Feature flags do front-end para telas que ainda não têm um toggle na API.
 *
 * A Central de Arquivos (`/arquivos`) é liberada por `VITE_FEATURE_FILES`
 * (default `true`). Quando WERP-029/030 expuserem a configuração do tenant, este
 * módulo passa a ler o estado real em vez da variável de ambiente.
 */
export const features = {
  files: (import.meta.env.VITE_FEATURE_FILES ?? "true").toLowerCase() !== "false",
} as const;
