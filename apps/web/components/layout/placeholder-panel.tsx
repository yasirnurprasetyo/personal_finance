"use client";

import * as React from "react";
import Link from "next/link";
import { Building2, FolderPlus, Layers } from "lucide-react";
import { PageContainer } from "@/components/layout/page-container";
import { useWorkspace } from "@/components/providers/workspace-provider";
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from "@/components/ui/card";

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
  const { currentWorkspace, isLoading, workspaceVersion } = useWorkspace();

  return (
    <PageContainer
      title={title}
      description={description}
      breadcrumbs={[
        { label: "Beranda", href: "/dashboard" },
        { label: groupLabel },
        { label: title },
      ]}
      isLoading={isLoading}
    >
      {!currentWorkspace ? (
        <Alert>
          <Building2 className="h-4 w-4" />
          <AlertTitle>Belum ada workspace aktif</AlertTitle>
          <AlertDescription className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <span>
              Buat atau pilih workspace keuangan terlebih dahulu agar pencatatan
              dan data pada halaman ini terisolasi dengan benar.
            </span>
            <Button asChild size="sm">
              <Link href="/workspaces">
                <FolderPlus className="h-4 w-4" />
                <span>Kelola Workspace</span>
              </Link>
            </Button>
          </AlertDescription>
        </Alert>
      ) : (
        <Card key={`${currentWorkspace.id}-${workspaceVersion}`}>
          <CardHeader className="flex flex-row items-start justify-between gap-4 space-y-0">
            <div className="space-y-1.5">
              <div className="flex flex-wrap items-center gap-2">
                <Badge variant="secondary">Placeholder Route</Badge>
                <Badge variant="outline">
                  Workspace: {currentWorkspace.name} ({currentWorkspace.type_label})
                </Badge>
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
                Kerangka halaman {title} siap digunakan untuk workspace{" "}
                {currentWorkspace.name}
              </p>
              <p className="mt-1 text-xs text-muted-foreground">
                Modul fungsional, formulir, dan integrasi API untuk menu ini
                akan diimplementasikan pada phase pengembangan berikutnya.
              </p>
            </div>
          </CardContent>
        </Card>
      )}
    </PageContainer>
  );
}
