import { isSupportedLocale, type SupportedLocale } from "../i18n/locale";

/**
 * Per-user locale preference persisted in `localStorage`.
 *
 * Key format: `werp.locale.<userId>` (AuthUser.id). Reading/writing without an
 * authenticated user ID is intentionally rejected so preferences never leak
 * between users sharing the same browser. IP detection is never stored here.
 */
export const LOCALE_STORAGE_PREFIX = "werp.locale.";

type LocaleStorage = Pick<Storage, "getItem" | "setItem">;

export function localeStorageKey(userId: string): string {
  return `${LOCALE_STORAGE_PREFIX}${userId}`;
}

function defaultStorage(): LocaleStorage | null {
  if (typeof window === "undefined") return null;
  try {
    return window.localStorage;
  } catch {
    return null;
  }
}

export function getStoredUserLocale(
  userId: string | null | undefined,
  storage: LocaleStorage | null = defaultStorage(),
): SupportedLocale | null {
  if (!userId || !storage) return null;

  try {
    const raw = storage.getItem(localeStorageKey(userId));
    // The key is already scoped to one user; only exact supported values count.
    return isSupportedLocale(raw) ? raw : null;
  } catch {
    return null;
  }
}

export function setStoredUserLocale(
  userId: string | null | undefined,
  locale: SupportedLocale,
  storage: LocaleStorage | null = defaultStorage(),
): boolean {
  if (!userId || !storage || !isSupportedLocale(locale)) return false;

  try {
    storage.setItem(localeStorageKey(userId), locale);
    return true;
  } catch {
    return false;
  }
}
