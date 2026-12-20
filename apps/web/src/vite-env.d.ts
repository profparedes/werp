/// <reference types="vite/client" />

interface ImportMetaEnv {
  /** URL base da API Laravel, incluindo o prefixo `/api` (ex.: http://localhost:8000/api). */
  readonly VITE_API_URL?: string;
  /** `"false"` esconde a Central de Arquivos no AppShell (default: habilitada). */
  readonly VITE_FEATURE_FILES?: string;
}

interface ImportMeta {
  readonly env: ImportMetaEnv;
}
