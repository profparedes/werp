import { Layers } from "lucide-react";

import { Badge } from "@/components/ui/badge";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { useParams } from "react-router";

export function ModulePage() {
  const { moduleKey } = useParams<{ moduleKey: string }>();

  return (
    <div className="space-y-6">
      <div className="space-y-2">
        <Badge variant="secondary">Placeholder</Badge>
        <h1 className="text-3xl font-semibold tracking-tight">Módulo</h1>
        <p className="max-w-2xl text-muted-foreground">
          Rota dinâmica para listagem e CRUD dos módulos do catálogo.
        </p>
      </div>

      <Card>
        <CardHeader>
          <CardTitle className="flex items-center gap-2">
            <Layers className="size-5 text-primary" aria-hidden="true" />
            <code className="font-mono text-base">{moduleKey ?? "desconhecido"}</code>
          </CardTitle>
          <CardDescription>
            Conteúdo real previsto para o WERP-024, com DataTable e formulário padrão.
          </CardDescription>
        </CardHeader>
        <CardContent className="text-sm text-muted-foreground">
          Nenhum registro carregado nesta etapa.
        </CardContent>
      </Card>
    </div>
  );
}
