import { FileQuestion } from "lucide-react";
import { useTranslation } from "react-i18next";
import { Link } from "react-router";

import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { useDocumentTitle } from "@/hooks/useDocumentTitle";
import { routes } from "@/lib/routes";

export function NotFoundPage() {
  const { t } = useTranslation();
  useDocumentTitle(t("notFound.documentTitle"));

  return (
    <div className="flex min-h-[50vh] items-center justify-center">
      <Card className="w-full max-w-md">
        <CardHeader>
          <span className="mb-1 flex size-10 items-center justify-center rounded-lg bg-muted text-muted-foreground">
            <FileQuestion className="size-5" aria-hidden="true" />
          </span>
          <CardTitle>{t("notFound.title")}</CardTitle>
          <CardDescription>{t("notFound.description")}</CardDescription>
        </CardHeader>
        <CardContent>
          <Button asChild>
            <Link to={routes.dashboard}>{t("common.backToDashboard")}</Link>
          </Button>
        </CardContent>
      </Card>
    </div>
  );
}
