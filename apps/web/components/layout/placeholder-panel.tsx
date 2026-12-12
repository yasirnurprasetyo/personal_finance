import { Layers } from "lucide-react";
import { Badge } from "@/components/ui/badge";
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from "@/components/ui/card";
import { PageContainer } from "@/components/layout/page-container";

export interface PlaceholderPanelProps {
  groupLabel: string;
  title: string;
  description: string;
  href: string;
  plannedScope: string;
}

export function PlaceholderPanel({
  groupLabel,
  title,
  description,
  href,
  plannedScope,
}: PlaceholderPanelProps) {
  return (
    <PageContainer
      title={title}
      description={description}
      breadcrumbs={[
        { label: "Beranda", href: "/dashboard" },
        { label: groupLabel },
        { label: title },
      ]}
    >
      <Card>
        <CardHeader className="flex flex-row items-start justify-between gap-4 space-y-0">
          <div className="space-y-1.5">
            <div className="flex items-center gap-2">
              <Badge variant="secondary">Placeholder Route</Badge>
              <span className="font-mono text-xs text-muted-foreground">
                {href}
              </span>
            </div>
            <CardTitle>Halaman {title}</CardTitle>
            <CardDescription>{plannedScope}</CardDescription>
          </div>
          <div className="hidden rounded-lg border border-border bg-muted/50 p-2.5 text-muted-foreground sm:block">
            <Layers className="h-5 w-5" />
          </div>
        </CardHeader>
        <CardContent>
          <div className="rounded-md border border-dashed border-border bg-muted/30 px-4 py-8 text-center">
            <p className="text-sm font-medium text-foreground">
              Kerangka halaman {title} siap digunakan
            </p>
            <p className="mt-1 text-xs text-muted-foreground">
              Modul fungsional, formulir, dan integrasi API untuk menu ini akan
              diimplementasikan pada phase pengembangan berikutnya.
            </p>
          </div>
        </CardContent>
      </Card>
    </PageContainer>
  );
}
