/**
 * Canonical front-end route map (WERP-060).
 *
 * URLs are always written in English regardless of the active interface
 * language (`pt-BR` / `en`). New routes and menu entries must follow this
 * convention and be declared here instead of scattering path strings.
 *
 * `/permissions` is reserved for the Permissions menu/route (WERP-065) and is
 * intentionally not registered in `App.tsx` yet.
 */
export const routes = {
  dashboard: "/",
  timeline: "/timeline",
  login: "/login",
  settings: "/settings",
  files: "/files",
  modules: "/modules",
  module: "/modules/:moduleKey",
  permissions: "/permissions",
  notFound: "*",
} as const;

/**
 * Legacy Portuguese URLs kept only for redirect compatibility.
 *
 * These paths are never rendered directly: `App.tsx` redirects them with
 * `replace` to their canonical English equivalent, preserving `search` and
 * `hash`.
 */
export const legacyRoutes = {
  login: "/entrar",
  settings: "/configuracoes",
  files: "/arquivos",
  modules: "/modulos",
  module: "/modulos/:moduleKey",
} as const;

export interface ModulePathOptions {
  /** Adds the `?record=<id>` deep-link query parameter when non-empty. */
  recordId?: string | null;
}

export interface LegacyRedirectLocation {
  pathname: string;
  search: string;
  hash: string;
}

/**
 * Builds the canonical module route (`/modules/<moduleKey>`), optionally with
 * the `?record=<id>` deep link used by cross-module references and the File
 * Center.
 */
export function modulePath(moduleKey: string, options: ModulePathOptions = {}): string {
  const path = `${routes.modules}/${encodeURIComponent(moduleKey.trim())}`;
  const recordId = options.recordId?.trim();

  if (!recordId) return path;

  return `${path}?${new URLSearchParams({ record: recordId }).toString()}`;
}

/**
 * Converts a canonical absolute route into the relative pattern expected by
 * nested React Router `<Route path>` children.
 */
export function routePattern(path: string): string {
  return path.replace(/^\/+/, "");
}

const STATIC_LEGACY_REDIRECTS: Readonly<Record<string, string>> = {
  [legacyRoutes.login]: routes.login,
  [legacyRoutes.settings]: routes.settings,
  [legacyRoutes.files]: routes.files,
};

function normalizePathname(pathname: string): string {
  if (!pathname) return "/";
  if (pathname.length <= 1) return pathname;

  const withoutTrailingSlash = pathname.replace(/\/+$/, "");
  return withoutTrailingSlash || "/";
}

function withSearchAndHash(path: string, search: string, hash: string): string {
  const query = search ? (search.startsWith("?") ? search : `?${search}`) : "";
  const fragment = hash ? (hash.startsWith("#") ? hash : `#${hash}`) : "";
  return `${path}${query}${fragment}`;
}

function decodePathSegment(segment: string): string {
  try {
    return decodeURIComponent(segment);
  } catch {
    return segment;
  }
}

/**
 * Resolves a legacy Portuguese URL to its canonical English target, preserving
 * query string and hash. Returns `null` for non-legacy or unmatched paths so
 * they fall through to the normal routes / 404 page.
 */
export function legacyRedirectTarget(location: LegacyRedirectLocation): string | null {
  const normalizedPathname = normalizePathname(location.pathname);
  const { search, hash } = location;

  const staticTarget = STATIC_LEGACY_REDIRECTS[normalizedPathname];
  if (staticTarget) {
    return withSearchAndHash(staticTarget, search, hash);
  }

  if (normalizedPathname === legacyRoutes.modules) {
    return withSearchAndHash(routes.dashboard, search, hash);
  }

  const legacyModulePrefix = `${legacyRoutes.modules}/`;
  if (normalizedPathname.startsWith(legacyModulePrefix)) {
    const moduleKey = normalizedPathname.slice(legacyModulePrefix.length);
    if (!moduleKey || moduleKey.includes("/")) return null;

    return withSearchAndHash(modulePath(decodePathSegment(moduleKey)), search, hash);
  }

  return null;
}
