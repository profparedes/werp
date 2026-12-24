/**
 * Cliente HTTP centralizado para a API Laravel.
 *
 * - Resolve a URL base a partir de `VITE_API_URL` (com fallback local).
 * - Injeta `Authorization: Bearer <token>` quando há sessão configurada.
 * - Converte respostas de erro da API no envelope `{ error: { code, message, details? } }`
 *   em `ApiError`.
 * - Suporta JSON, `FormData`, corpos brutos, `AbortSignal` e timeout por requisição.
 */

export type HttpMethod = "GET" | "POST" | "PUT" | "PATCH" | "DELETE";

export type QueryPrimitive = string | number | boolean;
export type QueryValue = QueryPrimitive | null | undefined | readonly QueryPrimitive[];
export type QueryParams = Record<string, QueryValue>;

export type ApiErrorDetails = Record<string, unknown>;

export const DEFAULT_API_URL = "http://localhost:8000/api";
export const DEFAULT_TIMEOUT_MS = 30_000;

export type AuthTokenProvider = () =>
  string | null | undefined | Promise<string | null | undefined>;

const DEFAULT_ERRORS: Record<number, { code: string; message: string }> = {
  400: { code: "BAD_REQUEST", message: "Requisição inválida." },
  401: { code: "UNAUTHENTICATED", message: "Não autenticado." },
  403: { code: "FORBIDDEN", message: "Acesso negado." },
  404: { code: "NOT_FOUND", message: "Recurso não encontrado." },
  405: { code: "METHOD_NOT_ALLOWED", message: "Método HTTP não permitido para esta rota." },
  409: { code: "CONFLICT", message: "Conflito com o estado atual do recurso." },
  422: { code: "VALIDATION_ERROR", message: "Os dados informados são inválidos." },
  429: { code: "TOO_MANY_REQUESTS", message: "Muitas requisições. Tente novamente mais tarde." },
  500: { code: "INTERNAL_ERROR", message: "Erro interno do servidor." },
};

export class ApiError extends Error {
  readonly status: number;
  readonly code: string;
  readonly details?: ApiErrorDetails;

  constructor(status: number, code: string, message: string, details?: ApiErrorDetails) {
    super(message);
    this.name = "ApiError";
    this.status = status;
    this.code = code;
    this.details = details;
  }

  get isValidationError(): boolean {
    return this.status === 422 || this.code === "VALIDATION_ERROR";
  }

  get isUnauthenticated(): boolean {
    return this.status === 401 || this.code === "UNAUTHENTICATED";
  }

  /**
   * Erros de validação (`422`) do Laravel normalizados por campo.
   * Ex.: `{ email: ["O campo e-mail é inválido."] }`.
   */
  get fieldErrors(): Record<string, string[]> {
    const details = this.details;
    const result: Record<string, string[]> = {};

    if (!details) return result;

    for (const [field, value] of Object.entries(details)) {
      if (Array.isArray(value)) {
        result[field] = value.map((item) => String(item));
      } else if (typeof value === "string") {
        result[field] = [value];
      } else if (value !== null && value !== undefined) {
        result[field] = [String(value)];
      }
    }

    return result;
  }

  firstFieldError(field: string): string | undefined {
    return this.fieldErrors[field]?.[0];
  }
}

let authTokenProvider: AuthTokenProvider | null = null;

/**
 * Configura de onde o token Bearer será obtido (ex.: store de sessão do WERP-010).
 * O provedor pode ser síncrono ou assíncrono.
 */
export function setAuthTokenProvider(provider: AuthTokenProvider): void {
  authTokenProvider = provider;
}

export function resetAuthTokenProvider(): void {
  authTokenProvider = null;
}

export function getApiBaseUrl(): string {
  const configured = import.meta.env.VITE_API_URL?.trim();
  const baseUrl = configured || DEFAULT_API_URL;
  return baseUrl.replace(/\/+$/, "");
}

async function resolveAuthToken(): Promise<string | null> {
  if (!authTokenProvider) return null;
  const token = await authTokenProvider();
  const trimmed = token?.trim();
  return trimmed ? trimmed : null;
}

function buildUrl(path: string, query?: QueryParams | URLSearchParams): string {
  const isAbsolute = /^https?:\/\//i.test(path);
  const baseUrl = getApiBaseUrl();
  const url = isAbsolute ? path : `${baseUrl}/${path.replace(/^\/+/, "")}`;

  const search = new URLSearchParams();
  if (query instanceof URLSearchParams) {
    query.forEach((value, key) => search.append(key, value));
  } else if (query) {
    for (const [key, value] of Object.entries(query)) {
      if (value === null || value === undefined) continue;
      if (Array.isArray(value)) {
        for (const item of value) search.append(key, String(item));
      } else {
        search.set(key, String(value));
      }
    }
  }

  const queryString = search.toString();
  if (!queryString) return url;
  return `${url}${url.includes("?") ? "&" : "?"}${queryString}`;
}

function isRecord(value: unknown): value is Record<string, unknown> {
  return typeof value === "object" && value !== null && !Array.isArray(value);
}

function isRawBody(body: unknown): body is BodyInit {
  return (
    typeof body === "string" ||
    body instanceof FormData ||
    body instanceof Blob ||
    body instanceof URLSearchParams ||
    body instanceof ArrayBuffer ||
    ArrayBuffer.isView(body) ||
    (typeof ReadableStream !== "undefined" && body instanceof ReadableStream)
  );
}

async function parseResponseBody(response: Response): Promise<unknown> {
  if (response.status === 204 || response.status === 205) return undefined;

  const text = await response.text();
  if (!text) return undefined;

  const contentType = response.headers.get("content-type") ?? "";
  const trimmed = text.trim();

  if (contentType.includes("json") || trimmed.startsWith("{") || trimmed.startsWith("[")) {
    try {
      return JSON.parse(trimmed) as unknown;
    } catch {
      return text;
    }
  }

  return text;
}

function toApiError(response: Response, body: unknown): ApiError {
  const fallback =
    DEFAULT_ERRORS[response.status] ??
    (response.status >= 500
      ? DEFAULT_ERRORS[500]
      : { code: "HTTP_ERROR", message: "Erro ao processar a requisição." });

  let code = fallback.code;
  let message = fallback.message;
  let details: ApiErrorDetails | undefined;

  if (isRecord(body) && isRecord(body.error)) {
    const error = body.error;

    if (typeof error.code === "string" && error.code) code = error.code;
    if (typeof error.message === "string" && error.message) message = error.message;
    if (isRecord(error.details)) details = error.details;
  }

  return new ApiError(response.status, code, message, details);
}

export interface ApiRequestOptions extends Omit<
  RequestInit,
  "body" | "headers" | "method" | "signal"
> {
  method?: HttpMethod;
  /** Objeto/array é enviado como JSON; `FormData`/`Blob`/string são enviados como estão. */
  body?: unknown;
  query?: QueryParams | URLSearchParams;
  headers?: HeadersInit;
  signal?: AbortSignal;
  timeoutMs?: number;
  /** Quando `true`, não envia o cabeçalho Authorization (ex.: login). */
  skipAuth?: boolean;
}

type RequestOptions = Omit<ApiRequestOptions, "body" | "method">;

export interface ApiDownloadResult {
  blob: Blob;
  /** Nome sugerido extraído de `Content-Disposition` (quando presente). */
  filename: string | null;
  headers: Headers;
}

function filenameFromContentDisposition(value: string | null): string | null {
  if (!value) return null;

  const encodedMatch = /filename\*\s*=\s*(?:UTF-8'')?([^;]+)/i.exec(value);
  if (encodedMatch?.[1]) {
    try {
      return decodeURIComponent(encodedMatch[1].trim().replace(/^"|"$/g, ""));
    } catch {
      // Cai para o formato simples abaixo.
    }
  }

  const quotedMatch = /filename\s*=\s*"([^"]+)"/i.exec(value);
  if (quotedMatch?.[1]) return quotedMatch[1];

  const plainMatch = /filename\s*=\s*([^;\s]+)/i.exec(value);
  return plainMatch?.[1] ?? null;
}

async function sendRequest<T>(
  path: string,
  options: ApiRequestOptions,
  parseSuccess: (response: Response) => Promise<T>,
): Promise<T> {
  const {
    method = "GET",
    body,
    query,
    headers,
    signal,
    timeoutMs = DEFAULT_TIMEOUT_MS,
    skipAuth = false,
    ...rest
  } = options;

  const url = buildUrl(path, query);
  const requestHeaders = new Headers(headers);

  if (!requestHeaders.has("Accept")) {
    requestHeaders.set("Accept", "application/json");
  }

  let requestBody: BodyInit | undefined;
  if (body !== undefined && body !== null) {
    if (isRawBody(body)) {
      requestBody = body;
    } else {
      if (!requestHeaders.has("Content-Type")) {
        requestHeaders.set("Content-Type", "application/json");
      }
      requestBody = JSON.stringify(body);
    }
  }

  if (!skipAuth && !requestHeaders.has("Authorization")) {
    const token = await resolveAuthToken();
    if (token) requestHeaders.set("Authorization", `Bearer ${token}`);
  }

  const controller = new AbortController();
  let timedOut = false;

  const abortFromCaller = () => controller.abort(signal?.reason);
  if (signal) {
    if (signal.aborted) {
      controller.abort(signal.reason);
    } else {
      signal.addEventListener("abort", abortFromCaller, { once: true });
    }
  }

  const timeoutId =
    timeoutMs > 0
      ? globalThis.setTimeout(() => {
          timedOut = true;
          controller.abort(new Error("Request timed out"));
        }, timeoutMs)
      : undefined;

  try {
    const response = await fetch(url, {
      ...rest,
      method,
      headers: requestHeaders,
      body: requestBody,
      signal: controller.signal,
    });

    if (!response.ok) {
      const parsedBody = await parseResponseBody(response);
      throw toApiError(response, parsedBody);
    }

    return await parseSuccess(response);
  } catch (error) {
    if (error instanceof ApiError) throw error;

    if (timedOut) {
      throw new ApiError(0, "TIMEOUT", "A requisição excedeu o tempo limite. Tente novamente.");
    }

    if (error instanceof DOMException && error.name === "AbortError") {
      throw error;
    }

    if (signal?.aborted) {
      throw error;
    }

    throw new ApiError(
      0,
      "NETWORK_ERROR",
      "Não foi possível conectar à API. Verifique sua conexão e tente novamente.",
    );
  } finally {
    if (timeoutId !== undefined) globalThis.clearTimeout(timeoutId);
    if (signal) signal.removeEventListener("abort", abortFromCaller);
  }
}

export async function request<T>(path: string, options: ApiRequestOptions = {}): Promise<T> {
  return sendRequest<T>(
    path,
    options,
    async (response) => (await parseResponseBody(response)) as T,
  );
}

/**
 * Baixa uma resposta binária (ex.: ZIP do Data Book) preservando o tratamento
 * de erros da API (`ApiError` com envelope JSON) e os headers da resposta.
 */
export async function download(
  path: string,
  options: ApiRequestOptions = {},
): Promise<ApiDownloadResult> {
  return sendRequest(path, { ...options, method: "GET" }, async (response) => {
    const blob = await response.blob();

    return {
      blob,
      filename: filenameFromContentDisposition(response.headers.get("content-disposition")),
      headers: response.headers,
    };
  });
}

export const api = {
  request,
  download,
  get<T>(path: string, options?: RequestOptions): Promise<T> {
    return request<T>(path, { ...options, method: "GET" });
  },
  post<T>(path: string, body?: unknown, options?: RequestOptions): Promise<T> {
    return request<T>(path, { ...options, method: "POST", body });
  },
  put<T>(path: string, body?: unknown, options?: RequestOptions): Promise<T> {
    return request<T>(path, { ...options, method: "PUT", body });
  },
  patch<T>(path: string, body?: unknown, options?: RequestOptions): Promise<T> {
    return request<T>(path, { ...options, method: "PATCH", body });
  },
  delete<T>(path: string, body?: unknown, options?: RequestOptions): Promise<T> {
    return request<T>(path, { ...options, method: "DELETE", body });
  },
};
