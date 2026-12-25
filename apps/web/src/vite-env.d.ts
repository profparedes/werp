/// <reference types="vite/client" />

interface ImportMetaEnv {
  /** URL base da API Laravel, incluindo o prefixo `/api` (ex.: http://localhost:8000/api). */
  readonly VITE_API_URL?: string;
  /** `"false"` esconde a Central de Arquivos no AppShell (default: habilitada). */
  readonly VITE_FEATURE_FILES?: string;
  /** DSN público do Sentry no front-end; vazio desativa a integração. */
  readonly VITE_SENTRY_DSN?: string;
  /** Ambiente enviado ao Sentry (default: `import.meta.env.MODE`). */
  readonly VITE_SENTRY_ENVIRONMENT?: string;
  /** Versão/release enviada ao Sentry (opcional). */
  readonly VITE_SENTRY_RELEASE?: string;
  /** Taxa de amostragem de traces (0 a 1; default 0). */
  readonly VITE_SENTRY_TRACES_SAMPLE_RATE?: string;
}

interface ImportMeta {
  readonly env: ImportMetaEnv;
}
