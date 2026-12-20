import { ArrowRight, FileText, Layers, Settings2 } from "lucide-react";
import { Link } from "react-router";

import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";

const shortcuts = [
  {
    icon: Settings2,
    title: "Configurações",
    description: "Ative módulos e defina colunas visíveis para o tenant.",
    to: "/configuracoes",
  },
  {
    icon: FileText,
    title: "Central de Arquivos",
    description: "Pastas, uploads e documentos vinculados aos registros.",
    to: "/arquivos",
  },
  {
    icon: Layers,
    title: "Módulos",
    description: "Rota dinâmica preparada para os 12 módulos do catálogo.",
    to: "/modulos/welders",
  },
] as const;

export function DashboardPage() {
  return (
    <div className="space-y-8">
      <section className="space-y-4">
        <Badge variant="info">Infraestrutura front-end</Badge>
        <div className="space-y-2">
          <h1 className="text-3xl font-semibold tracking-tight">Painel</h1>
          <p className="max-w-2xl text-muted-foreground">
            Rotas, TanStack Query, Zustand e cliente HTTP configurados. As páginas de conteúdo serão
            construídas nos próximos tickets.
          </p>
        </div>
        <div className="flex flex-wrap gap-3">
          <Button asChild>
            <Link to="/configuracoes">
              Abrir configurações
              <ArrowRight />
            </Link>
          </Button>
          <Button variant="outline" asChild>
            <Link to="/modulos/welders">Ver módulo de exemplo</Link>
          </Button>
        </div>
      </section>

      <section className="grid gap-4 md:grid-cols-3">
        {shortcuts.map((shortcut) => (
          <Card key={shortcut.to}>
            <CardHeader>
              <span className="mb-1 flex size-10 items-center justify-center rounded-lg bg-primary/10 text-primary">
                <shortcut.icon className="size-5" aria-hidden="true" />
              </span>
              <CardTitle>{shortcut.title}</CardTitle>
              <CardDescription>{shortcut.description}</CardDescription>
            </CardHeader>
            <CardContent>
              <Button variant="link" className="px-0" asChild>
                <Link to={shortcut.to}>Acessar</Link>
              </Button>
            </CardContent>
          </Card>
        ))}
      </section>
    </div>
  );
}
