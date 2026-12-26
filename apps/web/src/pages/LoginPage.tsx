import { useState, type FormEvent } from "react";
import {
  CircleAlert,
  Eye,
  EyeOff,
  FileText,
  Flame,
  Layers,
  Loader2,
  ShieldCheck,
} from "lucide-react";
import { Navigate, useLocation, useNavigate } from "react-router";

import { AuthLoading } from "@/components/auth/AuthLoading";
import { Button } from "@/components/ui/button";
import { Card, CardContent } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { useDocumentTitle } from "@/hooks/useDocumentTitle";
import { ApiError } from "@/lib/api";
import { useAuthStore } from "@/store/auth-store";

interface FieldErrors {
  email?: string;
  password?: string;
}

const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

const highlights = [
  {
    icon: ShieldCheck,
    text: "Qualificações, EPS/RQPS e inspeções rastreadas em um só lugar.",
  },
  {
    icon: FileText,
    text: "Central de Arquivos com laudos, certificados e documentos técnicos.",
  },
  {
    icon: Layers,
    text: "Módulos alinhados a ASME IX, AWS D1.1 e ISO 3834.",
  },
] as const;

function getLoginErrorMessage(error: ApiError): string {
  if (error.status === 403) {
    if (error.message.toLocaleLowerCase("pt-BR").includes("inativo")) {
      return "Usuário inativo. Entre em contato com o administrador da sua empresa.";
    }
    return error.message || "Acesso negado.";
  }

  if (error.isUnauthenticated) {
    return error.message || "E-mail ou senha inválidos.";
  }

  if (error.status === 429) {
    return "Muitas tentativas de login. Aguarde um minuto e tente novamente.";
  }

  return error.message || "Não foi possível entrar. Tente novamente.";
}

export function LoginPage() {
  const navigate = useNavigate();
  const location = useLocation();
  useDocumentTitle("Entrar");
  const status = useAuthStore((state) => state.status);
  const signIn = useAuthStore((state) => state.signIn);
  const sessionNotice = useAuthStore((state) => state.sessionNotice);
  const dismissSessionNotice = useAuthStore((state) => state.dismissSessionNotice);

  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [showPassword, setShowPassword] = useState(false);
  const [submitting, setSubmitting] = useState(false);
  const [formError, setFormError] = useState<string | null>(null);
  const [fieldErrors, setFieldErrors] = useState<FieldErrors>({});

  const stateFrom = (location.state as { from?: unknown } | null)?.from;
  const redirectTo =
    typeof stateFrom === "string" &&
    stateFrom.startsWith("/") &&
    !stateFrom.startsWith("//") &&
    stateFrom !== "/entrar"
      ? stateFrom
      : "/";

  if (status === "initializing") {
    return <AuthLoading />;
  }

  if (status === "authenticated") {
    return <Navigate to={redirectTo} replace />;
  }

  const errorMessage = formError ?? sessionNotice;

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (submitting) return;

    const trimmedEmail = email.trim();
    const validationErrors: FieldErrors = {};

    if (!trimmedEmail) {
      validationErrors.email = "Informe o e-mail.";
    } else if (!EMAIL_PATTERN.test(trimmedEmail)) {
      validationErrors.email = "Informe um e-mail válido.";
    }

    if (!password) {
      validationErrors.password = "Informe a senha.";
    }

    setFieldErrors(validationErrors);
    setFormError(null);
    dismissSessionNotice();

    if (validationErrors.email || validationErrors.password) return;

    setSubmitting(true);
    try {
      await signIn(trimmedEmail, password);
      navigate(redirectTo, { replace: true });
    } catch (error) {
      if (error instanceof ApiError) {
        if (error.isValidationError) {
          const serverFieldErrors: FieldErrors = {};
          const emailError = error.fieldErrors.email?.[0];
          const passwordError = error.fieldErrors.password?.[0];
          if (emailError) serverFieldErrors.email = emailError;
          if (passwordError) serverFieldErrors.password = passwordError;

          if (serverFieldErrors.email || serverFieldErrors.password) {
            setFieldErrors(serverFieldErrors);
          } else {
            setFormError(error.message);
          }
        } else {
          setFormError(getLoginErrorMessage(error));
        }
      } else {
        setFormError("Não foi possível entrar. Tente novamente.");
      }
    } finally {
      setSubmitting(false);
    }
  }

  return (
    <div className="grid min-h-screen bg-background text-foreground lg:grid-cols-2">
      <aside className="relative hidden overflow-hidden bg-primary p-10 text-primary-foreground lg:flex lg:flex-col lg:justify-between xl:p-14">
        <div
          aria-hidden="true"
          className="pointer-events-none absolute -top-24 -right-24 size-72 rounded-full bg-accent/25 blur-3xl"
        />
        <div
          aria-hidden="true"
          className="pointer-events-none absolute -bottom-32 -left-20 size-80 rounded-full bg-primary-foreground/10 blur-3xl"
        />

        <div className="relative flex items-center gap-3">
          <span className="flex size-10 items-center justify-center rounded-lg bg-primary-foreground/15 shadow-xs ring-1 ring-primary-foreground/20">
            <Flame className="size-5" aria-hidden="true" />
          </span>
          <div className="flex flex-col leading-none">
            <span className="text-lg font-semibold tracking-tight">WERP</span>
            <span className="text-[11px] font-medium tracking-widest uppercase opacity-75">
              Gestão de soldagem
            </span>
          </div>
        </div>

        <div className="relative max-w-md space-y-5">
          <h1 className="text-3xl font-semibold tracking-tight xl:text-4xl">
            Qualidade e rastreabilidade em cada solda.
          </h1>
          <p className="text-sm leading-relaxed opacity-80 xl:text-base">
            Centralize normas, qualificações, inspeções e documentos técnicos em um único ambiente
            integrado.
          </p>
          <ul className="space-y-3 text-sm">
            {highlights.map((item) => (
              <li key={item.text} className="flex items-start gap-2.5">
                <span className="mt-0.5 flex size-6 shrink-0 items-center justify-center rounded-md bg-primary-foreground/15">
                  <item.icon className="size-3.5" aria-hidden="true" />
                </span>
                <span className="opacity-90">{item.text}</span>
              </li>
            ))}
          </ul>
        </div>

        <p className="relative text-xs opacity-70">
          Acesso restrito a usuários autorizados da sua empresa.
        </p>
      </aside>

      <main className="flex min-h-screen flex-col items-center justify-center px-4 py-10 sm:px-6 lg:px-10">
        <div className="w-full max-w-sm space-y-8">
          <div className="flex items-center gap-2.5 lg:hidden">
            <span className="flex size-9 items-center justify-center rounded-lg bg-primary text-primary-foreground shadow-xs">
              <Flame className="size-5" aria-hidden="true" />
            </span>
            <div className="flex flex-col leading-none">
              <span className="text-base font-semibold tracking-tight">WERP</span>
              <span className="text-[11px] font-medium tracking-wide text-muted-foreground uppercase">
                Gestão de soldagem
              </span>
            </div>
          </div>

          <div className="space-y-2">
            <p className="text-xs font-semibold tracking-widest text-primary uppercase">Acesso</p>
            <h2 className="text-2xl font-semibold tracking-tight sm:text-3xl">Entrar no WERP</h2>
            <p className="text-sm text-muted-foreground">
              Use seu e-mail corporativo e senha para acessar o painel.
            </p>
          </div>

          <Card>
            <CardContent>
              <form className="space-y-5" onSubmit={handleSubmit} noValidate>
                {errorMessage && (
                  <div
                    role="alert"
                    className="flex items-start gap-2 rounded-md border border-destructive/30 bg-destructive/10 px-3 py-2.5 text-sm text-destructive"
                  >
                    <CircleAlert className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                    <span>{errorMessage}</span>
                  </div>
                )}

                <div className="space-y-2">
                  <label htmlFor="email" className="text-sm leading-none font-medium">
                    E-mail
                  </label>
                  <Input
                    id="email"
                    name="email"
                    type="email"
                    autoComplete="email"
                    autoFocus
                    placeholder="voce@empresa.com"
                    value={email}
                    onChange={(event) => setEmail(event.target.value)}
                    aria-invalid={Boolean(fieldErrors.email)}
                    aria-describedby={fieldErrors.email ? "email-error" : undefined}
                    disabled={submitting}
                  />
                  {fieldErrors.email && (
                    <p id="email-error" className="text-sm text-destructive">
                      {fieldErrors.email}
                    </p>
                  )}
                </div>

                <div className="space-y-2">
                  <label htmlFor="password" className="text-sm leading-none font-medium">
                    Senha
                  </label>
                  <div className="relative">
                    <Input
                      id="password"
                      name="password"
                      type={showPassword ? "text" : "password"}
                      autoComplete="current-password"
                      placeholder="Digite sua senha"
                      value={password}
                      onChange={(event) => setPassword(event.target.value)}
                      aria-invalid={Boolean(fieldErrors.password)}
                      aria-describedby={fieldErrors.password ? "password-error" : undefined}
                      disabled={submitting}
                      className="pr-10"
                    />
                    <button
                      type="button"
                      onClick={() => setShowPassword((visible) => !visible)}
                      aria-label={showPassword ? "Ocultar senha" : "Mostrar senha"}
                      className="absolute inset-y-0 right-0 flex w-9 items-center justify-center rounded-r-md text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none disabled:pointer-events-none disabled:opacity-50"
                      disabled={submitting}
                    >
                      {showPassword ? (
                        <EyeOff className="size-4" aria-hidden="true" />
                      ) : (
                        <Eye className="size-4" aria-hidden="true" />
                      )}
                    </button>
                  </div>
                  {fieldErrors.password && (
                    <p id="password-error" className="text-sm text-destructive">
                      {fieldErrors.password}
                    </p>
                  )}
                </div>

                <Button type="submit" className="w-full" disabled={submitting}>
                  {submitting ? (
                    <>
                      <Loader2 className="animate-spin" aria-hidden="true" />
                      Entrando...
                    </>
                  ) : (
                    "Entrar"
                  )}
                </Button>
              </form>
            </CardContent>
          </Card>

          <p className="text-center text-xs text-muted-foreground">
            Problemas para acessar? Procure o administrador da sua empresa.
          </p>
        </div>
      </main>
    </div>
  );
}
