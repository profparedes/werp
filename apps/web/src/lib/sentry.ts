import * as Sentry from "@sentry/react";

const SENTRY_DSN = import.meta.env.VITE_SENTRY_DSN?.trim();
const SENTRY_TRACES_SAMPLE_RATE = parseSampleRate(import.meta.env.VITE_SENTRY_TRACES_SAMPLE_RATE);

function parseSampleRate(raw: string | undefined): number {
  if (raw === undefined || raw.trim() === "") {
    return 0;
  }

  const value = Number(raw.replace(",", "."));

  return Number.isFinite(value) && value >= 0 && value <= 1 ? value : 0;
}

/**
 * Sentry no front-end (WERP-036): só inicializa quando `VITE_SENTRY_DSN` está
 * definido, mantendo o dev local sem chamadas externas. Dados pessoais ficam
 * desligados e headers/credenciais sensíveis são removidos antes do envio.
 */
export function initSentry(): boolean {
  if (!SENTRY_DSN) {
    return false;
  }

  try {
    Sentry.init({
      dsn: SENTRY_DSN,
      environment: import.meta.env.VITE_SENTRY_ENVIRONMENT?.trim() || import.meta.env.MODE,
      release: import.meta.env.VITE_SENTRY_RELEASE?.trim() || undefined,
      tracesSampleRate: SENTRY_TRACES_SAMPLE_RATE,
      // Privacidade: não coleta dados de usuário, cookies, headers, corpos,
      // query params nem variáveis locais por padrão (Sentry SDK v11+).
      dataCollection: {
        userInfo: false,
        cookies: false,
        httpHeaders: false,
        httpBodies: [],
        urlQueryParams: false,
        databaseQueryData: false,
        queues: false,
        stackFrameVariables: false,
      },
      ignoreErrors: [
        "ResizeObserver loop limit exceeded",
        "ResizeObserver loop completed with undelivered notifications.",
        /^NetworkError/,
      ],
      beforeSend(event) {
        if (event.user) {
          delete event.user.email;
          delete event.user.username;
          delete event.user.ip_address;
        }

        if (event.request?.headers) {
          for (const header of Object.keys(event.request.headers)) {
            if (/^(authorization|cookie|set-cookie|x-cron-secret|x-api-key)$/i.test(header)) {
              event.request.headers[header] = "[Filtered]";
            }
          }
        }

        if (event.request?.cookies) {
          event.request.cookies = undefined;
        }

        return event;
      },
    });
  } catch {
    // Observabilidade nunca deve impedir o carregamento da aplicação.
    return false;
  }

  return true;
}
