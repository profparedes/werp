import { Settings2 } from "lucide-react";

import { Badge } from "@/components/ui/badge";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";

export function SettingsPage() {
  return (
    <div className="space-y-6">
      <div className="space-y-2">
        <Badge variant="secondary">Placeholder</Badge>
        <h1 className="text-3xl font-semibold tracking-tight">Configurações</h1>
        <p className="max-w-2xl text-muted-foreground">
          Esta tela receberá a ativação de módulos e a seleção de colunas ocultas por tenant.
        </p>
      </div>

      <Card>
        <CardHeader>
          <CardTitle className="flex items-center gap-2">
            <Settings2 className="size-5 text-primary" aria-hidden="true" />
            Configuração de módulos
          </CardTitle>
          <CardDescription>
            Conteúdo real previsto para o WERP-012, consumindo a API de configurações.
          </CardDescription>
        </CardHeader>
        <CardContent className="text-sm text-muted-foreground">
          Nenhum módulo carregado nesta etapa.
        </CardContent>
      </Card>
    </div>
  );
}
