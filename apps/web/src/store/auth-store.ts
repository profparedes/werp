import { create } from "zustand";

import { i18n } from "@/i18n/config";
import { applySessionLocale } from "@/i18n/resolve-locale";
import { ApiError, api, setAuthTokenProvider } from "@/lib/api";
import { queryClient } from "@/lib/query-client";

/**
 * Dedicated localStorage key for the session Bearer token.
 *
 * Known risk (MVP): tokens in localStorage are accessible to JavaScript and
 * therefore vulnerable to XSS. The post-MVP plan is to migrate to an HttpOnly
 * cookie issued by the backend (with CSRF protection) instead of storing the
 * token in the web app.
 */
export const AUTH_TOKEN_STORAGE_KEY = "werp.auth.token";

export type UserRole = "admin" | "engineer" | "inspector" | "viewer";

export interface AuthUser {
  id: string;
  tenant_id: string;
  name: string;
  email: string;
  role: UserRole;
  is_active: boolean;
  created_at: string | null;
  updated_at: string | null;
}

export interface AuthTenant {
  id: string;
  name: string;
  cnpj: string | null;
  plan: string;
  storage_limit_bytes: number;
  storage_used_bytes: number;
  created_at: string | null;
  updated_at: string | null;
}

interface LoginResponse {
  data: {
    token: string;
    token_type: string;
    user: AuthUser;
    tenant: AuthTenant;
  };
}

interface MeResponse {
  data: {
    user: AuthUser;
    tenant: AuthTenant;
  };
}

export type AuthStatus = "initializing" | "authenticated" | "unauthenticated";

export interface AuthStore {
  accessToken: string | null;
  user: AuthUser | null;
  tenant: AuthTenant | null;
  status: AuthStatus;
  /** Translation key shown on the login screen when the session ends/is invalid. */
  sessionNotice: string | null;
  initialize: () => Promise<void>;
  signIn: (email: string, password: string) => Promise<void>;
  signOut: () => Promise<void>;
  /** Reloads user/tenant (including storage quota) via `GET /api/auth/me`. */
  refreshSession: () => Promise<void>;
  dismissSessionNotice: () => void;
}

const DEFAULT_DEVICE_NAME = "werp-web";

const SESSION_NOTICE_KEYS = {
  validation: "errors.auth.sessionValidation",
  inactive: "errors.auth.inactiveUser",
  expired: "errors.auth.sessionExpired",
} as const;

/** Applies the user/IP locale without letting a locale error break auth flows. */
async function applyLocaleForUser(userId: string | null): Promise<void> {
  try {
    await applySessionLocale(userId);
  } catch {
    // i18n already falls back to pt-BR; auth state must not be affected by locale failures.
  }
}

function getStorage(): Storage | null {
  if (typeof window === "undefined") return null;
  try {
    return window.localStorage;
  } catch {
    return null;
  }
}

function readStoredToken(): string | null {
  const storage = getStorage();
  if (!storage) return null;
  try {
    const token = storage.getItem(AUTH_TOKEN_STORAGE_KEY)?.trim();
    return token ? token : null;
  } catch {
    return null;
  }
}

function persistToken(token: string): void {
  const storage = getStorage();
  if (!storage) return;
  try {
    storage.setItem(AUTH_TOKEN_STORAGE_KEY, token);
  } catch {
    // Without localStorage, the session stays valid in memory until a page reload.
  }
}

function clearStoredToken(): void {
  const storage = getStorage();
  if (!storage) return;
  try {
    storage.removeItem(AUTH_TOKEN_STORAGE_KEY);
  } catch {
    // Ignore storage unavailability.
  }
}

let initializationPromise: Promise<void> | null = null;

export const useAuthStore = create<AuthStore>()((set, get) => {
  const clearLocalSession = (sessionNotice: string | null = null): void => {
    clearStoredToken();
    queryClient.clear();
    set({
      accessToken: null,
      user: null,
      tenant: null,
      status: "unauthenticated",
      sessionNotice,
    });
  };

  return {
    accessToken: null,
    user: null,
    tenant: null,
    status: "initializing",
    sessionNotice: null,

    initialize: () => {
      if (initializationPromise) return initializationPromise;

      initializationPromise = (async () => {
        const storedToken = readStoredToken();
        if (!storedToken) {
          set({
            accessToken: null,
            user: null,
            tenant: null,
            status: "unauthenticated",
            sessionNotice: null,
          });
          await applyLocaleForUser(null);
          return;
        }

        set({ accessToken: storedToken, status: "initializing" });

        try {
          const response = await api.get<MeResponse>("/auth/me");
          // Wait for the profile's saved preference (or IP fallback) before exposing the shell.
          await applyLocaleForUser(response.data.user.id);
          set({
            accessToken: storedToken,
            user: response.data.user,
            tenant: response.data.tenant,
            status: "authenticated",
            sessionNotice: null,
          });
        } catch (error) {
          let notice: string = SESSION_NOTICE_KEYS.validation;
          if (error instanceof ApiError) {
            if (error.status === 403) {
              notice = SESSION_NOTICE_KEYS.inactive;
            } else if (error.isUnauthenticated) {
              notice = SESSION_NOTICE_KEYS.expired;
            }
          }
          clearLocalSession(notice);
          await applyLocaleForUser(null);
        }
      })();

      return initializationPromise;
    },

    signIn: async (email, password) => {
      const response = await api.post<LoginResponse>(
        "/auth/login",
        { email: email.trim(), password, device_name: DEFAULT_DEVICE_NAME },
        { skipAuth: true },
      );

      const token = response.data.token?.trim();
      if (!token) {
        throw new ApiError(500, "INVALID_RESPONSE", i18n.t("errors.auth.invalidResponse"));
      }

      persistToken(token);
      set({ accessToken: token, sessionNotice: null });

      try {
        const me = await api.get<MeResponse>("/auth/me");
        // Apply the new user's own preference (never the previous user's) before entering the app.
        await applyLocaleForUser(me.data.user.id);
        queryClient.clear();
        set({
          accessToken: token,
          user: me.data.user,
          tenant: me.data.tenant,
          status: "authenticated",
          sessionNotice: null,
        });
      } catch (error) {
        const notice =
          error instanceof ApiError && error.status === 403
            ? SESSION_NOTICE_KEYS.inactive
            : SESSION_NOTICE_KEYS.validation;
        clearLocalSession(notice);
        await applyLocaleForUser(null);
        throw error;
      }
    },

    signOut: async () => {
      const token = get().accessToken;

      try {
        if (token) {
          await api.post<{ data: null }>("/auth/logout", undefined, {
            headers: { Authorization: `Bearer ${token}` },
            skipAuth: true,
            timeoutMs: 5_000,
          });
        }
      } catch {
        // Network failures or an already revoked token do not prevent clearing local session.
      } finally {
        clearLocalSession();
        await applyLocaleForUser(null);
      }
    },

    refreshSession: async () => {
      const token = get().accessToken;
      if (!token) return;

      try {
        const response = await api.get<MeResponse>("/auth/me");
        // Ignore responses from a session that was already replaced/ended.
        if (get().accessToken !== token) return;
        set({
          user: response.data.user,
          tenant: response.data.tenant,
        });
      } catch (error) {
        if (error instanceof ApiError && error.isUnauthenticated) {
          clearLocalSession(SESSION_NOTICE_KEYS.expired);
          await applyLocaleForUser(null);
        }
      }
    },

    dismissSessionNotice: () => set({ sessionNotice: null }),
  };
});

// The HTTP client reads the store on each request to get the current token.
setAuthTokenProvider(() => useAuthStore.getState().accessToken);
