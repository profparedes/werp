import { Flame } from "lucide-react";
import { Link } from "react-router";

import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";

export function LoginPage() {
  return (
    <div className="flex min-h-screen items-center justify-center bg-background px-4 py-10 text-foreground">
      <div className="w-full max-w-md space-y-6">
        <Link to="/" className="flex items-center justify-center gap-2.5">
          <span className="flex size-9 items-center justify-center rounded-lg bg-primary text-primary-foreground shadow-xs">
            <Flame className="size-5" aria-hidden="true" />
          </span>
          <span className="text-base font-semibold tracking-tight">WERP</span>
        </Link>

        <Card>
          <CardHeader>
            <Badge variant="secondary" className="w-fit">
              Placeholder
            </Badge>
            <CardTitle>Entrar no WERP</CardTitle>
            <CardDescription>
              O formulário de login com Sanctum será implementado no WERP-010.
            </CardDescription>
          </CardHeader>
          <CardContent>
            <Button variant="outline" className="w-full" asChild>
              <Link to="/">Voltar ao início</Link>
            </Button>
          </CardContent>
        </Card>
      </div>
    </div>
  );
}
