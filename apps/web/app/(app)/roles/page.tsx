"use client";

import * as React from "react";
import Link from "next/link";
import { Building2, Check, FolderPlus, Minus, ShieldCheck, Users } from "lucide-react";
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
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import {
  ROLE_PERMISSION_MATRIX,
  WORKSPACE_ROLE_META,
  WORKSPACE_ROLES_ORDER,
} from "@/lib/roles";

export default function RolesPage() {
  const { currentWorkspace, isLoading, workspaceVersion } = useWorkspace();
  const activeRole = currentWorkspace?.current_user_role ?? null;

  return (
    <PageContainer
      title="Hak Akses"
      description={
        currentWorkspace
          ? `Definisi peran standar dan matriks izin akses untuk workspace "${currentWorkspace.name}".`
          : "Daftar peran bawaan dan batasan izin operasional di dalam workspace."
      }
      breadcrumbs={[
        { label: "Beranda", href: "/dashboard" },
        { label: "PENGATURAN" },
        { label: "Hak Akses" },
      ]}
      isLoading={isLoading}
      actions={
        currentWorkspace ? (
          <Button asChild variant="outline">
            <Link href="/members">
              <Users className="h-4 w-4" />
              <span>Kelola Anggota Workspace</span>
            </Link>
          </Button>
        ) : undefined
      }
    >
      {!currentWorkspace ? (
        <Alert>
          <Building2 className="h-4 w-4" />
          <AlertTitle>Belum ada workspace aktif</AlertTitle>
          <AlertDescription className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <span>
              Buat atau pilih workspace keuangan terlebih dahulu untuk melihat
              peran Anda pada workspace aktif.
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
        <div
          key={`${currentWorkspace.id}-${workspaceVersion}`}
          className="space-y-6"
        >
          <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-border bg-card px-4 py-3 text-sm shadow-subtle">
            <div className="flex flex-wrap items-center gap-2">
              <span className="text-muted-foreground">Workspace Aktif:</span>
              <span className="font-semibold text-foreground">
                {currentWorkspace.name}
              </span>
              <Badge variant="outline">{currentWorkspace.type_label}</Badge>
            </div>
            {activeRole ? (
              <div className="flex items-center gap-2">
                <span className="text-xs text-muted-foreground">
                  Peran Anda Saat Ini:
                </span>
                <Badge variant={WORKSPACE_ROLE_META[activeRole].badgeVariant}>
                  {WORKSPACE_ROLE_META[activeRole].label}
                </Badge>
              </div>
            ) : null}
          </div>

          <section className="space-y-3">
            <div>
              <h2 className="text-section-title text-foreground">
                Peran Standar Workspace
              </h2>
              <p className="text-sm text-muted-foreground">
                Setiap anggota hanya memiliki satu peran per workspace. Peran
                diterapkan secara ketat oleh sistem otorisasi backend.
              </p>
            </div>

            <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
              {WORKSPACE_ROLES_ORDER.map((roleKey) => {
                const meta = WORKSPACE_ROLE_META[roleKey];
                const isUserRole = activeRole === roleKey;

                return (
                  <Card
                    key={roleKey}
                    className={
                      isUserRole
                        ? "border-primary/60 ring-1 ring-primary/20"
                        : undefined
                    }
                  >
                    <CardHeader className="space-y-2">
                      <div className="flex flex-wrap items-center justify-between gap-2">
                        <div className="flex items-center gap-2">
                          <ShieldCheck className="h-4 w-4 text-primary" />
                          <CardTitle>{meta.label}</CardTitle>
                        </div>
                        <div className="flex items-center gap-1.5">
                          <Badge variant={meta.badgeVariant}>{meta.role}</Badge>
                          {isUserRole ? (
                            <Badge variant="outline">Peran Anda</Badge>
                          ) : null}
                        </div>
                      </div>
                      <CardDescription>{meta.summary}</CardDescription>
                    </CardHeader>

                    <CardContent className="space-y-4 text-xs">
                      <div className="space-y-1.5">
                        <p className="font-semibold uppercase tracking-wide text-muted-foreground">
                          Izin Utama
                        </p>
                        <ul className="space-y-1 text-foreground">
                          {meta.capabilities.map((item) => (
                            <li key={item} className="flex items-start gap-2">
                              <Check className="mt-0.5 h-3.5 w-3.5 shrink-0 text-success" />
                              <span>{item}</span>
                            </li>
                          ))}
                        </ul>
                      </div>

                      {meta.restrictions.length > 0 ? (
                        <div className="space-y-1.5 border-t border-border pt-3">
                          <p className="font-semibold uppercase tracking-wide text-muted-foreground">
                            Batasan
                          </p>
                          <ul className="space-y-1 text-muted-foreground">
                            {meta.restrictions.map((item) => (
                              <li key={item} className="flex items-start gap-2">
                                <Minus className="mt-0.5 h-3.5 w-3.5 shrink-0 text-muted-foreground" />
                                <span>{item}</span>
                              </li>
                            ))}
                          </ul>
                        </div>
                      ) : null}
                    </CardContent>
                  </Card>
                );
              })}
            </div>
          </section>

          <section className="space-y-3">
            <div>
              <h2 className="text-section-title text-foreground">
                Matriks Ringkasan Izin
              </h2>
              <p className="text-sm text-muted-foreground">
                Perbandingan izin operasional untuk masing-masing peran di dalam
                workspace.
              </p>
            </div>

            <div className="rounded-lg border border-border bg-card shadow-surface">
              <Table>
                <TableHeader>
                  <TableRow className="hover:bg-transparent">
                    <TableHead className="min-w-[240px]">
                      Kemampuan / Aksi
                    </TableHead>
                    {WORKSPACE_ROLES_ORDER.map((roleKey) => (
                      <TableHead key={roleKey} className="text-center">
                        {WORKSPACE_ROLE_META[roleKey].label}
                      </TableHead>
                    ))}
                  </TableRow>
                </TableHeader>
                <TableBody>
                  {ROLE_PERMISSION_MATRIX.map((row) => (
                    <TableRow key={row.capability}>
                      <TableCell className="font-medium">
                        {row.capability}
                      </TableCell>
                      {WORKSPACE_ROLES_ORDER.map((roleKey) => {
                        const allowed = row[roleKey];
                        return (
                          <TableCell key={roleKey} className="text-center">
                            {allowed ? (
                              <span
                                aria-label="Diizinkan"
                                className="inline-flex h-6 w-6 items-center justify-center rounded-full bg-success-subtle text-success-subtle-foreground"
                              >
                                <Check className="h-3.5 w-3.5" />
                              </span>
                            ) : (
                              <span
                                aria-label="Tidak diizinkan"
                                className="inline-flex h-6 w-6 items-center justify-center rounded-full bg-muted text-muted-foreground"
                              >
                                <Minus className="h-3.5 w-3.5" />
                              </span>
                            )}
                          </TableCell>
                        );
                      })}
                    </TableRow>
                  ))}
                </TableBody>
              </Table>
            </div>
          </section>
        </div>
      )}
    </PageContainer>
  );
}
