import { FileQuestion } from "lucide-react";
import { Link } from "react-router";

import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { useDocumentTitle } from "@/hooks/useDocumentTitle";

export function NotFoundPage() {
  useDocumentTitle("Página não encontrada");

  return (
    <div className="flex min-h-[50vh] items-center justify-center">
      <Card className="w-full max-w-md">
        <CardHeader>
          <span className="mb-1 flex size-10 items-center justify-center rounded-lg bg-muted text-muted-foreground">
            <FileQuestion className="size-5" aria-hidden="true" />
          </span>
          <CardTitle>404 — Página não encontrada</CardTitle>
          <CardDescription>
            O endereço informado não existe ou foi movido para outro local.
          </CardDescription>
        </CardHeader>
        <CardContent>
          <Button asChild>
            <Link to="/">Voltar ao painel</Link>
          </Button>
        </CardContent>
      </Card>
    </div>
  );
}
