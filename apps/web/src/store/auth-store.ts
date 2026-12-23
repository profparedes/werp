import { create } from "zustand";

import { ApiError, api, setAuthTokenProvider } from "@/lib/api";
import { queryClient } from "@/lib/query-client";

/**
 * Chave dedicada no localStorage para o token Bearer da sessão.
 *
 * Risco conhecido (MVP): tokens em localStorage são acessíveis a JavaScript,
 * portanto vulneráveis a XSS. A evolução pós-MVP é migrar para cookie HttpOnly
 * emitido pelo backend (com proteção CSRF) em vez de armazenar o token no web.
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
  /** Mensagem exibida na tela de login quando a sessão é encerrada/inválida. */
  sessionNotice: string | null;
  initialize: () => Promise<void>;
  signIn: (email: string, password: string) => Promise<void>;
  signOut: () => Promise<void>;
  /** Recarrega usuário/tenant (incluindo cota de armazenamento) via `GET /api/auth/me`. */
  refreshSession: () => Promise<void>;
  dismissSessionNotice: () => void;
}

const DEFAULT_DEVICE_NAME = "werp-web";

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
    // Sem localStorage a sessão continua válida em memória até recarregar a página.
  }
}

function clearStoredToken(): void {
  const storage = getStorage();
  if (!storage) return;
  try {
    storage.removeItem(AUTH_TOKEN_STORAGE_KEY);
  } catch {
    // Ignora indisponibilidade do storage.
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
          return;
        }

        set({ accessToken: storedToken, status: "initializing" });

        try {
          const response = await api.get<MeResponse>("/auth/me");
          set({
            accessToken: storedToken,
            user: response.data.user,
            tenant: response.data.tenant,
            status: "authenticated",
            sessionNotice: null,
          });
        } catch (error) {
          let notice = "Não foi possível validar sua sessão. Entre novamente.";
          if (error instanceof ApiError) {
            if (error.status === 403) {
              notice = "Usuário inativo. Entre em contato com o administrador do seu tenant.";
            } else if (error.isUnauthenticated) {
              notice = "Sua sessão expirou. Entre novamente.";
            }
          }
          clearLocalSession(notice);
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
        throw new ApiError(
          500,
          "INVALID_RESPONSE",
          "Não foi possível iniciar a sessão. Tente novamente.",
        );
      }

      persistToken(token);
      set({ accessToken: token, sessionNotice: null });

      try {
        const me = await api.get<MeResponse>("/auth/me");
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
            ? "Usuário inativo. Entre em contato com o administrador do seu tenant."
            : "Não foi possível validar sua sessão. Entre novamente.";
        clearLocalSession(notice);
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
        // Falhas de rede/token já revogado não impedem a limpeza da sessão local.
      } finally {
        clearLocalSession();
      }
    },

    refreshSession: async () => {
      const token = get().accessToken;
      if (!token) return;

      try {
        const response = await api.get<MeResponse>("/auth/me");
        // Ignora respostas de uma sessão que já foi substituída/encerrada.
        if (get().accessToken !== token) return;
        set({
          user: response.data.user,
          tenant: response.data.tenant,
        });
      } catch (error) {
        if (error instanceof ApiError && error.isUnauthenticated) {
          clearLocalSession("Sua sessão expirou. Entre novamente.");
        }
      }
    },

    dismissSessionNotice: () => set({ sessionNotice: null }),
  };
});

// O cliente HTTP consulta o store a cada requisição para obter o token atual.
setAuthTokenProvider(() => useAuthStore.getState().accessToken);
