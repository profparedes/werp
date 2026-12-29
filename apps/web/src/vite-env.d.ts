/// <reference types="vite/client" />

interface ImportMetaEnv {
  /** Laravel API base URL, including the `/api` prefix (e.g., http://localhost:8000/api). */
  readonly VITE_API_URL?: string;
  /** `"false"` hides the File Center in AppShell (default: enabled). */
  readonly VITE_FEATURE_FILES?: string;
  /** Public front-end Sentry DSN; empty disables the integration. */
  readonly VITE_SENTRY_DSN?: string;
  /** Environment sent to Sentry (default: `import.meta.env.MODE`). */
  readonly VITE_SENTRY_ENVIRONMENT?: string;
  /** Release/version sent to Sentry (optional). */
  readonly VITE_SENTRY_RELEASE?: string;
  /** Trace sampling rate (0 to 1; default 0). */
  readonly VITE_SENTRY_TRACES_SAMPLE_RATE?: string;
  /**
   * Public, keyless HTTPS endpoint used to detect the visitor country for the
   * automatic language (WERP-054). Defaults to `https://ipwho.is/`; the response
   * must expose `country_code` (or `countryCode`).
   */
  readonly VITE_GEO_COUNTRY_URL?: string;
}

interface ImportMeta {
  readonly env: ImportMetaEnv;
}
