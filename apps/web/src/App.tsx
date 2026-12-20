import { useEffect, useState } from "react";
import {
  ArrowRight,
  CheckCircle2,
  Database,
  Flame,
  Layers,
  Moon,
  Palette,
  PanelRightOpen,
  ShieldCheck,
  Sparkles,
  Sun,
} from "lucide-react";

import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import {
  Card,
  CardContent,
  CardDescription,
  CardFooter,
  CardHeader,
  CardTitle,
} from "@/components/ui/card";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
  DialogTrigger,
} from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import {
  Sheet,
  SheetContent,
  SheetDescription,
  SheetHeader,
  SheetTitle,
  SheetTrigger,
} from "@/components/ui/sheet";

const highlights = [
  {
    icon: Layers,
    title: "Módulos de soldagem",
    description:
      "12 módulos pré-estruturados para empresas, soldadores, RQS, RQPS, EPS, IEIS, juntas e inspeções.",
    badge: "Catálogo oficial",
  },
  {
    icon: ShieldCheck,
    title: "Multi-tenant com RLS",
    description:
      "Isolamento por tenant na aplicação e no PostgreSQL, com auditoria das alterações críticas.",
    badge: "Segurança",
  },
  {
    icon: Database,
    title: "API Laravel",
    description:
      "Contrato REST versionado em Laravel com autenticação Sanctum por tokens Bearer e validação no servidor.",
    badge: "Back-end",
  },
] as const;

function App() {
  const [dark, setDark] = useState(false);

  useEffect(() => {
    document.documentElement.classList.toggle("dark", dark);
  }, [dark]);

  return (
    <div className="min-h-screen bg-background">
      <header className="sticky top-0 z-40 border-b bg-background/85 backdrop-blur supports-[backdrop-filter]:bg-background/70">
        <div className="mx-auto flex h-16 max-w-6xl items-center justify-between gap-4 px-4 sm:px-6">
          <a href="/" className="flex items-center gap-2.5">
            <span className="flex size-9 items-center justify-center rounded-lg bg-primary text-primary-foreground shadow-xs">
              <Flame className="size-5" aria-hidden="true" />
            </span>
            <span className="flex flex-col leading-none">
              <span className="text-base font-semibold tracking-tight">WERP</span>
              <span className="text-[11px] font-medium tracking-wide text-muted-foreground uppercase">
                Gestão de soldagem
              </span>
            </span>
          </a>

          <nav className="hidden items-center gap-6 text-sm text-muted-foreground md:flex">
            <a className="transition-colors hover:text-foreground" href="#recursos">
              Recursos
            </a>
            <a className="transition-colors hover:text-foreground" href="#componentes">
              Componentes
            </a>
            <a className="transition-colors hover:text-foreground" href="#modulos">
              Módulos
            </a>
          </nav>

          <Button
            variant="outline"
            size="icon"
            aria-label={dark ? "Ativar tema claro" : "Ativar tema escuro"}
            onClick={() => setDark((value) => !value)}
          >
            {dark ? <Sun /> : <Moon />}
          </Button>
        </div>
      </header>

      <main>
        <section className="relative overflow-hidden border-b">
          <div
            aria-hidden="true"
            className="pointer-events-none absolute inset-0 bg-[radial-gradient(ellipse_at_top,color-mix(in_oklab,var(--primary)_14%,transparent),transparent_60%)]"
          />
          <div className="relative mx-auto grid max-w-6xl gap-12 px-4 py-16 sm:px-6 md:py-24 lg:grid-cols-[1.1fr_0.9fr] lg:items-center">
            <div className="flex flex-col items-start gap-6">
              <Badge variant="info" className="gap-1.5">
                <Sparkles aria-hidden="true" />
                Base visual WERP-008
              </Badge>
              <div className="space-y-4">
                <h1 className="max-w-2xl text-4xl font-semibold tracking-tight text-balance sm:text-5xl">
                  Controle de qualidade e rastreabilidade em{" "}
                  <span className="text-primary">soldagem industrial</span>
                </h1>
                <p className="max-w-xl text-lg text-muted-foreground">
                  ERP modular alinhado às práticas ASME IX, AWS D1.1 e ISO 3834. Ative apenas os
                  módulos da sua operação e mantenha a documentação técnica rastreável.
                </p>
              </div>
              <div className="flex flex-wrap items-center gap-3">
                <Button size="lg">
                  Conhecer módulos
                  <ArrowRight />
                </Button>
                <Button size="lg" variant="outline" asChild>
                  <a href="#componentes">Ver componentes base</a>
                </Button>
              </div>
              <ul className="flex flex-wrap gap-x-6 gap-y-2 pt-2 text-sm text-muted-foreground">
                <li className="flex items-center gap-2">
                  <CheckCircle2 className="size-4 text-success" aria-hidden="true" />
                  12 módulos pré-definidos
                </li>
                <li className="flex items-center gap-2">
                  <CheckCircle2 className="size-4 text-success" aria-hidden="true" />
                  Tema claro e escuro
                </li>
                <li className="flex items-center gap-2">
                  <CheckCircle2 className="size-4 text-success" aria-hidden="true" />
                  Tokens corporativos
                </li>
              </ul>
            </div>

            <Card className="border-primary/15 bg-card/80 shadow-lg backdrop-blur">
              <CardHeader>
                <div className="flex items-center justify-between gap-4">
                  <CardTitle>Configuração do tenant</CardTitle>
                  <Badge variant="success">Admin</Badge>
                </div>
                <CardDescription>
                  Ative módulos e oculte colunas opcionais conforme a operação da sua empresa.
                </CardDescription>
              </CardHeader>
              <CardContent className="grid gap-3">
                {[
                  { label: "Soldadores", detail: "RQS vinculadas e validade", enabled: true },
                  {
                    label: "Juntas / Mapa de Solda",
                    detail: "Rastreabilidade completa",
                    enabled: true,
                  },
                  { label: "Consumíveis", detail: "Lotes e certificados", enabled: false },
                ].map((module) => (
                  <div
                    key={module.label}
                    className="flex items-center justify-between gap-4 rounded-lg border bg-background/60 px-4 py-3"
                  >
                    <div className="min-w-0">
                      <p className="truncate text-sm font-medium">{module.label}</p>
                      <p className="truncate text-xs text-muted-foreground">{module.detail}</p>
                    </div>
                    <Badge variant={module.enabled ? "success" : "outline"}>
                      {module.enabled ? "Ativo" : "Inativo"}
                    </Badge>
                  </div>
                ))}
              </CardContent>
              <CardFooter>
                <Sheet>
                  <SheetTrigger asChild>
                    <Button variant="secondary" className="w-full">
                      <PanelRightOpen />
                      Abrir prévia lateral
                    </Button>
                  </SheetTrigger>
                  <SheetContent>
                    <SheetHeader>
                      <SheetTitle>Prévia lateral</SheetTitle>
                      <SheetDescription>
                        Estrutura preparada para o visualizador de documentos e formulários
                        empilháveis dos próximos tickets.
                      </SheetDescription>
                    </SheetHeader>
                    <div className="px-4 text-sm text-muted-foreground">
                      O componente <code className="font-mono text-foreground">Sheet</code> usa
                      Radix Dialog com variantes de posição e animações via{" "}
                      <code className="font-mono text-foreground">tw-animate-css</code>.
                    </div>
                  </SheetContent>
                </Sheet>
              </CardFooter>
            </Card>
          </div>
        </section>

        <section id="recursos" className="mx-auto max-w-6xl px-4 py-16 sm:px-6">
          <div className="mb-8 max-w-2xl space-y-2">
            <Badge variant="secondary">Fundação</Badge>
            <h2 className="text-2xl font-semibold tracking-tight sm:text-3xl">
              Preparado para um ERP corporativo
            </h2>
            <p className="text-muted-foreground">
              A base visual foi desenhada para telas densas de dados, tabelas e formulários, sem
              perder clareza.
            </p>
          </div>
          <div className="grid gap-4 md:grid-cols-3">
            {highlights.map((item) => (
              <Card key={item.title} className="gap-4">
                <CardHeader>
                  <span className="mb-1 flex size-10 items-center justify-center rounded-lg bg-primary/10 text-primary">
                    <item.icon className="size-5" aria-hidden="true" />
                  </span>
                  <CardTitle>{item.title}</CardTitle>
                  <CardDescription>{item.description}</CardDescription>
                </CardHeader>
                <CardContent className="mt-auto">
                  <Badge variant="outline">{item.badge}</Badge>
                </CardContent>
              </Card>
            ))}
          </div>
        </section>

        <section id="componentes" className="border-y bg-muted/40">
          <div className="mx-auto grid max-w-6xl gap-8 px-4 py-16 sm:px-6 lg:grid-cols-2 lg:items-center">
            <div className="space-y-4">
              <Badge variant="secondary" className="gap-1.5">
                <Palette aria-hidden="true" />
                Shadcn/UI + Tailwind CSS v4
              </Badge>
              <h2 className="text-2xl font-semibold tracking-tight sm:text-3xl">
                Componentes base prontos para compor
              </h2>
              <p className="text-muted-foreground">
                Button, Input, Card, Badge, Dialog e Sheet já estão disponíveis em{" "}
                <code className="font-mono text-sm text-foreground">
                  apps/web/src/components/ui
                </code>{" "}
                com tokens de cor, tipografia, raio e estados semânticos.
              </p>
              <div className="flex flex-wrap gap-2">
                <Badge>Primário</Badge>
                <Badge variant="secondary">Secundário</Badge>
                <Badge variant="success">Sucesso</Badge>
                <Badge variant="warning">Alerta</Badge>
                <Badge variant="destructive">Erro</Badge>
                <Badge variant="info">Info</Badge>
              </div>
            </div>

            <Card>
              <CardHeader>
                <CardTitle>Prévia de componentes</CardTitle>
                <CardDescription>Exemplos interativos dos componentes base.</CardDescription>
              </CardHeader>
              <CardContent className="grid gap-4">
                <div className="grid gap-2">
                  <label htmlFor="preview-input" className="text-sm font-medium">
                    Busca rápida
                  </label>
                  <Input id="preview-input" placeholder="Ex.: soldador, RQPS, junta..." />
                </div>
                <div className="flex flex-wrap gap-2">
                  <Button>Salvar</Button>
                  <Button variant="secondary">Cancelar</Button>
                  <Button variant="outline">Exportar</Button>
                  <Button variant="destructive">Excluir</Button>
                </div>
              </CardContent>
              <CardFooter className="flex flex-wrap gap-2">
                <Dialog>
                  <DialogTrigger asChild>
                    <Button variant="outline">Abrir Dialog</Button>
                  </DialogTrigger>
                  <DialogContent>
                    <DialogHeader>
                      <DialogTitle>Confirmação</DialogTitle>
                      <DialogDescription>
                        Este diálogo será reutilizado em confirmações de exclusão e formulários
                        modais.
                      </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                      <Button variant="secondary">Fechar</Button>
                      <Button>Confirmar</Button>
                    </DialogFooter>
                  </DialogContent>
                </Dialog>
                <Button variant="ghost">Ação discreta</Button>
              </CardFooter>
            </Card>
          </div>
        </section>

        <section id="modulos" className="mx-auto max-w-6xl px-4 py-16 sm:px-6">
          <div className="mb-8 flex flex-wrap items-end justify-between gap-4">
            <div className="max-w-2xl space-y-2">
              <Badge variant="secondary">Catálogo</Badge>
              <h2 className="text-2xl font-semibold tracking-tight sm:text-3xl">
                12 módulos do domínio de soldagem
              </h2>
              <p className="text-muted-foreground">
                Cada módulo tem colunas obrigatórias e opcionais ocultáveis, definidas pela API
                Laravel.
              </p>
            </div>
          </div>
          <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            {[
              "Empresas",
              "Projetos / Ordens de Serviço",
              "Soldadores",
              "RQS — Qualificação de Soldadores",
              "Inspetores",
              "Equipamentos",
              "Consumíveis",
              "RQPS",
              "EPS",
              "IEIS",
              "Juntas / Mapa de Solda",
              "Inspeções / END",
            ].map((module, index) => (
              <div
                key={module}
                className="flex items-center gap-3 rounded-lg border bg-card px-4 py-3 text-sm shadow-xs"
              >
                <span className="flex size-7 shrink-0 items-center justify-center rounded-md bg-secondary text-xs font-semibold text-secondary-foreground">
                  {String(index + 1).padStart(2, "0")}
                </span>
                <span className="font-medium">{module}</span>
              </div>
            ))}
          </div>
        </section>
      </main>

      <footer className="border-t py-8">
        <div className="mx-auto flex max-w-6xl flex-col items-center justify-between gap-2 px-4 text-sm text-muted-foreground sm:flex-row sm:px-6">
          <p>WERP — Gestão da qualidade e rastreabilidade em soldagem industrial.</p>
          <p>ASME IX · AWS D1.1 · ISO 3834</p>
        </div>
      </footer>
    </div>
  );
}

export default App;
