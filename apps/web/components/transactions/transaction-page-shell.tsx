"use client";

import * as React from "react";
import Link from "next/link";
import { Building2, Eye, FolderPlus } from "lucide-react";
import { PageContainer, type PageBreadcrumbItem } from "@/components/layout/page-container";
import { useWorkspace } from "@/components/providers/workspace-provider";
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { canActorManageTransactions, WORKSPACE_ROLE_META } from "@/lib/roles";

interface TransactionPageShellProps {
  title: string;
  description: string;
  breadcrumbLabel: string;
  parentBreadcrumb?: PageBreadcrumbItem;
  actions?: React.ReactNode;
  children: React.ReactNode;
}

export function TransactionPageShell({
  title,
  description,
  breadcrumbLabel,
  parentBreadcrumb = { label: "Transaksi", href: "/transactions" },
  actions,
  children,
}: TransactionPageShellProps) {
  const { currentWorkspace, isLoading: isWorkspaceLoading } = useWorkspace();
  const actorRole = currentWorkspace?.current_user_role ?? null;
  const canManage = canActorManageTransactions(actorRole);

  return (
    <PageContainer
      title={title}
      description={description}
      breadcrumbs={[
        { label: "Beranda", href: "/dashboard" },
        ...(parentBreadcrumb.label !== breadcrumbLabel ? [parentBreadcrumb] : []),
        { label: breadcrumbLabel },
      ]}
      isLoading={isWorkspaceLoading}
      actions={currentWorkspace ? actions : undefined}
    >
      {!currentWorkspace ? (
        <Alert>
          <Building2 className="h-4 w-4" />
          <AlertTitle>Belum ada workspace aktif</AlertTitle>
          <AlertDescription className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <span>
              Buat atau pilih workspace keuangan terlebih dahulu untuk mencatat
              atau melihat transaksi.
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
        <div className="space-y-4">
          <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-border bg-card px-4 py-3 text-sm shadow-subtle">
            <div className="flex flex-wrap items-center gap-2">
              <span className="text-muted-foreground">Workspace Aktif:</span>
              <span className="font-semibold text-foreground">
                {currentWorkspace.name}
              </span>
              <Badge variant="outline">{currentWorkspace.type_label}</Badge>
            </div>
            <div className="flex flex-wrap items-center gap-2">
              {!canManage && actorRole ? (
                <Badge variant="secondary" className="gap-1">
                  <Eye className="h-3 w-3" />
                  <span>Mode Baca-Saja</span>
                </Badge>
              ) : null}
              {actorRole ? (
                <Badge variant={WORKSPACE_ROLE_META[actorRole].badgeVariant}>
                  {WORKSPACE_ROLE_META[actorRole].label}
                </Badge>
              ) : null}
            </div>
          </div>

          {children}
        </div>
      )}
    </PageContainer>
  );
}
