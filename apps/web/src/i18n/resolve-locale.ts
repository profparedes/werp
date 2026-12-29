import { detectLocaleFromIp } from "../lib/geo-locale";
import { getStoredUserLocale, setStoredUserLocale } from "../lib/locale-storage";
import { i18n } from "./config";
import {
  applyDocumentLanguage,
  FALLBACK_LOCALE,
  normalizeLocale,
  type SupportedLocale,
} from "./locale";

/**
 * Resolves the active locale for a session:
 * - authenticated user with a saved preference → saved preference (IP ignored);
 * - otherwise (unknown/unauthenticated user or no preference) → IP locale.
 */
export function resolveLocaleForUser(
  userId: string | null | undefined,
  ipLocale: SupportedLocale,
): SupportedLocale {
  if (!userId) return ipLocale;
  return getStoredUserLocale(userId) ?? ipLocale;
}

/** Applies a locale to i18next immediately (no reload) and updates `<html lang>`. */
export async function changeAppLocale(locale: SupportedLocale): Promise<void> {
  const normalized = normalizeLocale(locale) ?? FALLBACK_LOCALE;
  await i18n.changeLanguage(normalized);
  applyDocumentLanguage(normalized);
}

/**
 * Initial boot locale (no authenticated user known yet): automatic by IP.
 * Never throws; detection itself already falls back to `en`.
 */
export async function initializeAutoLocale(): Promise<SupportedLocale> {
  const ipLocale = await detectLocaleFromIp();
  await changeAppLocale(ipLocale);
  return ipLocale;
}

/**
 * Applies the locale for the given user (or automatic IP locale when `null`,
 * e.g. logout/session expiry). Used on login, session validation and logout.
 */
export async function applySessionLocale(
  userId: string | null | undefined,
): Promise<SupportedLocale> {
  const ipLocale = await detectLocaleFromIp();
  const next = resolveLocaleForUser(userId, ipLocale);
  await changeAppLocale(next);
  return next;
}

/**
 * Saves the user's manual preference in `localStorage["werp.locale.<userId>"]`
 * and applies it immediately. Returns the applied locale.
 */
export async function changeUserLocale(
  userId: string,
  locale: SupportedLocale,
): Promise<SupportedLocale> {
  const normalized = normalizeLocale(locale) ?? FALLBACK_LOCALE;
  setStoredUserLocale(userId, normalized);
  await changeAppLocale(normalized);
  return normalized;
}
