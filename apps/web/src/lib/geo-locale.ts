import { localeFromCountry, type SupportedLocale } from "../i18n/locale";

/**
 * Automatic locale detection by the visitor's IP country.
 *
 * Rule (WERP-054): only `BR` maps to `pt-BR`; any other country, invalid
 * payload, network error, timeout, missing provider or missing `fetch` maps to
 * `en`. The provider response is expected to expose `country_code` (default:
 * `https://ipwho.is/`). The result is cached in memory and `sessionStorage`
 * (TTL) and is never written to the per-user preference key.
 */
export const DEFAULT_GEO_COUNTRY_URL = "https://ipwho.is/";
export const GEO_TIMEOUT_MS = 1_500;
export const GEO_CACHE_TTL_MS = 30 * 60 * 1000;
export const GEO_CACHE_STORAGE_KEY = "werp.geo.locale";

export interface DetectLocaleFromIpOptions {
  fetchImpl?: typeof fetch;
  url?: string;
  timeoutMs?: number;
  /** Set to `false` in tests to bypass the module/session cache. */
  useCache?: boolean;
}

type GeoCacheStorage = Pick<Storage, "getItem" | "setItem" | "removeItem">;
type GeoCachePayload = { locale: SupportedLocale; expiresAt: number };

let cachedPromise: Promise<SupportedLocale> | null = null;

function getConfiguredUrl(): string {
  try {
    const configured = import.meta.env?.VITE_GEO_COUNTRY_URL?.trim();
    return configured || DEFAULT_GEO_COUNTRY_URL;
  } catch {
    return DEFAULT_GEO_COUNTRY_URL;
  }
}

function defaultSessionStorage(): GeoCacheStorage | null {
  if (typeof window === "undefined") return null;
  try {
    return window.sessionStorage;
  } catch {
    return null;
  }
}

function readSessionCache(storage: GeoCacheStorage | null): SupportedLocale | null {
  if (!storage) return null;
  try {
    const raw = storage.getItem(GEO_CACHE_STORAGE_KEY);
    if (!raw) return null;

    const parsed = JSON.parse(raw) as Partial<GeoCachePayload>;
    if (typeof parsed.expiresAt !== "number" || parsed.expiresAt <= Date.now()) return null;
    if (parsed.locale !== "pt-BR" && parsed.locale !== "en") return null;

    return parsed.locale;
  } catch {
    return null;
  }
}

function writeSessionCache(storage: GeoCacheStorage | null, locale: SupportedLocale): void {
  if (!storage) return;
  try {
    const payload: GeoCachePayload = {
      locale,
      expiresAt: Date.now() + GEO_CACHE_TTL_MS,
    };
    storage.setItem(GEO_CACHE_STORAGE_KEY, JSON.stringify(payload));
  } catch {
    // Storage unavailable/full: the in-memory promise still caches the result.
  }
}

function isRecord(value: unknown): value is Record<string, unknown> {
  return typeof value === "object" && value !== null && !Array.isArray(value);
}

/** Extracts the country code from the provider payload (`country_code`). */
export function extractCountryCode(payload: unknown): string | null {
  if (!isRecord(payload)) return null;
  if (payload.success === false) return null;

  const raw = payload.country_code ?? payload.countryCode;
  if (typeof raw !== "string") return null;

  const trimmed = raw.trim();
  return trimmed ? trimmed : null;
}

function resolveFetch(fetchImpl?: typeof fetch): typeof fetch | null {
  if (fetchImpl) return fetchImpl;
  return typeof fetch === "function" ? fetch : null;
}

async function requestLocaleFromCountry(
  fetchImpl: typeof fetch,
  url: string,
  timeoutMs: number,
): Promise<SupportedLocale> {
  const controller = typeof AbortController !== "undefined" ? new AbortController() : undefined;

  let timeoutId: ReturnType<typeof setTimeout> | undefined;
  const timeoutPromise = new Promise<never>((_, reject) => {
    timeoutId = setTimeout(() => {
      controller?.abort();
      reject(new Error("geo locale timeout"));
    }, timeoutMs);
  });

  try {
    const response = await Promise.race([
      fetchImpl(url, {
        method: "GET",
        headers: { Accept: "application/json" },
        signal: controller?.signal,
      }),
      timeoutPromise,
    ]);

    if (!response.ok) return "en";

    const payload: unknown = await Promise.race([response.json(), timeoutPromise]);
    return localeFromCountry(extractCountryCode(payload));
  } catch {
    return "en";
  } finally {
    if (timeoutId !== undefined) clearTimeout(timeoutId);
  }
}

/**
 * Resolves the automatic locale from the visitor's IP country. Never rejects:
 * all failures fall back to `en`. The default call reuses the in-memory
 * promise and `sessionStorage` cache (TTL) to avoid repeated network calls.
 */
export function detectLocaleFromIp(
  options: DetectLocaleFromIpOptions = {},
): Promise<SupportedLocale> {
  const useCache = options.useCache !== false;

  if (useCache && !options.fetchImpl && !options.url && !options.timeoutMs) {
    if (cachedPromise) return cachedPromise;

    const storage = defaultSessionStorage();
    const sessionLocale = readSessionCache(storage);
    if (sessionLocale) {
      cachedPromise = Promise.resolve(sessionLocale);
      return cachedPromise;
    }

    const fetchImpl = resolveFetch();
    if (!fetchImpl) {
      cachedPromise = Promise.resolve("en");
      return cachedPromise;
    }

    cachedPromise = requestLocaleFromCountry(fetchImpl, getConfiguredUrl(), GEO_TIMEOUT_MS).then(
      (locale) => {
        writeSessionCache(storage, locale);
        return locale;
      },
    );

    return cachedPromise;
  }

  const fetchImpl = resolveFetch(options.fetchImpl);
  if (!fetchImpl) return Promise.resolve("en");

  const url = options.url?.trim() || getConfiguredUrl();
  const timeoutMs =
    typeof options.timeoutMs === "number" && options.timeoutMs > 0
      ? options.timeoutMs
      : GEO_TIMEOUT_MS;

  return requestLocaleFromCountry(fetchImpl, url, timeoutMs);
}

/** Clears the in-memory/session cache (test helper and manual retry support). */
export function resetGeoLocaleCache(): void {
  cachedPromise = null;
  const storage = defaultSessionStorage();
  if (!storage) return;
  try {
    storage.removeItem(GEO_CACHE_STORAGE_KEY);
  } catch {
    // Ignore storage unavailability.
  }
}
