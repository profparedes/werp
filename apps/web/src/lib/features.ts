/**
 * Front-end feature flags for screens without an API toggle yet.
 *
 * The File Center (`/arquivos`) is enabled via `VITE_FEATURE_FILES`
 * (default `true`). Once WERP-029/030 expose tenant settings, this module
 * should read the real state instead of the environment variable.
 */
export const features = {
  files: (import.meta.env.VITE_FEATURE_FILES ?? "true").toLowerCase() !== "false",
} as const;
